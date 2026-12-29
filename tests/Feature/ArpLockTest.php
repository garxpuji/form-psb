<?php

declare(strict_types=1);

namespace Tests\Feature;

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
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeRouter;
use Tests\TestCase;

class ArpLockTest extends TestCase
{
    use RefreshDatabase;

    private const LABEL_MAC = 'AA:BB:CC:00:00:01';

    private const WAN_MAC = 'AA:BB:CC:00:00:03';

    private const IP = '172.16.103.191';

    private const FIRST_IP = '172.16.103.190';

    private FakeRouter $router;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::fake();
        Storage::fake('local');
        Bus::fake();

        $this->router = new FakeRouter;
        $this->app->instance(MikrotikProvisionerService::class, $this->router->provisioner());
    }

    private function submitStaticOrder(): PsbOrder
    {
        $sale = Sale::where('kode_sales_ip', 'KD')->firstOrFail();
        $sale->ipRouter->update(['lan_interface' => 'lan']);
        RouterIpSlot::query()->delete();
        foreach ([self::FIRST_IP, self::IP] as $ip) {
            $this->router->queues[$ip] = 'CLIENT-'.str_replace('.', '', substr($ip, 7));
            RouterIpSlot::create([
                'router_id' => $sale->ip_router_id, 'queue_mk_id' => "*Q{$ip}", 'ip_address' => $ip,
                'queue_name' => $this->router->queues[$ip], 'status' => 'available',
            ]);
        }

        $photos = [];
        foreach (array_keys(PsbOrder::PHOTO_FIELDS) as $field) {
            $photos[$field] = UploadedFile::fake()->image("{$field}.jpg", 600, 400);
        }

        $this->actingAs(User::where('username', 'andri')->firstOrFail())->post('/psb', array_merge([
            'nama_pelanggan' => 'Pelanggan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'shareloc' => 'https://www.google.com/maps?q=-6.2,106.8',
            'no_tlp' => '081234567890',
            'odp_id' => Odp::where('nama_odp', 'K')->firstOrFail()->id,
            'odp_detail' => '4',
            'port' => 1,
            'paket_id' => Paket::where('nama_paket', '10mbps')->firstOrFail()->id,
            'mac_address' => self::LABEL_MAC,
            'brand_router' => 'ZTE F609',
            'jarak_kabel' => '100m',
            'signal_odp' => '-17.1',
            'signal_ont' => '-18.4',
            'sales_id' => $sale->id,
        ], $photos))->assertSessionHasNoErrors();

        $order = PsbOrder::latest('id')->firstOrFail();
        $this->assertSame('success', $order->status_sync, (string) $order->error_log);

        return $order;
    }

    public function test_submitted_order_is_locked_to_the_wan_mac_and_not_the_label(): void
    {
        // An unknown device already answers on the first free IP, so that IP must not be handed out.
        $this->router->addArp(self::FIRST_IP, 'DD:DD:DD:00:00:01', dynamic: true);

        $order = $this->submitStaticOrder();
        $this->assertSame(self::IP, $order->hasil_poe_ip);
        $this->assertSame(PsbOrder::ARP_STATUS_WAITING, $order->arp_status);
        $this->assertSame([], $this->router->staticMacs(self::IP));

        // Failed lookups and other interfaces are not the ONT.
        $this->router->addArp(self::IP, '00:00:00:00:00:00', dynamic: true, complete: false);
        $this->router->addArp(self::IP, 'DD:DD:DD:00:00:02', dynamic: true, interface: 'lain');
        $this->artisan('mikrotik:lock-arp')->assertSuccessful();
        $this->assertSame(PsbOrder::ARP_STATUS_WAITING, $order->refresh()->arp_status);

        $this->router->arp = [];
        $this->router->addArp(self::IP, self::WAN_MAC, dynamic: true);
        $this->artisan('mikrotik:lock-arp')->assertSuccessful();

        $order->refresh();
        $this->assertSame([self::WAN_MAC], $this->router->staticMacs(self::IP));
        $this->assertSame(
            [PsbOrder::ARP_STATUS_LOCKED, self::WAN_MAC, self::LABEL_MAC],
            [$order->arp_status, $order->wan_mac, $order->mac_address]
        );

        // Locked orders are left alone.
        $calls = $this->router->calls;
        $this->artisan('mikrotik:lock-arp')->assertSuccessful();
        $this->assertSame($calls, $this->router->calls);
    }

    public function test_entry_made_static_in_winbox_is_adopted(): void
    {
        $order = $this->submitStaticOrder();
        $this->router->addArp($order->hasil_poe_ip, self::WAN_MAC, dynamic: false);

        $this->artisan('mikrotik:lock-arp')->assertSuccessful();

        $order->refresh();
        $this->assertSame([PsbOrder::ARP_STATUS_LOCKED, self::WAN_MAC], [$order->arp_status, $order->wan_mac]);
        $this->assertSame([self::WAN_MAC], $this->router->staticMacs($order->hasil_poe_ip));
    }

    public function test_mac_locked_on_another_ip_is_a_conflict_until_noc_fixes_it(): void
    {
        $order = $this->submitStaticOrder();
        $ip = $order->hasil_poe_ip;
        $this->router->addArp('172.16.103.50', self::WAN_MAC, dynamic: false);
        $this->router->addArp($ip, self::WAN_MAC, dynamic: true);

        $this->artisan('mikrotik:lock-arp')->assertSuccessful();
        $order->refresh();
        $this->assertSame(PsbOrder::ARP_STATUS_CONFLICT, $order->arp_status);
        $this->assertStringContainsString('172.16.103.50', (string) $order->arp_message);
        $this->assertSame([], $this->router->staticMacs($ip));

        $this->actingAs(User::factory()->adminPsb()->create())
            ->get(route('admin.riwayat.index', ['periode' => 'semua']))
            ->assertOk()
            ->assertSee('ARP perlu dicek');

        $this->router->arp = array_filter($this->router->arp, static fn (array $arp): bool => $arp['address'] === $ip);
        $this->artisan('mikrotik:lock-arp')->assertSuccessful();
        $order->refresh();
        $this->assertSame([PsbOrder::ARP_STATUS_LOCKED, null], [$order->arp_status, $order->arp_message]);
    }

    public function test_ip_reused_for_another_queue_is_never_locked(): void
    {
        $order = $this->submitStaticOrder();
        $this->router->queues[$order->hasil_poe_ip] = 'KD-103190-ORANG LAIN';
        $this->router->addArp($order->hasil_poe_ip, self::WAN_MAC, dynamic: true);

        $this->artisan('mikrotik:lock-arp')->assertSuccessful();

        $this->assertSame(PsbOrder::ARP_STATUS_CONFLICT, $order->refresh()->arp_status);
        $this->assertSame([], $this->router->staticMacs($order->hasil_poe_ip));
    }

    public function test_unreachable_router_keeps_the_order_waiting(): void
    {
        $order = $this->submitStaticOrder();
        $this->router->addArp($order->hasil_poe_ip, self::WAN_MAC, dynamic: true);
        $provisioner = \Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $provisioner->shouldReceive('createClient')->andThrow(new \RuntimeException('timeout'));
        $this->app->instance(MikrotikProvisionerService::class, $provisioner);

        $this->artisan('mikrotik:lock-arp')->assertSuccessful();

        $this->assertSame(PsbOrder::ARP_STATUS_WAITING, $order->refresh()->arp_status);
        $this->assertTrue(Router::whereKey($order->provisioned_router_id)->exists());
    }
}
