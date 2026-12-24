<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendTelegramOrderPhotosJob;
use App\Jobs\SyncMikrotikSlotsJob;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\RouterIpSlot;
use App\Models\Sale;
use App\Models\User;
use App\Services\MikrotikProvisionerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

class AuditRemediationTest extends TestCase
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

    public function test_sync_mikrotik_slots_clears_stale_order_link_and_prunes_deleted_slots(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $odp = Odp::where('nama_odp', 'K')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();
        $router = Router::where('nama_router', 'RO_POS1')->firstOrFail();

        RouterIpSlot::where('router_id', $router->id)->delete();

        $order = PsbOrder::create([
            'user_id' => $admin->id,
            'nama_pelanggan' => 'Old Recycled Customer',
            'alamat' => 'Jl. Lama',
            'shareloc' => 'https://www.google.com/maps?q=-6.2,106.8',
            'no_tlp' => '0811111111',
            'odp_id' => $odp->id,
            'port' => 1,
            'paket_id' => $paket->id,
            'mac_address' => 'AA:BB:CC:DD:EE:11',
            'brand_router' => 'ZTE',
            'jarak_kabel' => '50m',
            'signal_odp' => '-17 dBm',
            'signal_ont' => '-18 dBm',
            'sales_id' => null,
            'nama_teknisi' => 'andri',
            'foto_mac_ont' => 'psb-photos/1.jpg',
            'foto_odp' => 'psb-photos/2.jpg',
            'foto_kertas_registrasi' => 'psb-photos/3.jpg',
            'foto_ktp_pelanggan' => 'psb-photos/4.jpg',
            'foto_rumah_pelanggan' => 'psb-photos/5.jpg',
            'tipe_koneksi' => 'static_ip',
            'hasil_poe_ip' => '172.16.94.200',
            'status_sync' => 'success',
        ]);

        $recycledSlot = RouterIpSlot::create([
            'router_id' => $router->id,
            'queue_mk_id' => '*10',
            'ip_address' => '172.16.94.200',
            'queue_name' => 'LITE-94200-OLD_REC',
            'status' => 'used',
            'psb_order_id' => $order->id,
        ]);

        $orphanedSlot = RouterIpSlot::create([
            'router_id' => $router->id,
            'queue_mk_id' => '*99',
            'ip_address' => '172.16.94.250',
            'queue_name' => 'CLIENT-94250',
            'status' => 'available',
            'psb_order_id' => null,
        ]);

        $fakeClient = Mockery::mock(ClientInterface::class);
        $mockProvisioner = Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $mockProvisioner->shouldReceive('createClient')->once()->andReturn($fakeClient);
        $mockProvisioner->shouldReceive('queryAndRead')
            ->times(3)
            ->andReturnUsing(function (ClientInterface $client, QueryInterface $query): array {
                return match ($query->getEndpoint()) {
                    '/queue/simple/print' => [
                        ['.id' => '*10', 'name' => 'CLIENT-94200', 'target' => '172.16.94.200/32'],
                    ],
                    '/ip/arp/print', '/ip/firewall/address-list/print' => [],
                    default => [],
                };
            });

        $this->app->instance(MikrotikProvisionerService::class, $mockProvisioner);

        $this->artisan('mikrotik:sync-slots', ['--router_id' => $router->id])
            ->assertExitCode(0);

        $recycledSlot->refresh();
        $this->assertSame('available', $recycledSlot->status);
        $this->assertNull($recycledSlot->psb_order_id);
        $this->assertDatabaseMissing('router_ip_slots', ['id' => $orphanedSlot->id]);
    }

    public function test_admin_manual_slot_sync_validates_router_id_and_queues_job_when_async(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $router = Router::where('nama_router', 'RO_POS1')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.slots.sync'), ['router_id' => 999999])
            ->assertSessionHasErrors('router_id');

        Queue::fake();
        Config::set('queue.default', 'database');

        $this->actingAs($admin)
            ->post(route('admin.slots.sync'), ['router_id' => $router->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(SyncMikrotikSlotsJob::class, fn (SyncMikrotikSlotsJob $job): bool => $job->routerId === $router->id);
    }

    public function test_psb_submit_queues_photo_album_job_without_blocking_and_hides_raw_error_from_technician(): void
    {
        Queue::fake();
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $teknisi = User::where('username', 'andri')->firstOrFail();
        $odp = Odp::where('nama_odp', 'U')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();
        $sale = Sale::where('kode_sales_ip', 'KD')->firstOrFail();

        $mockProvisioner = Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $mockProvisioner->shouldReceive('provisionOrder')
            ->once()
            ->andThrow(new RuntimeException('Internal socket timeout 10.10.0.1:8729'));
        $this->app->instance(MikrotikProvisionerService::class, $mockProvisioner);

        $response = $this->actingAs($teknisi)->post('/psb', [
            'nama_pelanggan' => 'Teknisi Safe Error',
            'alamat' => 'Jl. Aman',
            'shareloc' => 'https://www.google.com/maps?q=-6.2,106.8',
            'no_tlp' => '08123456789',
            'odp_id' => $odp->id,
            'odp_detail' => '15B',
            'port' => 2,
            'paket_id' => $paket->id,
            'mac_address' => 'AABBCCDDEEFF',
            'brand_router' => 'ZTE F609',
            'jarak_kabel' => '80m',
            'signal_odp' => '-17 dBm',
            'signal_ont' => '-18 dBm',
            'sales_id' => $sale->id,
            'foto_mac_ont' => UploadedFile::fake()->image('mac.jpg', 300, 200),
            'foto_odp' => UploadedFile::fake()->image('odp.jpg', 300, 200),
            'foto_kertas_registrasi' => UploadedFile::fake()->image('reg.jpg', 300, 200),
            'foto_ktp_pelanggan' => UploadedFile::fake()->image('ktp.jpg', 300, 200),
            'foto_rumah_pelanggan' => UploadedFile::fake()->image('rumah.jpg', 300, 200),
        ]);

        $response->assertRedirect(route('psb.create'));
        $psbResult = session('psb_result');
        $this->assertIsArray($psbResult);
        $this->assertNull($psbResult['error_log']);

        Queue::assertPushed(SendTelegramOrderPhotosJob::class);
    }

    public function test_csp_header_blocks_unsafe_inline_scripts_and_like_wildcards_are_escaped(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $odp = Odp::where('nama_odp', 'U')->firstOrFail();
        $paket = Paket::where('nama_paket', '10mbps')->firstOrFail();

        PsbOrder::create([
            'user_id' => $admin->id,
            'nama_pelanggan' => 'Alpha Pelanggan Normal',
            'alamat' => 'Jl. Normal',
            'shareloc' => 'https://www.google.com/maps?q=-6.2,106.8',
            'no_tlp' => '0811111111',
            'odp_id' => $odp->id,
            'port' => 1,
            'paket_id' => $paket->id,
            'mac_address' => 'AA:BB:CC:DD:EE:01',
            'brand_router' => 'ZTE',
            'jarak_kabel' => '50m',
            'signal_odp' => '-17 dBm',
            'signal_ont' => '-18 dBm',
            'sales_id' => null,
            'nama_teknisi' => 'andri',
            'foto_mac_ont' => 'psb-photos/1.jpg',
            'foto_odp' => 'psb-photos/2.jpg',
            'foto_kertas_registrasi' => 'psb-photos/3.jpg',
            'foto_ktp_pelanggan' => 'psb-photos/4.jpg',
            'foto_rumah_pelanggan' => 'psb-photos/5.jpg',
            'tipe_koneksi' => 'pppoe',
            'hasil_poe_ip' => '12_01_01_00768_ALPHA',
            'status_sync' => 'success',
        ]);

        $page = $this->actingAs($admin)->get(route('psb.create'));
        $page->assertOk();

        $csp = (string) $page->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'unsafe-eval';", $csp);
        $this->assertStringNotContainsString('onsubmit="', (string) $this->actingAs($admin)->get(route('admin.routers.index'))->getContent());

        // Searching with SQL LIKE wildcard "%" must not match every customer
        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['q' => '%']))
            ->assertOk()
            ->assertDontSee('Alpha Pelanggan Normal');
    }
}
