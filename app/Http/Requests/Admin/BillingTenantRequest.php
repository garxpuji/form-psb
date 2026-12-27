<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\BillingTenant;
use App\Services\Ci3BillingClient;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BillingTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessPanel() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $endpoint = trim((string) $this->input('endpoint_path', '/api/psb/customers'));
        $health = trim((string) $this->input('health_path', '/api/psb/health'));

        $this->merge([
            'code' => strtolower(trim((string) $this->input('code', ''))),
            'name' => trim((string) $this->input('name', '')),
            'base_url' => rtrim(trim((string) $this->input('base_url', '')), '/'),
            'endpoint_path' => $endpoint !== '' ? '/'.ltrim($endpoint, '/') : '/api/psb/customers',
            'health_path' => $health !== '' ? '/'.ltrim($health, '/') : '/api/psb/health',
            'timeout_seconds' => $this->filled('timeout_seconds') ? (int) $this->input('timeout_seconds') : 10,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isCreating = $this->isMethod('POST');
        /** @var BillingTenant|null $tenant */
        $tenant = $this->route('billing_tenant');

        return [
            'code' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9._-]+$/',
                Rule::unique('billing_tenants', 'code')->ignore($tenant?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'base_url' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $error = Ci3BillingClient::validateTenantUrl((string) $value);
                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
            'endpoint_path' => ['required', 'string', 'max:120', 'starts_with:/'],
            'health_path' => ['required', 'string', 'max:120', 'starts_with:/'],
            'api_secret' => [$isCreating ? 'required' : 'nullable', 'string', 'min:16', 'max:255'],
            'timeout_seconds' => ['required', 'integer', 'min:3', 'max:60'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Kode tenant hanya boleh berisi huruf kecil, angka, titik, strip, atau garis bawah.',
            'code.unique' => 'Kode tenant billing sudah terdaftar.',
            'api_secret.min' => 'API Secret minimal 16 karakter agar aman untuk HMAC-SHA256.',
        ];
    }
}
