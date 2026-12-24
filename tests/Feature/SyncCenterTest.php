<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SyncMikrotikSlotsJob;
use App\Jobs\SyncPsbOrderToBillingJob;
use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\BillingRoutingRule;
use App\Models\BillingTenant;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SyncCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_admin_can_access_sync_center(): void
    {
        $teknisi = User::factory()->create([
            'username' => 'teknisi_sync_denied',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $this->actingAs($teknisi)
            ->get(route('admin.sync.index'))
            ->assertForbidden();

        $this->actingAs($teknisi)
            ->post(route('admin.sync.all'))
            ->assertForbidden();

        $admin = User::factory()->create([
            'username' => 'admin_sync_ok',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.sync.index'))
            ->assertOk()
            ->assertSee('Pusat Sinkronisasi')
            ->assertSee('Sync Semua Sekaligus');
    }

    public function test_sync_all_queues_mikrotik_billing_and_google_sheets_jobs(): void
    {
        Queue::fake();
        config()->set('queue.default', 'database');
        config()->set('services.google_sheets.enabled', true);

        $admin = User::factory()->create([
            'username' => 'admin_sync_all',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $router = Router::create([
            'nama_router' => 'RO_POS1',
            'ip_host' => '10.10.10.2',
            'api_port' => 8728,
            'username' => 'noc',
            'password' => 'secret123',
            'is_pppoe_server' => false,
            'lan_interface' => 'bridge1',
        ]);

        $odp = Odp::create([
            'nama_odp' => 'U15 B',
            'kode_odp' => 'U15B',
            'status_upgrade' => 'upgrade',
        ]);

        $paket = Paket::create([
            'nama_paket' => '10M',
            'pppoe_profile' => '10M',
            'queue_max_limit' => '10M/10M',
        ]);

        $tenant = BillingTenant::create([
            'code' => 'bill2-gyh.gayuh.net.id',
            'name' => 'Bill2 GYH',
            'base_url' => 'https://bill2-gyh.gayuh.net.id',
            'endpoint_path' => '/api/psb/customers',
            'health_path' => '/api/psb/health',
            'api_secret' => str_repeat('a', 32),
            'is_active' => true,
        ]);

        BillingRoutingRule::create([
            'billing_tenant_id' => $tenant->id,
            'odp_status' => 'any',
            'priority' => 10,
            'is_active' => true,
        ]);

        $order = PsbOrder::create([
            'user_id' => $admin->id,
            'odp_id' => $odp->id,
            'paket_id' => $paket->id,
            'provisioned_router_id' => $router->id,
            'nama_pelanggan' => 'BUDI SANTOSO',
            'alamat' => 'Jl. Merdeka',
            'shareloc' => 'https://www.google.com/maps?q=-6.2,106.8',
            'no_tlp' => '081234567890',
            'port' => 1,
            'mac_address' => 'ZTEGC1234567',
            'brand_router' => 'ZTE F609',
            'jarak_kabel' => '100m',
            'signal_odp' => '-17 dBm',
            'signal_ont' => '-18 dBm',
            'foto_mac_ont' => 'psb-photos/test/mac.jpg',
            'foto_odp' => 'psb-photos/test/odp.jpg',
            'foto_kertas_registrasi' => 'psb-photos/test/reg.jpg',
            'foto_ktp_pelanggan' => 'psb-photos/test/ktp.jpg',
            'foto_rumah_pelanggan' => 'psb-photos/test/rumah.jpg',
            'nama_teknisi' => 'Admin',
            'tipe_koneksi' => 'pppoe',
            'hasil_poe_ip' => 'U15B_01_01_12345_BUDI',
            'status_sync' => 'success',
            'billing_status' => PsbOrder::BILLING_STATUS_FAILED,
            'gsheet_status' => PsbOrder::GSHEET_STATUS_FAILED,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.sync.all'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(SyncMikrotikSlotsJob::class);
        Queue::assertPushed(SyncPsbOrderToBillingJob::class, fn ($job) => $job->orderId === $order->id);
        Queue::assertPushed(SyncPsbOrderToGoogleSheetJob::class, fn ($job) => $job->orderId === $order->id);
    }

    public function test_individual_sync_endpoints_work_and_validate_inputs(): void
    {
        Queue::fake();
        config()->set('queue.default', 'database');
        config()->set('services.google_sheets.enabled', false);

        $admin = User::factory()->create([
            'username' => 'admin_sync_single',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.sync.mikrotik'), ['router_id' => 999999])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->post(route('admin.sync.mikrotik'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(SyncMikrotikSlotsJob::class);

        $this->actingAs($admin)
            ->post(route('admin.sync.gsheets'))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_admin_can_test_all_billing_tenant_connections_concurrently(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin_test_all_bill',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $tenantOk = BillingTenant::create([
            'code' => 'bill3-ok.gayuh.net.id',
            'name' => 'Billing OK',
            'base_url' => 'https://bill3-ok.gayuh.net.id',
            'endpoint_path' => '/api/psb/customers',
            'health_path' => '/api/psb/health',
            'api_secret' => str_repeat('b', 32),
            'is_active' => true,
        ]);

        $tenantFail = BillingTenant::create([
            'code' => 'bill3-fail.gayuh.net.id',
            'name' => 'Billing Fail',
            'base_url' => 'https://bill3-fail.gayuh.net.id',
            'endpoint_path' => '/api/psb/customers',
            'health_path' => '/api/psb/health',
            'api_secret' => str_repeat('c', 32),
            'is_active' => true,
        ]);

        Http::fake([
            'https://bill3-ok.gayuh.net.id/api/psb/health' => Http::response([
                'status' => true,
                'routers' => 1,
                'active_packages' => 9,
            ], 200),
            'https://bill3-fail.gayuh.net.id/api/psb/health' => Http::response([
                'status' => false,
                'message' => 'Signature tidak valid',
            ], 401),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.billing-tenants.test-all'))
            ->assertRedirect()
            ->assertSessionHas('connection_test.successful', false);

        $tenantOk->refresh();
        $tenantFail->refresh();

        $this->assertSame('healthy', $tenantOk->last_health_status);
        $this->assertSame('unhealthy', $tenantFail->last_health_status);
    }
}
