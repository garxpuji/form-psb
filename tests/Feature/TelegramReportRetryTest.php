<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\TelegramTransientException;
use App\Jobs\SendTelegramOrderPhotosJob;
use App\Jobs\SendTelegramReportJob;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\TelegramService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class TelegramReportRetryTest extends TestCase
{
    use RefreshDatabase;

    private const BOT_TOKEN = '123456:rahasia-uji';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
        Config::set('services.telegram.bot_token', self::BOT_TOKEN);
        Queue::fake();
    }

    public function test_report_is_queued_when_telegram_is_unreachable_and_delivered_later(): void
    {
        $online = false;
        Http::fake(['https://api.telegram.org/*' => function () use (&$online) {
            return $online ? Http::response(['ok' => true]) : throw $this->dnsTimeout();
        }]);
        $order = $this->createOrder();

        $this->assertFalse(app(TelegramService::class)->sendPsbReport($order));

        Queue::assertPushed(
            SendTelegramReportJob::class,
            fn (SendTelegramReportJob $job): bool => $job->orderId === $order->id && $job->delay !== null
        );
        // Photos wait for the report text, so the group never gets photos without context.
        Queue::assertNotPushed(SendTelegramOrderPhotosJob::class);

        $error = $this->runJobExpectingFailure($order);
        // failed_jobs stores the full string including chained exceptions.
        $this->assertStringNotContainsString(self::BOT_TOKEN, (string) $error);
        Queue::assertNotPushed(SendTelegramOrderPhotosJob::class);

        $online = true;
        $this->runJob($order);

        Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'Uji Telegram'));
        Queue::assertPushed(SendTelegramOrderPhotosJob::class, 1);
    }

    #[DataProvider('httpStatusProvider')]
    public function test_only_temporary_telegram_errors_are_retried(int $status, bool $isRetried): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false], $status)]);

        $this->assertFalse(app(TelegramService::class)->sendPsbReport($this->createOrder()));

        Queue::assertPushed(SendTelegramReportJob::class, $isRetried ? 1 : 0);
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function httpStatusProvider(): array
    {
        return [
            'dibatasi sementara' => [429, true],
            'server telegram bermasalah' => [502, true],
            'bot dikeluarkan dari grup' => [403, false],
            'chat tidak ditemukan' => [400, false],
        ];
    }

    public function test_successful_report_is_sent_once_without_a_retry(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->assertTrue(app(TelegramService::class)->sendPsbReport($this->createOrder()));

        Http::assertSentCount(1);
        Queue::assertNotPushed(SendTelegramReportJob::class);
        Queue::assertPushed(SendTelegramOrderPhotosJob::class, 1);
    }

    public function test_missing_group_or_deleted_order_does_not_loop(): void
    {
        Http::fake();
        $order = $this->createOrder();
        TelegramGroup::query()->delete();

        $this->assertFalse(app(TelegramService::class)->sendPsbReport($order->fresh()));
        Queue::assertNotPushed(SendTelegramReportJob::class);

        $order->delete();
        $this->runJob($order);

        Http::assertNothingSent();
    }

    public function test_failed_photo_job_does_not_store_the_bot_token(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('uji.jpg', 'foto');
        Http::fake(['https://api.telegram.org/*' => fn () => throw $this->dnsTimeout()]);

        try {
            (new SendTelegramOrderPhotosJob($this->createOrder()->id, '-100123'))->handle(app(TelegramService::class));
            $this->fail('Job foto seharusnya gagal agar dicoba ulang.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString(self::BOT_TOKEN, (string) $e);
        }
    }

    private function dnsTimeout(): ConnectionException
    {
        return new ConnectionException(
            'cURL error 28: Resolving timed out after 3000 milliseconds for https://api.telegram.org/bot'.self::BOT_TOKEN.'/sendMessage'
        );
    }

    private function runJob(PsbOrder $order): void
    {
        (new SendTelegramReportJob($order->id))->handle(app(TelegramService::class));
    }

    private function runJobExpectingFailure(PsbOrder $order): TelegramTransientException
    {
        try {
            $this->runJob($order);
        } catch (TelegramTransientException $e) {
            return $e;
        }

        $this->fail('Job seharusnya gagal agar dicoba ulang oleh antrean.');
    }

    private function createOrder(): PsbOrder
    {
        return PsbOrder::create([
            'user_id' => User::where('username', 'andri')->firstOrFail()->id,
            'nama_pelanggan' => 'Uji Telegram',
            'alamat' => 'Jl. Uji 1',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081200000000',
            'odp_id' => Odp::where('status_upgrade', 'upgrade')->firstOrFail()->id,
            'port' => 1,
            'paket_id' => Paket::firstOrFail()->id,
            'mac_address' => 'ZTEGC1234567',
            'brand_router' => 'ZTE',
            'jarak_kabel' => '50m',
            'signal_odp' => '-17',
            'signal_ont' => '-18',
            'nama_teknisi' => 'andri',
            'foto_mac_ont' => 'uji.jpg',
            'foto_odp' => 'uji.jpg',
            'foto_kertas_registrasi' => 'uji.jpg',
            'foto_ktp_pelanggan' => 'uji.jpg',
            'foto_rumah_pelanggan' => 'uji.jpg',
            'tipe_koneksi' => 'pppoe',
            'hasil_poe_ip' => '12_01_01_00001_UJI',
            'status_sync' => 'success',
        ]);
    }
}
