<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Odp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OdpRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->canAccessPanel() ?? false;
    }

    /**
     * Normalize ODP group/prefix name to trimmed uppercase (e.g. "u" -> "U", "aa" -> "AA").
     */
    protected function prepareForValidation(): void
    {
        $namaOdp = $this->input('nama_odp');
        if (is_string($namaOdp)) {
            $this->merge([
                'nama_odp' => strtoupper(trim((string) preg_replace('/\s+/', ' ', $namaOdp))),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $routeOdp = $this->route('odp');
        $ignoreId = $routeOdp instanceof Odp ? $routeOdp->id : $routeOdp;

        return [
            'nama_odp' => [
                'required',
                'string',
                'max:100',
                Rule::unique('odps', 'nama_odp')->ignore($ignoreId),
            ],
            'kode_odp' => ['required', 'string', 'max:20'],
            'status_upgrade' => ['required', Rule::in(['upgrade', 'belum_upgrade'])],
            'last_seq' => ['nullable', 'integer', 'min:0'],
            'google_spreadsheet_id' => ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'google_sheet_tab_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'google_spreadsheet_id.regex' => 'Spreadsheet ID hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
        ];
    }
}
