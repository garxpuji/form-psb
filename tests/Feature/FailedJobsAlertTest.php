<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\TelegramGroup;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class FailedJobsAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Config::set('services.telegram.bot_token', 'test-bot-token');
        Config::set('services.telegram.noc_chat_id', '-100900');
        Config::set('services.telegram.noc_thread_id', 7);
    }

    public function test_alert_goes_to_noc_group_without_customer_data(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->addFailedJobs(2);

        $this->runMonitor();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['chat_id'] === '-100900'
            && $request['message_thread_id'] === 7
            && str_contains($request['text'], '2 job antrean gagal')
            && ! str_contains($request['text'], 'Pelanggan Rahasia')
            && ! str_contains($request['text'], '081299998888'));
    }

    public function test_alert_is_not_repeated_until_count_changes_or_queue_recovers(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->runMonitor();
        Http::assertSentCount(0);

        $this->addFailedJobs(1);
        $this->runMonitor();
        $this->runMonitor();
        Http::assertSentCount(1);

        $this->addFailedJobs(1);
        $this->runMonitor();
        Http::assertSentCount(2);

        DB::table('failed_jobs')->delete();
        $this->runMonitor();
        Http::assertSentCount(2);

        $this->addFailedJobs(2);
        $this->runMonitor();
        Http::assertSentCount(3);
    }

    public function test_alert_falls_back_to_all_team_group(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        Config::set('services.telegram.noc_chat_id', '');
        TelegramGroup::create(['nama_grup' => 'ALL TEAM PSB', 'chat_id' => '-100555', 'thread_id' => null, 'is_all_team' => true]);
        $this->addFailedJobs(1);

        $this->runMonitor();

        Http::assertSent(fn (Request $request): bool => $request['chat_id'] === '-100555'
            && ! isset($request['message_thread_id']));
    }

    public function test_telegram_failure_does_not_break_scheduler_and_is_retried(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;

            return match ($attempts) {
                1 => throw new ConnectionException('Gagal menghubungi https://api.telegram.org/bottest-bot-token/sendMessage'),
                2 => Http::response(['ok' => false], 500),
                default => Http::response(['ok' => true]),
            };
        });
        Log::spy();
        $this->addFailedJobs(1);

        for ($run = 0; $run < 4; $run++) {
            $this->runMonitor();
        }

        $this->assertSame(3, $attempts);
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context = []): bool => str_contains($message, 'peringatan NOC')
                && str_contains($context['error'], '[REDACTED-BOT-TOKEN]')
                && ! str_contains($context['error'], 'test-bot-token')
        )->once();
    }

    public function test_missing_telegram_configuration_does_not_break_scheduler(): void
    {
        Http::fake();
        Config::set('services.telegram.noc_chat_id', '');
        $this->addFailedJobs(1);
        $this->runMonitor();

        Config::set('services.telegram.noc_chat_id', '-100900');
        Config::set('services.telegram.bot_token', '');
        $this->runMonitor();

        Http::assertNothingSent();
    }

    private function runMonitor(): void
    {
        $this->app->make(Kernel::class)->bootstrap();

        $event = collect($this->app->make(Schedule::class)->events())
            ->sole(fn (Event $event): bool => $event->description === 'monitor-failed-jobs');

        $event->run($this->app);

        $this->assertSame(0, $event->exitCode);
    }

    private function addFailedJobs(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('failed_jobs')->insert([
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{"nama":"Pelanggan Rahasia"}',
                'exception' => 'Gagal sinkron 081299998888',
            ]);
        }
    }
}
