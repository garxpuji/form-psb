@extends('layouts.admin', ['title' => 'Riwayat & Rekapitulasi Pemasangan Baru (PSB)'])

@section('content')
@php
    $daftarBulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    $todayStr = now()->toDateString();
    $currentWeek = now()->format('o-\WW');
    $currentMonth = now()->month;
    $currentYear = now()->year;

    $quickPeriods = [
        [
            'label' => 'Semua waktu',
            'active' => ($filters['periode'] ?? '') === 'semua',
            'url' => route('admin.riwayat.index', array_merge(request()->except('page'), ['periode' => 'semua'])),
        ],
        [
            'label' => 'Hari ini',
            'active' => ($filters['periode'] ?? '') === 'harian' && ($filters['tanggal_harian'] ?? '') === $todayStr,
            'url' => route('admin.riwayat.index', array_merge(request()->except('page'), ['periode' => 'harian', 'tanggal_harian' => $todayStr])),
        ],
        [
            'label' => 'Minggu ini',
            'active' => ($filters['periode'] ?? '') === 'mingguan' && ($filters['minggu'] ?? '') === $currentWeek,
            'url' => route('admin.riwayat.index', array_merge(request()->except('page'), ['periode' => 'mingguan', 'minggu' => $currentWeek])),
        ],
        [
            'label' => 'Bulan ini',
            'active' => ($filters['periode'] ?? '') === 'bulanan'
                && (int) ($filters['bulan'] ?? 0) === $currentMonth
                && (int) ($filters['tahun'] ?? 0) === $currentYear,
            'url' => route('admin.riwayat.index', array_merge(request()->except('page'), ['periode' => 'bulanan', 'bulan' => $currentMonth, 'tahun' => $currentYear])),
        ],
        [
            'label' => 'Tahun ini',
            'active' => ($filters['periode'] ?? '') === 'tahunan' && (int) ($filters['tahun'] ?? 0) === $currentYear,
            'url' => route('admin.riwayat.index', array_merge(request()->except('page'), ['periode' => 'tahunan', 'tahun' => $currentYear])),
        ],
    ];

    $hasActiveFilter = ($filters['periode'] ?? 'semua') !== 'semua'
        || ($filters['filter_sales'] ?? '') !== ''
        || ($filters['q'] ?? '') !== '';
@endphp

