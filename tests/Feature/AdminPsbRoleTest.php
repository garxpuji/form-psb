<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminPsbRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
    }

    public function test_login_lands_on_admin_dashboard_without_redirect_loop(): void
    {
        User::factory()->adminPsb()->create(['username' => 'dina']);

        // Opening the form as a guest stores it as the intended URL.
        $this->get(route('psb.create'))->assertRedirect(route('login'));

        $login = $this->post(route('login.submit'), ['username' => 'dina', 'password' => 'password']);
        $login->assertRedirect(route('admin.dashboard'));
        $login->assertCookieMissing(auth()->guard()->getRecallerName());

        $this->get(route('admin.dashboard'))->assertOk();
        $this->get('/')->assertRedirect(route('admin.dashboard'));
        $this->followingRedirects()->get(route('login'))->assertOk()->assertSee('Log pemasangan');
    }

    public function test_psb_form_and_its_endpoints_are_rejected(): void
    {
        $this->actingAs(User::factory()->adminPsb()->create());
        $ordersBefore = PsbOrder::count();

        $this->get(route('psb.create'))->assertForbidden();
        $this->post(route('psb.store'))->assertForbidden();
        $this->post(route('psb.scan-ktp'))->assertForbidden();
        $this->post(route('psb.scan-ont'))->assertForbidden();

        $this->assertSame($ordersBefore, PsbOrder::count());
    }

    #[DataProvider('allowedPages')]
    public function test_allowed_page_opens_without_links_to_blocked_pages(string $routeName): void
    {
        $this->actingAs(User::factory()->adminPsb()->create());

        $this->get(route($routeName))
            ->assertOk()
            ->assertSee('ADMIN PSB')
            ->assertDontSee(route('psb.create'))
            ->assertDontSee(route('admin.users.index'))
            ->assertDontSee(route('admin.backups.index'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedPages(): array
    {
        return [
            'pemasangan' => ['admin.dashboard'],
            'riwayat' => ['admin.riwayat.index'],
            'slot ip' => ['admin.slots.index'],
            'sinkronisasi' => ['admin.sync.index'],
            'odp' => ['admin.odps.index'],
            'router' => ['admin.routers.index'],
            'paket' => ['admin.pakets.index'],
            'sales' => ['admin.sales.index'],
            'billing' => ['admin.billing-tenants.index'],
            'routing billing' => ['admin.billing-rules.index'],
            'paket billing' => ['admin.billing-packages.index'],
            'telegram' => ['admin.telegram-groups.index'],
        ];
    }

    public function test_master_data_and_retry_requests_accept_this_role(): void
    {
        $this->actingAs(User::factory()->adminPsb()->create());

        // Every master data request must accept this role, so empty input fails validation instead of authorization.
        foreach (['odps', 'routers', 'pakets', 'sales', 'billing-tenants', 'billing-rules', 'telegram-groups'] as $resource) {
            $this->post(route("admin.{$resource}.store"))->assertSessionHasErrors();
        }
        $this->put(route('admin.billing-packages.update'))->assertSessionHasErrors();

        $order = $this->createFailedOrder();
        foreach (['orders.retry-billing', 'orders.retry-gsheet'] as $action) {
            $this->post(route("admin.{$action}", $order))->assertRedirect()->assertSessionHas('error');
        }

        // An order that already succeeded is refused by the controller before any router is contacted.
        $order->update(['status_sync' => 'success']);
        $this->post(route('admin.orders.retry', $order))->assertRedirect()->assertSessionHas('error');
    }

    public function test_users_and_backups_are_rejected_on_the_server(): void
    {
        $this->actingAs(User::factory()->adminPsb()->create());
        $technician = User::where('username', 'andri')->firstOrFail();

        $this->get(route('admin.users.index'))->assertForbidden();
        $this->post(route('admin.users.store'), $this->userPayload())->assertForbidden();
        $this->put(route('admin.users.update', $technician), ['role' => 'admin'])->assertForbidden();
        $this->delete(route('admin.users.destroy', $technician))->assertForbidden();
        $this->get(route('admin.backups.index'))->assertForbidden();
        $this->post(route('admin.backups.store'))->assertForbidden();

        $this->assertDatabaseMissing('users', ['username' => 'dina']);
        $this->assertSame('teknisi', $technician->fresh()->role);
    }

    public function test_admin_can_create_and_assign_the_role(): void
    {
        $this->actingAs(User::where('username', 'admin')->firstOrFail());

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('<option value="admin_psb">Admin PSB</option>', false);

        // The role reaches router and billing settings, so it follows the longer admin password rule.
        $this->post(route('admin.users.store'), $this->userPayload(['password' => '12345678']))
            ->assertSessionHasErrors('password');
        $this->post(route('admin.users.store'), $this->userPayload(['role' => 'admin_lain']))
            ->assertSessionHasErrors('role');

        $this->post(route('admin.users.store'), $this->userPayload())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['username' => 'dina', 'role' => 'admin_psb']);

        $technician = User::where('username', 'andri')->firstOrFail();
        $this->put(route('admin.users.update', $technician), [
            'name' => $technician->name,
            'username' => $technician->username,
            'role' => 'admin_psb',
            'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('admin_psb', $technician->fresh()->role);

        $this->get(route('admin.users.index'))->assertSee('ADMIN PSB');
    }

    public function test_existing_roles_keep_their_access(): void
    {
        $adminPages = collect(Route::getRoutes()->getRoutesByName())
            ->filter(fn ($route, string $name): bool => str_starts_with($name, 'admin.')
                && str_ends_with($name, '.index'))
            ->keys()
            ->push('admin.dashboard');

        foreach (['andri', 'eko'] as $username) {
            $this->actingAs(User::where('username', $username)->firstOrFail());
            $this->get('/')->assertRedirect(route('psb.create'));
            $this->get(route('psb.create'))->assertOk();
            foreach ($adminPages as $page) {
                $this->get(route($page))->assertForbidden();
            }
        }

        $this->actingAs(User::where('username', 'admin')->firstOrFail());
        $this->get('/')->assertRedirect(route('psb.create'));
        $this->get(route('psb.create'))->assertOk();
        foreach ($adminPages as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get(route('admin.dashboard'))
            ->assertSee(route('psb.create'))
            ->assertSee(route('admin.users.index'))
            ->assertSee(route('admin.backups.index'));
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function userPayload(array $overrides = []): array
    {
        return [
            'name' => 'Dina',
            'username' => 'dina',
            'password' => 'rahasia-panjang',
            'role' => 'admin_psb',
            'is_active' => '1',
            ...$overrides,
        ];
    }

    private function createFailedOrder(): PsbOrder
    {
        return PsbOrder::create([
            'user_id' => User::where('username', 'andri')->firstOrFail()->id,
            'odp_id' => Odp::query()->firstOrFail()->id,
            'paket_id' => Paket::query()->firstOrFail()->id,
            'nama_pelanggan' => 'BUDI SANTOSO',
            'alamat' => 'Jl. Merdeka',
            'shareloc' => '-6.2,106.8',
            'no_tlp' => '081234567890',
            'port' => 1,
            'mac_address' => 'ZTEGC1234567',
            'brand_router' => 'ZTE F609',
            'jarak_kabel' => '100m',
            'signal_odp' => '-17 dBm',
            'signal_ont' => '-18 dBm',
            'foto_mac_ont' => 'mac.jpg',
            'foto_odp' => 'odp.jpg',
            'foto_kertas_registrasi' => 'reg.jpg',
            'foto_ktp_pelanggan' => 'ktp.jpg',
            'foto_rumah_pelanggan' => 'rumah.jpg',
            'nama_teknisi' => 'andri',
            'tipe_koneksi' => 'pppoe',
            'status_sync' => 'failed',
        ]);
    }
}
