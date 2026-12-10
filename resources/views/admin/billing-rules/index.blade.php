@extends('layouts.admin', ['title' => 'Routing Billing Tenant'])

@section('content')
<div class="space-y-4 sm:space-y-5" x-data="{ editingRule: null, showImport: false }">
    <div class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5">
        <div class="flex flex-col justify-between gap-4 xl:flex-row xl:items-center">
            <div>
                <h1 class="text-[clamp(1.125rem,2vw,1.35rem)] font-extrabold text-[#06233B]">Routing Billing Tenant (Sales + Router + ODP)</h1>
                <p class="mt-0.5 text-xs font-medium text-[#2C5270]">
                    Menentukan tenant billing CI3 tujuan berdasarkan kombinasi Sales, Router provisioning, Status ODP (Upgrade/Belum), dan opsional Prefix ODP. Prioritas angka lebih kecil dievaluasi lebih dulu.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('admin.billing-tenants.index') }}"
                    class="inline-flex min-h-[44px] items-center rounded-xl border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-3.5 py-2 text-xs font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                    Kelola Tenant ({{ $tenants->count() }})
                </a>
                <button
                    type="button"
                    @click="showImport = !showImport"
                    class="inline-flex min-h-[44px] items-center rounded-xl bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">
                    Import CSV Rule
                </button>
            </div>
        </div>

        <div x-show="showImport" x-cloak class="mt-4 rounded-xl border-[1.5px] border-[#7FA6C9] bg-[#EDF5FC] p-4">
            <h2 class="text-sm font-extrabold text-[#06233B]">Import Massal Rule Routing dari CSV</h2>
            <p class="mt-1 text-xs text-[#2C5270]">
                Header CSV: <code class="rounded bg-white px-1.5 py-0.5 font-mono text-[#06233B]">tenant_code,sales_code,router_name,odp_status,odp_prefix,priority,is_active,notes</code>.
                Gunakan <code class="rounded bg-white px-1 font-mono">TANPA_SALES</code> untuk non-sales, atau kosongkan untuk wildcard semua sales/router.
            </p>
            <form method="POST" action="{{ route('admin.billing-rules.import') }}" enctype="multipart/form-data" class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center">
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
                    Unggah &amp; Impor Rule
                </button>
            </form>
        </div>
    </div>

    <div class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5">
        <h2 class="text-sm font-extrabold text-[#06233B]">Simulator Routing Billing</h2>
        <p class="mt-0.5 text-xs text-[#2C5270]">Uji kombinasi Sales, Router, Status ODP, dan nama/kode ODP untuk memastikan tenant billing tujuan sudah tepat sebelum live.</p>

        <form method="GET" action="{{ route('admin.billing-rules.index') }}" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
            <input type="hidden" name="simulate" value="1">
            <div class="lg:col-span-3">
                <label for="sim_sales" class="block text-xs font-bold uppercase text-[#06233B]">Sales</label>
                <select id="sim_sales" name="sim_sales" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                    <option value="tanpa_sales" @selected(($simulation['inputs']['sim_sales'] ?? '') === 'tanpa_sales')>Tanpa Sales (Kantor)</option>
                    @foreach ($salesList as $sale)
                        <option value="{{ $sale->id }}" @selected(($simulation['inputs']['sim_sales'] ?? '') === (string) $sale->id)>
                            {{ $sale->kode_sales_ip }} - {{ $sale->nama_sales }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-3">
                <label for="sim_router_id" class="block text-xs font-bold uppercase text-[#06233B]">Router Provisioning</label>
                <select id="sim_router_id" name="sim_router_id" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                    <option value="">Tidak Ditentukan</option>
                    @foreach ($routers as $router)
                        <option value="{{ $router->id }}" @selected(($simulation['inputs']['sim_router_id'] ?? '') === (string) $router->id)>
                            {{ $router->nama_router }} ({{ $router->is_pppoe_server ? 'PPPoE' : 'IP' }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label for="sim_odp_status" class="block text-xs font-bold uppercase text-[#06233B]">Status ODP</label>
                <select id="sim_odp_status" name="sim_odp_status" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                    <option value="upgrade" @selected(($simulation['inputs']['sim_odp_status'] ?? '') === 'upgrade')>Upgrade (PPPoE)</option>
                    <option value="belum_upgrade" @selected(($simulation['inputs']['sim_odp_status'] ?? 'belum_upgrade') === 'belum_upgrade')>Belum Upgrade (Static)</option>
                </select>
            </div>
            <div class="lg:col-span-2">
                <label for="sim_odp_name" class="block text-xs font-bold uppercase text-[#06233B]">Nama/Kode ODP</label>
                <input
                    id="sim_odp_name"
                    type="text"
                    name="sim_odp_name"
                    value="{{ $simulation['inputs']['sim_odp_name'] ?? '' }}"
                    placeholder="Opsional, mis. SKM-01"
                    class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-semibold text-[#06233B]">
            </div>
            <div class="flex items-end lg:col-span-2">
                <button type="submit" class="inline-flex min-h-[44px] w-full items-center justify-center rounded-lg bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">
                    Uji Routing
                </button>
            </div>
        </form>

        @if ($simulation !== null)
            @if ($simulation['matched'] !== null)
                <div class="mt-3 rounded-xl border-[1.5px] border-[#059669] bg-[#D1FAE5] px-4 py-3 text-xs text-[#065F46]">
                    <div class="font-extrabold">
                        Cocok ke Tenant: {{ $simulation['matched']->tenant->name }} (<span class="font-mono">{{ $simulation['matched']->tenant->code }}</span>)
                    </div>
                    <div class="mt-0.5 font-medium">
                        Rule #{{ $simulation['matched']->id }} · Prioritas {{ $simulation['matched']->priority }} · Skor Spesifisitas {{ $simulation['matched']->specificityScore() }}
                        @if ($simulation['matched']->notes)
                            · {{ $simulation['matched']->notes }}
                        @endif
                    </div>
                </div>
            @else
                <div class="mt-3 rounded-xl border-[1.5px] border-[#D97706] bg-[#FEF3C7] px-4 py-3 text-xs font-bold text-[#78350F]">
                    Tidak ada rule routing aktif yang cocok dengan kombinasi tersebut (order akan berstatus UNMATCHED).
                </div>
            @endif
        @endif
    </div>

    <div class="grid grid-cols-1 gap-4 sm:gap-5 xl:grid-cols-12 xl:items-start">
        <div class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5 xl:col-span-4">
            <h2 class="text-base font-extrabold text-[#06233B]">Tambah Rule Routing</h2>
            <form method="POST" action="{{ route('admin.billing-rules.store') }}" class="mt-4 space-y-3.5">
                @csrf
                <div>
                    <label for="rule_tenant_id" class="block text-xs font-bold uppercase text-[#06233B]">Tenant Billing Tujuan</label>
                    <select id="rule_tenant_id" name="billing_tenant_id" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                        <option value="">-- Pilih Tenant Billing --</option>
                        @foreach ($tenants as $tenant)
                            <option value="{{ $tenant->id }}">{{ $tenant->code }} ({{ $tenant->name }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="rule_sales_selector" class="block text-xs font-bold uppercase text-[#06233B]">Filter Sales</label>
                    <select id="rule_sales_selector" name="sales_selector" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                        <option value="any">Semua Sales (Wildcard)</option>
                        <option value="tanpa_sales">Khusus Tanpa Sales (Kantor)</option>
                        @foreach ($salesList as $sale)
                            <option value="{{ $sale->id }}">{{ $sale->kode_sales_ip }} - {{ $sale->nama_sales }} (PPPoE {{ $sale->kode_sales_pppoe }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="rule_router_id" class="block text-xs font-bold uppercase text-[#06233B]">Filter Router</label>
                    <select id="rule_router_id" name="router_id" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                        <option value="">Semua Router (Wildcard)</option>
                        @foreach ($routers as $router)
                            <option value="{{ $router->id }}">{{ $router->nama_router }} ({{ $router->is_pppoe_server ? 'PPPoE Server' : $router->ip_host }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="rule_odp_status" class="block text-xs font-bold uppercase text-[#06233B]">Status ODP</label>
                        <select id="rule_odp_status" name="odp_status" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                            <option value="any">Semua Status</option>
                            <option value="upgrade">Upgrade (PPPoE)</option>
                            <option value="belum_upgrade">Belum Upgrade (Static)</option>
                        </select>
                    </div>
                    <div>
                        <label for="rule_priority" class="block text-xs font-bold uppercase text-[#06233B]">Prioritas</label>
                        <input id="rule_priority" type="number" name="priority" min="1" max="9999" value="100" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                    </div>
                </div>

                <div>
                    <label for="rule_odp_prefix" class="block text-xs font-bold uppercase text-[#06233B]">Prefix Nama/Kode ODP (Opsional)</label>
                    <input id="rule_odp_prefix" type="text" name="odp_prefix" placeholder="Contoh: SKM atau U15" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-semibold text-[#06233B]">
                </div>

                <div>
                    <label for="rule_notes" class="block text-xs font-bold uppercase text-[#06233B]">Catatan (Opsional)</label>
                    <input id="rule_notes" type="text" name="notes" placeholder="Contoh: Khusus ODP PPPoE mitra GMI" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                </div>

                <div class="rounded-xl border border-[#4A7396] bg-[#EDF5FC] px-3.5 py-1">
                    <label for="create_rule_active" class="flex min-h-[44px] cursor-pointer items-center gap-3 text-sm font-bold text-[#06233B]">
                        <input id="create_rule_active" type="checkbox" name="is_active" value="1" checked class="h-5 w-5 shrink-0 rounded border-[#4A7396] text-[#005F99]">
                        <span>Rule Aktif</span>
                    </label>
                </div>

                <button type="submit" class="flex min-h-[46px] w-full items-center justify-center rounded-xl bg-[#005F99] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#054A78]">
                    Simpan Rule Routing
                </button>
            </form>
        </div>

        <div class="space-y-4 xl:col-span-8">
            <form method="GET" action="{{ route('admin.billing-rules.index') }}" class="flex flex-col gap-2.5 rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-3.5 shadow-sm sm:flex-row">
                <select name="billing_tenant_id" class="block min-h-[44px] flex-1 rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                    <option value="">Tampilkan Semua Tenant ({{ $rules->total() }} rule)</option>
                    @foreach ($tenants as $tenant)
                        <option value="{{ $tenant->id }}" @selected($tenantFilter === (string) $tenant->id)>{{ $tenant->code }} - {{ $tenant->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="inline-flex min-h-[44px] shrink-0 items-center justify-center rounded-lg bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">Saring Tenant</button>
            </form>

            <div class="overflow-hidden rounded-2xl border-[1.5px] border-[#4A7396] bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[#7FA6C9] text-left text-sm">
                        <thead class="bg-[#072A47] text-xs font-bold uppercase tracking-wider text-white">
                            <tr>
                                <th scope="col" class="px-4 py-3">Prio</th>
                                <th scope="col" class="px-4 py-3">Tenant Tujuan</th>
                                <th scope="col" class="px-4 py-3">Sales &amp; Router</th>
                                <th scope="col" class="px-4 py-3">Status ODP &amp; Prefix</th>
                                <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#7FA6C9] bg-white">
                            @forelse ($rules as $rule)
                                <tr class="align-top hover:bg-[#EDF5FC]/70">
                                    <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">
                                        <div class="font-extrabold text-[#06233B]">{{ $rule->priority }}</div>
                                        @if (! $rule->is_active)
                                            <span class="mt-1 inline-flex rounded border border-[#DC2626] bg-[#FEE2E2] px-1.5 py-0.5 text-[10px] font-bold text-[#991B1B]">OFF</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs">
                                        <div class="font-extrabold text-[#06233B]">{{ $rule->tenant?->name ?? '-' }}</div>
                                        <div class="font-mono font-bold text-[#005F99]">{{ $rule->tenant?->code ?? '-' }}</div>
                                        @if ($rule->notes)
                                            <div class="mt-0.5 text-[11px] text-[#2C5270]">{{ $rule->notes }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs">
                                        <div>
                                            Sales:
                                            @if ($rule->match_tanpa_sales)
                                                <span class="rounded border border-[#D97706] bg-[#FEF3C7] px-1.5 py-0.5 font-mono font-bold text-[#78350F]">TANPA SALES</span>
                                            @elseif ($rule->sales)
                                                <span class="rounded border border-[#0284C7] bg-[#E0F2FE] px-1.5 py-0.5 font-mono font-bold text-[#075985]">{{ $rule->sales->kode_sales_ip }}</span>
                                                <span class="text-[#2C5270]">{{ $rule->sales->nama_sales }}</span>
                                            @else
                                                <span class="font-bold text-[#2C5270]">Semua Sales</span>
                                            @endif
                                        </div>
                                        <div class="mt-1">
                                            Router:
                                            @if ($rule->router)
                                                <span class="font-mono font-bold text-[#06233B]">{{ $rule->router->nama_router }}</span>
                                            @else
                                                <span class="font-bold text-[#2C5270]">Semua Router</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs">
                                        @if ($rule->odp_status === 'upgrade')
                                            <span class="rounded border border-[#0284C7] bg-[#E0F2FE] px-2 py-0.5 font-mono font-bold text-[#075985]">UPGRADE (PPPoE)</span>
                                        @elseif ($rule->odp_status === 'belum_upgrade')
                                            <span class="rounded border border-[#D97706] bg-[#FEF3C7] px-2 py-0.5 font-mono font-bold text-[#78350F]">BELUM (Static)</span>
                                        @else
                                            <span class="rounded border border-[#7FA6C9] bg-[#EDF5FC] px-2 py-0.5 font-mono font-bold text-[#06233B]">SEMUA ODP</span>
                                        @endif
                                        @if ($rule->odp_prefix)
                                            <div class="mt-1 font-mono text-[11px] font-bold text-[#005F99]">Prefix: {{ $rule->odp_prefix }}*</div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-xs">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <button
                                                type="button"
                                                @click="editingRule = @js([
                                                    'id' => $rule->id,
                                                    'billing_tenant_id' => $rule->billing_tenant_id,
                                                    'sales_selector' => $rule->match_tanpa_sales ? 'tanpa_sales' : ($rule->sales_id !== null ? (string) $rule->sales_id : 'any'),
                                                    'router_id' => $rule->router_id !== null ? (string) $rule->router_id : '',
                                                    'odp_status' => $rule->odp_status,
                                                    'odp_prefix' => $rule->odp_prefix ?? '',
                                                    'priority' => $rule->priority,
                                                    'is_active' => $rule->is_active,
                                                    'notes' => $rule->notes ?? '',
                                                ])"
                                                class="inline-flex min-h-[44px] items-center rounded-lg border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-3 py-2 font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                                                Edit
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('admin.billing-rules.destroy', $rule) }}"
                                                class="inline-block"
                                                data-confirm="Hapus rule routing #{{ $rule->id }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex min-h-[44px] items-center rounded-lg border border-[#DC2626] bg-[#FEE2E2] px-3 py-2 font-bold text-[#991B1B] hover:bg-[#FECACA]">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-10 text-center text-sm text-[#2C5270]">
                                        Belum ada rule routing billing. Tambahkan rule melalui formulir di kiri atau Import CSV Rule.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($rules->hasPages())
                    <div class="border-t border-[#7FA6C9] bg-[#EDF5FC] px-4 py-3">
                        {{ $rules->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div
        x-show="editingRule !== null"
        x-cloak
        x-trap.inert.noscroll="editingRule !== null"
        @keydown.escape.window="editingRule = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#06233B]/80 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-rule-modal-title">
        <template x-if="editingRule">
            <div class="w-full max-w-md rounded-2xl border-2 border-[#005F99] bg-white p-5 shadow-2xl sm:p-6">
                <h3 id="edit-rule-modal-title" class="text-base font-extrabold text-[#06233B]" x-text="'Edit Rule #' + editingRule.id"></h3>
                <form method="POST" :action="'/admin/billing-rules/' + editingRule.id" class="mt-4 space-y-3.5">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="edit_rule_tenant" class="block text-xs font-bold uppercase text-[#06233B]">Tenant Tujuan</label>
                        <select id="edit_rule_tenant" name="billing_tenant_id" x-model="editingRule.billing_tenant_id" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                            @foreach ($tenants as $tenant)
                                <option value="{{ $tenant->id }}">{{ $tenant->code }} ({{ $tenant->name }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="edit_rule_sales" class="block text-xs font-bold uppercase text-[#06233B]">Sales</label>
                        <select id="edit_rule_sales" name="sales_selector" x-model="editingRule.sales_selector" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                            <option value="any">Semua Sales (Wildcard)</option>
                            <option value="tanpa_sales">Khusus Tanpa Sales (Kantor)</option>
                            @foreach ($salesList as $sale)
                                <option value="{{ $sale->id }}">{{ $sale->kode_sales_ip }} - {{ $sale->nama_sales }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="edit_rule_router" class="block text-xs font-bold uppercase text-[#06233B]">Router</label>
                        <select id="edit_rule_router" name="router_id" x-model="editingRule.router_id" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                            <option value="">Semua Router (Wildcard)</option>
                            @foreach ($routers as $router)
                                <option value="{{ $router->id }}">{{ $router->nama_router }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="edit_rule_odp_status" class="block text-xs font-bold uppercase text-[#06233B]">Status ODP</label>
                            <select id="edit_rule_odp_status" name="odp_status" x-model="editingRule.odp_status" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                                <option value="any">Semua Status</option>
                                <option value="upgrade">Upgrade (PPPoE)</option>
                                <option value="belum_upgrade">Belum Upgrade (Static)</option>
                            </select>
                        </div>
                        <div>
                            <label for="edit_rule_priority" class="block text-xs font-bold uppercase text-[#06233B]">Prioritas</label>
                            <input id="edit_rule_priority" type="number" name="priority" min="1" max="9999" x-model="editingRule.priority" required class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                        </div>
                    </div>
                    <div>
                        <label for="edit_rule_prefix" class="block text-xs font-bold uppercase text-[#06233B]">Prefix ODP</label>
                        <input id="edit_rule_prefix" type="text" name="odp_prefix" x-model="editingRule.odp_prefix" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-semibold text-[#06233B]">
                    </div>
                    <div>
                        <label for="edit_rule_notes" class="block text-xs font-bold uppercase text-[#06233B]">Catatan</label>
                        <input id="edit_rule_notes" type="text" name="notes" x-model="editingRule.notes" class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                    </div>
                    <div class="rounded-xl border border-[#4A7396] bg-[#EDF5FC] px-3.5 py-1">
                        <label for="edit_rule_active" class="flex min-h-[44px] cursor-pointer items-center gap-3 text-sm font-bold text-[#06233B]">
                            <input id="edit_rule_active" type="checkbox" name="is_active" value="1" x-model="editingRule.is_active" class="h-5 w-5 shrink-0 rounded border-[#4A7396] text-[#005F99]">
                            <span>Rule Aktif</span>
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editingRule = null" class="min-h-[44px] rounded-lg border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-4 py-2 text-xs font-bold text-[#06233B]">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-lg bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</div>
@endsection
