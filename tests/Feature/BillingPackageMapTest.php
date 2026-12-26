<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SyncPsbOrderToBillingJob;
use App\Models\BillingPackageMap;
use App\Models\BillingTenant;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Sale;
use App\Models\User;
use App\Services\BillingTenantResolver;
use App\Services\Ci3BillingClient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingPackageMapTest extends TestCase
{
    use RefreshDatabase;

    private BillingTenant $tenant;

    private Paket $paket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
        $this->tenant = $this->createTenant('bill2-pos1.gayuh.net.id');
        $this->paket = Paket::where('nama_paket', '10mbps')->firstOrFail();
    }

    public function test_unmapped_package_is_held_and_can_be_retried_after_mapping(): void
    {
        Http::fake(['https://bill2-pos1.gayuh.net.id/*' => Http::response(['status' => true, 'no_services' => '261227000001'], 201)]);
        $this->map('GAMERS 40MB', paketId: Paket::where('nama_paket', '20mbps')->firstOrFail()->id);
        $this->map('LITE 10MB', tenant: $this->createTenant('bill3-gyh.gayuh.net.id'));
        $order = $this->createOrder();

        // A permanent failure must not throw, otherwise the queue would keep retrying it.
        $this->runJob($order);

        Http::assertNothingSent();
        $order->refresh();
        $this->assertSame('failed', $order->billing_status);
        $this->assertStringContainsString('"10mbps" belum dipetakan untuk billing bill2-pos1.gayuh.net.id', (string) $order->billing_error_log);

        $this->map('POS1NET Freedom Unlimited 10 Mbps');
        $this->runJob($order);

        $this->assertSame('success', $order->fresh()->billing_status);
        $this->assertPackageSent('POS1NET Freedom Unlimited 10 Mbps');
    }

    public function test_sales_mapping_overrides_the_tenant_default(): void
    {
        $pgb = Sale::where('kode_sales_ip', 'PGB')->firstOrFail();
        $other = Sale::where('kode_sales_ip', '!=', 'PGB')->firstOrFail();
        $this->map('PGBNET Freedom Unlimited 10 Mbps', salesId: $pgb->id);

        $resolve = fn (?int $salesId): ?string => BillingPackageMap::resolveName($this->tenant->id, $this->paket->id, $salesId);

        $this->assertNull($resolve(null));
        $this->assertNull($resolve($other->id));

        $this->map('POS1NET Freedom Unlimited 10 Mbps');

        $this->assertSame('PGBNET Freedom Unlimited 10 Mbps', $resolve($pgb->id));
        $this->assertSame('POS1NET Freedom Unlimited 10 Mbps', $resolve($other->id));
        $this->assertSame('POS1NET Freedom Unlimited 10 Mbps', $resolve(null));
    }

    public function test_admin_can_save_change_and_clear_mappings_per_scope(): void
    {
        $sale = Sale::where('kode_sales_ip', 'PGB')->firstOrFail();
        $paket20 = Paket::where('nama_paket', '20mbps')->firstOrFail();
        $this->actingAs(User::where('username', 'admin')->firstOrFail());

        $this->save([$this->paket->id => '  POS1NET 10  ', $paket20->id => 'POS1NET 20', 999999 => 'Tidak ada'])
            ->assertRedirect(route('admin.billing-packages.index', ['billing_tenant_id' => $this->tenant->id]))
            ->assertSessionHas('success');
        $this->save([$this->paket->id => 'PGBNET 10', $paket20->id => ''], $sale->id)->assertSessionHas('success');

        $this->assertSame(3, BillingPackageMap::count());
        $this->assertSame('POS1NET 10', BillingPackageMap::resolveName($this->tenant->id, $this->paket->id, null));

        $this->get(route('admin.billing-packages.index', ['billing_tenant_id' => $this->tenant->id, 'sales_id' => $sale->id]))
            ->assertOk()
            ->assertSee('value="PGBNET 10"', false)
            ->assertSee('Default: POS1NET 20')
            ->assertSee('2/'.Paket::count().' paket')
            ->assertSee('+1 khusus sales');

        // Saving again updates in place, and an empty name only clears the edited scope.
        $this->save([$this->paket->id => '', $paket20->id => 'POS1NET Bronze 20']);

        $this->assertSame(2, BillingPackageMap::count());
        $this->assertNull(BillingPackageMap::resolveName($this->tenant->id, $this->paket->id, null));
        $this->assertSame('PGBNET 10', BillingPackageMap::resolveName($this->tenant->id, $this->paket->id, $sale->id));
        $this->assertSame('POS1NET Bronze 20', BillingPackageMap::resolveName($this->tenant->id, $paket20->id, $sale->id));
    }

    public function test_deleting_a_sales_does_not_turn_its_mapping_into_the_default(): void
    {
        $sale = Sale::where('kode_sales_ip', 'PGB')->firstOrFail();
        $this->map('PGBNET 10', salesId: $sale->id);

        $sale->delete();

        $this->assertNull(BillingPackageMap::resolveName($this->tenant->id, $this->paket->id, null));
    }

    public function test_page_is_admin_only_and_validates_input(): void
    {
        $this->actingAs(User::where('username', 'andri')->firstOrFail());
        $this->get(route('admin.billing-packages.index'))->assertForbidden();
        $this->save([$this->paket->id => 'X'])->assertForbidden();

        $this->actingAs(User::where('username', 'admin')->firstOrFail());
        $this->save([$this->paket->id => str_repeat('x', 151)])->assertSessionHasErrors('names.'.$this->paket->id);
        $this->assertSame(0, BillingPackageMap::count());

        BillingTenant::query()->delete();
        $this->get(route('admin.billing-packages.index'))->assertOk()->assertSee('Belum ada tenant billing terdaftar');
    }

    /**
     * @param  array<int, string>  $names
     */
    private function save(array $names, ?int $salesId = null)
    {
        return $this->put(route('admin.billing-packages.update'), [
            'billing_tenant_id' => $this->tenant->id,
            'sales_id' => $salesId,
            'names' => $names,
        ]);
    }

    private function map(string $name, ?int $salesId = null, ?int $paketId = null, ?BillingTenant $tenant = null): void
    {
        BillingPackageMap::create([
            'billing_tenant_id' => ($tenant ?? $this->tenant)->id,
            'paket_id' => $paketId ?? $this->paket->id,
            'sales_id' => $salesId,
            'package_name' => $name,
        ]);
    }

    private function assertPackageSent(string $name): void
    {
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['package']['name'] === $name);
    }

    private function runJob(PsbOrder $order): void
    {
        (new SyncPsbOrderToBillingJob($order->id))->handle(app(Ci3BillingClient::class), app(BillingTenantResolver::class));
    }

    private function createTenant(string $code): BillingTenant
    {
        return BillingTenant::create([
            'code' => $code,
            'name' => $code,
            'base_url' => 'https://'.$code,
            'api_secret' => str_repeat('a1b2', 16),
            'is_active' => true,
        ]);
    }

    private function createOrder(): PsbOrder
    {
        return PsbOrder::create([
            'user_id' => User::where('username', 'andri')->firstOrFail()->id,
            'nama_pelanggan' => 'Uji Paket',
            'alamat' => 'Jl. Uji 1',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081200000000',
            'odp_id' => Odp::where('status_upgrade', 'upgrade')->firstOrFail()->id,
            'port' => 1,
            'paket_id' => $this->paket->id,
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
            'billing_tenant_id' => $this->tenant->id,
            'billing_status' => 'pending',
        ]);
    }
}
