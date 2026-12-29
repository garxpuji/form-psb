<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\Odp;
use App\Models\OntReplacement;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\User;
use App\Services\MikrotikProvisionerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\FakeRouter;
use Tests\TestCase;

class OntReplacementTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_MAC = 'AA:BB:CC:00:00:01';

    private const NEW_MAC = 'AA:BB:CC:00:00:02';

    private const NEW_WAN_MAC = 'AA:BB:CC:00:00:09';

    private const IP = '172.16.0.10';

    private const QUEUE = 'LITE-010-PELANGGAN UJI';

    private FakeRouter $router;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
        Storage::fake('local');
        Bus::fake();
        Config::set('services.google_sheets.enabled', true);
        Router::where('is_pppoe_server', false)->update(['lan_interface' => 'lan']);

        $this->router = new FakeRouter;
        $this->router->queues[self::IP] = self::QUEUE;
        $this->router->addArp(self::IP, self::OLD_MAC, dynamic: false);
        $this->app->instance(MikrotikProvisionerService::class, $this->router->provisioner());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createOrder(string $type = 'static_ip', array $overrides = []): PsbOrder
    {
        Storage::disk('local')->put('psb-photos/lama.jpg', 'foto lama');

        return PsbOrder::create(array_merge([
            'user_id' => User::where('username', 'andri')->firstOrFail()->id,
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'shareloc' => 'https://www.google.com/maps?q=-6.2,106.8',
            'no_tlp' => '081234567890',
            'odp_id' => Odp::where('nama_odp', 'K')->firstOrFail()->id,
            'port' => 1,
            'paket_id' => Paket::firstOrFail()->id,
            'mac_address' => $type === 'pppoe' ? 'ZTEGC0000001' : self::OLD_MAC,
            'brand_router' => 'ZTE F609',
            'jarak_kabel' => '100m',
            'signal_odp' => '-17.1',
            'signal_ont' => '-18.4',
            'nama_teknisi' => 'andri',
            'foto_mac_ont' => 'psb-photos/lama.jpg',
            'foto_odp' => 'psb-photos/2.jpg',
            'foto_kertas_registrasi' => 'psb-photos/3.jpg',
            'foto_ktp_pelanggan' => 'psb-photos/4.jpg',
            'foto_rumah_pelanggan' => 'psb-photos/5.jpg',
            'tipe_koneksi' => $type,
            'hasil_poe_ip' => $type === 'pppoe' ? '12_01_01_00001_UJI' : '172.16.0.10',
            'queue_name' => $type === 'pppoe' ? null : self::QUEUE,
            'provisioned_router_id' => Router::where('is_pppoe_server', $type === 'pppoe')->firstOrFail()->id,
            'status_sync' => 'success',
            'arp_status' => $type === 'pppoe' ? null : PsbOrder::ARP_STATUS_LOCKED,
            'wan_mac' => $type === 'pppoe' ? null : self::OLD_MAC,
            'billing_status' => PsbOrder::BILLING_STATUS_SUCCESS,
            'billing_customer_id' => '261229000001',
            'gsheet_status' => PsbOrder::GSHEET_STATUS_SUCCESS,
        ], $overrides));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $identifier): array
    {
        return [
            '_form' => 'replace-ont-1',
            'mac_address' => $identifier,
            'brand_router' => 'Huawei HG8245',
            'signal_ont' => '-20.1',
            'foto_mac_ont' => UploadedFile::fake()->image('baru.jpg', 600, 400),
            'alasan' => 'ONT rusak',
        ];
    }

    private function assertUnchanged(PsbOrder $order): void
    {
        $order->refresh();
        $this->assertSame('ZTE F609', $order->brand_router);
        $this->assertSame('psb-photos/lama.jpg', $order->foto_mac_ont);
        $this->assertSame(0, OntReplacement::count());
        $this->assertSame(['psb-photos/lama.jpg'], Storage::disk('local')->allFiles());
        Bus::assertNotDispatched(SyncPsbOrderToGoogleSheetJob::class);
    }

    public function test_static_order_releases_arp_and_updates_order_history_and_sheet(): void
    {
        $order = $this->createOrder();
        $admin = User::factory()->adminPsb()->create();
        $ordersBefore = PsbOrder::count();

        $this->actingAs($admin)
            ->post(route('admin.orders.replace-ont', $order), $this->payload('aabb-cc00-0002'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, self::NEW_MAC)
                && str_contains($message, '172.16.0.10')
                && str_contains($message, '261229000001'));

        $this->assertSame([], $this->router->staticMacs(self::IP));
        $this->assertSame($ordersBefore, PsbOrder::count());

        $order->refresh();
        $this->assertSame(self::NEW_MAC, $order->mac_address);
        $this->assertSame('Huawei HG8245', $order->brand_router);
        $this->assertSame('-20.1', $order->signal_ont);
        $this->assertSame('172.16.0.10', $order->hasil_poe_ip);
        $this->assertSame([PsbOrder::ARP_STATUS_WAITING, null, self::OLD_MAC], [$order->arp_status, $order->wan_mac, $order->arp_ignored_mac]);
        $this->assertSame(PsbOrder::BILLING_STATUS_SUCCESS, $order->billing_status);
        $this->assertSame(PsbOrder::GSHEET_STATUS_PENDING, $order->gsheet_status);
        Storage::disk('local')->assertExists([$order->foto_mac_ont, 'psb-photos/lama.jpg']);

        $history = $order->latestOntReplacement;
        $this->assertSame([self::OLD_MAC, self::NEW_MAC, $admin->id, 'ONT rusak', 'psb-photos/lama.jpg'], [
            $history->old_identifier, $history->new_identifier, $history->user_id, $history->reason, $history->old_photo,
        ]);
        Bus::assertDispatched(SyncPsbOrderToGoogleSheetJob::class, 1);

        $this->get(route('admin.riwayat.index', ['periode' => 'semua']))
            ->assertOk()
            ->assertSee('Ganti ONT')
            ->assertSee('ONT diganti')
            ->assertSee('Menunggu ONT online')
            ->assertSee(self::OLD_MAC);
    }

    public function test_pppoe_order_does_not_touch_the_router(): void
    {
        $order = $this->createOrder('pppoe');
        $this->actingAs(User::factory()->adminPsb()->create());

        $this->post(route('admin.orders.replace-ont', $order), $this->payload(self::NEW_MAC))
            ->assertSessionHasErrors('mac_address');
        $this->post(route('admin.orders.replace-ont', $order), $this->payload('ztegc 0000002'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'OLT'));

        $this->assertSame(0, $this->router->calls);
        $this->assertSame('ZTEGC0000002', $order->refresh()->mac_address);
    }

    public function test_failed_order_only_updates_data_for_the_retry(): void
    {
        $order = $this->createOrder('static_ip', [
            'status_sync' => 'failed', 'hasil_poe_ip' => null, 'provisioned_router_id' => null,
            'billing_status' => PsbOrder::BILLING_STATUS_PENDING, 'gsheet_status' => PsbOrder::GSHEET_STATUS_PENDING,
        ]);

        $this->actingAs(User::factory()->adminPsb()->create())
            ->post(route('admin.orders.replace-ont', $order), $this->payload(self::NEW_MAC))
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Retry'));

        $this->assertSame(0, $this->router->calls);
        $this->assertSame(self::NEW_MAC, $order->refresh()->mac_address);
        Bus::assertNotDispatched(SyncPsbOrderToGoogleSheetJob::class);
    }

    public function test_ip_held_by_another_customer_is_never_overwritten(): void
    {
        $order = $this->createOrder();
        $this->router->queues[self::IP] = 'LITE-010-ORANG LAIN';

        $this->actingAs(User::factory()->adminPsb()->create())
            ->post(route('admin.orders.replace-ont', $order), $this->payload(self::NEW_MAC))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'pelanggan lain'));

        $this->assertSame([self::OLD_MAC], $this->router->staticMacs(self::IP));
        $this->assertUnchanged($order);
    }

    public function test_new_wan_mac_is_locked_only_after_the_new_ont_is_online(): void
    {
        $order = $this->createOrder();
        $this->actingAs(User::factory()->adminPsb()->create())
            ->post(route('admin.orders.replace-ont', $order), $this->payload(self::NEW_MAC))
            ->assertSessionHas('success');

        // The old ONT is still plugged in, so its MAC comes back as a dynamic entry.
        $this->router->addArp(self::IP, self::OLD_MAC, dynamic: true);
        $this->artisan('mikrotik:lock-arp')->assertSuccessful();
        $this->assertSame([], $this->router->staticMacs(self::IP));
        $this->assertSame(PsbOrder::ARP_STATUS_WAITING, $order->refresh()->arp_status);

        // The new ONT answers with a WAN MAC that differs from its sticker.
        $this->router->arp = [];
        $this->router->addArp(self::IP, self::NEW_WAN_MAC, dynamic: true);
        $this->artisan('mikrotik:lock-arp')->assertSuccessful();

        $this->assertSame([self::NEW_WAN_MAC], $this->router->staticMacs(self::IP));
        $order->refresh();
        $this->assertSame(
            [PsbOrder::ARP_STATUS_LOCKED, self::NEW_WAN_MAC, self::NEW_MAC, null],
            [$order->arp_status, $order->wan_mac, $order->mac_address, $order->arp_ignored_mac]
        );
    }

    public function test_order_without_static_arp_can_still_be_updated(): void
    {
        $order = $this->createOrder('static_ip', ['arp_status' => PsbOrder::ARP_STATUS_WAITING, 'wan_mac' => null]);
        $this->router->arp = [];

        $this->actingAs(User::factory()->adminPsb()->create())
            ->post(route('admin.orders.replace-ont', $order), $this->payload(self::NEW_MAC))
            ->assertSessionHas('success');

        $this->assertSame(self::NEW_MAC, $order->refresh()->mac_address);
        $this->assertNull(OntReplacement::sole()->old_router_mac);
    }

    public function test_arp_lock_is_restored_when_saving_fails(): void
    {
        $order = $this->createOrder();
        OntReplacement::creating(fn () => throw new RuntimeException('database mati'));

        try {
            $this->actingAs(User::factory()->adminPsb()->create())
                ->post(route('admin.orders.replace-ont', $order), $this->payload(self::NEW_MAC))
                ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'dikembalikan'));
        } finally {
            OntReplacement::flushEventListeners();
        }

        $this->assertSame([self::OLD_MAC], $this->router->staticMacs(self::IP));
        $this->assertSame(PsbOrder::ARP_STATUS_LOCKED, $order->refresh()->arp_status);
        $this->assertUnchanged($order);
    }

    public function test_invalid_input_and_pending_orders_are_rejected(): void
    {
        $order = $this->createOrder();
        $this->actingAs(User::factory()->adminPsb()->create());

        $this->post(route('admin.orders.replace-ont', $order), ['mac_address' => 'aabbcc000001'])
            ->assertSessionHasErrors(['mac_address', 'brand_router', 'signal_ont', 'foto_mac_ont']);

        $order->update(['status_sync' => 'pending']);
        $this->post(route('admin.orders.replace-ont', $order), $this->payload(self::NEW_MAC))
            ->assertSessionHas('error');

        $this->assertSame(0, $this->router->calls);
        $this->assertUnchanged($order);
    }

    public function test_technician_cannot_replace_an_ont(): void
    {
        $order = $this->createOrder();

        $this->actingAs(User::where('username', 'andri')->firstOrFail())
            ->post(route('admin.orders.replace-ont', $order), $this->payload(self::NEW_MAC));

        $this->assertSame(0, $this->router->calls);
        $this->assertUnchanged($order);
    }
}
