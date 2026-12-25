<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BillingRoutingRule;
use App\Models\BillingTenant;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\Router;
use App\Models\Sale;
use App\Models\TelegramGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminFormErrorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function adminForms(): array
    {
        return [
            'billing rules' => ['billing-rules', BillingRoutingRule::class, 'billing_tenant_id'],
            'billing tenants' => ['billing-tenants', BillingTenant::class, 'code'],
            'odps' => ['odps', Odp::class, 'nama_odp'],
            'pakets' => ['pakets', Paket::class, 'nama_paket'],
            'routers' => ['routers', Router::class, 'nama_router'],
            'sales' => ['sales', Sale::class, 'nama_sales'],
            'telegram groups' => ['telegram-groups', TelegramGroup::class, 'nama_grup'],
            'users' => ['users', User::class, 'name'],
        ];
    }

    #[DataProvider('adminForms')]
    public function test_failed_submit_tells_the_page_which_form_and_field_to_mark(string $page, string $model, string $field): void
    {
        $tenant = BillingTenant::create([
            'code' => 'tenant-uji',
            'name' => 'Tenant Uji',
            'base_url' => 'https://billing.example.com',
            'api_secret' => 'rahasia-lama-1234567890',
        ]);
        BillingRoutingRule::create(['billing_tenant_id' => $tenant->id, 'odp_status' => 'any']);

        $index = "/admin/{$page}";
        $id = $model::query()->orderBy('id')->firstOrFail()->getKey();

        $created = $this->followingRedirects()->from($index)->post($index, ['_form' => 'create']);
        $this->assertSame('create', $this->formErrors($created)['form']);
        $this->assertArrayHasKey($field, $this->formErrors($created)['errors']);

        $updated = $this->followingRedirects()->from($index)->put("{$index}/{$id}", ['_form' => "edit-{$id}"]);
        $this->assertSame("edit-{$id}", $this->formErrors($updated)['form']);
        $this->assertArrayHasKey($field, $this->formErrors($updated)['errors']);

        $updated->assertSee('name="_form" value="create"', false)
            ->assertSee("data-opens-form=\"edit-{$id}\"", false);
    }

    public function test_failed_submit_restores_input_but_never_secrets(): void
    {
        $response = $this->followingRedirects()->from('/admin/billing-tenants')->post('/admin/billing-tenants', [
            '_form' => 'create',
            'code' => 'KODE SALAH',
            'name' => 'Billing "Uji" <b>',
            'api_secret' => 'rahasia-jangan-bocor-123',
        ]);

        $this->assertSame(
            ['code' => 'KODE SALAH', 'name' => 'Billing "Uji" <b>'],
            $this->formErrors($response)['old'],
        );
        $response->assertDontSee('rahasia-jangan-bocor-123');
    }

    /**
     * @return array{form: string, errors: array<string, list<string>>, old: array<string, mixed>}
     */
    private function formErrors(TestResponse $response): array
    {
        $response->assertOk();
        $this->assertSame(1, preg_match('/data-form-errors="([^"]+)"/', (string) $response->getContent(), $matches));

        return json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }
}
