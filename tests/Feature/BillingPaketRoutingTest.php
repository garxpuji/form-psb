<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BillingRoutingRule;
use App\Models\BillingTenant;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\Sale;
use App\Models\User;
use App\Services\BillingTenantResolver;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BillingPaketRoutingTest extends TestCase
{
    use RefreshDatabase;

    private Paket $free;

    private Paket $regular;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
        Queue::fake();

        $this->free = Paket::create([
            'nama_paket' => 'PAKET FREE 10 MBPS',
            'queue_max_limit' => '10M/10M',
            'pppoe_profile' => 'PAKET-10M',
        ]);
        $this->regular = Paket::where('nama_paket', '10mbps')->firstOrFail();
    }

    public function test_free_paket_goes_to_the_free_tenant_for_every_sales(): void
    {
        $sale = Sale::where('kode_sales_ip', 'KD')->firstOrFail();
        $router = Router::where('is_pppoe_server', true)->firstOrFail();

        // The regular rule is as specific as possible, so only priority can put the free rule first.
        $this->rule('reguler', ['sales_id' => $sale->id, 'router_id' => $router->id, 'odp_status' => 'upgrade', 'odp_prefix' => 'U']);
        $this->rule('reguler-kantor', ['match_tanpa_sales' => true]);
        $this->rule('free-pppoe', ['paket_id' => $this->free->id, 'odp_status' => 'upgrade', 'priority' => 10]);
        $this->rule('free-static', ['paket_id' => $this->free->id, 'odp_status' => 'belum_upgrade', 'priority' => 10]);

        $this->assertSame('free-pppoe', $this->tenantFor($this->free, $sale->id, 'upgrade'));
        $this->assertSame('free-pppoe', $this->tenantFor($this->free, null, 'upgrade'));
        $this->assertSame('free-static', $this->tenantFor($this->free, $sale->id, 'belum_upgrade'));

        $this->assertSame('reguler', $this->tenantFor($this->regular, $sale->id, 'upgrade'));
        $this->assertSame('reguler-kantor', $this->tenantFor($this->regular, null, 'belum_upgrade'));
        $this->assertNull($this->tenantFor($this->regular, $sale->id, 'belum_upgrade'));
        $this->assertSame('reguler', $this->tenantFor(null, $sale->id, 'upgrade'));
    }

    public function test_real_order_is_routed_by_its_paket(): void
    {
        $this->rule('reguler', []);
        $this->rule('free-pppoe', ['paket_id' => $this->free->id, 'priority' => 10]);
        $resolver = app(BillingTenantResolver::class);

        foreach ([[$this->free, 'free-pppoe'], [$this->regular, 'reguler']] as [$paket, $tenantCode]) {
            $order = $this->createOrder($paket);

            $this->assertTrue($resolver->queueOrderIfMatched($order));
            $this->assertSame($tenantCode, $order->fresh()->billingTenant->code);
        }
    }

    public function test_deleting_a_paket_removes_its_rule_instead_of_widening_it(): void
    {
        $rule = $this->rule('free-pppoe', ['paket_id' => $this->free->id]);

        $this->free->delete();

        $this->assertModelMissing($rule);
    }

    public function test_admin_can_manage_simulate_and_import_paket_rules(): void
    {
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
        $tenant = $this->tenant('free-pppoe');
        $payload = ['billing_tenant_id' => $tenant->id, 'sales_selector' => 'any', 'odp_status' => 'upgrade', 'priority' => 10, 'is_active' => '1'];

        $this->post(route('admin.billing-rules.store'), [...$payload, 'paket_id' => 999999])->assertSessionHasErrors('paket_id');
        $this->post(route('admin.billing-rules.store'), [...$payload, 'paket_id' => $this->free->id])->assertSessionHasNoErrors();
        $rule = BillingRoutingRule::sole();
        $this->assertSame($this->free->id, $rule->paket_id);

        $simulate = fn (Paket $paket): string => route('admin.billing-rules.index', [
            'simulate' => 1, 'sim_sales' => 'tanpa_sales', 'sim_odp_status' => 'upgrade', 'sim_paket_id' => $paket->id,
        ]);
        $this->get($simulate($this->free))->assertOk()->assertSee('Cocok ke tenant')->assertSee('PAKET FREE 10 MBPS');
        $this->get($simulate($this->regular))->assertOk()->assertSee('Tidak ada rule routing aktif yang cocok');

        // Importing the same rule updates it; the same rule without a paket is a different rule.
        $csv = implode("\n", [
            'tenant_code,sales_code,router_name,paket_name,odp_status,odp_prefix,priority,is_active,notes',
            'free-pppoe,,,paket free 10 mbps,upgrade,,5,1,Pelanggan free',
            'free-pppoe,,,,upgrade,,90,1,Semua paket',
        ]);
        $this->post(route('admin.billing-rules.import'), ['csv_file' => UploadedFile::fake()->createWithContent('rules.csv', $csv)])
            ->assertSessionHas('success');
        $this->assertSame(5, $rule->fresh()->priority);
        $this->assertSame(2, BillingRoutingRule::count());

        $csv = "tenant_code,paket_name\nfree-pppoe,PAKET SALAH";
        $this->post(route('admin.billing-rules.import'), ['csv_file' => UploadedFile::fake()->createWithContent('rules.csv', $csv)])
            ->assertSessionHas('error');
        $this->assertSame(2, BillingRoutingRule::count());

        $this->put(route('admin.billing-rules.update', $rule), [...$payload, 'paket_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($rule->fresh()->paket_id);
    }

    private function tenant(string $code): BillingTenant
    {
        return BillingTenant::firstOrCreate(['code' => $code], [
            'name' => 'Billing '.$code,
            'base_url' => "https://{$code}.example.com",
            'api_secret' => str_repeat('a1b2', 16),
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rule(string $tenantCode, array $attributes): BillingRoutingRule
    {
        return BillingRoutingRule::create([
            'billing_tenant_id' => $this->tenant($tenantCode)->id,
            'odp_status' => 'any',
            'priority' => 100,
            'is_active' => true,
            ...$attributes,
        ]);
    }

    private function tenantFor(?Paket $paket, ?int $salesId, string $odpStatus): ?string
    {
        return app(BillingTenantResolver::class)->simulate(
            salesId: $salesId,
            routerId: Router::where('is_pppoe_server', true)->firstOrFail()->id,
            odpStatus: $odpStatus,
            odpName: 'U15',
            paketId: $paket?->id,
        )?->tenant->code;
    }

    private function createOrder(Paket $paket): PsbOrder
    {
        return PsbOrder::create([
            'user_id' => User::where('username', 'andri')->firstOrFail()->id,
            'nama_pelanggan' => 'Uji Routing',
            'alamat' => 'Jl. Uji 1',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081200000000',
            'odp_id' => Odp::where('status_upgrade', 'upgrade')->firstOrFail()->id,
            'port' => 1,
            'paket_id' => $paket->id,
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
            'status_sync' => 'success',
        ]);
    }
}
