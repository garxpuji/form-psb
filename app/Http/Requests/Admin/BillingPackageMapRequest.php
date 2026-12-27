<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class BillingPackageMapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessPanel() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'billing_tenant_id' => ['required', 'integer', 'exists:billing_tenants,id'],
            'sales_id' => ['nullable', 'integer', 'exists:sales,id'],
            'names' => ['required', 'array'],
            'names.*' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['names.*' => 'nama paket billing'];
    }
}
