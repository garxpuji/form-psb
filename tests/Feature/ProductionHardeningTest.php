<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendTelegramOrderPhotosJob;
use App\Jobs\SyncMikrotikSlotsJob;
use App\Models\BillingRoutingRule;
use App\Models\BillingTenant;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\User;
use App\Services\MikrotikProvisionerService;
use App\Services\TelegramService;
use App\Support\SsrfHostValidator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Config::set('services.telegram.bot_token', 'test-bot-token');
        Storage::fake('local');
        Storage::fake('public');
    }

    /**
     * @return array<string, UploadedFile>
     */
    private function fakeMandatoryPhotos(): array
    {
        return [
            'foto_mac_ont' => UploadedFile::fake()->image('mac_ont.jpg', 400, 300),
            'foto_odp' => UploadedFile::fake()->image('odp.jpg', 400, 300),
            'foto_kertas_registrasi' => UploadedFile::fake()->image('registrasi.jpg', 400, 300),
            'foto_ktp_pelanggan' => UploadedFile::fake()->image('ktp.jpg', 400, 300),
            'foto_rumah_pelanggan' => UploadedFile::fake()->image('rumah.jpg', 400, 300),
        ];
    }

    public function test_send_telegram_order_photos_job_retries_on_transient_429_and_500(): void
    {
        Storage::disk('local')->put('psb-photos/sample.jpg', 'fake-image-bytes');

        $teknisi = User::where('username', 'andri')->firstOrFail();
        $odp = Odp::where('status_upgrade', 'upgrade')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();

        $order = PsbOrder::create([
            'user_id' => $teknisi->id,
            'nama_pelanggan' => 'Retry Photo Test',
            'alamat' => 'Jl. Retry 1',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081200001234',
            'odp_id' => $odp->id,
            'port' => 1,
            'paket_id' => $paket->id,
            'mac_address' => 'AA:BB:CC:DD:EE:99',
            'brand_router' => 'ZTE',
            'jarak_kabel' => '50m',
            'signal_odp' => '-17',
            'signal_ont' => '-18',
            'sales_id' => null,
            'nama_teknisi' => 'andri',
            'foto_mac_ont' => 'psb-photos/sample.jpg',
            'foto_odp' => 'psb-photos/sample.jpg',
            'foto_kertas_registrasi' => 'psb-photos/sample.jpg',
            'foto_ktp_pelanggan' => 'psb-photos/sample.jpg',
            'foto_rumah_pelanggan' => 'psb-photos/sample.jpg',
            'tipe_koneksi' => 'pppoe',
            'hasil_poe_ip' => '12_01_00_00777_RETRY',
            'status_sync' => 'success',
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::sequence()
                ->push(['ok' => false, 'description' => 'Too Many Requests'], 429)
                ->push(['ok' => false, 'description' => 'Bad Gateway'], 502)
                ->push(['ok' => false, 'description' => 'Bad Request'], 400)
                ->push(['ok' => true], 200),
        ]);

        $job = new SendTelegramOrderPhotosJob($order->id, '-100123456', null);

        // 429 must throw so Laravel Queue triggers backoff retry.
        $threw429 = false;
        try {
            $job->handle(app(TelegramService::class));
        } catch (RuntimeException) {
            $threw429 = true;
        }
        $this->assertTrue($threw429);

        // 502 must also throw for retry.
        $threw502 = false;
        try {
            $job->handle(app(TelegramService::class));
        } catch (RuntimeException) {
            $threw502 = true;
        }
        $this->assertTrue($threw502);

        // 400 is permanent and must not throw.
        $job->handle(app(TelegramService::class));

        // 200 completes cleanly.
        $job->handle(app(TelegramService::class));
        Http::assertSentCount(4);
    }

    public function test_psb_store_blocks_rapid_duplicate_submission_for_same_user_and_mac(): void
    {
        Queue::fake();
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $teknisi = User::where('username', 'andri')->firstOrFail();
        $odp = Odp::where('status_upgrade', 'upgrade')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();

        $mockProvisioner = Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $mockProvisioner->shouldReceive('provisionOrder')->once()->andReturn('12_01_00_00790_DEDUP');
        $this->app->instance(MikrotikProvisionerService::class, $mockProvisioner);

        $basePayload = [
            'nama_pelanggan' => 'Pelanggan Double Tap',
            'alamat' => 'Jl. Cempaka 12',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081233334444',
            'odp_id' => $odp->id,
            'odp_detail' => '15A',
            'port' => 3,
            'paket_id' => $paket->id,
            'mac_address' => 'ZTEGC9988776',
            'brand_router' => 'ZTE F609',
            'jarak_kabel' => '60m',
            'signal_odp' => '-17',
            'signal_ont' => '-18',
        ];

        $this->actingAs($teknisi)
            ->post('/psb', array_merge($basePayload, $this->fakeMandatoryPhotos()))
            ->assertRedirect(route('psb.create'));

        // Rapid second submission with identical user and device identifier must return 409 and skip provisioning.
        $this->actingAs($teknisi)
            ->postJson('/psb', array_merge($basePayload, $this->fakeMandatoryPhotos()))
            ->assertStatus(409)
            ->assertJson(['ok' => false]);

        $this->assertSame(1, PsbOrder::where('mac_address', 'ZTEGC9988776')->count());
    }

    public function test_billing_routing_rule_csv_import_deduplicates_on_reupload(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $pppoeRouter = Router::where('is_pppoe_server', true)->firstOrFail();

        BillingTenant::create([
            'code' => 'bill2-gmi.gayuh.net.id',
            'name' => 'Billing GMI',
            'base_url' => 'https://bill2-gmi.gayuh.net.id',
            'api_secret' => str_repeat('a1', 32),
            'is_active' => true,
        ]);

        $csv1 = implode("\n", [
            'tenant_code,sales_code,router_name,odp_status,odp_prefix,priority,is_active,notes',
            "bill2-gmi.gayuh.net.id,KD,{$pppoeRouter->nama_router},upgrade,,20,1,Versi 1",
        ]);
        $csv2 = implode("\n", [
            'tenant_code,sales_code,router_name,odp_status,odp_prefix,priority,is_active,notes',
            "bill2-gmi.gayuh.net.id,KD,{$pppoeRouter->nama_router},upgrade,,5,1,Versi 2",
        ]);

        $this->actingAs($admin)
            ->post(route('admin.billing-rules.import'), [
                'csv_file' => UploadedFile::fake()->createWithContent('rules1.csv', $csv1),
            ])
            ->assertRedirect(route('admin.billing-rules.index'));

        $this->actingAs($admin)
            ->post(route('admin.billing-rules.import'), [
                'csv_file' => UploadedFile::fake()->createWithContent('rules2.csv', $csv2),
            ])
            ->assertRedirect(route('admin.billing-rules.index'));

        $this->assertSame(1, BillingRoutingRule::count());
        $rule = BillingRoutingRule::firstOrFail();
        $this->assertSame(5, $rule->priority);
        $this->assertSame('Versi 2', $rule->notes);
    }

    public function test_ssrf_validator_production_defaults_and_audit_logging(): void
    {
        $this->assertNotNull(SsrfHostValidator::validateHost('127.0.0.1', 'router'));
        $this->assertNotNull(SsrfHostValidator::validateHost('localhost', 'router'));
        $this->assertNotNull(SsrfHostValidator::validateHost('::1', 'router'));
        $this->assertNotNull(SsrfHostValidator::validateHost('169.254.169.254', 'tenant'));
        $this->assertNotNull(SsrfHostValidator::validateHost('fe80::1', 'tenant'));
        $this->assertNull(SsrfHostValidator::validateHost('10.10.1.1', 'router'));
        $this->assertNull(SsrfHostValidator::validateHost('bill2-gmi.gayuh.net.id', 'tenant', checkDnsInProduction: false));

        // Queue retry_after must exceed the longest job timeout to prevent duplicate worker runs.
        $slotJob = new SyncMikrotikSlotsJob;
        $this->assertGreaterThan($slotJob->timeout, (int) config('queue.connections.database.retry_after'));
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertStringContainsString('Disallow: /', (string) file_get_contents(public_path('robots.txt')));

        // Audit channel captures NOC administrative mutations.
        $auditLogger = Mockery::mock(LoggerInterface::class);
        $auditLogger->shouldReceive('info')
            ->once()
            ->with('billing_tenant.created', Mockery::on(static fn (array $ctx): bool => ($ctx['tenant_code'] ?? '') === 'bill-audit.gayuh.net.id'));
        Log::shouldReceive('channel')->with('audit')->andReturn($auditLogger);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.billing-tenants.store'), [
            'code' => 'bill-audit.gayuh.net.id',
            'name' => 'Billing Audit',
            'base_url' => 'https://bill-audit.gayuh.net.id',
            'api_secret' => str_repeat('z9', 32),
            'is_active' => '1',
        ])->assertRedirect(route('admin.billing-tenants.index'));
    }
}
