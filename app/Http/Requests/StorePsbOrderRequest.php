<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Odp;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StorePsbOrderRequest extends FormRequest
{
    private ?bool $isUpgradeOdpCache = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->is_active;
    }

    private function isUpgradeOdp(): bool
    {
        if ($this->isUpgradeOdpCache !== null) {
            return $this->isUpgradeOdpCache;
        }

        $odpId = (int) $this->input('odp_id');
        if ($odpId <= 0) {
            return $this->isUpgradeOdpCache = false;
        }

        return $this->isUpgradeOdpCache = Odp::whereKey($odpId)->value('status_upgrade') === 'upgrade';
    }

    /**
     * Normalize nullable sales_id before validation.
     */
    protected function prepareForValidation(): void
    {
        $salesId = $this->input('sales_id');
        if ($salesId === '' || $salesId === 'tanpa_sales') {
            $this->merge(['sales_id' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isUpgradeOdp = $this->isUpgradeOdp();
        $photoRules = [
            'required',
            'image',
            'mimes:jpg,jpeg,png,webp',
            'max:10240',
            'dimensions:max_width=4096,max_height=4096',
        ];

        return [
            'nama_pelanggan' => ['required', 'string', 'max:150'],
            'alamat' => ['required', 'string', 'max:1000'],
            'shareloc' => ['required', 'string', 'max:500'],
            'no_tlp' => ['required', 'string', 'max:30'],
            'odp_id' => ['required', 'integer', 'exists:odps,id'],
            'odp_detail' => [
                'required',
                'string',
                'max:50',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $cleanDetail = strtoupper((string) preg_replace('/\s+/', '', trim((string) $value)));

                    if ($cleanDetail === '' || preg_match('/^[A-Z0-9][A-Z0-9\-]*$/', $cleanDetail) !== 1) {
                        $fail('Nomor / detail ODP hanya boleh berisi huruf, angka, atau tanda hubung (contoh: 15A, 4, 16C).');

                        return;
                    }

                    $odpId = (int) $this->input('odp_id');
                    if ($odpId > 0) {
                        $groupName = strtoupper(trim((string) Odp::whereKey($odpId)->value('nama_odp')));
                        if ($groupName !== '' && $cleanDetail === $groupName) {
                            $fail("Masukkan nomor/detail setelah {$groupName} (contoh: 15A, 4, atau 16C).");
                        }
                    }
                },
            ],
            'port' => ['required', 'integer', 'min:1', 'max:32'],
            'paket_id' => ['required', 'integer', 'exists:pakets,id'],
            'mac_address' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($isUpgradeOdp): void {
                    if ($isUpgradeOdp) {
                        $cleanedSn = strtoupper((string) preg_replace('/\s+/', '', trim((string) $value)));
                        if (str_contains($cleanedSn, ':')) {
                            $fail('ODP upgrade menggunakan Serial Number (SN) ONT, bukan MAC Address.');

                            return;
                        }
                        if (preg_match('/^[A-Z0-9][A-Z0-9\-_]{3,63}$/', $cleanedSn) !== 1) {
                            $fail('Serial Number (SN) ONT harus 4-64 karakter (huruf, angka, - atau _).');
                        }

                        return;
                    }

                    $hexOnly = preg_replace('/[^0-9A-Fa-f]/', '', (string) $value);
                    if (strlen((string) $hexOnly) !== 12) {
                        $fail('MAC Address harus terdiri dari tepat 12 karakter heksadesimal (0-9, A-F).');
                    }
                },
            ],
            'brand_router' => ['required', 'string', 'max:100'],
            'jarak_kabel' => ['required', 'string', 'max:50'],
            'signal_odp' => ['required', 'string', 'max:50'],
            'signal_ont' => ['required', 'string', 'max:50'],
            'sales_id' => ['nullable', 'integer', 'exists:sales,id'],
            'rekan_teknisi' => ['nullable', 'string', 'max:100'],
            'foto_mac_ont' => $photoRules,
            'foto_odp' => $photoRules,
            'foto_kertas_registrasi' => $photoRules,
            'foto_ktp_pelanggan' => $photoRules,
            'foto_rumah_pelanggan' => $photoRules,
        ];
    }

    /**
     * Custom validation messages in Indonesian.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $isUpgradeOdp = $this->isUpgradeOdp();
        $photoLabel = $isUpgradeOdp ? 'Foto SN ONT' : 'Foto MAC ONT';

        return [
            'nama_pelanggan.required' => 'Nama pelanggan wajib diisi.',
            'alamat.required' => 'Alamat pemasangan wajib diisi.',
            'shareloc.required' => 'Link Shareloc / koordinat lokasi pelanggan wajib disertakan.',
            'no_tlp.required' => 'Nomor telepon pelanggan wajib diisi.',
            'odp_id.required' => 'Silakan pilih grup ODP.',
            'odp_id.exists' => 'Grup ODP yang dipilih tidak valid.',
            'odp_detail.required' => 'Nomor / detail ODP wajib diisi (contoh: 15A, 4, 16C).',
            'odp_detail.max' => 'Nomor / detail ODP maksimal 50 karakter.',
            'port.required' => 'Nomor port ODP wajib diisi.',
            'port.min' => 'Nomor port minimal 1.',
            'port.max' => 'Nomor port maksimal 32.',
            'paket_id.required' => 'Silakan pilih paket internet.',
            'paket_id.exists' => 'Paket yang dipilih tidak valid.',
            'mac_address.required' => $isUpgradeOdp
                ? 'Serial Number (SN) ONT wajib diisi.'
                : 'MAC Address ONT/Router wajib diisi.',
            'brand_router.required' => 'Brand router/ONT wajib diisi.',
            'jarak_kabel.required' => 'Jarak kabel wajib diisi.',
            'signal_odp.required' => 'Redaman / Signal ODP wajib diisi.',
            'signal_ont.required' => 'Redaman / Signal ONT wajib diisi.',
            'sales_id.required' => 'Silakan pilih kode sales.',
            'sales_id.exists' => 'Sales yang dipilih tidak valid.',
            'foto_mac_ont.required' => "{$photoLabel} wajib dilampirkan.",
            'foto_mac_ont.image' => "File {$photoLabel} harus berupa gambar (JPG/PNG/WEBP).",
            'foto_mac_ont.max' => "Ukuran {$photoLabel} maksimal 10 MB.",
            'foto_odp.required' => 'Foto ODP wajib dilampirkan.',
            'foto_odp.image' => 'File Foto ODP harus berupa gambar (JPG/PNG/WEBP).',
            'foto_odp.max' => 'Ukuran Foto ODP maksimal 10 MB.',
            'foto_kertas_registrasi.required' => 'Foto Kertas Registrasi wajib dilampirkan.',
            'foto_kertas_registrasi.image' => 'File Foto Kertas Registrasi harus berupa gambar (JPG/PNG/WEBP).',
            'foto_kertas_registrasi.max' => 'Ukuran Foto Kertas Registrasi maksimal 10 MB.',
            'foto_ktp_pelanggan.required' => 'Foto KTP Pelanggan wajib dilampirkan.',
            'foto_ktp_pelanggan.image' => 'File Foto KTP Pelanggan harus berupa gambar (JPG/PNG/WEBP).',
            'foto_ktp_pelanggan.max' => 'Ukuran Foto KTP Pelanggan maksimal 10 MB.',
            'foto_rumah_pelanggan.required' => 'Foto Rumah Pelanggan wajib dilampirkan.',
            'foto_rumah_pelanggan.image' => 'File Foto Rumah Pelanggan harus berupa gambar (JPG/PNG/WEBP).',
            'foto_rumah_pelanggan.max' => 'Ukuran Foto Rumah Pelanggan maksimal 10 MB.',
        ];
    }
}
