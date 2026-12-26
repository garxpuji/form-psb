<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SyncPsbOrderToBillingJob;
use App\Models\BillingPackageMap;
use App\Models\BillingRoutingRule;
use App\Models\BillingTenant;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\RouterIpSlot;
use App\Models\Sale;
use App\Models\User;
use App\Services\BillingTenantResolver;
use App\Services\Ci3BillingClient;
use App\Services\MikrotikProvisionerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RouterOS\Interfaces\ClientInterface;
use RouterOS\Interfaces\QueryInterface;
use RuntimeException;
use Tests\TestCase;

class BillingIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Config::set('services.telegram.bot_token', 'test-bot-token');
        Config::set('services.mikrotik.pppoe_default_password', 'psb12345');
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

    private function createTenant(string $code = 'bill2-gmi.gayuh.net.id', bool $active = true): BillingTenant
    {
        return BillingTenant::create([
            'code' => $code,
            'name' => 'Billing '.strtoupper(explode('.', $code)[0]),
            'base_url' => 'https://'.$code,
            'endpoint_path' => '/api/psb/customers',
            'health_path' => '/api/psb/health',
            'api_secret' => str_repeat('a1b2', 16),
            'timeout_seconds' => 10,
            'is_active' => $active,
        ]);
    }

    public function test_routing_resolver_matches_sales_router_odp_status_prefix_and_priority(): void
    {
        $tenantGeneral = $this->createTenant('bill2.gayuh.net.id');
        $tenantGmiPppoe = $this->createTenant('bill2-gmi.gayuh.net.id');
        $tenantSkmStatic = $this->createTenant('bill3-gyh.gayuh.net.id');
        $tenantNoSales = $this->createTenant('bill2-pos1.gayuh.net.id');
        $tenantInactive = $this->createTenant('bill2-off.gayuh.net.id', false);

        $sale = Sale::where('kode_sales_ip', 'KD')->firstOrFail();
        $pppoeRouter = Router::where('is_pppoe_server', true)->firstOrFail();
        $staticRouter = Router::where('is_pppoe_server', false)->firstOrFail();

        // Catch-all low specificity
        BillingRoutingRule::create([
            'billing_tenant_id' => $tenantGeneral->id,
            'odp_status' => 'any',
            'priority' => 100,
            'is_active' => true,
        ]);

        // Higher specificity at same priority 100 (Sales + Router + Upgrade)
        BillingRoutingRule::create([
            'billing_tenant_id' => $tenantGmiPppoe->id,
            'sales_id' => $sale->id,
            'router_id' => $pppoeRouter->id,
            'odp_status' => 'upgrade',
            'priority' => 100,
            'is_active' => true,
        ]);

        // Higher priority (smaller number) with ODP prefix for Static IP
        BillingRoutingRule::create([
            'billing_tenant_id' => $tenantSkmStatic->id,
            'sales_id' => $sale->id,
            'router_id' => $staticRouter->id,
            'odp_status' => 'belum_upgrade',
            'odp_prefix' => 'SKM',
            'priority' => 20,
            'is_active' => true,
        ]);

        // Tanpa sales specific rule
        BillingRoutingRule::create([
            'billing_tenant_id' => $tenantNoSales->id,
            'match_tanpa_sales' => true,
            'odp_status' => 'any',
            'priority' => 50,
            'is_active' => true,
        ]);

        // Inactive tenant with priority 1 must never match
        BillingRoutingRule::create([
            'billing_tenant_id' => $tenantInactive->id,
            'odp_status' => 'any',
            'priority' => 1,
            'is_active' => true,
        ]);

        $resolver = app(BillingTenantResolver::class);

        $pppoeMatch = $resolver->simulate($sale->id, $pppoeRouter->id, 'upgrade', 'U15 B', '12');
        $this->assertNotNull($pppoeMatch);
        $this->assertSame('bill2-gmi.gayuh.net.id', $pppoeMatch->tenant->code);

        $staticPrefixMatch = $resolver->simulate($sale->id, $staticRouter->id, 'belum_upgrade', 'SKM-04', 'SKM04');
        $this->assertNotNull($staticPrefixMatch);
        $this->assertSame('bill3-gyh.gayuh.net.id', $staticPrefixMatch->tenant->code);

        $noSalesMatch = $resolver->simulate(null, $staticRouter->id, 'belum_upgrade', 'ODP-01', '01');
        $this->assertNotNull($noSalesMatch);
        $this->assertSame('bill2-pos1.gayuh.net.id', $noSalesMatch->tenant->code);

        $fallbackMatch = $resolver->simulate($sale->id, $staticRouter->id, 'belum_upgrade', 'OTHER-01', 'OT01');
        $this->assertNotNull($fallbackMatch);
        $this->assertSame('bill2.gayuh.net.id', $fallbackMatch->tenant->code);
    }

    public function test_static_ip_submission_stores_queue_name_and_syncs_signed_hmac_payload_without_photos(): void
    {
        Queue::fake();
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $tenant = $this->createTenant('bill2-gmi.gayuh.net.id');
        $user = User::where('username', 'andri')->firstOrFail();
        $odp = Odp::where('status_upgrade', 'belum_upgrade')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();
        $sale = Sale::where('kode_sales_ip', 'KD')->firstOrFail();
        $router = $sale->ipRouter()->firstOrFail();

        RouterIpSlot::where('router_id', $router->id)->delete();
        RouterIpSlot::create([
            'router_id' => $router->id,
            'ip_address' => '172.16.101.190',
            'queue_mk_id' => '*A1',
            'queue_name' => 'CLIENT-190',
            'status' => 'available',
        ]);

        BillingRoutingRule::create([
            'billing_tenant_id' => $tenant->id,
            'sales_id' => $sale->id,
            'router_id' => $router->id,
            'odp_status' => 'belum_upgrade',
            'priority' => 10,
            'is_active' => true,
        ]);

        $fakeClient = Mockery::mock(ClientInterface::class);
        $mockProvisioner = Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $mockProvisioner->shouldReceive('createClient')->once()->andReturn($fakeClient);
        $mockProvisioner->shouldReceive('queryAndRead')
            ->andReturnUsing(static function ($client, QueryInterface $query): array {
                $endpoint = $query->getEndpoint();
                if ($endpoint === '/queue/simple/print') {
                    return [['.id' => '*A1', 'name' => 'CLIENT-190', 'target' => '172.16.101.190/32']];
                }
                if ($endpoint === '/ip/arp/print') {
                    return [];
                }
                if ($endpoint === '/ip/firewall/address-list/print') {
                    return [];
                }

                return [];
            });

        $this->app->instance(MikrotikProvisionerService::class, $mockProvisioner);

        $this->actingAs($user)->post('/psb', array_merge([
            'nama_pelanggan' => 'Siti Nurhaida',
            'alamat' => 'Jl. Merdeka No. 12',
            'shareloc' => 'https://www.google.com/maps?q=-6.175392,106.827153',
            'no_tlp' => '081234567890',
            'odp_id' => $odp->id,
            'odp_detail' => '04C',
            'port' => 4,
            'paket_id' => $paket->id,
            'mac_address' => 'aabbccddeeff',
            'brand_router' => 'ZTE F609',
            'jarak_kabel' => '80m',
            'signal_odp' => '-17.1 dBm',
            'signal_ont' => '-18.4 dBm',
            'sales_id' => $sale->id,
        ], $this->fakeMandatoryPhotos()))->assertRedirect();

        $order = PsbOrder::latest('id')->firstOrFail();
        $this->assertSame('success', $order->status_sync);
        $this->assertSame('172.16.101.190', $order->hasil_poe_ip);
        $this->assertSame($router->id, $order->provisioned_router_id);
        $this->assertSame('KD-101190-SITI NURHAIDA', $order->queue_name);
        $this->assertSame('pending', $order->billing_status);
        $this->assertSame($tenant->id, $order->billing_tenant_id);

        Queue::assertPushed(SyncPsbOrderToBillingJob::class, fn (SyncPsbOrderToBillingJob $job) => $job->orderId === $order->id);

        BillingPackageMap::create([
            'billing_tenant_id' => $tenant->id,
            'paket_id' => $order->paket_id,
            'package_name' => 'LITE 10MB',
        ]);

        // Execute the queued job against a faked CI3 webhook response and verify HMAC + payload contract
        Http::fake([
            'https://bill2-gmi.gayuh.net.id/api/psb/customers' => Http::response([
                'status' => true,
                'idempotent' => false,
                'no_services' => '261209014500',
                'customer_id' => 991,
                'message' => 'Pelanggan berhasil ditambahkan ke billing.',
            ], 201),
        ]);

        (new SyncPsbOrderToBillingJob($order->id))->handle(
            app(Ci3BillingClient::class),
            app(BillingTenantResolver::class),
        );

        Http::assertSent(function (HttpClientRequest $request) use ($tenant, $order): bool {
            $timestamp = (int) $request->header('X-PSB-Timestamp')[0];
            $signature = $request->header('X-PSB-Signature')[0];
            $rawBody = $request->body();
            $expected = Ci3BillingClient::buildSignature((string) $tenant->api_secret, $timestamp, $rawBody);

            $decoded = json_decode($rawBody, true);
            $expectedBillingName = 'Siti Nurhaida ('.Ci3BillingClient::formatCompactOdpTag($order->displayOdpName()).')';

            return $request->url() === 'https://bill2-gmi.gayuh.net.id/api/psb/customers'
                && $request->header('X-PSB-Tenant')[0] === 'bill2-gmi.gayuh.net.id'
                && $request->header('X-PSB-Idempotency-Key')[0] === 'psb-order-'.$order->id
                && hash_equals($expected, $signature)
                && $decoded['customer']['name'] === $expectedBillingName
                && $decoded['network']['mode_user'] === 'Static'
                && $decoded['network']['user_mikrotik'] === 'KD-101190-SITI NURHAIDA'
                && $decoded['network']['ip_address'] === '172.16.101.190'
                && $decoded['network']['user_profile'] === ''
                && $decoded['package']['name'] === 'LITE 10MB'
                && ! array_key_exists('foto_ktp_pelanggan', $decoded)
                && ! array_key_exists('photos', $decoded);
        });

        $this->assertSame('Siti Nurhaida', $order->nama_pelanggan);

        $order->refresh();
        $this->assertSame('success', $order->billing_status);
        $this->assertSame('261209014500', $order->billing_customer_id);
        $this->assertNotNull($order->billing_synced_at);

        // Running the job again must be a no-op (zero extra HTTP requests)
        (new SyncPsbOrderToBillingJob($order->id))->handle(
            app(Ci3BillingClient::class),
            app(BillingTenantResolver::class),
        );
        Http::assertSentCount(1);
    }

    public function test_job_distinguishes_permanent_422_from_transient_500_errors(): void
    {
        $tenant = $this->createTenant('bill2-gmi.gayuh.net.id');
        $user = User::where('username', 'andri')->firstOrFail();
        $odp = Odp::where('status_upgrade', 'upgrade')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();
        $pppoeRouter = Router::where('is_pppoe_server', true)->firstOrFail();

        $order = PsbOrder::create([
            'user_id' => $user->id,
            'nama_pelanggan' => 'Budi Santoso',
            'alamat' => 'Jl. Mawar 5',
            'shareloc' => '-6.2000,106.8000',
            'no_tlp' => '081200001111',
            'odp_id' => $odp->id,
            'port' => 2,
            'paket_id' => $paket->id,
            'mac_address' => 'AA:BB:CC:DD:EE:01',
            'brand_router' => 'ZTE',
            'jarak_kabel' => '50m',
            'signal_odp' => '-17',
            'signal_ont' => '-18',
            'sales_id' => null,
            'nama_teknisi' => 'andri',
            'foto_mac_ont' => 'a.jpg',
            'foto_odp' => 'b.jpg',
            'foto_kertas_registrasi' => 'c.jpg',
            'foto_ktp_pelanggan' => 'd.jpg',
            'foto_rumah_pelanggan' => 'e.jpg',
            'tipe_koneksi' => 'pppoe',
            'hasil_poe_ip' => '12_01_00_00769_BUDI',
            'provisioned_router_id' => $pppoeRouter->id,
            'status_sync' => 'success',
            'billing_tenant_id' => $tenant->id,
            'billing_status' => 'pending',
        ]);

        BillingPackageMap::create([
            'billing_tenant_id' => $tenant->id,
            'paket_id' => $order->paket_id,
            'package_name' => 'LITE 10MB',
        ]);

        // Sequence: 1st call returns permanent 422, 2nd call returns transient 500
        Http::fake([
            'https://bill2-gmi.gayuh.net.id/api/psb/customers' => Http::sequence()
                ->push([
                    'status' => false,
                    'message' => 'Paket aktif "10mbps" tidak ditemukan.',
                ], 422)
                ->push([
                    'status' => false,
                    'message' => 'Database sedang penuh',
                ], 500),
        ]);

        // 422 permanent error: marks failed without throwing for queue retry
        (new SyncPsbOrderToBillingJob($order->id))->handle(
            app(Ci3BillingClient::class),
            app(BillingTenantResolver::class),
        );

        $order->refresh();
        $this->assertSame('failed', $order->billing_status);
        $this->assertStringContainsString('tidak ditemukan', (string) $order->billing_error_log);

        // 500 transient error: marks failed AND throws RuntimeException for backoff retry
        $order->update(['billing_status' => 'pending', 'billing_error_log' => null]);

        $this->expectException(RuntimeException::class);
        (new SyncPsbOrderToBillingJob($order->id))->handle(
            app(Ci3BillingClient::class),
            app(BillingTenantResolver::class),
        );
    }

    public function test_admin_can_crud_import_csv_test_health_simulate_rules_and_run_cli(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $teknisi = User::where('username', 'andri')->firstOrFail();

        // Technician is forbidden from billing admin pages
        $this->actingAs($teknisi)->get(route('admin.billing-tenants.index'))->assertForbidden();
        $this->actingAs($teknisi)->get(route('admin.billing-rules.index'))->assertForbidden();

        // SSRF URL validation rejects loopback and cloud metadata
        $this->actingAs($admin)->post(route('admin.billing-tenants.store'), [
            'code' => 'evil-local',
            'name' => 'Evil',
            'base_url' => 'https://127.0.0.1',
            'api_secret' => str_repeat('x', 32),
            'is_active' => '1',
        ])->assertSessionHasErrors('base_url');

        $this->actingAs($admin)->post(route('admin.billing-tenants.store'), [
            'code' => 'evil-meta',
            'name' => 'Metadata',
            'base_url' => 'https://169.254.169.254',
            'api_secret' => str_repeat('x', 32),
            'is_active' => '1',
        ])->assertSessionHasErrors('base_url');

        // CSV bulk import tenants
        $tenantCsvContent = implode("\n", [
            'code,name,base_url,endpoint_path,health_path,api_secret,is_active',
            'bill2-gmi.gayuh.net.id,Billing GMI,https://bill2-gmi.gayuh.net.id,/api/psb/customers,/api/psb/health,'.str_repeat('a1', 32).',1',
            'bill3-gyh.gayuh.net.id,Billing GYH,https://bill3-gyh.gayuh.net.id,/api/psb/customers,/api/psb/health,'.str_repeat('b2', 32).',1',
        ]);
        $csvFile = UploadedFile::fake()->createWithContent('tenants.csv', $tenantCsvContent);

        $this->actingAs($admin)
            ->post(route('admin.billing-tenants.import'), ['csv_file' => $csvFile])
            ->assertRedirect(route('admin.billing-tenants.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('billing_tenants', ['code' => 'bill2-gmi.gayuh.net.id', 'name' => 'Billing GMI']);
        $this->assertDatabaseHas('billing_tenants', ['code' => 'bill3-gyh.gayuh.net.id', 'name' => 'Billing GYH']);

        // Update tenant without changing secret keeps existing encrypted secret
        $gmiTenant = BillingTenant::where('code', 'bill2-gmi.gayuh.net.id')->firstOrFail();
        $originalSecret = $gmiTenant->api_secret;

        $this->actingAs($admin)->put(route('admin.billing-tenants.update', $gmiTenant), [
            'code' => 'bill2-gmi.gayuh.net.id',
            'name' => 'Billing GMI Updated',
            'base_url' => 'https://bill2-gmi.gayuh.net.id',
            'endpoint_path' => '/api/psb/customers',
            'health_path' => '/api/psb/health',
            'api_secret' => '',
            'timeout_seconds' => 12,
            'is_active' => '1',
        ])->assertRedirect(route('admin.billing-tenants.index'));

        $gmiTenant->refresh();
        $this->assertSame($originalSecret, $gmiTenant->api_secret);
        $this->assertSame('Billing GMI Updated', $gmiTenant->name);

        // Health check via Admin Tes Koneksi & Artisan CLI
        Http::fake([
            'https://bill2-gmi.gayuh.net.id/api/psb/health' => Http::response([
                'status' => true,
                'routers' => 2,
                'active_packages' => 8,
            ], 200),
            'https://bill3-gyh.gayuh.net.id/api/psb/health' => Http::response([
                'status' => true,
                'routers' => 1,
                'active_packages' => 8,
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.billing-tenants.test-connection', $gmiTenant))
            ->assertRedirect(route('admin.billing-tenants.index'));

        $gmiTenant->refresh();
        $this->assertSame('healthy', $gmiTenant->last_health_status);

        $this->artisan('billing:health-check')->assertExitCode(0);

        // Bulk import routing rules CSV and test Routing Simulator UI
        $pppoeRouter = Router::where('is_pppoe_server', true)->firstOrFail();
        $rulesCsvContent = implode("\n", [
            'tenant_code,sales_code,router_name,odp_status,odp_prefix,priority,is_active,notes',
            "bill2-gmi.gayuh.net.id,KD,{$pppoeRouter->nama_router},upgrade,,10,1,PPPoE KD ke GMI",
            'bill3-gyh.gayuh.net.id,TANPA_SALES,,belum_upgrade,,50,1,Non-sales Static ke GYH',
        ]);
        $rulesFile = UploadedFile::fake()->createWithContent('rules.csv', $rulesCsvContent);

        $this->actingAs($admin)
            ->post(route('admin.billing-rules.import'), ['csv_file' => $rulesFile])
            ->assertRedirect(route('admin.billing-rules.index'))
            ->assertSessionHas('success');

        $saleKd = Sale::where('kode_sales_ip', 'KD')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.billing-rules.index', [
                'simulate' => 1,
                'sim_sales' => $saleKd->id,
                'sim_router_id' => $pppoeRouter->id,
                'sim_odp_status' => 'upgrade',
                'sim_odp_name' => 'U15 B',
            ]))
            ->assertOk()
            ->assertSee('bill2-gmi.gayuh.net.id', false);

        // Retry Billing for an unmatched order after rule is added
        Queue::fake();
        $odp = Odp::where('status_upgrade', 'upgrade')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();
        $unmatchedOrder = PsbOrder::create([
            'user_id' => $teknisi->id,
            'nama_pelanggan' => 'Pelanggan Retry Billing',
            'alamat' => 'Jl. Test',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081299998888',
            'odp_id' => $odp->id,
            'port' => 1,
            'paket_id' => $paket->id,
            'mac_address' => '11:22:33:44:55:66',
            'brand_router' => 'ZTE',
            'jarak_kabel' => '40m',
            'signal_odp' => '-17',
            'signal_ont' => '-18',
            'sales_id' => $saleKd->id,
            'nama_teknisi' => 'andri',
            'foto_mac_ont' => 'a.jpg',
            'foto_odp' => 'b.jpg',
            'foto_kertas_registrasi' => 'c.jpg',
            'foto_ktp_pelanggan' => 'd.jpg',
            'foto_rumah_pelanggan' => 'e.jpg',
            'tipe_koneksi' => 'pppoe',
            'hasil_poe_ip' => '12_01_17_00770_RETRY',
            'provisioned_router_id' => $pppoeRouter->id,
            'status_sync' => 'success',
            'billing_status' => 'unmatched',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orders.retry-billing', $unmatchedOrder))
            ->assertRedirect()
            ->assertSessionHas('success');

        $unmatchedOrder->refresh();
        $this->assertSame('pending', $unmatchedOrder->billing_status);
        $this->assertSame($gmiTenant->id, $unmatchedOrder->billing_tenant_id);
        Queue::assertPushed(SyncPsbOrderToBillingJob::class, fn (SyncPsbOrderToBillingJob $job) => $job->orderId === $unmatchedOrder->id);

        // Artisan retry-failed --include-unmatched
        $unmatchedOrder->update(['billing_status' => 'unmatched', 'billing_tenant_id' => null]);
        $this->artisan('billing:retry-failed', ['--include-unmatched' => true])->assertExitCode(0);
        $unmatchedOrder->refresh();
        $this->assertSame('pending', $unmatchedOrder->billing_status);
    }

    public function test_billing_customer_name_appends_compact_odp_tag_without_duplicates(): void
    {
        $this->assertSame('TEGAR PUJIONO (GSMA1)', Ci3BillingClient::formatBillingCustomerName('TEGAR PUJIONO', 'GSMA-01'));
        $this->assertSame('SITI NURHAIDA (GSA1)', Ci3BillingClient::formatBillingCustomerName('SITI NURHAIDA', 'GSA-01'));
        $this->assertSame('BUDI SANTOSO (K4C)', Ci3BillingClient::formatBillingCustomerName('BUDI SANTOSO', 'K04 C'));
        $this->assertSame('ANDI WIJAYA (J3A)', Ci3BillingClient::formatBillingCustomerName('ANDI WIJAYA', 'J03 A'));
        $this->assertSame('RINA KUSUMA (U15B)', Ci3BillingClient::formatBillingCustomerName('RINA KUSUMA', 'U15 B'));
        $this->assertSame('DEDI KURNIAWAN (GSMA10)', Ci3BillingClient::formatBillingCustomerName('DEDI KURNIAWAN', 'GSMA-10'));

        // Keep existing tag intact when already typed by technician.
        $this->assertSame('TEGAR PUJIONO (GSMA1)', Ci3BillingClient::formatBillingCustomerName('TEGAR PUJIONO (GSMA1)', 'GSMA-01'));
        $this->assertSame('TEGAR PUJIONO (GSMA-01)', Ci3BillingClient::formatBillingCustomerName('TEGAR PUJIONO (GSMA-01)', 'GSMA-01'));
        $this->assertSame('TEGAR PUJIONO', Ci3BillingClient::formatBillingCustomerName('TEGAR PUJIONO', null));

        Config::set('services.billing.odp_name_format', 'raw');
        $this->assertSame('TEGAR PUJIONO (GSMA-01)', Ci3BillingClient::formatBillingCustomerName('TEGAR PUJIONO', 'GSMA-01'));

        Config::set('services.billing.append_odp_to_customer_name', false);
        $this->assertSame('TEGAR PUJIONO', Ci3BillingClient::formatBillingCustomerName('TEGAR PUJIONO', 'GSMA-01'));
    }
}
