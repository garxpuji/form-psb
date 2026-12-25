@extends('layouts.admin', ['title' => 'Master Billing Tenant CI3'])

@section('content')
@php
    $currentStatus = $filters['status'] ?? '';
    $hasActiveFilter = ($filters['q'] ?? '') !== '' || $currentStatus !== '';
    $statusTabs = [
        ['key' => '', 'label' => 'Semua', 'count' => $stats['total'], 'danger' => false, 'url' => route('admin.billing-tenants.index')],
        ['key' => 'healthy', 'label' => 'Healthy', 'count' => $stats['healthy'], 'danger' => false, 'url' => route('admin.billing-tenants.index', ['status' => 'healthy'])],
    ];
    if ($stats['unhealthy'] > 0) {
        $statusTabs[] = [
            'key' => 'unhealthy',
            'label' => 'Unhealthy',
            'count' => $stats['unhealthy'],
            'danger' => true,
            'url' => route('admin.billing-tenants.index', ['status' => 'unhealthy']),
        ];
    }
@endphp

<div class="gn-page" x-data="{ editingTenant: null, showImport: false }">
    {{-- Branded Masthead & Health Status Tabs --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Integrasi" icon="receipt" title="Tenant Billing CI3">
                    Daftar subdomain My-Wifi CI3 tujuan sinkronisasi otomatis pelanggan baru. Secret terenkripsi dan diverifikasi lewat HMAC-SHA256.
                </x-noc.page-heading>

                <div class="gn-page-head-actions">
                    @if ($stats['active'] > 0)
                        <form
                            method="POST"
                            action="{{ route('admin.billing-tenants.test-all') }}"
                            data-confirm="Jalankan tes koneksi ke seluruh {{ $stats['active'] }} tenant billing aktif sekarang?">
                            @csrf
                            <button type="submit" class="gn-btn gn-btn-hero-secondary">
                                <x-gn-icon name="refresh" class="h-[15px] w-[15px]" />
                                <span>Tes semua koneksi ({{ $stats['active'] }})</span>
                            </button>
                        </form>
                    @endif

                    <button
                        type="button"
                        @click="showImport = !showImport"
                        data-opens-form="import"
                        :aria-expanded="showImport"
                        class="gn-btn gn-btn-hero-primary">
                        <x-gn-icon name="plus" class="h-4 w-4" />
                        <span>Import CSV massal</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="gn-page-head-tabs">
            <nav class="flex items-center gap-5 overflow-x-auto" aria-label="Filter status tenant billing">
                @foreach ($statusTabs as $tab)
                    @php
                        $isActive = $currentStatus === $tab['key'];
                    @endphp
                    <a
                        href="{{ $tab['url'] }}"
                        @if ($isActive) aria-current="page" @endif
                        class="relative inline-flex min-h-[44px] shrink-0 items-center gap-2 whitespace-nowrap py-2.5 sm:min-h-0 text-[13px] transition {{ $isActive ? 'font-semibold text-[#18181B]' : 'font-medium text-[#52525B] hover:text-[#18181B]' }}">
                        <span>{{ $tab['label'] }}</span>
                        <span class="inline-flex h-5 min-w-[22px] items-center justify-center rounded-full px-1.5 text-xs tabular-nums {{ $tab['danger'] ? 'bg-[#FEF2F2] font-semibold text-[#B91C1C]' : 'bg-[#F1F3FA] font-medium text-[#52525B]' }}">
                            {{ $tab['count'] }}
                        </span>
                        @if ($isActive)
                            <span class="absolute inset-x-0 bottom-0 h-0.5 bg-[#393681]" aria-hidden="true"></span>
                        @endif
                    </a>
                @endforeach
            </nav>
        </div>
    </div>

    <div class="space-y-4">
        {{-- Collapsible Mass CSV Import --}}
        <section x-show="showImport" x-cloak class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Import massal 50 tenant dari CSV rollout</h2>
                <button
                    type="button"
                    @click="showImport = false"
                    aria-label="Tutup panel impor"
                    class="inline-flex h-11 w-11 sm:h-7 sm:w-7 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#E4E4E7]/60 hover:text-[#18181B]">
                    <x-gn-icon name="x" class="h-4 w-4" />
                </button>
            </div>

            <div class="p-4">
                <p class="text-xs leading-relaxed text-[#52525B]">
                    Unggah file CSV keluaran skrip <code class="rounded bg-[#F4F4F5] px-1.5 py-0.5 font-mono text-[#18181B]">deploy_psb_sync_all_billings.py</code>. Header wajib: <code class="rounded bg-[#F4F4F5] px-1.5 py-0.5 font-mono text-[#18181B]">code,name,base_url,endpoint_path,health_path,api_secret,is_active</code>.
                </p>
                <form method="POST" action="{{ route('admin.billing-tenants.import') }}" enctype="multipart/form-data" class="mt-3 flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    @csrf
                    <input type="hidden" name="_form" value="import">
                    <input
                        type="file"
                        name="csv_file"
                        aria-label="File CSV tenant billing"
                        accept=".csv,.txt"
                        required
                        class="gn-input flex-1 py-1.5 text-xs file:mr-3 file:rounded file:border-0 file:bg-[#F4F4F5] file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-[#18181B]">
                    <button type="submit" class="gn-btn gn-btn-primary shrink-0">
                        Unggah &amp; impor tenant
                    </button>
                </form>
            </div>
        </section>

        {{-- Two-Pane Layout --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)] xl:items-start">
            {{-- Create Form --}}
            <section class="gn-panel overflow-hidden">
                <div class="gn-panel-head">
                    <h2 class="text-[13px] font-semibold text-[#18181B]">Tambah tenant billing</h2>
                </div>

                <form method="POST" action="{{ route('admin.billing-tenants.store') }}" class="space-y-3.5 p-4">
                    @csrf
                    <input type="hidden" name="_form" value="create">
                    <div>
                        <label for="tenant_code" class="gn-label">Kode tenant (subdomain)</label>
                        <input
                            id="tenant_code"
                            type="text"
                            name="code"
                            required
                            placeholder="bill2-gmi.gayuh.net.id"
                            class="gn-input mt-1 font-mono">
                    </div>

                    <div>
                        <label for="tenant_name" class="gn-label">Nama label billing</label>
                        <input
                            id="tenant_name"
                            type="text"
                            name="name"
                            required
                            placeholder="Billing GMI"
                            class="gn-input mt-1">
                    </div>

                    <div>
                        <label for="tenant_base_url" class="gn-label">Base URL HTTPS</label>
                        <input
                            id="tenant_base_url"
                            type="url"
                            name="base_url"
                            required
                            placeholder="https://bill2-gmi.gayuh.net.id"
                            class="gn-input mt-1 font-mono">
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="tenant_endpoint_path" class="gn-label">Endpoint insert</label>
                            <input
                                id="tenant_endpoint_path"
                                type="text"
                                name="endpoint_path"
                                value="/api/psb/customers"
                                required
                                class="gn-input mt-1 font-mono text-xs">
                        </div>
                        <div>
                            <label for="tenant_health_path" class="gn-label">Endpoint health</label>
                            <input
                                id="tenant_health_path"
                                type="text"
                                name="health_path"
                                value="/api/psb/health"
                                required
                                class="gn-input mt-1 font-mono text-xs">
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2.5">
                        <div class="col-span-2">
                            <label for="tenant_api_secret" class="gn-label">API secret HMAC</label>
                            <input
                                id="tenant_api_secret"
                                type="password"
                                name="api_secret"
                                required
                                minlength="16"
                                autocomplete="new-password"
                                placeholder="Min. 16 karakter (64-hex)"
                                class="gn-input mt-1 font-mono">
                        </div>
                        <div>
                            <label for="tenant_timeout" class="gn-label">Timeout (dtk)</label>
                            <input
                                id="tenant_timeout"
                                type="number"
                                name="timeout_seconds"
                                min="3"
                                max="60"
                                value="10"
                                required
                                class="gn-input mt-1 font-mono tabular-nums">
                        </div>
                    </div>

                    <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                        <label for="create_tenant_active" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                            <input
                                id="create_tenant_active"
                                type="checkbox"
                                name="is_active"
                                value="1"
                                checked
                                class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                            <span>Aktifkan sinkronisasi ke tenant ini</span>
                        </label>
                    </div>

                    <button type="submit" class="gn-btn gn-btn-primary w-full">
                        <x-gn-icon name="plus" class="h-4 w-4" />
                        <span>Simpan tenant billing</span>
                    </button>
                </form>
            </section>

            {{-- Filter & Tenant List --}}
            <div class="min-w-0 space-y-4">
                <form method="GET" action="{{ route('admin.billing-tenants.index') }}" class="gn-panel p-3.5">
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                        <div class="relative min-w-0 flex-1">
                            <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-ink-muted">
                                <x-gn-icon name="search" class="h-[15px] w-[15px]" />
                            </span>
                            <input
                                type="text"
                                name="q"
                                aria-label="Cari tenant billing"
                                value="{{ $filters['q'] }}"
                                placeholder="Cari kode subdomain, nama billing, atau URL..."
                                class="gn-input pl-8">
                        </div>

                        <div class="sm:w-44">
                            <select name="status" aria-label="Filter status tenant" class="gn-select">
                                <option value="">Semua Status</option>
                                <option value="active" @selected($currentStatus === 'active')>Aktif</option>
                                <option value="inactive" @selected($currentStatus === 'inactive')>Nonaktif</option>
                                <option value="healthy" @selected($currentStatus === 'healthy')>Healthy</option>
                                <option value="unhealthy" @selected($currentStatus === 'unhealthy')>Unhealthy</option>
                            </select>
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="submit" class="gn-btn gn-btn-primary flex-1 sm:flex-none">Saring</button>
                            @if ($hasActiveFilter)
                                <a href="{{ route('admin.billing-tenants.index') }}" class="gn-btn gn-btn-ghost">Reset</a>
                            @endif
                        </div>
                    </div>
                </form>

                <section class="gn-panel overflow-hidden">
                    <div class="gn-panel-head">
                        <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar tenant billing</h2>
                        <span class="text-xs tabular-nums text-ink-muted">
                            @if ($tenants->total() > 0)
                                Menampilkan {{ $tenants->firstItem() }}–{{ $tenants->lastItem() }} dari {{ $tenants->total() }} tenant
                            @else
                                0 tenant
                            @endif
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="gn-table gn-table-responsive">
                            <thead>
                                <tr>
                                    <th scope="col">Tenant &amp; URL</th>
                                    <th scope="col">Secret &amp; rule</th>
                                    <th scope="col">Status health</th>
                                    <th scope="col" class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($tenants as $tenant)
                                    <tr>
                                        <td data-label="Tenant & URL" class="min-w-0 max-w-[300px]">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-medium text-[#18181B]">{{ $tenant->name }}</span>
                                                @if (! $tenant->is_active)
                                                    <span class="gn-chip gn-chip-danger font-mono text-[11px]">Nonaktif</span>
                                                @endif
                                            </div>
                                            <div class="mt-0.5 break-all font-mono text-xs font-medium text-[#393681]">{{ $tenant->code }}</div>
                                            <div class="mt-0.5 break-all font-mono text-xs text-ink-muted">{{ $tenant->base_url }}{{ $tenant->endpoint_path }}</div>
                                        </td>

                                        <td data-label="Secret & rule" class="whitespace-nowrap">
                                            <div class="font-mono text-xs font-medium text-[#18181B]">{{ $tenant->maskedSecret() }}</div>
                                            <div class="mt-0.5 text-xs tabular-nums text-ink-muted">
                                                {{ $tenant->routing_rules_count }} rule &middot; {{ $tenant->psb_orders_count }} order
                                            </div>
                                        </td>

                                        <td data-label="Status health" class="min-w-0 max-w-[240px]">
                                            @if ($tenant->last_health_status === 'healthy')
                                                <x-gn-status status="success" label="Healthy" class="text-xs" />
                                            @elseif ($tenant->last_health_status === 'unhealthy')
                                                <x-gn-status status="failed" label="Unhealthy" class="text-xs" />
                                            @else
                                                <x-gn-status status="unmatched" label="Belum dicek" class="text-xs" />
                                            @endif
                                            @if ($tenant->last_health_message)
                                                <div class="mt-1 break-words text-xs text-[#52525B]">{{ $tenant->last_health_message }}</div>
                                            @endif
                                            @if ($tenant->last_health_check_at)
                                                <div class="mt-0.5 font-mono text-[11px] tabular-nums text-ink-muted">{{ $tenant->last_health_check_at->format('d/m H:i') }}</div>
                                            @endif
                                        </td>

                                        <td class="gn-cell-actions whitespace-nowrap text-right">
                                            <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                                <x-noc.connection-test
                                                    :action="route('admin.billing-tenants.test-connection', $tenant)"
                                                    label="Tes Koneksi"
                                                    :target="$tenant->code" />
                                                <button
                                                    type="button"
                                                    data-opens-form="edit-{{ $tenant->id }}"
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
                                                    class="gn-btn gn-btn-secondary gn-btn-sm">
                                                    Edit
                                                </button>
                                                <form
                                                    method="POST"
                                                    action="{{ route('admin.billing-tenants.destroy', $tenant) }}"
                                                    class="inline-flex"
                                                    data-confirm="Hapus tenant billing {{ $tenant->code }}?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="gn-btn gn-btn-danger gn-btn-sm">
                                                        Hapus
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr class="gn-empty-row">
                                        <td colspan="4" class="px-6 py-12 text-center">
                                            <div class="text-sm font-medium text-[#18181B]">Belum ada tenant billing terdaftar</div>
                                            <p class="mt-1 text-[13px] text-ink-muted">
                                                Tambahkan manual lewat formulir di samping atau gunakan tombol Import CSV massal.
                                            </p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($tenants->hasPages())
                        <div class="gn-pagination">
                            {{ $tenants->links() }}
                        </div>
                    @endif
                </section>
            </div>
        </div>
    </div>

    {{-- Edit Tenant Modal --}}
    <div
        x-show="editingTenant !== null"
        x-cloak
        x-trap.inert.noscroll="editingTenant !== null"
        @keydown.escape.window="editingTenant = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-tenant-modal-title">
        <template x-if="editingTenant">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="edit-tenant-modal-title" class="truncate text-sm font-semibold text-[#18181B]" x-text="'Edit tenant: ' + editingTenant.code"></h3>
                    <button
                        type="button"
                        @click="editingTenant = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 shrink-0 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form method="POST" :action="'/admin/billing-tenants/' + editingTenant.id" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" :value="'edit-' + editingTenant.id">
                    <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                        <div>
                            <label for="edit_tenant_code" class="gn-label">Kode tenant</label>
                            <input
                                id="edit_tenant_code"
                                type="text"
                                name="code"
                                x-model="editingTenant.code"
                                required
                                class="gn-input mt-1 font-mono">
                        </div>

                        <div>
                            <label for="edit_tenant_name" class="gn-label">Nama billing</label>
                            <input
                                id="edit_tenant_name"
                                type="text"
                                name="name"
                                x-model="editingTenant.name"
                                required
                                class="gn-input mt-1">
                        </div>

                        <div>
                            <label for="edit_tenant_base_url" class="gn-label">Base URL</label>
                            <input
                                id="edit_tenant_base_url"
                                type="url"
                                name="base_url"
                                x-model="editingTenant.base_url"
                                required
                                class="gn-input mt-1 font-mono">
                        </div>

                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label for="edit_endpoint_path" class="gn-label">Endpoint insert</label>
                                <input
                                    id="edit_endpoint_path"
                                    type="text"
                                    name="endpoint_path"
                                    x-model="editingTenant.endpoint_path"
                                    required
                                    class="gn-input mt-1 font-mono text-xs">
                            </div>
                            <div>
                                <label for="edit_health_path" class="gn-label">Endpoint health</label>
                                <input
                                    id="edit_health_path"
                                    type="text"
                                    name="health_path"
                                    x-model="editingTenant.health_path"
                                    required
                                    class="gn-input mt-1 font-mono text-xs">
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2.5">
                            <div class="col-span-2">
                                <label for="edit_api_secret" class="gn-label">API secret baru (opsional)</label>
                                <input
                                    id="edit_api_secret"
                                    type="password"
                                    name="api_secret"
                                    autocomplete="new-password"
                                    placeholder="Kosongkan agar tidak berubah"
                                    class="gn-input mt-1 font-mono">
                            </div>
                            <div>
                                <label for="edit_timeout" class="gn-label">Timeout</label>
                                <input
                                    id="edit_timeout"
                                    type="number"
                                    name="timeout_seconds"
                                    min="3"
                                    max="60"
                                    x-model="editingTenant.timeout_seconds"
                                    required
                                    class="gn-input mt-1 font-mono tabular-nums">
                            </div>
                        </div>

                        <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                            <label for="edit_tenant_active" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                                <input
                                    id="edit_tenant_active"
                                    type="checkbox"
                                    name="is_active"
                                    value="1"
                                    x-model="editingTenant.is_active"
                                    class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                                <span>Tenant aktif</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                        <button type="button" @click="editingTenant = null" class="gn-btn gn-btn-secondary">
                            Batal
                        </button>
                        <button type="submit" class="gn-btn gn-btn-primary">
                            Simpan perubahan
                        </button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</div>
@endsection