<div
    class="gn-page"
    x-data="{
        periode: @js($filters['periode']),
        activePhotoModal: null,
        activePhotoIndex: 0,
        photoRotation: 0,
        replacingOnt: null
    }">
    {{-- Branded Masthead & Quick Period Tabs --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Operasional" icon="clock" title="Riwayat pemasangan">
                    <x-slot:meta>
                        <span class="gn-hero-pill font-mono">{{ $periodLabel }}</span>
                    </x-slot:meta>
                    Rekapitulasi PSB per periode, kategori sales, dan status integrasi.
                </x-noc.page-heading>

                <div class="gn-page-head-actions">
                    <a
                        href="{{ route('admin.riwayat.export', request()->query()) }}"
                        class="gn-btn gn-btn-hero-primary">
                        <x-gn-icon name="external-link" class="h-[15px] w-[15px]" />
                        <span>Unduh rekap CSV</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="gn-page-head-tabs">
            <nav class="flex items-center gap-5 overflow-x-auto" aria-label="Pintasan periode riwayat">
                @foreach ($quickPeriods as $tab)
                    <a
                        href="{{ $tab['url'] }}"
                        @if ($tab['active']) aria-current="page" @endif
                        class="relative inline-flex min-h-[44px] shrink-0 items-center whitespace-nowrap py-2.5 sm:min-h-0 text-[13px] transition {{ $tab['active'] ? 'font-semibold text-[#18181B]' : 'font-medium text-[#52525B] hover:text-[#18181B]' }}">
                        <span>{{ $tab['label'] }}</span>
                        @if ($tab['active'])
                            <span class="absolute inset-x-0 bottom-0 h-0.5 bg-[#393681]" aria-hidden="true"></span>
                        @endif
                    </a>
                @endforeach
            </nav>
        </div>
    </div>

    <div class="space-y-4">
        {{-- Filter Form --}}
        <form method="GET" action="{{ route('admin.riwayat.index') }}" class="gn-panel p-4">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-2">
                    <label for="periode" class="gn-label">Mode periode</label>
                    <div class="mt-1">
                        <select
                            id="periode"
                            name="periode"
                            x-model="periode"
                            class="gn-select">
                            <option value="semua">Semua waktu</option>
                            <option value="harian">Harian (1 tanggal)</option>
                            <option value="tanggal">Rentang tanggal</option>
                            <option value="mingguan">Mingguan (per minggu)</option>
                            <option value="bulanan">Bulanan (per bulan)</option>
                            <option value="tahunan">Tahunan (per tahun)</option>
                        </select>
                    </div>
                </div>

                <div class="lg:col-span-4">
                    <div x-show="periode === 'semua'" x-cloak>
                        <span class="gn-label">Cakupan waktu</span>
                        <div class="mt-1 flex min-h-[42px] items-center rounded-md border border-[#E4E4E7] bg-[#F7F8FA] px-3 text-[13px] text-[#52525B] sm:min-h-[38px]">
                            Seluruh riwayat dari awal
                        </div>
                    </div>

                    <div x-show="periode === 'harian'" x-cloak>
                        <label for="tanggal_harian" class="gn-label">Tanggal harian</label>
                        <input
                            id="tanggal_harian"
                            name="tanggal_harian"
                            type="date"
                            value="{{ $filters['tanggal_harian'] }}"
                            class="gn-input mt-1 font-mono">
                    </div>

                    <div x-show="periode === 'tanggal'" x-cloak class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="tanggal_mulai" class="gn-label">Dari tanggal</label>
                            <input
                                id="tanggal_mulai"
                                name="tanggal_mulai"
                                type="date"
                                value="{{ $filters['tanggal_mulai'] }}"
                                class="gn-input mt-1 px-2.5 font-mono">
                        </div>
                        <div>
                            <label for="tanggal_selesai" class="gn-label">Sampai tanggal</label>
                            <input
                                id="tanggal_selesai"
                                name="tanggal_selesai"
                                type="date"
                                value="{{ $filters['tanggal_selesai'] }}"
                                class="gn-input mt-1 px-2.5 font-mono">
                        </div>
                    </div>

                    <div x-show="periode === 'mingguan'" x-cloak>
                        <label for="minggu" class="gn-label">Pilih minggu</label>
                        <input
                            id="minggu"
                            name="minggu"
                            type="week"
                            value="{{ $filters['minggu'] }}"
                            class="gn-input mt-1 font-mono">
                    </div>

                    <div x-show="periode === 'bulanan'" x-cloak class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="bulan" class="gn-label">Bulan</label>
                            <div class="mt-1">
                                <select id="bulan" name="bulan" class="gn-select">
                                    @foreach ($daftarBulan as $num => $namaBln)
                                        <option value="{{ $num }}" @selected((int) $filters['bulan'] === $num)>{{ $namaBln }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <label for="tahun_bulanan" class="gn-label">Tahun</label>
                            <input
                                id="tahun_bulanan"
                                name="tahun"
                                type="number"
                                min="2020"
                                max="2100"
                                :disabled="periode !== 'bulanan'"
                                value="{{ $filters['tahun'] }}"
                                class="gn-input mt-1 font-mono tabular-nums">
                        </div>
                    </div>

                    <div x-show="periode === 'tahunan'" x-cloak>
                        <label for="tahun_tahunan" class="gn-label">Pilih tahun</label>
                        <input
                            id="tahun_tahunan"
                            name="tahun"
                            type="number"
                            min="2020"
                            max="2100"
                            :disabled="periode !== 'tahunan'"
                            value="{{ $filters['tahun'] }}"
                            class="gn-input mt-1 font-mono tabular-nums">
                    </div>
                </div>

                <div class="lg:col-span-3">
                    <label for="filter_sales" class="gn-label">Sales / tanpa sales</label>
                    <div class="mt-1">
                        <select
                            id="filter_sales"
                            name="filter_sales"
                            class="gn-select">
                            <option value="" @selected($filters['filter_sales'] === '')>Semua (Sales &amp; Tanpa Sales)</option>
                            <option value="dengan_sales" @selected($filters['filter_sales'] === 'dengan_sales')>Semua Dengan Sales</option>
                            <option value="tanpa_sales" @selected($filters['filter_sales'] === 'tanpa_sales')>Khusus Tanpa Sales (Kantor)</option>
                            <optgroup label="Pilih per kode sales">
                                @foreach ($salesList as $s)
                                    <option value="{{ $s->id }}" @selected($filters['filter_sales'] === (string) $s->id)>
                                        Sales {{ $s->kode_sales_ip }} - {{ $s->nama_sales }}
                                    </option>
                                @endforeach
                            </optgroup>
                        </select>
                    </div>
                </div>

                <div class="lg:col-span-3">
                    <label for="q" class="gn-label">Cari pelanggan / alamat / teknisi</label>
                    <div class="mt-1 flex items-center gap-2">
                        <div class="relative min-w-0 flex-1">
                            <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-ink-muted">
                                <x-gn-icon name="search" class="h-[15px] w-[15px]" />
                            </span>
                            <input
                                id="q"
                                name="q"
                                type="text"
                                value="{{ $filters['q'] }}"
                                placeholder="Kata kunci..."
                                class="gn-input pl-8">
                        </div>
                        <button type="submit" class="gn-btn gn-btn-primary shrink-0">Saring</button>
                        @if ($hasActiveFilter)
                            <a href="{{ route('admin.riwayat.index') }}" class="gn-btn gn-btn-ghost shrink-0">Reset</a>
                        @endif
                    </div>
                </div>
            </div>
        </form>

        {{-- Compact Totals Strip --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Total pemasangan ({{ $periodLabel }})</h2>
                <span class="text-xs tabular-nums text-ink-muted">{{ $orders->total() }} entri cocok</span>
            </div>
            <div class="grid grid-cols-2 divide-y divide-[#E4E4E7] sm:grid-cols-5 sm:divide-x sm:divide-y-0">
                <div class="px-4 py-3">
                    <div class="text-xs text-ink-muted">Total PSB</div>
                    <div class="mt-1 font-mono text-xl font-semibold tabular-nums text-[#18181B]">{{ $summary['total'] }}</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-xs text-ink-muted">Dengan sales</div>
                    <div class="mt-1 font-mono text-xl font-semibold tabular-nums text-[#15803D]">{{ $summary['dengan_sales'] }}</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-xs text-ink-muted">Non-sales</div>
                    <div class="mt-1 font-mono text-xl font-semibold tabular-nums text-[#A16207]">{{ $summary['tanpa_sales'] }}</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-xs text-ink-muted">PPPoE (Upgrade)</div>
                    <div class="mt-1 font-mono text-xl font-semibold tabular-nums text-[#393681]">{{ $summary['pppoe'] }}</div>
                </div>
                <div class="col-span-2 px-4 py-3 sm:col-span-1">
                    <div class="text-xs text-ink-muted">Static IP (Belum)</div>
                    <div class="mt-1 font-mono text-xl font-semibold tabular-nums text-[#18181B]">{{ $summary['static_ip'] }}</div>
                </div>
            </div>
        </section>

        {{-- Recap + Orders List --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-[320px_minmax(0,1fr)] xl:items-start">
            {{-- Sales Recap --}}
            <section class="gn-panel overflow-hidden">
                <div class="gn-panel-head">
                    <div>
                        <h2 class="text-[13px] font-semibold text-[#18181B]">Rekapitulasi per sales</h2>
                        <p class="mt-0.5 text-xs text-ink-muted">Klik baris untuk menyaring daftar riwayat.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="gn-table text-xs">
                        <thead>
                            <tr>
                                <th scope="col">Kategori / sales</th>
                                <th scope="col" class="text-center">PPPoE</th>
                                <th scope="col" class="text-center">Static</th>
                                <th scope="col" class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rekapRows as $row)
                                @php
                                    $isSelected = $filters['filter_sales'] === $row['filter_key'];
                                @endphp
                                <tr class="{{ $isSelected ? '!bg-[#EEF0FA]' : '' }}">
                                    <td class="!py-2">
                                        <a
                                            href="{{ route('admin.riwayat.index', array_merge(request()->except('page'), ['filter_sales' => $row['filter_key']])) }}"
                                            class="group flex min-h-[44px] sm:min-h-[34px] items-center gap-1.5">
                                            @if ($row['is_tanpa_sales'])
                                                <span class="gn-chip gn-chip-warning shrink-0 font-mono text-[11px]">TANPA SALES</span>
                                            @else
                                                <span class="gn-chip gn-chip-brand shrink-0 font-mono text-[11px]">{{ $row['kode'] }}</span>
                                            @endif
                                            <span class="truncate text-xs font-medium text-[#18181B] group-hover:text-[#393681] group-hover:underline">
                                                {{ $row['label'] }}
                                            </span>
                                        </a>
                                    </td>
                                    <td class="!py-2 text-center font-mono text-xs tabular-nums text-[#52525B]">{{ $row['pppoe'] }}</td>
                                    <td class="!py-2 text-center font-mono text-xs tabular-nums text-[#52525B]">{{ $row['static_ip'] }}</td>
                                    <td class="!py-2 text-right font-mono text-[13px] font-semibold tabular-nums text-[#18181B]">{{ $row['total'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Order History Table --}}
            <section class="gn-panel overflow-hidden">
                <div class="gn-panel-head">
                    <h2 class="text-[13px] font-semibold text-[#18181B]">
                        Daftar riwayat pemasangan
                        <span class="ml-1 font-normal tabular-nums text-ink-muted">({{ $orders->total() }} data)</span>
                    </h2>

                    @if ($filters['filter_sales'] !== '')
                        <a
                            href="{{ route('admin.riwayat.index', array_merge(request()->except(['page', 'filter_sales']))) }}"
                            class="gn-btn gn-btn-secondary gn-btn-sm">
                            Tampilkan semua sales
                        </a>
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="gn-table gn-table-responsive">
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Sales</th>
                                <th scope="col">Pelanggan &amp; lokasi</th>
                                <th scope="col">ODP &amp; paket</th>
                                <th scope="col">POE / IP &amp; integrasi</th>
                                <th scope="col" class="text-right">Dokumentasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($orders as $order)
                                <tr>
                                    <td data-label="Tanggal" class="whitespace-nowrap font-mono text-xs tabular-nums">
                                        <div class="font-medium text-[#18181B]">{{ $order->created_at?->format('d/m/Y') }}</div>
                                        <div class="mt-0.5 text-ink-muted">{{ $order->created_at?->format('H:i:s') }}</div>
                                    </td>

                                    <td data-label="Sales">
                                        @if ($order->sales)
                                            <span class="gn-chip gn-chip-brand font-mono">{{ $order->sales->kode_sales_ip }}</span>
                                            <div class="mt-1 text-xs text-[#52525B]">{{ $order->sales->nama_sales }}</div>
                                        @else
                                            <span class="gn-chip gn-chip-warning font-mono">TANPA SALES</span>
                                            <div class="mt-1 text-xs text-ink-muted">Langsung / kantor</div>
                                        @endif
                                    </td>

                                    <td data-label="Pelanggan & lokasi" class="min-w-0 max-w-[260px]">
                                        <div class="font-medium text-[#18181B]">{{ $order->nama_pelanggan }}</div>
                                        <div class="mt-0.5 font-mono text-xs text-[#52525B]">{{ $order->no_tlp }}</div>
                                        <div class="mt-0.5 break-words text-xs text-ink-muted">{{ $order->alamat }}</div>
                                        @if (! empty($order->shareloc))
                                            <div class="mt-1.5">
                                                <a
                                                    href="{{ $order->safeSharelocUrl() }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex min-h-[44px] items-center gap-1 text-xs font-medium text-[#393681] hover:underline sm:min-h-0">
                                                    <x-gn-icon name="pin" class="h-3.5 w-3.5" />
                                                    <span>Buka Shareloc Maps</span>
                                                </a>
                                            </div>
                                        @endif
                                    </td>

                                    <td data-label="ODP & paket">
                                        <div class="font-mono text-[13px] font-medium text-[#18181B]">
                                            {{ $order->displayOdpName() }} / P{{ $order->port }}
                                        </div>
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                            @if ($order->tipe_koneksi === 'pppoe')
                                                <span class="gn-chip gn-chip-brand font-mono text-[11px]">PPPoE</span>
                                            @else
                                                <span class="gn-chip gn-chip-warning font-mono text-[11px]">Static IP</span>
                                            @endif
                                            <span class="text-xs text-[#52525B]">{{ $order->paket?->nama_paket }}</span>
                                        </div>
                                    </td>

                                    <td data-label="POE / IP & integrasi" class="min-w-0 max-w-[260px]">
                                        @if ($order->hasil_poe_ip)
                                            <div class="break-all font-mono text-[12.5px] font-medium text-[#18181B]">{{ $order->hasil_poe_ip }}</div>
                                        @else
                                            <x-gn-status status="failed" label="Gagal auto-config" class="text-xs" />
                                        @endif
                                        <div class="mt-0.5 break-all font-mono text-xs text-ink-muted">
                                            {{ $order->usesSerialNumber() ? 'SN' : 'MAC label' }}: {{ $order->mac_address }}
                                        </div>
                                        @if ($order->wan_mac)
                                            <div class="mt-0.5 break-all font-mono text-xs text-ink-muted">MAC WAN: {{ $order->wan_mac }}</div>
                                        @endif
                                        @if ($order->status_sync === 'success' && $order->arp_status === \App\Models\PsbOrder::ARP_STATUS_LOCKED)
                                            <x-gn-status status="success" label="ARP terkunci" class="mt-1 text-xs" />
                                        @elseif ($order->status_sync === 'success' && $order->arp_status === \App\Models\PsbOrder::ARP_STATUS_WAITING)
                                            <x-gn-status status="pending" label="Menunggu ONT online" class="mt-1 text-xs" />
                                        @elseif ($order->status_sync === 'success' && $order->arp_status === \App\Models\PsbOrder::ARP_STATUS_CONFLICT)
                                            <x-gn-status status="failed" label="ARP perlu dicek" class="mt-1 text-xs" />
                                            <div class="mt-0.5 break-words text-xs text-[#B91C1C]">{{ $order->arp_message }}</div>
                                        @endif
                                        @if ($order->latestOntReplacement)
                                            <div class="mt-0.5 break-words text-xs text-[#A16207]">
                                                ONT diganti {{ $order->latestOntReplacement->created_at?->format('d/m/Y H:i') }}
                                                oleh {{ $order->latestOntReplacement->user?->name ?? 'pengguna terhapus' }}.
                                                Lama: <span class="break-all font-mono">{{ $order->latestOntReplacement->old_identifier }}</span>
                                            </div>
                                        @endif
                                        <div class="mt-0.5 text-xs text-[#52525B]">
                                            Teknisi: <span class="font-medium text-[#18181B]">{{ $order->nama_teknisi }}</span>
                                        </div>

                                        {{-- Billing status & retry --}}
                                        @if ($order->billing_status === 'success')
                                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                                <x-gn-status status="success" :label="'Billing: ' . $order->billing_customer_id" class="font-mono text-xs" />
                                                @if ($order->billingTenant)
                                                    <span class="font-mono text-[11px] text-ink-muted">{{ $order->billingTenant->code }}</span>
                                                @endif
                                            </div>
                                        @elseif ($order->status_sync === 'success' && in_array($order->billing_status, ['failed', 'unmatched', 'pending'], true))
                                            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                                <x-gn-status
                                                    :status="$order->billing_status"
                                                    :label="'Billing: ' . ucfirst($order->billing_status)"
                                                    class="text-xs" />
                                                <form method="POST" action="{{ route('admin.orders.retry-billing', $order) }}" class="inline">
                                                    @csrf
                                                    <button type="submit" class="gn-btn gn-btn-danger gn-btn-sm">
                                                        Retry billing
                                                    </button>
                                                </form>
                                            </div>
                                        @endif

                                        {{-- Google Sheets status & retry --}}
                                        @if ($order->gsheet_status === 'success')
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                <x-gn-status status="success" :label="'Sheet: ' . ($order->gsheet_tab_name ?: 'OK')" class="font-mono text-xs" />
                                            </div>
                                        @elseif (config('services.google_sheets.enabled') && $order->status_sync === 'success' && in_array($order->gsheet_status, ['failed', 'pending', 'skipped', null], true))
                                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                                <x-gn-status
                                                    :status="$order->gsheet_status ?? 'pending'"
                                                    :label="'Sheet: ' . ucfirst((string) ($order->gsheet_status ?? 'belum'))"
                                                    class="text-xs" />
                                                <form method="POST" action="{{ route('admin.orders.retry-gsheet', $order) }}" class="inline">
                                                    @csrf
                                                    <button type="submit" class="gn-btn gn-btn-danger gn-btn-sm">
                                                        Retry sheet
                                                    </button>
                                                </form>
                                            </div>
                                        @endif
                                    </td>

                                    <td class="gn-cell-actions text-right">
                                        <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                            <button
                                                type="button"
                                                @click="activePhotoIndex = 0; photoRotation = 0; activePhotoModal = @js($order->adminPhotoModalPayload())"
                                                class="gn-btn gn-btn-secondary gn-btn-sm">
                                                <x-gn-icon name="image" class="h-3.5 w-3.5 text-[#52525B]" />
                                                <span>5 foto PSB</span>
                                            </button>
                                            @if (in_array($order->status_sync, ['success', 'failed'], true))
                                                <button
                                                    type="button"
                                                    data-opens-form="replace-ont-{{ $order->id }}"
                                                    @click="replacingOnt = @js([
                                                        'id' => $order->id,
                                                        'url' => route('admin.orders.replace-ont', $order),
                                                        'nama' => $order->nama_pelanggan,
                                                        'label' => $order->deviceIdentifierLabel(),
                                                        'current' => $order->mac_address,
                                                        'pppoe' => $order->usesSerialNumber(),
                                                        'failed' => $order->status_sync === 'failed',
                                                        'poe_ip' => $order->hasil_poe_ip,
                                                        'brand' => $order->brand_router,
                                                    ])"
                                                    class="gn-btn gn-btn-secondary gn-btn-sm">
                                                    <x-gn-icon name="refresh" class="h-3.5 w-3.5 text-[#52525B]" />
                                                    <span>Ganti ONT</span>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr class="gn-empty-row">
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <div class="text-sm font-medium text-[#18181B]">
                                            Belum ada data pemasangan pada periode atau kategori sales ini
                                        </div>
                                        <p class="mt-1 text-[13px] text-ink-muted">
                                            Pilih rentang periode lain (harian, mingguan, bulanan, tahunan, atau semua waktu) atau reset filter di atas.
                                        </p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($orders->hasPages())
                    <div class="gn-pagination">
                        {{ $orders->links() }}
                    </div>
                @endif
            </section>
        </div>
    </div>

    <x-noc.photo-inspector />
    <x-noc.replace-ont />
</div>
@endsection
