<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\BackupMonitor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackupMonitorTest extends TestCase
{
    use RefreshDatabase;

    private string $statusDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
        Config::set('services.telegram.bot_token', 'test-bot-token');
        Config::set('services.telegram.noc_chat_id', '-100900');

        $this->statusDir = sys_get_temp_dir().'/psb-backup-test-'.Str::random(12);
        File::makeDirectory($this->statusDir.'/request', recursive: true);
        Config::set('services.backup.status_dir', $this->statusDir);
        $this->travelTo(now()->startOfDay()->addHours(9));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->statusDir);
        parent::tearDown();
    }

    public function test_admin_sees_latest_backup_without_any_way_to_download_it(): void
    {
        $this->writeStatus('success', hoursAgo: 7);

        $this->actingAsAdmin()->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('Berhasil')
            ->assertSee(now()->subHours(7)->format('d/m/Y H:i'))
            ->assertSee('2.0 MB')
            ->assertSee('Backup sekarang')
            ->assertDontSee('/var/backups');
    }

    public function test_admin_can_request_one_backup_at_a_time(): void
    {
        $this->writeStatus('success', hoursAgo: 7);
        $this->actingAsAdmin();

        $this->post(route('admin.backups.store'))->assertSessionHas('success');
        $this->assertFileExists($this->statusDir.'/request/backup');
        $this->get(route('admin.backups.index'))->assertSee('Menunggu diproses')->assertDontSee('Backup sekarang');
        $this->post(route('admin.backups.store'))->assertSessionHas('error');

        // The root script removes the request and reports that it is running.
        File::delete($this->statusDir.'/request/backup');
        $this->writeStatus('running', hoursAgo: 0, backupHoursAgo: 7);
        $this->post(route('admin.backups.store'))->assertSessionHas('error', 'Backup sedang berjalan.');

        // A fresh backup blocks another one so repeated clicks cannot fill the disk.
        $this->writeStatus('success', hoursAgo: 0);
        $this->post(route('admin.backups.store'))->assertSessionHas('error');
        $this->assertFileDoesNotExist($this->statusDir.'/request/backup');
    }

    public function test_page_works_when_backup_is_not_installed(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.backups.index'))->assertOk()->assertSee('Backup belum terpasang di server ini');
        $this->post(route('admin.backups.store'))->assertSessionHas('error');
        $this->assertFileDoesNotExist($this->statusDir.'/request/backup');

        // A damaged status file must not break the page either.
        File::put($this->statusDir.'/status.json', '{rusak');
        $this->get(route('admin.backups.index'))->assertOk()->assertSee('Backup belum terpasang di server ini');
    }

    public function test_technician_cannot_see_or_request_backups(): void
    {
        $this->writeStatus('success', hoursAgo: 7);
        $this->actingAs(User::where('username', 'andri')->firstOrFail());

        $this->get(route('admin.backups.index'))->assertForbidden();
        $this->post(route('admin.backups.store'))->assertForbidden();
        $this->assertFileDoesNotExist($this->statusDir.'/request/backup');
    }

    public function test_interrupted_backup_is_reported_as_failed(): void
    {
        $this->writeStatus('running', hoursAgo: 3, backupHoursAgo: 7);

        $this->assertSame(BackupMonitor::STATE_FAILED, app(BackupMonitor::class)->status()['state']);
        $this->assertStringContainsString('terhenti', app(BackupMonitor::class)->problem()['message']);
    }

    public function test_noc_is_alerted_once_per_failure_and_again_after_recovery(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->runMonitor();
        $this->writeStatus('success', hoursAgo: 7);
        $this->runMonitor();
        Http::assertNothingSent();

        $this->writeStatus('failed', hoursAgo: 1, backupHoursAgo: 25, message: 'Dump database tidak lengkap.');
        $this->runMonitor();
        $this->runMonitor();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['chat_id'] === '-100900'
            && str_contains($request['text'], 'Dump database tidak lengkap.'));

        $this->writeStatus('success', hoursAgo: 0);
        $this->runMonitor();
        Http::assertSentCount(1);

        // The cron job stopped running: remind once per day.
        $this->travel(30)->hours();
        $this->runMonitor();
        $this->runMonitor();
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'sudah lebih dari 26 jam'));
        $this->travel(1)->days();
        $this->runMonitor();
        Http::assertSentCount(3);
    }

    private function actingAsAdmin(): static
    {
        return $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    private function writeStatus(string $state, int $hoursAgo, ?int $backupHoursAgo = null, string $message = ''): void
    {
        $startedAt = now()->subHours($hoursAgo);
        $createdAt = now()->subHours($backupHoursAgo ?? $hoursAgo);

        File::put($this->statusDir.'/status.json', json_encode([
            'state' => $state,
            'trigger' => 'schedule',
            'started_at' => $startedAt->timestamp,
            'finished_at' => $state === 'running' ? null : $startedAt->timestamp,
            'message' => $message,
            'retention_days' => 14,
            'backups' => [[
                'name' => $createdAt->format('Ymd-His'),
                'created_at' => $createdAt->timestamp,
                'size_bytes' => 2 * 1024 * 1024,
            ]],
        ]));
    }

    private function runMonitor(): void
    {
        $this->app->make(Kernel::class)->bootstrap();

        $event = collect($this->app->make(Schedule::class)->events())
            ->sole(fn (Event $event): bool => $event->description === 'monitor-backup');

        $event->run($this->app);

        $this->assertSame(0, $event->exitCode);
    }
}
