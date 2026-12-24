@extends('layouts.admin', ['title' => 'Master Billing Tenant CI3'])

@section('content')
<div class="space-y-4 sm:space-y-5" x-data="{ editingTenant: null, showImport: false }">
    <div class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5">
        <div class="flex flex-col justify-between gap-4 xl:flex-row xl:items-center">
            <div>
                <h1 class="text-[clamp(1.125rem,2vw,1.35rem)] font-extrabold text-[#06233B]">Master Tenant Billing CI3</h1>
                <p class="mt-0.5 text-xs font-medium text-[#2C5270]">
                    Daftar subdomain My-Wifi CI3 tujuan sinkronisasi otomatis pelanggan baru. Secret terenkripsi dan diverifikasi lewat HMAC-SHA256.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('admin.billing-tenants.index') }}"
                    class="inline-flex min-h-[44px] items-center gap-2 rounded-xl border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-3.5 py-2 text-xs font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                    <span>Total:</span>
                    <span class="font-mono text-sm font-extrabold">{{ $stats['total'] }}</span>
                </a>
                <a
                    href="{{ route('admin.billing-tenants.index', ['status' => 'healthy']) }}"
                    class="inline-flex min-h-[44px] items-center gap-2 rounded-xl border-[1.5px] border-[#059669] bg-[#D1FAE5] px-3.5 py-2 text-xs font-bold text-[#065F46]">
                    <span>Healthy:</span>
                    <span class="font-mono text-sm font-extrabold">{{ $stats['healthy'] }}</span>
                </a>
                @if ($stats['unhealthy'] > 0)
                <a
                    href="{{ route('admin.billing-tenants.index', ['status' => 'unhealthy']) }}"
                    class="inline-flex min-h-[44px] items-center gap-2 rounded-xl border-[1.5px] border-[#DC2626] bg-[#FEE2E2] px-3.5 py-2 text-xs font-bold text-[#991B1B]">
                    <span>Unhealthy:</span>
                    <span class="font-mono text-sm font-extrabold">{{ $stats['unhealthy'] }}</span>
                </a>
                @endif
                @if ($stats['active'] > 0)
                <form
                    method="POST"
                    action="{{ route('admin.billing-tenants.test-all') }}"
                    data-confirm="Jalankan tes koneksi ke seluruh {{ $stats['active'] }} tenant billing aktif sekarang?">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex min-h-[44px] items-center rounded-xl border-[1.5px] border-[#059669] bg-[#D1FAE5] px-4 py-2 text-xs font-bold text-[#065F46] hover:bg-[#A7F3D0]">
                        Tes Semua Koneksi ({{ $stats['active'] }})
                    </button>
                </form>
                @endif
                <button
                    type="button"
                    @click="showImport = !showImport"
                    class="inline-flex min-h-[44px] items-center rounded-xl bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78] active:bg-[#043A5E]">
                    Import CSV Massal
                </button>
            </div>
        </div>

        <div x-show="showImport" x-cloak class="mt-4 rounded-xl border-[1.5px] border-[#7FA6C9] bg-[#EDF5FC] p-4">
            <h2 class="text-sm font-extrabold text-[#06233B]">Import Massal 50 Tenant dari CSV Rollout</h2>
            <p class="mt-1 text-xs text-[#2C5270]">
                Unggah file CSV keluaran skrip <code class="rounded bg-white px-1.5 py-0.5 font-mono font-bold text-[#06233B]">deploy_psb_sync_all_billings.py</code>. Header wajib: <code class="rounded bg-white px-1.5 py-0.5 font-mono text-[#06233B]">code,name,base_url,endpoint_path,health_path,api_secret,is_active</code>.
            </p>
            <form method="POST" action="{{ route('admin.billing-tenants.import') }}" enctype="multipart/form-data" class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center">
                @csrf
                <input
                    type="file"
                    name="csv_file"
                    accept=".csv,.txt"
                    required
                    class="block min-h-[44px] flex-1 rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-xs font-semibold text-[#06233B]">
                <button
                    type="submit"
                    class="inline-flex min-h-[44px] shrink-0 items-center justify-center rounded-lg bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">
                    Unggah &amp; Impor Tenant
                </button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:gap-5 xl:grid-cols-12 xl:items-start">
        <div class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5 xl:col-span-4">
            <h2 class="text-base font-extrabold text-[#06233B]">Tambah Tenant Billing</h2>
            <form method="POST" action="{{ route('admin.billing-tenants.store') }}" class="mt-4 space-y-3.5">
                @csrf
                <div>
                    <label for="tenant_code" class="block text-xs font-bold uppercase text-[#06233B]">Kode Tenant (Subdomain)</label>
                    <input
                        id="tenant_code"
                        type="text"
                        name="code"
                        value="{{ old('code') }}"
                        required
                        placeholder="bill2-gmi.gayuh.net.id"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                </div>

                <div>
                    <label for="tenant_name" class="block text-xs font-bold uppercase text-[#06233B]">Nama Label Billing</label>
                    <input
                        id="tenant_name"
                        type="text"
                        name="name"
                        value="{{ old('name') }}"
                        required
                        placeholder="Billing GMI"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                </div>

                <div>
                    <label for="tenant_base_url" class="block text-xs font-bold uppercase text-[#06233B]">Base URL HTTPS</label>
                    <input
                        id="tenant_base_url"
                        type="url"
                        name="base_url"
                        value="{{ old('base_url') }}"
                        required
                        placeholder="https://bill2-gmi.gayuh.net.id"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-semibold text-[#06233B]">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="tenant_endpoint_path" class="block text-xs font-bold uppercase text-[#06233B]">Endpoint Insert</label>
                        <input
                            id="tenant_endpoint_path"
                            type="text"
                            name="endpoint_path"
                            value="{{ old('endpoint_path', '/api/psb/customers') }}"
                            required
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-xs font-bold text-[#06233B]">
                    </div>
                    <div>
                        <label for="tenant_health_path" class="block text-xs font-bold uppercase text-[#06233B]">Endpoint Health</label>
                        <input
                            id="tenant_health_path"
                            type="text"
                            name="health_path"
                            value="{{ old('health_path', '/api/psb/health') }}"
                            required
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-xs font-bold text-[#06233B]">
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label for="tenant_api_secret" class="block text-xs font-bold uppercase text-[#06233B]">API Secret HMAC</label>
                        <input
                            id="tenant_api_secret"
                            type="password"
                            name="api_secret"
                            required
                            minlength="16"
                            autocomplete="new-password"
                            placeholder="Minimal 16 karakter (64-hex)"
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-semibold text-[#06233B]">
                    </div>
                    <div>
                        <label for="tenant_timeout" class="block text-xs font-bold uppercase text-[#06233B]">Timeout (dtk)</label>
                        <input
                            id="tenant_timeout"
                            type="number"
                            name="timeout_seconds"
                            min="3"
                            max="60"
                            value="{{ old('timeout_seconds', 10) }}"
                            required
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                    </div>
                </div>

                <div class="rounded-xl border border-[#4A7396] bg-[#EDF5FC] px-3.5 py-1">
                    <label for="create_tenant_active" class="flex min-h-[44px] cursor-pointer items-center gap-3 text-sm font-bold text-[#06233B]">
                        <input
                            id="create_tenant_active"
                            type="checkbox"
                            name="is_active"
                            value="1"
                            checked
                            class="h-5 w-5 shrink-0 rounded border-[#4A7396] text-[#005F99]">
                        <span>Aktifkan sinkronisasi ke tenant ini</span>
                    </label>
                </div>

                <button
                    type="submit"
                    class="flex min-h-[46px] w-full items-center justify-center rounded-xl bg-[#005F99] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#054A78] active:bg-[#043A5E]">
                    Simpan Tenant Billing
                </button>
            </form>
        </div>

        <div class="space-y-4 xl:col-span-8">
            <form method="GET" action="{{ route('admin.billing-tenants.index') }}" class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-3.5 shadow-sm">
                <div class="flex flex-col gap-2.5 sm:flex-row">
                    <input
                        type="text"
                        name="q"
                        value="{{ $filters['q'] }}"
                        placeholder="Cari kode subdomain, nama billing, atau URL..."
                        class="block min-h-[44px] flex-1 rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                    <select
                        name="status"
                        class="block min-h-[44px] rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                        <option value="">Semua Status</option>
                        <option value="active" @selected($filters['status']==='active')>Aktif</option>
                        <option value="inactive" @selected($filters['status']==='inactive')>Nonaktif</option>
                        <option value="healthy" @selected($filters['status']==='healthy')>Healthy</option>
                        <option value="unhealthy" @selected($filters['status']==='unhealthy')>Unhealthy</option>
                    </select>
                    <button
                        type="submit"
                        class="inline-flex min-h-[44px] shrink-0 items-center justify-center rounded-lg bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">
                        Saring
                    </button>
                </div>
            </form>

            <div class="overflow-hidden rounded-2xl border-[1.5px] border-[#4A7396] bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[#7FA6C9] text-left text-sm">
                        <thead class="bg-[#072A47] text-xs font-bold uppercase tracking-wider text-white">
                            <tr>
                                <th scope="col" class="px-4 py-3">Tenant &amp; URL</th>
                                <th scope="col" class="px-4 py-3">Secret &amp; Rule</th>
                                <th scope="col" class="px-4 py-3">Status Health</th>
                                <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#7FA6C9] bg-white">
                            @forelse ($tenants as $tenant)
                                <tr class="align-top hover:bg-[#EDF5FC]/70">
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-extrabold text-[#06233B]">{{ $tenant->name }}</span>
                                            @if (! $tenant->is_active)
                                                <span class="rounded border border-[#DC2626] bg-[#FEE2E2] px-1.5 py-0.5 font-mono text-[11px] font-bold text-[#991B1B]">NONAKTIF</span>
                                            @endif
                                        </div>
                                        <div class="mt-0.5 font-mono text-xs font-bold text-[#005F99]">{{ $tenant->code }}</div>
                                        <div class="mt-0.5 font-mono text-[11px] text-[#2C5270]">{{ $tenant->base_url }}{{ $tenant->endpoint_path }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs">
                                        <div class="font-mono font-bold text-[#06233B]">{{ $tenant->maskedSecret() }}</div>
                                        <div class="mt-0.5 text-[#2C5270]">{{ $tenant->routing_rules_count }} rule · {{ $tenant->psb_orders_count }} order</div>
                                    </td>
                                    <td class="px-4 py-3 text-xs">
                                        @if ($tenant->last_health_status === 'healthy')
                                            <span class="inline-flex rounded border border-[#059669] bg-[#D1FAE5] px-2 py-0.5 font-mono text-[11px] font-bold text-[#065F46]">HEALTHY</span>
                                        @elseif ($tenant->last_health_status === 'unhealthy')
                                            <span class="inline-flex rounded border border-[#DC2626] bg-[#FEE2E2] px-2 py-0.5 font-mono text-[11px] font-bold text-[#991B1B]">UNHEALTHY</span>
                                        @else
                                            <span class="inline-flex rounded border border-[#7FA6C9] bg-[#EDF5FC] px-2 py-0.5 font-mono text-[11px] font-bold text-[#2C5270]">BELUM DICEK</span>
                                        @endif
                                        @if ($tenant->last_health_message)
                                            <div class="mt-1 max-w-xs text-[11px] text-[#2C5270]">{{ $tenant->last_health_message }}</div>
                                        @endif
                                        @if ($tenant->last_health_check_at)
                                            <div class="mt-0.5 font-mono text-[10px] text-[#2C5270]">{{ $tenant->last_health_check_at->format('d/m H:i') }}</div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-xs">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <x-noc.connection-test
                                                :action="route('admin.billing-tenants.test-connection', $tenant)"
                                                label="Tes Koneksi"
                                                :target="$tenant->code" />
                                            <button
                                                type="button"
                                                @click="editingTenant = @js([
                                                    'id' => $tenant->id,
                                                    'code' => $tenant->code,
                                                    'name' => $tenant->name,
                                                    'base_url' => $tenant->base_url,
                                                    'endpoint_path' => $tenant->endpoint_path,
                                                    'health_path' => $tenant->health_path,
                                                    'timeout_seconds' => $tenant->timeout_seconds,
                                                    'is_active' => $tenant->is_active,
                                                ])"
                                                class="inline-flex min-h-[44px] items-center rounded-lg border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-3 py-2 font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                                                Edit
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('admin.billing-tenants.destroy', $tenant) }}"
                                                class="inline-block"
                                                data-confirm="Hapus tenant billing {{ $tenant->code }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="inline-flex min-h-[44px] items-center rounded-lg border border-[#DC2626] bg-[#FEE2E2] px-3 py-2 font-bold text-[#991B1B] hover:bg-[#FECACA]">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-10 text-center text-sm text-[#2C5270]">
                                        Belum ada tenant billing terdaftar. Tambahkan manual atau gunakan tombol Import CSV Massal.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($tenants->hasPages())
                    <div class="border-t border-[#7FA6C9] bg-[#EDF5FC] px-4 py-3">
                        {{ $tenants->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div
        x-show="editingTenant !== null"
        x-cloak
        x-trap.inert.noscroll="editingTenant !== null"
        @keydown.escape.window="editingTenant = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#06233B]/80 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-tenant-modal-title">
        <template x-if="editingTenant">
            <div class="w-full max-w-md rounded-2xl border-2 border-[#005F99] bg-white p-5 shadow-2xl sm:p-6">
                <h3 id="edit-tenant-modal-title" class="text-base font-extrabold text-[#06233B]" x-text="'Edit Tenant: ' + editingTenant.code"></h3>
                <form method="POST" :action="'/admin/billing-tenants/' + editingTenant.id" class="mt-4 space-y-3.5">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="edit_tenant_code" class="block text-xs font-bold uppercase text-[#06233B]">Kode Tenant</label>
                        <input id="edit_tenant_code" type="text" name="code" x-model="editingTenant.code" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                    </div>
                    <div>
                        <label for="edit_tenant_name" class="block text-xs font-bold uppercase text-[#06233B]">Nama Billing</label>
                        <input id="edit_tenant_name" type="text" name="name" x-model="editingTenant.name" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                    </div>
                    <div>
                        <label for="edit_tenant_base_url" class="block text-xs font-bold uppercase text-[#06233B]">Base URL</label>
                        <input id="edit_tenant_base_url" type="url" name="base_url" x-model="editingTenant.base_url" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-semibold text-[#06233B]">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="edit_endpoint_path" class="block text-xs font-bold uppercase text-[#06233B]">Endpoint Insert</label>
                            <input id="edit_endpoint_path" type="text" name="endpoint_path" x-model="editingTenant.endpoint_path" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-xs font-bold text-[#06233B]">
                        </div>
                        <div>
                            <label for="edit_health_path" class="block text-xs font-bold uppercase text-[#06233B]">Endpoint Health</label>
                            <input id="edit_health_path" type="text" name="health_path" x-model="editingTenant.health_path" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-xs font-bold text-[#06233B]">
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div class="col-span-2">
                            <label for="edit_api_secret" class="block text-xs font-bold uppercase text-[#06233B]">API Secret Baru (Opsional)</label>
                            <input id="edit_api_secret" type="password" name="api_secret" placeholder="Kosongkan agar tidak berubah" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-semibold text-[#06233B]">
                        </div>
                        <div>
                            <label for="edit_timeout" class="block text-xs font-bold uppercase text-[#06233B]">Timeout</label>
                            <input id="edit_timeout" type="number" name="timeout_seconds" min="3" max="60" x-model="editingTenant.timeout_seconds" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                        </div>
                    </div>
                    <div class="rounded-xl border border-[#4A7396] bg-[#EDF5FC] px-3.5 py-1">
                        <label for="edit_tenant_active" class="flex min-h-[44px] cursor-pointer items-center gap-3 text-sm font-bold text-[#06233B]">
                            <input id="edit_tenant_active" type="checkbox" name="is_active" value="1" x-model="editingTenant.is_active" class="h-5 w-5 shrink-0 rounded border-[#4A7396] text-[#005F99]">
                            <span>Tenant Aktif</span>
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editingTenant = null" class="min-h-[44px] rounded-lg border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-4 py-2 text-xs font-bold text-[#06233B]">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-lg bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</div>
@endsection
