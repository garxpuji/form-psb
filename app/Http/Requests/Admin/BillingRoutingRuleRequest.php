<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\BillingRoutingRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BillingRoutingRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessPanel() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $salesSelection = trim((string) $this->input('sales_selector', ''));
        $matchTanpaSales = $this->boolean('match_tanpa_sales');
        $salesId = $this->input('sales_id');

        if ($salesSelection !== '') {
            if ($salesSelection === 'tanpa_sales') {
                $matchTanpaSales = true;
                $salesId = null;
            } elseif ($salesSelection === 'any') {
                $matchTanpaSales = false;
                $salesId = null;
            } elseif (is_numeric($salesSelection)) {
                $matchTanpaSales = false;
                $salesId = (int) $salesSelection;
            }
        } elseif ($matchTanpaSales) {
            $salesId = null;
        } elseif ($salesId === '' || $salesId === null) {
            $salesId = null;
        }

        $routerId = $this->input('router_id');
        if ($routerId === '' || $routerId === 'any') {
            $routerId = null;
        }

        $paketId = $this->input('paket_id');
        if ($paketId === '' || $paketId === 'any') {
            $paketId = null;
        }

        $prefix = trim((string) $this->input('odp_prefix', ''));

        $this->merge([
            'sales_id' => $salesId,
            'match_tanpa_sales' => $matchTanpaSales,
            'router_id' => $routerId,
            'paket_id' => $paketId,
            'odp_prefix' => $prefix !== '' ? strtoupper($prefix) : null,
            'priority' => $this->filled('priority') ? (int) $this->input('priority') : 100,
            'is_active' => $this->boolean('is_active'),
            'notes' => trim((string) $this->input('notes', '')) ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'billing_tenant_id' => ['required', 'integer', 'exists:billing_tenants,id'],
            'sales_id' => ['nullable', 'integer', 'exists:sales,id'],
            'match_tanpa_sales' => ['required', 'boolean'],
            'router_id' => ['nullable', 'integer', 'exists:routers,id'],
            'paket_id' => ['nullable', 'integer', 'exists:pakets,id'],
            'odp_status' => [
                'required',
                'string',
                Rule::in([
                    BillingRoutingRule::ODP_STATUS_ANY,
                    BillingRoutingRule::ODP_STATUS_UPGRADE,
                    BillingRoutingRule::ODP_STATUS_BELUM_UPGRADE,
                ]),
            ],
            'odp_prefix' => ['nullable', 'string', 'max:50'],
            'priority' => ['required', 'integer', 'min:1', 'max:9999'],
            'is_active' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
