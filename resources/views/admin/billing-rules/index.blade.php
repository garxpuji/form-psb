@extends('layouts.admin', ['title' => 'Routing Billing Tenant'])

@section('content')
<div class="gn-page" x-data="{ editingRule: null, showImport: false }">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Integrasi" icon="git-branch" title="Routing Billing Tenant">
                    Pemetaan tenant billing CI3 berdasarkan Sales, Router provisioning, Paket, Status ODP, dan Prefix ODP. Prioritas lebih kecil dievaluasi lebih dulu.
                </x-noc.page-heading>

                <div class="gn-page-head-actions">
                    <a href="{{ route('admin.billing-tenants.index') }}" class="gn-btn gn-btn-hero-secondary">
                        <span>Kelola tenant ({{ $tenants->count() }})</span>
                    </a>
                    <button
                        type="button"
                        @click="showImport = !showImport"
                        data-opens-form="import"
                        :aria-expanded="showImport"
                        class="gn-btn gn-btn-hero-primary">
                        <x-gn-icon name="plus" class="h-4 w-4" />
                        <span>Import CSV rule</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="space-y-4">
        {{-- Collapsible CSV Rule Import --}}
        <section x-show="showImport" x-cloak class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Import massal rule routing dari CSV</h2>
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
                    Header CSV: <code class="rounded bg-[#F4F4F5] px-1.5 py-0.5 font-mono text-[#18181B]">tenant_code,sales_code,router_name,paket_name,odp_status,odp_prefix,priority,is_active,notes</code>.
                    Gunakan <code class="rounded bg-[#F4F4F5] px-1 py-0.5 font-mono text-[#18181B]">TANPA_SALES</code> untuk non-sales, atau kosongkan untuk wildcard semua sales/router/paket.
                </p>
                <form method="POST" action="{{ route('admin.billing-rules.import') }}" enctype="multipart/form-data" class="mt-3 flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    @csrf
                    <input type="hidden" name="_form" value="import">
                    <input
                        type="file"
                        name="csv_file"
                        aria-label="File CSV rule billing"
                        accept=".csv,.txt"
                        required
                        class="gn-input flex-1 py-1.5 text-xs file:mr-3 file:rounded file:border-0 file:bg-[#F4F4F5] file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-[#18181B]">
                    <button type="submit" class="gn-btn gn-btn-primary shrink-0">
                        Unggah &amp; impor rule
                    </button>
                </form>
            </div>
        </section>

        {{-- Routing Simulator --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <div>
                    <h2 class="text-[13px] font-semibold text-[#18181B]">Simulator routing billing</h2>
                    <p class="mt-0.5 text-xs text-ink-muted">
                        Uji kombinasi Sales, Router, Paket, Status ODP, dan nama/kode ODP untuk memastikan tenant tujuan tepat sebelum live.
                    </p>
                </div>
            </div>

            <div class="p-4">
                <form method="GET" action="{{ route('admin.billing-rules.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                    <input type="hidden" name="simulate" value="1">
                    <div class="lg:col-span-2">
                        <label for="sim_sales" class="gn-label">Sales</label>
                        <div class="mt-1">
                            <select id="sim_sales" name="sim_sales" class="gn-select">
                                <option value="tanpa_sales" @selected(($simulation['inputs']['sim_sales'] ?? '') === 'tanpa_sales')>Tanpa Sales (Kantor)</option>
                                @foreach ($salesList as $sale)
                                    <option value="{{ $sale->id }}" @selected(($simulation['inputs']['sim_sales'] ?? '') === (string) $sale->id)>
                                        {{ $sale->kode_sales_ip }} - {{ $sale->nama_sales }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="lg:col-span-2">
                        <label for="sim_router_id" class="gn-label">Router provisioning</label>
                        <div class="mt-1">
                            <select id="sim_router_id" name="sim_router_id" class="gn-select">
                                <option value="">Tidak Ditentukan</option>
                                @foreach ($routers as $router)
                                    <option value="{{ $router->id }}" @selected(($simulation['inputs']['sim_router_id'] ?? '') === (string) $router->id)>
                                        {{ $router->nama_router }} ({{ $router->is_pppoe_server ? 'PPPoE' : 'IP' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="lg:col-span-2">
                        <label for="sim_paket_id" class="gn-label">Paket</label>
                        <div class="mt-1">
                            <select id="sim_paket_id" name="sim_paket_id" class="gn-select">
                                <option value="">Tidak Ditentukan</option>
                                @foreach ($pakets as $paket)
                                    <option value="{{ $paket->id }}" @selected(($simulation['inputs']['sim_paket_id'] ?? '') === (string) $paket->id)>{{ $paket->nama_paket }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="lg:col-span-2">
                        <label for="sim_odp_status" class="gn-label">Status ODP</label>
                        <div class="mt-1">
                            <select id="sim_odp_status" name="sim_odp_status" class="gn-select">
                                <option value="upgrade" @selected(($simulation['inputs']['sim_odp_status'] ?? '') === 'upgrade')>Upgrade (PPPoE)</option>
                                <option value="belum_upgrade" @selected(($simulation['inputs']['sim_odp_status'] ?? 'belum_upgrade') === 'belum_upgrade')>Belum Upgrade (Static)</option>
                            </select>
                        </div>
                    </div>

                    <div class="lg:col-span-2">
                        <label for="sim_odp_name" class="gn-label">Nama / kode ODP</label>
                        <input
                            id="sim_odp_name"
                            type="text"
                            name="sim_odp_name"
                            value="{{ $simulation['inputs']['sim_odp_name'] ?? '' }}"
                            placeholder="Opsional, mis. SKM-01"
                            class="gn-input mt-1 font-mono">
                    </div>

                    <div class="lg:col-span-2">
                        <button type="submit" class="gn-btn gn-btn-primary w-full">
                            Uji routing
                        </button>
                    </div>
                </form>

                @if ($simulation !== null)
                    @if ($simulation['matched'] !== null)
                        <div class="mt-3.5 rounded-md border border-[#BBF7D0] bg-[#F0FDF4] px-3.5 py-3 text-[13px] text-[#15803D]" role="status">
                            <div class="font-semibold">
                                Cocok ke tenant: {{ $simulation['matched']->tenant->name }}
                                (<span class="font-mono">{{ $simulation['matched']->tenant->code }}</span>)
                            </div>
                            <div class="mt-0.5 text-xs">
                                Rule #{{ $simulation['matched']->id }} &middot; Prioritas {{ $simulation['matched']->priority }} &middot; Skor spesifisitas {{ $simulation['matched']->specificityScore() }}
                                @if ($simulation['matched']->notes)
                                    &middot; {{ $simulation['matched']->notes }}
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="mt-3.5 rounded-md border border-[#FDE68A] bg-[#FEFCE8] px-3.5 py-3 text-[13px] font-medium text-[#A16207]" role="status">
                            Tidak ada rule routing aktif yang cocok dengan kombinasi tersebut (order akan berstatus UNMATCHED).
                        </div>
                    @endif
                @endif
            </div>
        </section>

        {{-- Two-Pane Layout --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)] xl:items-start">
            {{-- Create Rule Form --}}
            <section class="gn-panel overflow-hidden">
                <div class="gn-panel-head">
                    <h2 class="text-[13px] font-semibold text-[#18181B]">Tambah rule routing</h2>
                </div>

                <form method="POST" action="{{ route('admin.billing-rules.store') }}" class="space-y-3.5 p-4">
                    @csrf
                    <input type="hidden" name="_form" value="create">
                    <div>
                        <label for="rule_tenant_id" class="gn-label">Tenant billing tujuan</label>
                        <div class="mt-1">
                            <select id="rule_tenant_id" name="billing_tenant_id" required class="gn-select">
                                <option value="">Pilih tenant billing</option>
                                @foreach ($tenants as $tenant)
                                    <option value="{{ $tenant->id }}">{{ $tenant->code }} ({{ $tenant->name }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="rule_sales_selector" class="gn-label">Filter sales</label>
                        <div class="mt-1">
                            <select id="rule_sales_selector" name="sales_selector" class="gn-select">
                                <option value="any">Semua Sales (Wildcard)</option>
                                <option value="tanpa_sales">Khusus Tanpa Sales (Kantor)</option>
                                @foreach ($salesList as $sale)
                                    <option value="{{ $sale->id }}">{{ $sale->kode_sales_ip }} - {{ $sale->nama_sales }} (PPPoE {{ $sale->kode_sales_pppoe }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="rule_router_id" class="gn-label">Filter router</label>
                        <div class="mt-1">
                            <select id="rule_router_id" name="router_id" class="gn-select">
                                <option value="">Semua Router (Wildcard)</option>
                                @foreach ($routers as $router)
                                    <option value="{{ $router->id }}">{{ $router->nama_router }} ({{ $router->is_pppoe_server ? 'PPPoE Server' : $router->ip_host }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="rule_paket_id" class="gn-label">Filter paket</label>
                        <div class="mt-1">
                            <select id="rule_paket_id" name="paket_id" class="gn-select">
                                <option value="">Semua Paket (Wildcard)</option>
                                @foreach ($pakets as $paket)
                                    <option value="{{ $paket->id }}">{{ $paket->nama_paket }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="rule_odp_status" class="gn-label">Status ODP</label>
                            <div class="mt-1">
                                <select id="rule_odp_status" name="odp_status" required class="gn-select">
                                    <option value="any">Semua Status</option>
                                    <option value="upgrade">Upgrade (PPPoE)</option>
                                    <option value="belum_upgrade">Belum Upgrade (Static)</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label for="rule_priority" class="gn-label">Prioritas</label>
                            <input
                                id="rule_priority"
                                type="number"
                                name="priority"
                                min="1"
                                max="9999"
                                value="100"
                                required
                                class="gn-input mt-1 font-mono tabular-nums">
                        </div>
                    </div>

                    <div>
                        <label for="rule_odp_prefix" class="gn-label">Prefix nama / kode ODP (opsional)</label>
                        <input
                            id="rule_odp_prefix"
                            type="text"
                            name="odp_prefix"
                            placeholder="Contoh: SKM atau U15"
                            class="gn-input mt-1 font-mono">
                    </div>

                    <div>
                        <label for="rule_notes" class="gn-label">Catatan (opsional)</label>
                        <input
                            id="rule_notes"
                            type="text"
                            name="notes"
                            placeholder="Contoh: Khusus ODP PPPoE mitra GMI"
                            class="gn-input mt-1">
                    </div>

                    <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                        <label for="create_rule_active" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                            <input
                                id="create_rule_active"
                                type="checkbox"
                                name="is_active"
                                value="1"
                                checked
                                class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                            <span>Rule aktif</span>
                        </label>
                    </div>

                    <button type="submit" class="gn-btn gn-btn-primary w-full">
                        <x-gn-icon name="plus" class="h-4 w-4" />
                        <span>Simpan rule routing</span>
                    </button>
                </form>
            </section>

            {{-- Filter & Rules List --}}
            <div class="min-w-0 space-y-4">
                <form method="GET" action="{{ route('admin.billing-rules.index') }}" class="gn-panel p-3.5">
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1">
                            <select name="billing_tenant_id" aria-label="Saring rule berdasarkan tenant" class="gn-select">
                                <option value="">Tampilkan Semua Tenant ({{ $rules->total() }} rule)</option>
                                @foreach ($tenants as $tenant)
                                    <option value="{{ $tenant->id }}" @selected($tenantFilter === (string) $tenant->id)>{{ $tenant->code }} - {{ $tenant->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="submit" class="gn-btn gn-btn-primary flex-1 sm:flex-none">Saring tenant</button>
                            @if ($tenantFilter !== '')
                                <a href="{{ route('admin.billing-rules.index') }}" class="gn-btn gn-btn-ghost">Reset</a>
                            @endif
                        </div>
                    </div>
                </form>

                <section class="gn-panel overflow-hidden">
                    <div class="gn-panel-head">
                        <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar rule routing</h2>
                        <span class="text-xs tabular-nums text-ink-muted">
                            @if ($rules->total() > 0)
                                Menampilkan {{ $rules->firstItem() }}–{{ $rules->lastItem() }} dari {{ $rules->total() }} rule
                            @else
                                0 rule
                            @endif
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="gn-table gn-table-responsive">
                            <thead>
                                <tr>
                                    <th scope="col">Prio</th>
                                    <th scope="col">Tenant tujuan</th>
                                    <th scope="col">Sales, router &amp; paket</th>
                                    <th scope="col">Status ODP &amp; prefix</th>
                                    <th scope="col" class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rules as $rule)
                                    <tr>
                                        <td data-label="Prio" class="whitespace-nowrap font-mono text-xs tabular-nums">
                                            <div class="font-semibold text-[#18181B]">{{ $rule->priority }}</div>
                                            @if (! $rule->is_active)
                                                <span class="gn-chip gn-chip-danger mt-1 text-[11px]">Off</span>
                                            @endif
                                        </td>

                                        <td data-label="Tenant tujuan" class="min-w-0 max-w-[240px]">
                                            <div class="font-medium text-[#18181B]">{{ $rule->tenant?->name ?? '-' }}</div>
                                            <div class="mt-0.5 break-all font-mono text-xs font-medium text-[#393681]">{{ $rule->tenant?->code ?? '-' }}</div>
                                            @if ($rule->notes)
                                                <div class="mt-0.5 break-words text-xs text-ink-muted">{{ $rule->notes }}</div>
                                            @endif
                                        </td>

                                        <td data-label="Sales, router & paket" class="text-xs">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-ink-muted">Sales:</span>
                                                @if ($rule->match_tanpa_sales)
                                                    <span class="gn-chip gn-chip-warning font-mono text-[11px]">TANPA SALES</span>
                                                @elseif ($rule->sales)
                                                    <span class="gn-chip gn-chip-brand font-mono text-[11px]">{{ $rule->sales->kode_sales_ip }}</span>
                                                    <span class="text-[#52525B]">{{ $rule->sales->nama_sales }}</span>
                                                @else
                                                    <span class="font-medium text-[#52525B]">Semua sales</span>
                                                @endif
                                            </div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                <span class="text-ink-muted">Router:</span>
                                                @if ($rule->router)
                                                    <span class="font-mono font-medium text-[#18181B]">{{ $rule->router->nama_router }}</span>
                                                @else
                                                    <span class="font-medium text-[#52525B]">Semua router</span>
                                                @endif
                                            </div>
                                            @if ($rule->paket)
                                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                    <span class="text-ink-muted">Paket:</span>
                                                    <span class="gn-chip gn-chip-success font-mono text-[11px]">{{ $rule->paket->nama_paket }}</span>
                                                </div>
                                            @endif
                                        </td>

                                        <td data-label="Status ODP & prefix" class="whitespace-nowrap">
                                            @if ($rule->odp_status === 'upgrade')
                                                <span class="gn-chip gn-chip-brand font-mono">Upgrade (PPPoE)</span>
                                            @elseif ($rule->odp_status === 'belum_upgrade')
                                                <span class="gn-chip gn-chip-warning font-mono">Belum (Static)</span>
                                            @else
                                                <span class="gn-chip font-mono">Semua ODP</span>
                                            @endif
                                            @if ($rule->odp_prefix)
                                                <div class="mt-1 font-mono text-xs font-medium text-[#393681]">Prefix: {{ $rule->odp_prefix }}*</div>
                                            @endif
                                        </td>

                                        <td class="gn-cell-actions whitespace-nowrap text-right">
                                            <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                                <button
                                                    type="button"
                                                    data-opens-form="edit-{{ $rule->id }}"
                                                    @click="editingRule = @js([
                                                        'id' => $rule->id,
                                                        'billing_tenant_id' => $rule->billing_tenant_id,
                                                        'sales_selector' => $rule->match_tanpa_sales ? 'tanpa_sales' : ($rule->sales_id !== null ? (string) $rule->sales_id : 'any'),
                                                        'router_id' => $rule->router_id !== null ? (string) $rule->router_id : '',
                                                        'paket_id' => $rule->paket_id !== null ? (string) $rule->paket_id : '',
                                                        'odp_status' => $rule->odp_status,
                                                        'odp_prefix' => $rule->odp_prefix ?? '',
                                                        'priority' => $rule->priority,
                                                        'is_active' => $rule->is_active,
                                                        'notes' => $rule->notes ?? '',
                                                    ])"
                                                    class="gn-btn gn-btn-secondary gn-btn-sm">
                                                    Edit
                                                </button>
                                                <form
                                                    method="POST"
                                                    action="{{ route('admin.billing-rules.destroy', $rule) }}"
                                                    class="inline-flex"
                                                    data-confirm="Hapus rule routing #{{ $rule->id }}?">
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
                                        <td colspan="5" class="px-6 py-12 text-center">
                                            <div class="text-sm font-medium text-[#18181B]">Belum ada rule routing billing</div>
                                            <p class="mt-1 text-[13px] text-ink-muted">
                                                Tambahkan rule lewat formulir di samping atau gunakan Import CSV rule.
                                            </p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($rules->hasPages())
                        <div class="gn-pagination">
                            {{ $rules->links() }}
                        </div>
                    @endif
                </section>
            </div>
        </div>
    </div>

    {{-- Edit Rule Modal --}}
    <div
        x-show="editingRule !== null"
        x-cloak
        x-trap.inert.noscroll="editingRule !== null"
        @keydown.escape.window="editingRule = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-rule-modal-title">
        <template x-if="editingRule">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="edit-rule-modal-title" class="text-sm font-semibold text-[#18181B]" x-text="'Edit rule #' + editingRule.id"></h3>
                    <button
                        type="button"
                        @click="editingRule = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form method="POST" :action="'/admin/billing-rules/' + editingRule.id" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" :value="'edit-' + editingRule.id">
                    <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                        <div>
                            <label for="edit_rule_tenant" class="gn-label">Tenant tujuan</label>
                            <select
                                id="edit_rule_tenant"
                                name="billing_tenant_id"
                                x-model="editingRule.billing_tenant_id"
                                required
                                class="gn-select mt-1">
                                @foreach ($tenants as $tenant)
                                    <option value="{{ $tenant->id }}">{{ $tenant->code }} ({{ $tenant->name }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="edit_rule_sales" class="gn-label">Sales</label>
                            <select
                                id="edit_rule_sales"
                                name="sales_selector"
                                x-model="editingRule.sales_selector"
                                class="gn-select mt-1">
                                <option value="any">Semua Sales (Wildcard)</option>
                                <option value="tanpa_sales">Khusus Tanpa Sales (Kantor)</option>
                                @foreach ($salesList as $sale)
                                    <option value="{{ $sale->id }}">{{ $sale->kode_sales_ip }} - {{ $sale->nama_sales }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="edit_rule_router" class="gn-label">Router</label>
                            <select
                                id="edit_rule_router"
                                name="router_id"
                                x-model="editingRule.router_id"
                                class="gn-select mt-1">
                                <option value="">Semua Router (Wildcard)</option>
                                @foreach ($routers as $router)
                                    <option value="{{ $router->id }}">{{ $router->nama_router }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="edit_rule_paket" class="gn-label">Paket</label>
                            <select
                                id="edit_rule_paket"
                                name="paket_id"
                                x-model="editingRule.paket_id"
                                class="gn-select mt-1">
                                <option value="">Semua Paket (Wildcard)</option>
                                @foreach ($pakets as $paket)
                                    <option value="{{ $paket->id }}">{{ $paket->nama_paket }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label for="edit_rule_odp_status" class="gn-label">Status ODP</label>
                                <select
                                    id="edit_rule_odp_status"
                                    name="odp_status"
                                    x-model="editingRule.odp_status"
                                    required
                                    class="gn-select mt-1">
                                    <option value="any">Semua Status</option>
                                    <option value="upgrade">Upgrade (PPPoE)</option>
                                    <option value="belum_upgrade">Belum Upgrade (Static)</option>
                                </select>
                            </div>
                            <div>
                                <label for="edit_rule_priority" class="gn-label">Prioritas</label>
                                <input
                                    id="edit_rule_priority"
                                    type="number"
                                    name="priority"
                                    min="1"
                                    max="9999"
                                    x-model="editingRule.priority"
                                    required
                                    class="gn-input mt-1 font-mono tabular-nums">
                            </div>
                        </div>

                        <div>
                            <label for="edit_rule_prefix" class="gn-label">Prefix ODP</label>
                            <input
                                id="edit_rule_prefix"
                                type="text"
                                name="odp_prefix"
                                x-model="editingRule.odp_prefix"
                                class="gn-input mt-1 font-mono">
                        </div>

                        <div>
                            <label for="edit_rule_notes" class="gn-label">Catatan</label>
                            <input
                                id="edit_rule_notes"
                                type="text"
                                name="notes"
                                x-model="editingRule.notes"
                                class="gn-input mt-1">
                        </div>

                        <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                            <label for="edit_rule_active" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                                <input
                                    id="edit_rule_active"
                                    type="checkbox"
                                    name="is_active"
                                    value="1"
                                    x-model="editingRule.is_active"
                                    class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                                <span>Rule aktif</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                        <button type="button" @click="editingRule = null" class="gn-btn gn-btn-secondary">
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
