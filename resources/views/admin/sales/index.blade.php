@extends('layouts.admin', ['title' => 'Master Data Sales'])

@section('content')
@php
    $resolveChipTone = static function (string $legacyClasses): string {
        if (str_contains($legacyClasses, 'FEF3C7') || str_contains($legacyClasses, 'D97706') || str_contains($legacyClasses, 'amber') || str_contains($legacyClasses, '78350F')) {
            return 'gn-chip-warning';
        }
        if (str_contains($legacyClasses, 'D1FAE5') || str_contains($legacyClasses, '059669') || str_contains($legacyClasses, 'emerald') || str_contains($legacyClasses, '065F46')) {
            return 'gn-chip-success';
        }
        if (str_contains($legacyClasses, 'FEE2E2') || str_contains($legacyClasses, 'DC2626') || str_contains($legacyClasses, 'red') || str_contains($legacyClasses, '991B1B')) {
            return 'gn-chip-danger';
        }
        if (str_contains($legacyClasses, 'E0F2FE') || str_contains($legacyClasses, '005F99') || str_contains($legacyClasses, 'F3E8FF') || str_contains($legacyClasses, 'indigo') || str_contains($legacyClasses, 'purple') || str_contains($legacyClasses, 'sky')) {
            return 'gn-chip-brand';
        }

        return '';
    };
@endphp

