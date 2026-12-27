@extends('layouts.admin', ['title' => 'Log Pemasangan'])

@section('content')
@php
    $sheetsEnabled = (bool) config('services.google_sheets.enabled', false);
    $showSheetsColumn = $sheetsEnabled || $orders->contains(fn ($o) => in_array($o->gsheet_status, ['success', 'pending', 'failed'], true));
    $baseFilterQuery = array_filter([
        'q' => $filters['q'] ?? '',
        'billing_status' => $filters['billing_status'] ?? '',
        'gsheet_status' => $filters['gsheet_status'] ?? '',
        'tipe_koneksi' => $filters['tipe_koneksi'] ?? '',
        'sales_id' => $filters['sales_id'] ?? '',
    ], fn ($v) => $v !== '');
    $hasActiveFilter = ($filters['status_sync'] ?? '') !== '' || count($baseFilterQuery) > 0;
@endphp

<div class="gn-page" x-data="nocDashboardApp()" @keydown.escape.window="handleEscape()">
    {{-- Branded Network Console Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Operasional" icon="activity" title="Log pemasangan">
                    Pantau status provisioning MikroTik, Billing CI3, dan Google Sheets secara ringkas.
                </x-noc.page-heading>

                <div class="gn-page-head-actions">
                    @if (auth()->user()->canOpenPsbForm())
                    <a href="{{ route('psb.create') }}" class="gn-btn gn-btn-hero-secondary">
                        <x-gn-icon name="external-link" class="h-[15px] w-[15px]" />
                        <span>Form PSB</span>
                    </a>
                    @endif

                    <form method="POST" action="{{ route('admin.slots.sync') }}">
                        @csrf
                        <button type="submit" class="gn-btn gn-btn-hero-primary">
                            <x-gn-icon name="refresh" class="h-[15px] w-[15px]" />
                            <span>Sinkronisasi slot</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Clickable MikroTik Status Filter Summary Tiles --}}
    @php
        $statusTabs = [
            [
                'key' => '',
                'label' => 'Semua',
                'caption' => 'Total order PSB',
                'count' => $stats['total'],
                'icon' => 'layers',
                'cardClass' => 'gn-stat-card-brand',
                'iconWrap' => 'bg-[#EEF0FA] text-[#393681]',
                'countClass' => 'text-[#18181B]',
                'alert' => false,
            ],
            [
                'key' => 'success',
                'label' => 'Berhasil',
                'caption' => 'Terprovision MikroTik',
                'count' => $stats['success'],
                'icon' => 'check',
                'cardClass' => 'gn-stat-card-success',
                'iconWrap' => 'bg-[#DCFCE7] text-[#15803D]',
                'countClass' => 'text-[#15803D]',
                'alert' => false,
            ],
            [
                'key' => 'failed',
                'label' => 'Gagal',
                'caption' => 'Perlu pengecekan',
                'count' => $stats['failed'],
                'icon' => 'alert-triangle',
                'cardClass' => 'gn-stat-card-danger',
                'iconWrap' => 'bg-[#FEE2E2] text-[#B91C1C]',
                'countClass' => $stats['failed'] > 0 ? 'text-[#B91C1C]' : 'text-[#18181B]',
                'alert' => $stats['failed'] > 0,
            ],
            [
                'key' => 'pending',
                'label' => 'Menunggu',
                'caption' => 'Dalam antrean',
                'count' => $stats['pending'],
                'icon' => 'clock',
                'cardClass' => 'gn-stat-card-warning',
                'iconWrap' => 'bg-[#FEF3C7] text-[#A16207]',
                'countClass' => 'text-[#A16207]',
                'alert' => false,
            ],
        ];
    @endphp
    <nav class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Filter status MikroTik">
        @foreach ($statusTabs as $tab)
            @php
                $isActive = ($filters['status_sync'] ?? '') === $tab['key'];
                $tabParams = $baseFilterQuery;
                if ($tab['key'] !== '') {
                    $tabParams['status_sync'] = $tab['key'];
                }
            @endphp
            <a
                href="{{ route('admin.dashboard', $tabParams) }}"
                @if ($isActive) aria-current="page" @endif
                class="gn-stat-card {{ $tab['cardClass'] }} {{ $isActive ? 'is-active' : '' }} {{ $tab['alert'] ? 'has-alert' : '' }}">
                <div class="min-w-0">
                    <div class="text-xs font-medium text-[#52525B]">{{ $tab['label'] }}</div>
                    <div class="mt-1 font-mono text-2xl font-semibold leading-none tracking-tight tabular-nums {{ $tab['countClass'] }}">
                        {{ $tab['count'] }}
                    </div>
                    <div class="mt-1.5 truncate text-[11px] text-ink-muted">{{ $tab['caption'] }}</div>
                </div>
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $tab['iconWrap'] }}" aria-hidden="true">
                    <x-gn-icon :name="$tab['icon']" class="h-[19px] w-[19px]" />
                </span>
            </a>
        @endforeach
    </nav>

    {{-- Search & Secondary Filters Toolbar --}}
    <form method="GET" action="{{ route('admin.dashboard') }}" class="gn-panel mb-4 flex flex-wrap items-center justify-between gap-2.5 p-3.5">
        @if (($filters['status_sync'] ?? '') !== '')
        <input type="hidden" name="status_sync" value="{{ $filters['status_sync'] }}">
        @endif

        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
            <div class="relative min-w-[200px] max-w-[340px] flex-1">
                <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-ink-muted">
                    <x-gn-icon name="search" class="h-[15px] w-[15px]" />
                </span>
                <input
                    id="q"
                    name="q"
                    type="search"
                    value="{{ $filters['q'] }}"
                    aria-label="Cari pelanggan, POE, IP, MAC, SN, atau teknisi"
                    placeholder="Cari pelanggan, IP, MAC, ODP, teknisi..."
                    class="gn-input pl-8">
            </div>

            <select
                id="billing_status"
                name="billing_status"
                data-no-live-search
                aria-label="Filter status billing"
                class="gn-select !w-auto">
                <option value="">Billing: Semua</option>
                <option value="success" @selected(($filters['billing_status'] ?? '') === 'success')>Billing: Sukses</option>
                <option value="pending" @selected(($filters['billing_status'] ?? '') === 'pending')>Billing: Antre</option>
                <option value="failed" @selected(($filters['billing_status'] ?? '') === 'failed')>Billing: Gagal</option>
                <option value="unmatched" @selected(($filters['billing_status'] ?? '') === 'unmatched')>Billing: Unmatched</option>
                <option value="skipped" @selected(($filters['billing_status'] ?? '') === 'skipped')>Billing: Skipped</option>
            </select>

            @if ($sheetsEnabled)
            <select
                id="gsheet_status"
                name="gsheet_status"
                data-no-live-search
                aria-label="Filter status Google Sheets"
                class="gn-select !w-auto">
                <option value="">Sheets: Semua</option>
                <option value="success" @selected(($filters['gsheet_status'] ?? '') === 'success')>Sheets: OK</option>
                <option value="pending" @selected(($filters['gsheet_status'] ?? '') === 'pending')>Sheets: Antre</option>
                <option value="failed" @selected(($filters['gsheet_status'] ?? '') === 'failed')>Sheets: Gagal</option>
                <option value="skipped" @selected(($filters['gsheet_status'] ?? '') === 'skipped')>Sheets: Skipped</option>
            </select>
            @endif

            <select
                id="tipe_koneksi"
                name="tipe_koneksi"
                data-no-live-search
                aria-label="Filter tipe koneksi"
                class="gn-select !w-auto">
                <option value="">Mode: Semua</option>
                <option value="pppoe" @selected(($filters['tipe_koneksi'] ?? '') === 'pppoe')>PPPoE</option>
                <option value="static_ip" @selected(($filters['tipe_koneksi'] ?? '') === 'static_ip')>IP Static</option>
            </select>

            <select
                id="sales_id"
                name="sales_id"
                data-no-live-search
                aria-label="Filter sales"
                class="gn-select !w-auto">
                <option value="">Sales: Semua</option>
                <option value="tanpa_sales" @selected(($filters['sales_id'] ?? '') === 'tanpa_sales')>Tanpa sales</option>
                @foreach ($salesList as $s)
                <option value="{{ $s->id }}" @selected(($filters['sales_id'] ?? '') === (string) $s->id)>
                    {{ $s->kode_sales_ip }}
                </option>
                @endforeach
            </select>

            <button type="submit" class="gn-btn gn-btn-primary">
                Saring
            </button>

            @if ($hasActiveFilter)
            <a href="{{ route('admin.dashboard') }}" class="gn-btn gn-btn-ghost">
                Reset filter
            </a>
            @endif
        </div>

        <div class="text-xs tabular-nums text-ink-muted">
            @if ($orders->total() > 0)
            Menampilkan {{ $orders->firstItem() }}–{{ $orders->lastItem() }} dari {{ $orders->total() }} data
            @else
            0 data
            @endif
        </div>
    </form>

    {{-- Orders Table (Desktop) + Compact List (Mobile) --}}
    <div class="gn-panel overflow-hidden">
        {{-- Desktop Table --}}
        <div class="hidden overflow-x-auto md:block">
            <table class="gn-table">
                <thead>
                    <tr>
                        <th scope="col">Pelanggan</th>
                        <th scope="col">ODP &amp; paket</th>
                        <th scope="col">Koneksi</th>
                        <th scope="col">MikroTik</th>
                        <th scope="col">Billing</th>
                        @if ($showSheetsColumn)
                        <th scope="col">Sheets</th>
                        @endif
                        <th scope="col" class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                    @php
                        $photoPayload = $order->adminPhotoModalPayload();
                        $detailPayload = [
                            'id' => $order->id,
                            'created_at' => $order->created_at?->format('d/m/Y H:i') ?? '-',
                            'nama_pelanggan' => $order->nama_pelanggan,
                            'no_tlp' => $order->no_tlp,
                            'alamat' => $order->alamat,
                            'shareloc_url' => ! empty($order->shareloc) ? $order->safeSharelocUrl() : null,
                            'nama_teknisi' => $order->nama_teknisi,
                            'sales_kode' => $order->sales?->kode_sales_ip ?? 'Tanpa sales',
                            'odp' => $order->displayOdpName(),
                            'port' => $order->port,
                            'paket' => $order->paket?->nama_paket ?? '-',
                            'tipe_koneksi' => $order->tipe_koneksi === 'pppoe' ? 'PPPoE' : 'IP Static',
                            'router_name' => $order->provisionedRouter?->nama_router ?? $order->sales?->ipRouter?->nama_router ?? '-',
                            'hasil_poe_ip' => $order->hasil_poe_ip,
                            'queue_name' => $order->queue_name,
                            'device_label' => $order->deviceIdentifierLabel(),
                            'mac_address' => $order->mac_address,
                            'brand_router' => $order->brand_router,
                            'jarak_kabel' => $order->jarak_kabel,
                            'signal_odp' => $order->signal_odp,
                            'signal_ont' => $order->signal_ont,
                            'status_sync' => $order->status_sync,
                            'error_log' => $order->error_log,
                            'billing_status' => $order->billing_status ?? 'pending',
                            'billing_customer_id' => $order->billing_customer_id,
                            'billing_tenant' => $order->billingTenant?->code,
                            'billing_error_log' => $order->billing_error_log,
                            'gsheet_enabled' => $sheetsEnabled,
                            'gsheet_visible' => $sheetsEnabled || in_array($order->gsheet_status, ['success', 'pending', 'failed'], true),
                            'gsheet_status' => $order->gsheet_status ?? 'skipped',
                            'gsheet_tab_name' => $order->gsheet_tab_name,
                            'gsheet_error_log' => $order->gsheet_error_log,
                            'retry_mt_url' => route('admin.orders.retry', $order),
                            'retry_billing_url' => route('admin.orders.retry-billing', $order),
                            'retry_gsheet_url' => route('admin.orders.retry-gsheet', $order),
                            'photo_payload' => $photoPayload,
                        ];
                    @endphp
                    <tr
                        @click="openOrderDetail(@js($detailPayload))"
                        :class="activeOrderDetail && activeOrderDetail.id === {{ $order->id }} ? '!bg-[#EEF0FA]' : ''"
                        class="cursor-pointer transition">
                        <td class="px-3.5 py-2.5">
                            <div class="text-sm font-medium text-[#18181B]">{{ $order->nama_pelanggan }}</div>
                            <div class="mt-0.5 font-mono text-xs text-ink-muted">
                                #{{ $order->id }} &middot; {{ $order->created_at?->format('d/m H:i') }} &middot; {{ $order->nama_teknisi }}
                            </div>
                        </td>

                        <td class="px-3.5 py-2.5">
                            <div class="font-mono text-[13px] font-medium text-[#18181B]">
                                {{ $order->displayOdpName() }} / P{{ $order->port }}
                            </div>
                            <div class="mt-0.5 text-xs text-[#52525B]">
                                {{ $order->paket?->nama_paket ?? '-' }} &middot; {{ $order->tipe_koneksi === 'pppoe' ? 'PPPoE' : 'IP Static' }}
                            </div>
                        </td>

                        <td class="max-w-[240px] px-3.5 py-2.5">
                            @if ($order->hasil_poe_ip)
                            <div class="truncate font-mono text-[12.5px] text-[#18181B]" title="{{ $order->hasil_poe_ip }}">{{ $order->hasil_poe_ip }}</div>
                            @else
                            <div class="text-xs font-medium text-[#B91C1C]">Gagal auto-config</div>
                            @endif
                            <div class="mt-0.5 truncate font-mono text-xs text-ink-muted">
                                {{ $order->deviceIdentifierLabel() }}: {{ $order->mac_address }}
                            </div>
                            @if ($order->error_log)
                            <div class="mt-0.5 truncate font-mono text-xs text-[#B91C1C]" title="{{ $order->error_log }}">
                                {{ $order->error_log }}
                            </div>
                            @endif
                        </td>

                        <td class="px-3.5 py-2.5">
                            <x-gn-status :status="$order->status_sync" />
                        </td>

                        <td class="px-3.5 py-2.5">
                            @if ($order->status_sync === 'success')
                                <x-gn-status :status="$order->billing_status ?? 'pending'" />
                                @if ($order->billing_status === 'success' && $order->billing_customer_id)
                                <div class="mt-0.5 font-mono text-xs text-ink-muted">{{ $order->billing_customer_id }}</div>
                                @elseif ($order->billingTenant)
                                <div class="mt-0.5 font-mono text-xs text-ink-muted">{{ $order->billingTenant->code }}</div>
                                @endif
                            @else
                                <x-gn-status status="pending" />
                            @endif
                        </td>

                        @if ($showSheetsColumn)
                        <td class="px-3.5 py-2.5">
                            @if ($order->status_sync === 'success')
                                <x-gn-status
                                    :status="$order->gsheet_status ?? 'skipped'"
                                    :label="$order->gsheet_status === 'success' ? 'OK' : null" />
                                @if ($order->gsheet_status === 'success' && $order->gsheet_tab_name)
                                <div class="mt-0.5 font-mono text-xs text-ink-muted">{{ $order->gsheet_tab_name }}</div>
                                @endif
                            @else
                                <x-gn-status status="pending" />
                            @endif
                        </td>
                        @endif

                        <td class="px-3.5 py-2.5 text-right" @click.stop>
                            <div class="inline-flex items-center justify-end gap-1.5">
                                @if ($order->status_sync !== 'success')
                                <form method="POST" action="{{ route('admin.orders.retry', $order) }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="inline-flex min-h-[44px] sm:min-h-[30px] items-center rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 text-xs font-medium text-[#B91C1C] transition hover:bg-[#FEE2E2]">
                                        Retry
                                    </button>
                                </form>
                                @elseif ($order->billing_status === 'failed' || $order->billing_status === 'unmatched')
                                <form method="POST" action="{{ route('admin.orders.retry-billing', $order) }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="inline-flex min-h-[44px] sm:min-h-[30px] items-center rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 text-xs font-medium text-[#B91C1C] transition hover:bg-[#FEE2E2]">
                                        Retry billing
                                    </button>
                                </form>
                                @elseif ($sheetsEnabled && $order->gsheet_status === 'failed')
                                <form method="POST" action="{{ route('admin.orders.retry-gsheet', $order) }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="inline-flex min-h-[44px] sm:min-h-[30px] items-center rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 text-xs font-medium text-[#B91C1C] transition hover:bg-[#FEE2E2]">
                                        Retry sheet
                                    </button>
                                </form>
                                @endif

                                <button
                                    type="button"
                                    @click="openOrderDetail(@js($detailPayload))"
                                    class="inline-flex min-h-[44px] sm:min-h-[30px] items-center rounded-md px-2.5 text-xs font-medium text-[#52525B] transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                                    Detail
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ $showSheetsColumn ? 7 : 6 }}" class="px-6 py-12 text-center">
                            <div class="text-sm font-medium text-[#18181B]">
                                Tidak ada log pemasangan yang cocok
                            </div>
                            <p class="mt-1 text-[13px] text-ink-muted">
                                @if (auth()->user()->canOpenPsbForm())
                                Ubah kata kunci pencarian, reset filter, atau tambah pemasangan melalui formulir teknisi.
                                @else
                                Ubah kata kunci pencarian atau reset filter.
                                @endif
                            </p>
                            @if (auth()->user()->canOpenPsbForm())
                            <div class="mt-4">
                                <a
                                    href="{{ route('psb.create') }}"
                                    class="inline-flex min-h-[44px] sm:min-h-[38px] items-center rounded-md bg-[#393681] px-4 text-[13px] font-medium text-white hover:bg-[#2D296B]">
                                    Buka Form PSB
                                </a>
                            </div>
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Compact Mobile List --}}
        <div class="divide-y divide-[#E4E4E7] md:hidden">
            @forelse ($orders as $order)
            @php
                $photoPayload = $order->adminPhotoModalPayload();
                $detailPayload = [
                    'id' => $order->id,
                    'created_at' => $order->created_at?->format('d/m/Y H:i') ?? '-',
                    'nama_pelanggan' => $order->nama_pelanggan,
                    'no_tlp' => $order->no_tlp,
                    'alamat' => $order->alamat,
                    'shareloc_url' => ! empty($order->shareloc) ? $order->safeSharelocUrl() : null,
                    'nama_teknisi' => $order->nama_teknisi,
                    'sales_kode' => $order->sales?->kode_sales_ip ?? 'Tanpa sales',
                    'odp' => $order->displayOdpName(),
                    'port' => $order->port,
                    'paket' => $order->paket?->nama_paket ?? '-',
                    'tipe_koneksi' => $order->tipe_koneksi === 'pppoe' ? 'PPPoE' : 'IP Static',
                    'router_name' => $order->provisionedRouter?->nama_router ?? $order->sales?->ipRouter?->nama_router ?? '-',
                    'hasil_poe_ip' => $order->hasil_poe_ip,
                    'queue_name' => $order->queue_name,
                    'device_label' => $order->deviceIdentifierLabel(),
                    'mac_address' => $order->mac_address,
                    'brand_router' => $order->brand_router,
                    'jarak_kabel' => $order->jarak_kabel,
                    'signal_odp' => $order->signal_odp,
                    'signal_ont' => $order->signal_ont,
                    'status_sync' => $order->status_sync,
                    'error_log' => $order->error_log,
                    'billing_status' => $order->billing_status ?? 'pending',
                    'billing_customer_id' => $order->billing_customer_id,
                    'billing_tenant' => $order->billingTenant?->code,
                    'billing_error_log' => $order->billing_error_log,
                    'gsheet_enabled' => $sheetsEnabled,
                    'gsheet_visible' => $sheetsEnabled || in_array($order->gsheet_status, ['success', 'pending', 'failed'], true),
                    'gsheet_status' => $order->gsheet_status ?? 'skipped',
                    'gsheet_tab_name' => $order->gsheet_tab_name,
                    'gsheet_error_log' => $order->gsheet_error_log,
                    'retry_mt_url' => route('admin.orders.retry', $order),
                    'retry_billing_url' => route('admin.orders.retry-billing', $order),
                    'retry_gsheet_url' => route('admin.orders.retry-gsheet', $order),
                    'photo_payload' => $photoPayload,
                ];
            @endphp
            <div class="p-3.5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-sm font-medium text-[#18181B]">{{ $order->nama_pelanggan }}</div>
                        <div class="mt-0.5 font-mono text-xs text-ink-muted">
                            #{{ $order->id }} &middot; {{ $order->displayOdpName() }}/P{{ $order->port }} &middot; {{ $order->created_at?->format('d/m H:i') }}
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        @if ($order->status_sync !== 'success')
                        <form method="POST" action="{{ route('admin.orders.retry', $order) }}">
                            @csrf
                            <button
                                type="submit"
                                class="inline-flex min-h-[44px] sm:min-h-[34px] items-center rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 text-xs font-medium text-[#B91C1C]">
                                Retry
                            </button>
                        </form>
                        @endif

                        <button
                            type="button"
                            @click="openOrderDetail(@js($detailPayload))"
                            class="inline-flex min-h-[44px] sm:min-h-[34px] items-center rounded-md border border-[#D4D4D8] bg-white px-2.5 text-xs font-medium text-[#18181B]">
                            Detail
                        </button>
                    </div>
                </div>

                <div class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs">
                    <span class="inline-flex items-center gap-1">
                        <span class="text-ink-muted">MT:</span>
                        <x-gn-status :status="$order->status_sync" />
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="text-ink-muted">Billing:</span>
                        <x-gn-status :status="$order->status_sync === 'success' ? ($order->billing_status ?? 'pending') : 'pending'" />
                    </span>
                    @if ($showSheetsColumn)
                    <span class="inline-flex items-center gap-1">
                        <span class="text-ink-muted">Sheets:</span>
                        <x-gn-status
                            :status="$order->status_sync === 'success' ? ($order->gsheet_status ?? 'skipped') : 'pending'"
                            :label="($order->status_sync === 'success' && $order->gsheet_status === 'success') ? 'OK' : null" />
                    </span>
                    @endif
                </div>
            </div>
            @empty
            <div class="px-4 py-10 text-center">
                <div class="text-sm font-medium text-[#18181B]">Tidak ada log pemasangan yang cocok</div>
                <p class="mt-1 text-xs text-ink-muted">Ubah filter di atas atau buat input PSB baru.</p>
            </div>
            @endforelse
        </div>

        @if ($orders->hasPages())
        <div class="gn-pagination">
            {{ $orders->links() }}
        </div>
        @endif
    </div>

    {{-- Existing Distribution Router IP Slot Monitor --}}
    <section class="mt-6" aria-labelledby="slot-monitor-heading">
        <div class="mb-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="inline-block h-4 w-[3px] rounded-full bg-gradient-to-b from-[#393681] to-[#F28B12]" aria-hidden="true"></span>
                <h2 id="slot-monitor-heading" class="text-[15px] font-semibold text-[#18181B]">Slot IP router distribusi</h2>
            </div>
            <a href="{{ route('admin.slots.index') }}" class="gn-btn gn-btn-secondary gn-btn-sm">
                <span>Semua slot</span>
                <x-gn-icon name="arrow-right" class="h-3.5 w-3.5 text-ink-muted" />
            </a>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($distributionRouters as $router)
            @php
                $avail = (int) $router->available_slots_count;
                $used = (int) $router->used_slots_count;
                $totalSlots = max(1, $avail + $used);
                $usedPercent = min(100, (int) round(($used / $totalSlots) * 100));

                if ($avail === 0) {
                    $statusTextClass = 'text-[#B91C1C]';
                    $barColor = 'bg-[#DC2626]';
                    $statusLabel = 'Habis · 0 kosong';
                } elseif ($avail <= 5) {
                    $statusTextClass = 'text-[#A16207]';
                    $barColor = 'bg-[#CA8A04]';
                    $statusLabel = 'Menipis · ' . $avail . ' kosong';
                } else {
                    $statusTextClass = 'text-[#15803D]';
                    $barColor = 'bg-[#393681]';
                    $statusLabel = $avail . ' kosong';
                }
            @endphp
            <div class="gn-panel p-4">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="truncate text-[13px] font-semibold text-[#18181B]">{{ $router->nama_router }}</div>
                        <div class="mt-0.5 truncate font-mono text-xs text-ink-muted">
                            {{ $router->ip_host }}@if ($router->sales->isNotEmpty()) &middot; {{ $router->sales->pluck('kode_sales_ip')->join(', ') }}@endif
                        </div>
                    </div>
                    <span class="shrink-0 font-mono text-xs font-medium tabular-nums {{ $statusTextClass }}">
                        {{ $statusLabel }}
                    </span>
                </div>

                <div
                    class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-[#E5E9F4]"
                    role="progressbar"
                    aria-valuenow="{{ $usedPercent }}"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-label="Pemakaian slot {{ $router->nama_router }}">
                    <div class="h-full rounded-full {{ $barColor }}" style="width: {{ $usedPercent }}%"></div>
                </div>

                <div class="mt-3 flex items-center justify-between gap-2 border-t border-[#E9ECF5] pt-2.5 text-xs text-[#52525B]">
                    <span class="tabular-nums">Terpakai <span class="font-mono font-medium text-[#18181B]">{{ $used }}</span> / {{ $avail + $used }}</span>
                    <form method="POST" action="{{ route('admin.slots.sync') }}">
                        @csrf
                        <input type="hidden" name="router_id" value="{{ $router->id }}">
                        <button type="submit" class="gn-btn gn-btn-secondary gn-btn-sm">
                            <x-gn-icon name="refresh" class="h-3 w-3 text-[#52525B]" />
                            <span>Sync</span>
                        </button>
                    </form>
                </div>
            </div>
            @empty
            <div class="gn-panel p-4 text-[13px] text-ink-muted sm:col-span-2 lg:col-span-3">
                Belum ada router distribusi terdaftar. Tambahkan melalui menu Master data &rarr; Router.
            </div>
            @endforelse
        </div>
    </section>

    {{-- Slide-Over Order Detail Panel --}}
    <div
        x-show="activeOrderDetail !== null"
        x-cloak
        x-trap.inert.noscroll="activeOrderDetail !== null && activePhotoModal === null"
        @click.self="closeOrderDetail()"
        class="fixed inset-0 z-40 flex justify-end bg-[#18181B]/35"
        role="dialog"
        aria-modal="true"
        aria-labelledby="noc-detail-title">
        <template x-if="activeOrderDetail">
            <div class="flex h-full w-full max-w-[440px] flex-col border-l border-[#E4E4E7] bg-white shadow-2xl">
                {{-- Drawer Header --}}
                <div class="flex items-start justify-between gap-3 border-b border-[#E4E4E7] px-5 py-4">
                    <div class="min-w-0">
                        <h2 id="noc-detail-title" class="truncate text-[17px] font-semibold text-[#18181B]" x-text="activeOrderDetail.nama_pelanggan"></h2>
                        <div class="mt-0.5 font-mono text-xs text-ink-muted" x-text="'#' + activeOrderDetail.id + ' · ' + activeOrderDetail.created_at + ' · ' + activeOrderDetail.nama_teknisi"></div>
                    </div>
                    <button
                        type="button"
                        @click="closeOrderDetail()"
                        aria-label="Tutup panel detail"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 shrink-0 items-center justify-center rounded-md text-[#52525B] hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-[18px] w-[18px]" />
                    </button>
                </div>

                {{-- Drawer Body --}}
                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
                    {{-- 1. Independent Integration Statuses & Retry Actions --}}
                    <div>
                        <h3 class="mb-2.5 text-[13px] font-semibold text-[#18181B]">Status integrasi</h3>
                        <div class="divide-y divide-[#E4E4E7] overflow-hidden rounded-lg border border-[#E4E4E7]">
                            {{-- MikroTik --}}
                            <div class="flex items-start justify-between gap-3 p-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-[13px] font-medium text-[#18181B]" x-text="'MikroTik (' + activeOrderDetail.router_name + ')'"></span>
                                        <span class="inline-flex items-center gap-1.5 text-xs font-medium" :class="statusTextClass(activeOrderDetail.status_sync)">
                                            <span class="h-[7px] w-[7px] rounded-full" :class="statusDotClass(activeOrderDetail.status_sync)"></span>
                                            <span x-text="statusLabel(activeOrderDetail.status_sync)"></span>
                                        </span>
                                    </div>
                                    <p x-show="activeOrderDetail.error_log" x-cloak class="mt-1 break-words font-mono text-xs text-[#B91C1C]" x-text="activeOrderDetail.error_log"></p>
                                    <p x-show="!activeOrderDetail.error_log && activeOrderDetail.hasil_poe_ip" x-cloak class="mt-1 break-all font-mono text-xs text-ink-muted" x-text="activeOrderDetail.hasil_poe_ip"></p>
                                </div>
                                <template x-if="activeOrderDetail.status_sync !== 'success'">
                                    <form method="POST" :action="activeOrderDetail.retry_mt_url" class="shrink-0">
                                        @csrf
                                        <button
                                            type="submit"
                                            class="inline-flex min-h-[44px] sm:min-h-[30px] items-center rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 text-xs font-medium text-[#B91C1C] hover:bg-[#FEE2E2]">
                                            Retry
                                        </button>
                                    </form>
                                </template>
                            </div>

                            {{-- Billing CI3 --}}
                            <div class="flex items-start justify-between gap-3 p-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-[13px] font-medium text-[#18181B]">Billing CI3</span>
                                        <span
                                            class="inline-flex items-center gap-1.5 text-xs font-medium"
                                            :class="statusTextClass(activeOrderDetail.status_sync === 'success' ? activeOrderDetail.billing_status : 'pending')">
                                            <span
                                                class="h-[7px] w-[7px] rounded-full"
                                                :class="statusDotClass(activeOrderDetail.status_sync === 'success' ? activeOrderDetail.billing_status : 'pending')"></span>
                                            <span x-text="statusLabel(activeOrderDetail.status_sync === 'success' ? activeOrderDetail.billing_status : 'pending')"></span>
                                        </span>
                                    </div>
                                    <p x-show="activeOrderDetail.billing_error_log" x-cloak class="mt-1 break-words font-mono text-xs text-[#B91C1C]" x-text="activeOrderDetail.billing_error_log"></p>
                                    <p
                                        x-show="!activeOrderDetail.billing_error_log && (activeOrderDetail.billing_customer_id || activeOrderDetail.billing_tenant)"
                                        x-cloak
                                        class="mt-1 font-mono text-xs text-ink-muted"
                                        x-text="[activeOrderDetail.billing_tenant, activeOrderDetail.billing_customer_id].filter(Boolean).join(' · ')"></p>
                                </div>
                                <template x-if="activeOrderDetail.status_sync === 'success' && activeOrderDetail.billing_status !== 'success'">
                                    <form method="POST" :action="activeOrderDetail.retry_billing_url" class="shrink-0">
                                        @csrf
                                        <button
                                            type="submit"
                                            class="inline-flex min-h-[44px] sm:min-h-[30px] items-center rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 text-xs font-medium text-[#B91C1C] hover:bg-[#FEE2E2]">
                                            Retry
                                        </button>
                                    </form>
                                </template>
                            </div>

                            {{-- Google Sheets (conditional) --}}
                            <template x-if="activeOrderDetail.gsheet_visible">
                                <div class="flex items-start justify-between gap-3 p-3">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-[13px] font-medium text-[#18181B]">Google Sheets</span>
                                            <span
                                                class="inline-flex items-center gap-1.5 text-xs font-medium"
                                                :class="statusTextClass(activeOrderDetail.status_sync === 'success' ? activeOrderDetail.gsheet_status : 'pending')">
                                                <span
                                                    class="h-[7px] w-[7px] rounded-full"
                                                    :class="statusDotClass(activeOrderDetail.status_sync === 'success' ? activeOrderDetail.gsheet_status : 'pending')"></span>
                                                <span x-text="statusLabel(activeOrderDetail.status_sync === 'success' ? activeOrderDetail.gsheet_status : 'pending', 'sheet')"></span>
                                            </span>
                                        </div>
                                        <p x-show="activeOrderDetail.gsheet_error_log" x-cloak class="mt-1 break-words font-mono text-xs text-[#B91C1C]" x-text="activeOrderDetail.gsheet_error_log"></p>
                                        <p x-show="!activeOrderDetail.gsheet_error_log && activeOrderDetail.gsheet_tab_name" x-cloak class="mt-1 font-mono text-xs text-ink-muted" x-text="'Tab: ' + activeOrderDetail.gsheet_tab_name"></p>
                                    </div>
                                    <template x-if="activeOrderDetail.status_sync === 'success' && activeOrderDetail.gsheet_enabled && activeOrderDetail.gsheet_status !== 'success'">
                                        <form method="POST" :action="activeOrderDetail.retry_gsheet_url" class="shrink-0">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex min-h-[44px] sm:min-h-[30px] items-center rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 text-xs font-medium text-[#B91C1C] hover:bg-[#FEE2E2]">
                                                Retry
                                            </button>
                                        </form>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- 2. Network & Customer Parameters --}}
                    <div>
                        <h3 class="mb-2.5 text-[13px] font-semibold text-[#18181B]">Parameter jaringan &amp; pelanggan</h3>
                        <dl class="grid grid-cols-[112px_1fr] gap-x-3 gap-y-2 text-[13px]">
                            <dt class="text-ink-muted">ODP / Port</dt>
                            <dd class="font-mono text-[#18181B]" x-text="activeOrderDetail.odp + ' / Port ' + activeOrderDetail.port"></dd>

                            <dt class="text-ink-muted">Paket</dt>
                            <dd class="text-[#18181B]" x-text="activeOrderDetail.paket + ' (' + activeOrderDetail.tipe_koneksi + ')'"></dd>

                            <dt class="text-ink-muted">POE / IP</dt>
                            <dd class="flex items-center justify-between gap-2 font-mono text-[#18181B]">
                                <span class="break-all" x-text="activeOrderDetail.hasil_poe_ip || 'Belum terkonfigurasi'"></span>
                                <button
                                    x-show="activeOrderDetail.hasil_poe_ip"
                                    type="button"
                                    @click="copyValue(activeOrderDetail.hasil_poe_ip, 'poe')"
                                    :aria-label="copiedField === 'poe' ? 'Tersalin: POE / IP' : 'Salin POE / IP'"
                                    class="inline-flex min-h-[44px] shrink-0 items-center rounded px-2.5 py-0.5 text-xs sm:min-h-0 sm:px-1.5 font-medium text-[#52525B] hover:bg-[#F4F4F5] hover:text-[#18181B]"
                                    x-text="copiedField === 'poe' ? 'Tersalin' : 'Salin'"></button>
                            </dd>

                            <template x-if="activeOrderDetail.queue_name">
                                <dt class="text-ink-muted">Queue</dt>
                            </template>
                            <template x-if="activeOrderDetail.queue_name">
                                <dd class="break-all font-mono text-[#18181B]" x-text="activeOrderDetail.queue_name"></dd>
                            </template>

                            <dt class="text-ink-muted" x-text="activeOrderDetail.device_label + ' ONT'"></dt>
                            <dd class="flex items-center justify-between gap-2 font-mono text-[#18181B]">
                                <span class="break-all" x-text="activeOrderDetail.mac_address"></span>
                                <button
                                    type="button"
                                    @click="copyValue(activeOrderDetail.mac_address, 'mac')"
                                    :aria-label="(copiedField === 'mac' ? 'Tersalin: ' : 'Salin ') + activeOrderDetail.device_label + ' ONT'"
                                    class="inline-flex min-h-[44px] shrink-0 items-center rounded px-2.5 py-0.5 text-xs sm:min-h-0 sm:px-1.5 font-medium text-[#52525B] hover:bg-[#F4F4F5] hover:text-[#18181B]"
                                    x-text="copiedField === 'mac' ? 'Tersalin' : 'Salin'"></button>
                            </dd>

                            <dt class="text-ink-muted">Perangkat</dt>
                            <dd class="text-[#18181B]" x-text="activeOrderDetail.brand_router + ' · Kabel ' + activeOrderDetail.jarak_kabel"></dd>

                            <dt class="text-ink-muted">Redaman</dt>
                            <dd class="font-mono text-[#18181B]" x-text="'ODP ' + activeOrderDetail.signal_odp + ' / ONT ' + activeOrderDetail.signal_ont"></dd>

                            <dt class="text-ink-muted">Sales</dt>
                            <dd class="text-[#18181B]" x-text="activeOrderDetail.sales_kode"></dd>

                            <dt class="text-ink-muted">No. WA</dt>
                            <dd class="font-mono text-[#18181B]" x-text="activeOrderDetail.no_tlp"></dd>

                            <dt class="text-ink-muted">Alamat</dt>
                            <dd class="break-words text-[#18181B]" x-text="activeOrderDetail.alamat"></dd>
                        </dl>

                        <template x-if="activeOrderDetail.shareloc_url">
                            <div class="mt-3">
                                <a
                                    :href="activeOrderDetail.shareloc_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex min-h-[44px] sm:min-h-[34px] items-center gap-1.5 rounded-md border border-[#D4D4D8] bg-white px-3 text-xs font-medium text-[#18181B] transition hover:bg-[#F4F4F5]">
                                    <x-gn-icon name="pin" class="h-3.5 w-3.5 text-[#393681]" />
                                    <span>Buka Shareloc Maps</span>
                                </a>
                            </div>
                        </template>
                    </div>

                    {{-- 3. 5-Photo Documentation Inspector Trigger --}}
                    <div>
                        <div class="mb-2.5 flex items-center justify-between gap-2">
                            <h3 class="text-[13px] font-semibold text-[#18181B]">Dokumentasi (5 foto)</h3>
                            <button
                                type="button"
                                @click="openPhotos(activeOrderDetail.photo_payload, 0)"
                                class="inline-flex min-h-[44px] items-center text-xs font-medium text-[#393681] hover:underline sm:min-h-0">
                                Buka inspektor
                            </button>
                        </div>

                        <div class="grid grid-cols-5 gap-2">
                            <template x-for="(photo, idx) in activeOrderDetail.photo_payload.photos" :key="photo.field">
                                <button
                                    type="button"
                                    @click="openPhotos(activeOrderDetail.photo_payload, idx)"
                                    class="flex flex-col items-center gap-1.5 rounded-md border border-[#E4E4E7] bg-[#F7F8FA] px-1 py-2.5 text-center text-xs text-[#52525B] transition hover:border-[#393681] hover:text-[#393681]">
                                    <span x-show="photo.field === 'foto_ktp_pelanggan'">
                                        <x-gn-icon name="lock" class="h-4 w-4" />
                                    </span>
                                    <span x-show="photo.field !== 'foto_ktp_pelanggan'">
                                        <x-gn-icon name="image" class="h-4 w-4" />
                                    </span>
                                    <span class="truncate text-xs" x-text="photo.field === 'foto_mac_ont' ? 'ONT' : (photo.field === 'foto_odp' ? 'ODP' : (photo.field === 'foto_kertas_registrasi' ? 'Reg' : (photo.field === 'foto_ktp_pelanggan' ? 'KTP' : 'Rumah')))"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <x-noc.photo-inspector />
</div>
@endsection
