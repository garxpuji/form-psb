<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\PsbOrder;
use App\Services\MikrotikProvisionerService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

class ReplaceOntRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->canAccessPanel() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mac_address' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail): void {
                    try {
                        $identifier = $this->normalize((string) $value);
                    } catch (InvalidArgumentException $e) {
                        $fail($e->getMessage());

                        return;
                    }

                    if (strcasecmp($identifier, (string) $this->order()->mac_address) === 0) {
                        $fail("{$this->order()->deviceIdentifierLabel()} baru masih sama dengan ONT yang terpasang.");
                    }
                },
            ],
            'brand_router' => ['required', 'string', 'max:100'],
            'signal_ont' => ['required', 'string', 'max:50'],
            'foto_mac_ont' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
                'dimensions:max_width=4096,max_height=4096',
            ],
            'alasan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mac_address.required' => 'MAC / SN ONT baru wajib diisi.',
            'brand_router.required' => 'Brand ONT wajib diisi.',
            'signal_ont.required' => 'Signal ONT wajib diisi.',
            'foto_mac_ont.required' => 'Foto stiker ONT baru wajib dilampirkan.',
            'foto_mac_ont.image' => 'Foto stiker ONT harus berupa gambar.',
            'foto_mac_ont.mimes' => 'Foto stiker ONT harus JPG, PNG, atau WebP.',
            'foto_mac_ont.max' => 'Foto stiker ONT maksimal 10 MB.',
            'foto_mac_ont.dimensions' => 'Foto stiker ONT maksimal 4096 x 4096 piksel.',
        ];
    }

    public function newIdentifier(): string
    {
        return $this->normalize((string) $this->validated('mac_address'));
    }

    private function normalize(string $raw): string
    {
        if (! $this->order()->usesSerialNumber()) {
            return MikrotikProvisionerService::normalizeMacAddress($raw);
        }

        if (str_contains($raw, ':')) {
            throw new InvalidArgumentException('Order PPPoE memakai Serial Number (SN) ONT, bukan MAC Address.');
        }

        return MikrotikProvisionerService::normalizeSerialNumber($raw);
    }

    private function order(): PsbOrder
    {
        /** @var PsbOrder $order */
        $order = $this->route('order');

        return $order;
    }
}