<div class="gn-page" x-data="{ editingSale: null }">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Master data" icon="briefcase" title="Sales & pemetaan router">
                    Hubungkan kode sales (01–17) dengan kode PPPoE 2 digit, kode Simple Queue, dan alokasi router distribusi (<code class="gn-hero-code">RO_POS1, RO_FK, RO_GAYUH</code>).
                </x-noc.page-heading>
            </div>
        </div>
    </div>

    {{-- Two-Pane Layout --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)] xl:items-start">
        {{-- Create Form --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Tambah sales baru</h2>
            </div>

            <form method="POST" action="{{ route('admin.sales.store') }}" class="space-y-3.5 p-4">
                @csrf
                <input type="hidden" name="_form" value="create">
                <div>
                    <label for="nama_sales" class="gn-label">Nama sales</label>
                    <input
                        id="nama_sales"
                        type="text"
                        name="nama_sales"
                        required
                        placeholder="Contoh: Sales PAY"
                        class="gn-input mt-1">
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label for="kode_sales_ip" class="gn-label">Kode sales IP</label>
                        <input
                            id="kode_sales_ip"
                            type="text"
                            name="kode_sales_ip"
                            required
                            placeholder="PAY / KD / PN"
                            class="gn-input mt-1 font-mono uppercase">
                    </div>
                    <div>
                        <label for="kode_sales_pppoe" class="gn-label">Kode sales PPPoE</label>
                        <input
                            id="kode_sales_pppoe"
                            type="text"
                            name="kode_sales_pppoe"
                            required
                            placeholder="01 / 02 / 03"
                            class="gn-input mt-1 font-mono">
                    </div>
                </div>

                <div>
                    <label for="ip_router_id" class="gn-label">Router distribusi Static IP</label>
                    <div class="mt-1">
                        <select id="ip_router_id" name="ip_router_id" required class="gn-select">
                            <option value="">Pilih router distribusi</option>
                            @foreach ($distributionRouters as $router)
                                <option value="{{ $router->id }}">{{ $router->nama_router }} ({{ $router->ip_host }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <button type="submit" class="gn-btn gn-btn-primary w-full">
                    <x-gn-icon name="plus" class="h-4 w-4" />
                    <span>Simpan sales</span>
                </button>
            </form>
        </section>

        {{-- Sales List --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar sales</h2>
                <span class="text-xs tabular-nums text-ink-muted">{{ $salesList->count() }} sales</span>
            </div>

            <div class="overflow-x-auto">
                <table class="gn-table gn-table-responsive">
                    <thead>
                        <tr>
                            <th scope="col">Kode PPPoE</th>
                            <th scope="col">Kode Simple Queue</th>
                            <th scope="col">Nama sales</th>
                            <th scope="col">Router distribusi</th>
                            <th scope="col" class="text-right">Total PSB</th>
                            <th scope="col" class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($salesList as $sale)
                            @php
                                $routingDesc = $saleRoutingDescriptions[$sale->id] ?? ['badges' => [], 'router_hint' => null, 'router_hint_class' => ''];
                            @endphp
                            <tr>
                                <td data-label="Kode PPPoE" class="whitespace-nowrap font-mono font-medium text-[#393681]">
                                    {{ $sale->kode_sales_pppoe }}
                                </td>

                                <td data-label="Kode Simple Queue">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($routingDesc['badges'] as $badge)
                                            <span class="gn-chip {{ $resolveChipTone($badge['classes'] ?? '') }} font-mono">{{ $badge['label'] }}</span>
                                        @endforeach
                                    </div>
                                </td>

                                <td data-label="Nama sales" class="font-medium text-[#18181B]">
                                    {{ $sale->nama_sales }}
                                </td>

                                <td data-label="Router distribusi" class="text-xs">
                                    @if (! empty($routingDesc['router_hint']))
                                        <span class="font-medium text-[#393681]">{{ $routingDesc['router_hint'] }}</span>
                                    @else
                                        <span class="font-medium text-[#18181B]">{{ $sale->ipRouter?->nama_router ?? '-' }}</span>
                                        @if ($sale->ipRouter?->ip_host)
                                            <span class="font-mono text-ink-muted">({{ $sale->ipRouter->ip_host }})</span>
                                        @endif
                                    @endif
                                </td>

                                <td data-label="Total PSB" class="whitespace-nowrap text-right font-mono text-xs font-medium tabular-nums text-[#18181B]">
                                    {{ $sale->psb_orders_count }}
                                </td>

                                <td class="gn-cell-actions whitespace-nowrap text-right">
                                    <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                        <button
                                            type="button"
                                            data-opens-form="edit-{{ $sale->id }}"
                                            @click="editingSale = @js($sale)"
                                            class="gn-btn gn-btn-secondary gn-btn-sm">
                                            Edit
                                        </button>
                                        <form
                                            method="POST"
                                            action="{{ route('admin.sales.destroy', $sale) }}"
                                            class="inline-flex"
                                            data-confirm="Hapus sales {{ $sale->kode_sales_ip }}?">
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
                                <td colspan="6" class="px-6 py-12 text-center">
                                    <div class="text-sm font-medium text-[#18181B]">Belum ada data sales terdaftar</div>
                                    <p class="mt-1 text-[13px] text-ink-muted">
                                        Tambahkan kode sales melalui formulir di samping.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Edit Sales Modal --}}
    <div
        x-show="editingSale !== null"
        x-cloak
        x-trap.inert.noscroll="editingSale !== null"
        @keydown.escape.window="editingSale = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-sale-modal-title">
        <template x-if="editingSale">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="edit-sale-modal-title" class="text-sm font-semibold text-[#18181B]" x-text="'Edit sales: ' + editingSale.kode_sales_ip"></h3>
                    <button
                        type="button"
                        @click="editingSale = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form method="POST" :action="'/admin/sales/' + editingSale.id" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" :value="'edit-' + editingSale.id">
                    <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                        <div>
                            <label for="edit_nama_sales" class="gn-label">Nama sales</label>
                            <input
                                id="edit_nama_sales"
                                type="text"
                                name="nama_sales"
                                x-model="editingSale.nama_sales"
                                required
                                class="gn-input mt-1">
                        </div>

                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label for="edit_kode_sales_ip" class="gn-label">Kode sales IP</label>
                                <input
                                    id="edit_kode_sales_ip"
                                    type="text"
                                    name="kode_sales_ip"
                                    x-model="editingSale.kode_sales_ip"
                                    required
                                    class="gn-input mt-1 font-mono uppercase">
                            </div>
                            <div>
                                <label for="edit_kode_sales_pppoe" class="gn-label">Kode sales PPPoE</label>
                                <input
                                    id="edit_kode_sales_pppoe"
                                    type="text"
                                    name="kode_sales_pppoe"
                                    x-model="editingSale.kode_sales_pppoe"
                                    required
                                    class="gn-input mt-1 font-mono">
                            </div>
                        </div>

                        <div>
                            <label for="edit_ip_router_id" class="gn-label">Router distribusi</label>
                            <select
                                id="edit_ip_router_id"
                                name="ip_router_id"
                                x-model="editingSale.ip_router_id"
                                required
                                class="gn-select mt-1">
                                @foreach ($distributionRouters as $router)
                                    <option value="{{ $router->id }}">{{ $router->nama_router }} ({{ $router->ip_host }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                        <button type="button" @click="editingSale = null" class="gn-btn gn-btn-secondary">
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
