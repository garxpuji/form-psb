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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
        File::makeDirectory($this->statusDir.'/outbox');
        Config::set('services.backup.telegram_chat_id', '-100777');
        Cache::flush();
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

    public function test_encrypted_copies_are_sent_once_to_the_backup_group(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->writeStatus('success', hoursAgo: 0, offsite: 'ok');
        $this->addOffsiteFile('psb-20261227-023000-data.tar.cms');
        $this->addOffsiteFile('psb-20261227-023000-foto.tar.cms.000');
        // Anything the script did not produce must never leave the server.
        $this->addOffsiteFile('psb-20261227-023000-data.tar');
        $this->addOffsiteFile('env');

        $this->artisan('backup:send-telegram')->assertSuccessful();
        $this->artisan('backup:send-telegram')->assertSuccessful();

        Http::assertSentCount(2);
        $names = Http::recorded()->map(fn (array $record): string => collect($record[0]->data())->firstWhere('name', 'document')['filename']);
        $this->assertSame(['psb-20261227-023000-data.tar.cms', 'psb-20261227-023000-foto.tar.cms.000'], $names->all());
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendDocument')
            && collect($request->data())->firstWhere('name', 'chat_id')['contents'] === '-100777');
        $this->assertSame(['env', 'psb-20261227-023000-data.tar'], collect(File::files($this->statusDir.'/outbox'))->map->getFilename()->sort()->values()->all());

        $this->actingAsAdmin()->get(route('admin.backups.index'))
            ->assertSee('Salinan di Telegram')
            ->assertSee('Terkirim')
            ->assertSee(now()->format('d/m/Y H:i'));
    }

    public function test_failed_upload_keeps_the_file_and_is_retried_later(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            return match (++$attempts) {
                1 => throw new ConnectionException('Gagal menghubungi https://api.telegram.org/bottest-bot-token/sendDocument'),
                2 => Http::response(['ok' => false, 'description' => 'chat not found'], 400),
                default => Http::response(['ok' => true]),
            };
        });
        Log::spy();
        $this->addOffsiteFile('psb-20261227-023000-data.tar.cms');

        $this->artisan('backup:send-telegram')->assertFailed();
        $this->artisan('backup:send-telegram')->assertSuccessful();
        $this->assertSame(1, $attempts);
        $this->assertFileExists($this->statusDir.'/outbox/psb-20261227-023000-data.tar.cms');

        $this->travel(31)->minutes();
        $this->artisan('backup:send-telegram')->assertFailed();
        $this->artisan('backup:send-telegram', ['--now' => true])->assertSuccessful();
        $this->assertSame(3, $attempts);
        $this->assertFileDoesNotExist($this->statusDir.'/outbox/psb-20261227-023000-data.tar.cms');

        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context = []): bool => str_contains((string) ($context['error'] ?? ''), '[REDACTED-BOT-TOKEN]')
                && ! str_contains($context['error'], 'test-bot-token')
        )->once();
    }

    public function test_offsite_problems_are_reported_only_when_they_matter(): void
    {
        Http::fake();
        $monitor = app(BackupMonitor::class);

        $this->writeStatus('success', hoursAgo: 1);
        $this->assertNull($monitor->problem());

        $this->writeStatus('success', hoursAgo: 1, offsite: 'failed');
        $this->assertStringContainsString('gagal dibuat', $monitor->problem()['message']);

        $this->writeStatus('success', hoursAgo: 1, offsite: 'ok');
        $this->addOffsiteFile('psb-20261227-023000-data.tar.cms', hoursAgo: 1);
        $this->assertNull($monitor->problem());

        $this->addOffsiteFile('psb-20261226-023000-data.tar.cms', hoursAgo: 4);
        $this->assertStringContainsString('2 file salinan backup belum terkirim', $monitor->problem()['message']);

        Config::set('services.backup.telegram_chat_id', '');
        $this->assertStringContainsString('BACKUP_TELEGRAM_CHAT_ID', $monitor->problem()['message']);
        $this->artisan('backup:send-telegram')->assertSuccessful();
        Http::assertNothingSent();
    }

    private function addOffsiteFile(string $name, int $hoursAgo = 0): void
    {
        $path = $this->statusDir.'/outbox/'.$name;
        File::put($path, 'isi terenkripsi');
        touch($path, now()->subHours($hoursAgo)->timestamp);
    }

    private function actingAsAdmin(): static
    {
        return $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    private function writeStatus(string $state, int $hoursAgo, ?int $backupHoursAgo = null, string $message = '', string $offsite = 'off'): void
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
            'offsite' => $offsite,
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
