@extends('layouts.app', ['title' => 'Formulir Pasang Baru (PSB) - ISP Auto-PSB'])

@section('content')
@php
$psbResult = session('psb_result');
$odpMap = $odps->mapWithKeys(fn ($o) => [
    $o->id => [
        'nama_odp' => $o->nama_odp,
        'kode_odp' => $o->kode_odp,
        'status_upgrade' => $o->status_upgrade,
    ],
]);
$paketMap = $pakets->mapWithKeys(fn ($p) => [
    $p->id => $p->nama_paket,
]);
$salesMap = $salesList->mapWithKeys(fn ($s) => [
    $s->id => [
        'kode_ip' => $s->kode_sales_ip,
        'kode_pppoe' => $s->kode_sales_pppoe,
        'router' => $s->ipRouter?->nama_router ?? '-',
    ],
]);
$psbFormConfig = [
    'userName' => $user->name,
    'isNonTeam' => $isNonTeam,
    'odpMap' => $odpMap,
    'paketMap' => $paketMap,
    'salesMap' => $salesMap,
    'routing' => $clientRoutingConfig ?? [],
    'initialNama' => (string) old('nama_pelanggan', ''),
    'initialAlamat' => (string) old('alamat', ''),
    'initialShareloc' => (string) old('shareloc', ''),
    'initialNoTlp' => (string) old('no_tlp', ''),
    'initialOdpId' => (string) old('odp_id', ''),
    'initialOdpDetail' => (string) old('odp_detail', ''),
    'initialPort' => (string) old('port', ''),
    'initialPaketId' => (string) old('paket_id', ''),
    'initialSalesId' => (string) old('sales_id', ''),
    'initialMac' => (string) old('mac_address', ''),
    'initialBrand' => (string) old('brand_router', ''),
    'initialJarak' => (string) old('jarak_kabel', ''),
    'initialSignalOdp' => (string) old('signal_odp', ''),
    'initialSignalOnt' => (string) old('signal_ont', ''),
    'initialRekan' => (string) old('rekan_teknisi', ''),
    'serverErrors' => $errors->toArray(),
    'hasResultModal' => $psbResult !== null,
    'resultCopyValue' => (string) ($psbResult['raw_poe_ip'] ?? $psbResult['hasil_poe_ip'] ?? ''),
    'ktpOcrEnabled' => (bool) ($ktpOcrEnabled ?? false),
    'ktpScanUrl' => route('psb.scan-ktp'),
    'ontScanUrl' => route('psb.scan-ont'),
    'csrfToken' => csrf_token(),
];

$userInitials = collect(preg_split('/\s+/', trim((string) $user->name)) ?: [])
    ->filter()
    ->take(2)
    ->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))
    ->implode('') ?: 'GN';

$photoItems = [
    ['field' => 'foto_mac_ont', 'title' => 'MAC / SN ONT', 'hint' => 'Label serial & MAC di belakang ONT', 'sensitive' => false],
    ['field' => 'foto_odp', 'title' => 'ODP', 'hint' => 'Port ODP & redaman OPM terpasang', 'sensitive' => false],
    ['field' => 'foto_kertas_registrasi', 'title' => 'Kertas registrasi', 'hint' => 'Formulir registrasi fisik pelanggan', 'sensitive' => false],
    ['field' => 'foto_ktp_pelanggan', 'title' => 'KTP pelanggan', 'hint' => ($ktpOcrEnabled ?? false) ? 'Nama terbaca otomatis. Dikirim ke grup Telegram tim & arsip NOC' : 'Dikirim ke grup Telegram tim & arsip NOC', 'sensitive' => true],
    ['field' => 'foto_rumah_pelanggan', 'title' => 'Rumah pelanggan', 'hint' => 'Tampak depan lokasi pemasangan', 'sensitive' => false],
];
@endphp

<script id="psb-form-config" type="application/json">@json($psbFormConfig)</script>

<div class="min-h-screen bg-[#F7F8FA] pb-24 lg:pb-12" x-data="psbFormApp()">
    {{-- Compact Sticky Topbar --}}
    <header class="sticky top-0 z-30 border-b border-[#E4E4E7] bg-white">
        <div class="mx-auto flex min-h-[52px] w-full max-w-[1200px] items-center justify-between gap-3 px-4 py-2 sm:px-6">
            <div class="flex min-w-0 items-center gap-2.5">
                <a href="{{ route('psb.create') }}" class="inline-flex min-h-[44px] items-center gap-2 text-[15px] font-semibold tracking-tight text-[#18181B]">
                    <span class="gn-mark" aria-hidden="true">
                        <img src="{{ asset('images/gayuhnet-logo.png') }}" alt="" width="480" height="420">
                    </span>
                    <span>GayuhNet</span>
                </a>
                <span class="hidden text-[#D4D4D8] sm:inline" aria-hidden="true">/</span>
                <span class="hidden truncate text-[13px] font-medium text-[#52525B] sm:inline">Pasang baru</span>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                @if ($user->isAdmin())
                <a
                    href="{{ route('admin.dashboard') }}"
                    class="hidden min-h-[44px] sm:min-h-[36px] items-center gap-1.5 rounded-md border border-[#D4D4D8] bg-white px-3 text-[13px] font-medium text-[#18181B] transition hover:bg-[#F4F4F5] sm:inline-flex">
                    <x-gn-icon name="monitor" class="h-3.5 w-3.5 text-[#52525B]" />
                    <span>Panel NOC</span>
                </a>
                @endif

                <div class="relative" x-data="{ userMenuOpen: false }" @click.outside="userMenuOpen = false" @keydown.escape.window="userMenuOpen = false">
                    <button
                        type="button"
                        @click="userMenuOpen = !userMenuOpen"
                        :aria-expanded="userMenuOpen ? 'true' : 'false'"
                        aria-haspopup="menu"
                        aria-label="Menu akun {{ $user->name }}"
                        class="inline-flex min-h-[44px] sm:min-h-[38px] items-center gap-2 rounded-full border border-[#E4E4E7] bg-white py-1 pl-1.5 pr-2.5 text-xs font-medium text-[#18181B] transition hover:bg-[#F4F4F5]">
                        <span class="inline-flex h-[26px] w-[26px] items-center justify-center rounded-full bg-[#EEF0FA] text-xs font-semibold text-[#393681]">
                            {{ $userInitials }}
                        </span>
                        <span class="hidden max-w-[140px] truncate sm:inline">{{ $user->name }}</span>
                        <x-gn-icon name="chevron-down" class="h-3.5 w-3.5 text-ink-muted" />
                    </button>

                    <div
                        x-show="userMenuOpen"
                        x-cloak
                        role="menu"
                        class="absolute right-0 top-[calc(100%+6px)] z-40 w-56 rounded-lg border border-[#E4E4E7] bg-white p-1.5 shadow-lg">
                        <div class="mb-1 border-b border-[#E4E4E7] px-2.5 py-2">
                            <div class="truncate text-[13px] font-semibold text-[#18181B]">{{ $user->name }}</div>
                            <div class="mt-0.5 font-mono text-xs text-ink-muted">{{ strtoupper($user->role) }}</div>
                        </div>

                        @if ($user->isAdmin())
                        <a
                            href="{{ route('admin.dashboard') }}"
                            role="menuitem"
                            class="flex min-h-[44px] sm:min-h-[38px] w-full items-center gap-2 rounded-md px-2.5 text-[13px] text-[#18181B] transition hover:bg-[#F4F4F5]">
                            <x-gn-icon name="monitor" class="h-4 w-4 text-[#52525B]" />
                            <span>Panel Admin NOC</span>
                        </a>
                        @endif

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                role="menuitem"
                                class="flex min-h-[44px] sm:min-h-[38px] w-full items-center gap-2 rounded-md px-2.5 text-left text-[13px] text-[#B91C1C] transition hover:bg-[#FEF2F2]">
                                <x-gn-icon name="log-out" class="h-4 w-4" />
                                <span>Keluar</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="mx-auto w-full max-w-[1200px] px-4 pt-5 sm:px-6 sm:pt-6">
        {{-- Page Title & Target Telegram Group --}}
        <div class="mb-6 flex flex-col gap-1.5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-[22px] font-semibold tracking-tight text-[#18181B]">Pasang baru</h1>
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[13px] text-[#52525B]">
                    <span>Laporan Telegram:</span>
                    @if (! $isNonTeam && $targetGroup)
                    <span class="inline-flex items-center rounded border border-[#D6DAF0] bg-[#EEF0FA] px-2 py-0.5 font-mono text-xs font-medium text-[#393681]">
                        {{ $targetGroup->nama_grup }}
                    </span>
                    @else
                    <span class="inline-flex items-center rounded border border-[#FDE68A] bg-[#FEFCE8] px-2 py-0.5 font-mono text-xs font-medium text-[#A16207]">
                        {{ $targetGroup?->nama_grup ?? 'ALL TEAM PSB' }} [NON-TIM PSB]
                    </span>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-3 text-xs text-ink-muted tabular-nums">
                <span class="inline-flex items-center gap-1.5" :class="step1Complete() ? 'text-[#15803D] font-medium' : ''">
                    <span x-show="!(step1Complete())" class="h-2 w-2 rounded-full border border-border-control" aria-hidden="true"></span>
                    <span x-show="step1Complete()" x-cloak><x-gn-icon name="check" class="h-3.5 w-3.5" /></span>
                    Pelanggan
                    <span x-show="step1Complete()" x-cloak class="sr-only">(selesai)</span>
                </span>
                <span class="inline-flex items-center gap-1.5" :class="step2Complete() ? 'text-[#15803D] font-medium' : ''">
                    <span x-show="!(step2Complete())" class="h-2 w-2 rounded-full border border-border-control" aria-hidden="true"></span>
                    <span x-show="step2Complete()" x-cloak><x-gn-icon name="check" class="h-3.5 w-3.5" /></span>
                    Jaringan &amp; perangkat
                    <span x-show="step2Complete()" x-cloak class="sr-only">(selesai)</span>
                </span>
                <span class="inline-flex items-center gap-1.5" :class="uploadedPhotosCount() === 5 ? 'text-[#15803D] font-medium' : ''">
                    <span x-show="!(uploadedPhotosCount() === 5)" class="h-2 w-2 rounded-full border border-border-control" aria-hidden="true"></span>
                    <span x-show="uploadedPhotosCount() === 5" x-cloak><x-gn-icon name="check" class="h-3.5 w-3.5" /></span>
                    <span x-text="uploadedPhotosCount() + '/5 foto'">0/5 foto</span>
                    <span x-show="uploadedPhotosCount() === 5" x-cloak class="sr-only">(selesai)</span>
                </span>
            </div>
        </div>

        {{-- Validation Error Summary --}}
        <template x-if="errorList().length > 0">
            <div id="psb-error-summary" class="mb-5 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-[13px] text-[#B91C1C]" role="alert" tabindex="-1">
                <div class="font-semibold">Periksa kembali isian berikut (foto yang sudah dipilih tetap tersimpan):</div>
                <ul class="mt-1.5 list-inside list-disc space-y-0.5 text-xs">
                    <template x-for="(msg, index) in errorList()" :key="index">
                        <li x-text="msg"></li>
                    </template>
                </ul>
            </div>
        </template>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:items-start">
            <form
                x-ref="psbForm"
                method="POST"
                action="{{ route('psb.store') }}"
                enctype="multipart/form-data"
                @submit="handleFormSubmit($event)"
                @input="clearFieldError($event.target.name)"
                class="space-y-8 lg:col-span-7 xl:col-span-8"
                novalidate>
                @csrf

                {{-- 01 PELANGGAN --}}
                <section aria-labelledby="sec-pelanggan">
                    <div class="mb-4 flex items-center gap-2 border-b border-[#E4E4E7] pb-2">
                        <span class="font-mono text-xs font-semibold text-ink-muted">01</span>
                        <h2 id="sec-pelanggan" class="text-[15px] font-semibold text-[#18181B]">Pelanggan</h2>
                    </div>

                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                    <label for="nama_pelanggan" class="text-sm font-medium text-[#18181B]">
                                        Nama pelanggan <span class="text-[#B91C1C]">*</span>
                                    </label>
                                    <div class="flex items-center gap-1.5">
                                        <span
                                            x-show="ktpNameLocked"
                                            x-cloak
                                            class="inline-flex items-center rounded border border-[#BBF7D0] bg-[#F0FDF4] px-1.5 py-0.5 font-mono text-xs font-medium text-[#15803D]">
                                            Dari KTP
                                        </span>
                                        <button
                                            x-show="ktpNameLocked"
                                            x-cloak
                                            type="button"
                                            @click="unlockKtpName()"
                                            class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-md border border-[#D4D4D8] bg-white px-2.5 text-xs font-medium text-[#18181B] transition hover:bg-[#F4F4F5]">
                                            Koreksi
                                        </button>
                                        @if ($ktpOcrEnabled ?? false)
                                        <button
                                            type="button"
                                            @click="triggerKtpScan()"
                                            :disabled="scanningKtp"
                                            class="inline-flex min-h-[44px] sm:min-h-[32px] items-center gap-1.5 rounded-md border border-[#D6DAF0] bg-[#EEF0FA] px-2.5 text-xs font-semibold text-[#393681] transition hover:bg-[#E2E5F6] disabled:opacity-60">
                                            <x-gn-icon name="scan" class="h-3.5 w-3.5" />
                                            <span x-text="scanningKtp ? 'Memindai...' : 'Scan KTP'">Scan KTP</span>
                                        </button>
                                        @endif
                                    </div>
                                </div>
                                <input
                                    id="nama_pelanggan"
                                    name="nama_pelanggan"
                                    aria-describedby="err-nama_pelanggan"
                                    type="text"
                                    x-model="namaPelanggan"
                                    :readonly="ktpNameLocked"
                                    required
                                    :aria-invalid="hasFieldError('nama_pelanggan') ? 'true' : 'false'"
                                    placeholder="{{ ($ktpOcrEnabled ?? false) ? 'Klik Scan KTP atau ketik nama sesuai KTP' : 'Nama sesuai KTP' }}"
                                    class="block min-h-[44px] w-full rounded-md border px-3 py-2.5 text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                    :class="hasFieldError('nama_pelanggan') ? 'border-[#B91C1C] bg-[#FEF2F2]' : (ktpNameLocked ? 'border-[#BBF7D0] bg-[#F0FDF4]' : 'border-border-control bg-white')">
                                <p
                                    x-show="ktpScanStatus !== ''"
                                    x-cloak
                                    aria-live="polite"
                                    class="mt-1.5 text-xs font-medium"
                                    :class="ktpScanTone === 'success' ? 'text-[#15803D]' : (ktpScanTone === 'warning' ? 'text-[#A16207]' : 'text-[#393681]')"
                                    x-text="ktpScanStatus"></p>
                                <p id="err-nama_pelanggan" x-show="hasFieldError('nama_pelanggan')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('nama_pelanggan')"></p>
                            </div>

                            <div>
                                <label for="no_tlp" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                    Nomor WhatsApp <span class="text-[#B91C1C]">*</span>
                                </label>
                                <input
                                    id="no_tlp"
                                    name="no_tlp"
                                    aria-describedby="err-no_tlp"
                                    type="tel"
                                    inputmode="tel"
                                    x-model="noTlp"
                                    required
                                    :aria-invalid="hasFieldError('no_tlp') ? 'true' : 'false'"
                                    placeholder="08xx-xxxx-xxxx"
                                    class="block min-h-[44px] w-full rounded-md border px-3 py-2.5 text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                    :class="hasFieldError('no_tlp') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                                <p id="err-no_tlp" x-show="hasFieldError('no_tlp')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('no_tlp')"></p>
                            </div>
                        </div>

                        <div>
                            <label for="alamat" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                Alamat pemasangan <span class="text-[#B91C1C]">*</span>
                            </label>
                            <textarea
                                id="alamat"
                                name="alamat"
                                aria-describedby="err-alamat"
                                rows="2"
                                x-model="alamat"
                                required
                                :aria-invalid="hasFieldError('alamat') ? 'true' : 'false'"
                                placeholder="Jalan, RT/RW, desa atau patokan lokasi"
                                class="block min-h-[68px] w-full rounded-md border px-3 py-2.5 text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                :class="hasFieldError('alamat') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'"></textarea>
                            <p id="err-alamat" x-show="hasFieldError('alamat')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('alamat')"></p>
                        </div>

                        <div>
                            <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                <label for="shareloc" class="text-sm font-medium text-[#18181B]">
                                    Lokasi GPS / Shareloc <span class="text-[#B91C1C]">*</span>
                                </label>
                                <button
                                    type="button"
                                    @click="fetchCurrentGpsLocation()"
                                    :disabled="fetchingGps"
                                    class="inline-flex min-h-[44px] sm:min-h-[32px] items-center gap-1.5 rounded-md border border-[#D6DAF0] bg-[#EEF0FA] px-2.5 text-xs font-semibold text-[#393681] transition hover:bg-[#E2E5F6] disabled:opacity-60">
                                    <x-gn-icon name="pin" class="h-3.5 w-3.5" />
                                    <span x-text="fetchingGps ? 'Mengambil GPS...' : 'Ambil GPS'">Ambil GPS</span>
                                </button>
                            </div>
                            <input
                                id="shareloc"
                                name="shareloc"
                                aria-describedby="err-shareloc"
                                type="url"
                                x-model="shareloc"
                                required
                                :aria-invalid="hasFieldError('shareloc') ? 'true' : 'false'"
                                placeholder="https://www.google.com/maps?q=-6.924,110.203"
                                class="block min-h-[44px] w-full rounded-md border px-3 py-2.5 font-mono text-sm text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15"
                                :class="hasFieldError('shareloc') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                            <p x-show="gpsStatus !== ''" x-cloak aria-live="polite" class="mt-1.5 text-xs font-medium" :class="gpsError ? 'text-[#B91C1C]' : 'text-[#15803D]'" x-text="gpsStatus"></p>
                            <p id="err-shareloc" x-show="hasFieldError('shareloc')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('shareloc')"></p>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="sales_id" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                    Sales
                                </label>
                                <select
                                    id="sales_id"
                                    name="sales_id"
                                    x-model="selectedSalesId"
                                    class="block min-h-[44px] w-full rounded-md border border-border-control bg-white px-3 py-2.5 text-base text-[#18181B] sm:text-sm">
                                    <option value="">Tanpa sales (langsung / kantor)</option>
                                    @foreach ($salesList as $s)
                                    <option value="{{ $s->id }}">
                                        {{ $s->kode_sales_pppoe }} — {{ $s->nama_sales }} ({{ $s->kode_sales_ip }})
                                    </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="rekan_teknisi" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                    Rekan teknisi
                                </label>
                                <input
                                    id="rekan_teknisi"
                                    name="rekan_teknisi"
                                    type="text"
                                    x-model="rekanTeknisi"
                                    placeholder="Opsional (kosongkan jika sendiri)"
                                    class="block min-h-[44px] w-full rounded-md border border-border-control bg-white px-3 py-2.5 text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm">
                                <p class="mt-1 text-xs text-ink-muted">
                                    Di laporan: <span class="font-mono text-[#18181B]" x-text="formattedTechnicianPreview()"></span>
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- 02 JARINGAN --}}
                <section aria-labelledby="sec-jaringan">
                    <div class="mb-4 flex items-center gap-2 border-b border-[#E4E4E7] pb-2">
                        <span class="font-mono text-xs font-semibold text-ink-muted">02</span>
                        <h2 id="sec-jaringan" class="text-[15px] font-semibold text-[#18181B]">Jaringan</h2>
                    </div>

                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
                            <div class="sm:col-span-5">
                                <label for="odp_id" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                    Prefix ODP <span class="text-[#B91C1C]">*</span>
                                </label>
                                <select
                                    id="odp_id"
                                    name="odp_id"
                                    aria-describedby="err-odp_id"
                                    :aria-invalid="hasFieldError('odp_id') ? 'true' : 'false'"
                                    required
                                    x-ref="odpSelect"
                                    @change="handleOdpChange($event.target.value)"
                                    placeholder="Cari prefix ODP (U, B, AA)...">
                                    <option value="">-- Pilih Prefix ODP --</option>
                                    @foreach ($odps as $odp)
                                    <option
                                        value="{{ $odp->id }}"
                                        data-status="{{ $odp->status_upgrade }}"
                                        data-kode="{{ $odp->kode_odp }}"
                                        @selected((string) old('odp_id') === (string) $odp->id)>
                                        {{ $odp->nama_odp }} {{ $odp->status_upgrade === 'upgrade' ? '[PPPoE]' : '[IP]' }}
                                    </option>
                                    @endforeach
                                </select>
                                <p id="err-odp_id" x-show="hasFieldError('odp_id')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('odp_id')"></p>
                            </div>

                            <div class="grid grid-cols-2 gap-3 sm:col-span-7">
                                <div>
                                    <label for="odp_detail" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                        Detail ODP <span class="text-[#B91C1C]">*</span>
                                    </label>
                                    <div
                                        class="flex min-h-[44px] items-stretch overflow-hidden rounded-md border transition focus-within:border-[#393681] focus-within:ring-2 focus-within:ring-[#393681]/15"
                                        :class="hasFieldError('odp_detail') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                                        <span
                                            class="inline-flex min-w-[40px] shrink-0 items-center justify-center border-r border-[#E4E4E7] bg-[#F2F3F7] px-2 font-mono text-sm font-semibold text-[#393681]"
                                            x-text="currentOdp() ? currentOdp().nama_odp : '-'">-</span>
                                        <input
                                            id="odp_detail"
                                            name="odp_detail"
                                            aria-describedby="err-odp_detail"
                                            type="text"
                                            x-model="odpDetail"
                                            @input="clearOdpDetailError()"
                                            required
                                            maxlength="50"
                                            autocapitalize="characters"
                                            spellcheck="false"
                                            :aria-invalid="hasFieldError('odp_detail') ? 'true' : 'false'"
                                            placeholder="15A, 4, 16C"
                                            class="block w-full border-0 bg-transparent px-3 py-2.5 font-mono text-base uppercase text-[#18181B] focus:outline-none sm:text-sm">
                                    </div>
                                    <p id="err-odp_detail" x-show="hasFieldError('odp_detail')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('odp_detail')"></p>
                                </div>

                                <div>
                                    <label for="port" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                        Port (1–32) <span class="text-[#B91C1C]">*</span>
                                    </label>
                                    <input
                                        id="port"
                                        name="port"
                                        aria-describedby="err-port"
                                        type="number"
                                        inputmode="numeric"
                                        min="1"
                                        max="32"
                                        x-model="port"
                                        required
                                        :aria-invalid="hasFieldError('port') ? 'true' : 'false'"
                                        placeholder="1–32"
                                        class="block min-h-[44px] w-full rounded-md border px-3 py-2.5 font-mono text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                        :class="hasFieldError('port') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                                    <p id="err-port" x-show="hasFieldError('port')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('port')"></p>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label for="paket_id" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                Paket internet <span class="text-[#B91C1C]">*</span>
                            </label>
                            <select
                                id="paket_id"
                                name="paket_id"
                                aria-describedby="err-paket_id"
                                x-model="selectedPaketId"
                                required
                                :aria-invalid="hasFieldError('paket_id') ? 'true' : 'false'"
                                class="block min-h-[44px] w-full rounded-md border bg-white px-3 py-2.5 text-base text-[#18181B] sm:text-sm"
                                :class="hasFieldError('paket_id') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control'">
                                <option value="">-- Pilih Paket --</option>
                                @foreach ($pakets as $paket)
                                <option value="{{ $paket->id }}">
                                    {{ $paket->nama_paket }} ({{ $paket->queue_max_limit }})
                                </option>
                                @endforeach
                            </select>
                            <p id="err-paket_id" x-show="hasFieldError('paket_id')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('paket_id')"></p>
                        </div>

                        <template x-if="currentOdp()">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-[#E4E4E7] bg-[#F2F3F7] px-3 py-2.5 text-xs" aria-live="polite">
                                <div>
                                    <span class="text-ink-muted">ODP lengkap:</span>
                                    <span class="ml-1 font-mono text-[13px] font-semibold text-[#18181B]" x-text="formattedOdpLabel()"></span>
                                    <span x-show="port" x-cloak class="font-mono text-[#52525B]" x-text="' · Port ' + port"></span>
                                </div>
                                <span
                                    x-show="currentOdp().status_upgrade === 'upgrade'"
                                    class="inline-flex items-center rounded border border-[#D6DAF0] bg-white px-2 py-0.5 font-mono text-xs font-medium text-[#393681]">
                                    PPPoE · Secret Baru
                                </span>
                                <span
                                    x-show="currentOdp().status_upgrade !== 'upgrade'"
                                    class="inline-flex items-center rounded border border-[#FDE68A] bg-white px-2 py-0.5 font-mono text-xs font-medium text-[#A16207]">
                                    IP Static · Simple Queue
                                </span>
                            </div>
                        </template>
                    </div>
                </section>

                {{-- 03 PERANGKAT --}}
                <section aria-labelledby="sec-perangkat">
                    <div class="mb-4 flex items-center gap-2 border-b border-[#E4E4E7] pb-2">
                        <span class="font-mono text-xs font-semibold text-ink-muted">03</span>
                        <h2 id="sec-perangkat" class="text-[15px] font-semibold text-[#18181B]">Perangkat</h2>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                <label for="mac_address" class="text-sm font-medium text-[#18181B]">
                                    <span x-text="deviceIdentifierLabel()">MAC Address / SN ONT</span> <span class="text-[#B91C1C]">*</span>
                                </label>
                                <div class="flex items-center gap-1.5">
                                    <span
                                        class="shrink-0 rounded border px-2 py-0.5 font-mono text-xs font-medium"
                                        :class="deviceIdentifierBadgeClass()"
                                        x-text="deviceIdentifierBadgeText()">PILIH ODP</span>
                                    <button
                                        type="button"
                                        @click="openOntScanner()"
                                        :disabled="scanningOnt"
                                        class="inline-flex min-h-[44px] sm:min-h-[32px] items-center gap-1.5 rounded-md border border-[#D6DAF0] bg-[#EEF0FA] px-2.5 text-xs font-semibold text-[#393681] transition hover:bg-[#E2E5F6] disabled:opacity-60">
                                        <x-gn-icon name="scan" class="h-3.5 w-3.5" />
                                        <span x-text="scanningOnt ? 'Memindai...' : ontScanButtonLabel()">Scan Barcode</span>
                                    </button>
                                </div>
                            </div>
                            <input
                                id="mac_address"
                                name="mac_address"
                                aria-describedby="err-mac_address-format err-mac_address"
                                type="text"
                                x-model="macInput"
                                @input="formatDeviceIdentifierInput()"
                                :maxlength="(isUpgradeOdp() || !currentOdp()) ? 64 : 17"
                                required
                                autocapitalize="characters"
                                spellcheck="false"
                                :aria-invalid="(macError !== '' || hasFieldError('mac_address')) ? 'true' : 'false'"
                                :placeholder="deviceIdentifierPlaceholder()"
                                placeholder="Pilih ODP dulu (MAC untuk non-upgrade, SN untuk upgrade)"
                                class="block min-h-[44px] w-full rounded-md border px-3 py-2.5 font-mono text-base uppercase text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                :class="(macError !== '' || hasFieldError('mac_address')) ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                            <p
                                x-show="ontScanStatus !== ''"
                                x-cloak
                                aria-live="polite"
                                class="mt-1.5 text-xs font-medium"
                                :class="ontScanTone === 'success' ? 'text-[#15803D]' : (ontScanTone === 'warning' ? 'text-[#A16207]' : 'text-[#393681]')"
                                x-text="ontScanStatus"></p>
                            <p id="err-mac_address-format" x-show="macError !== ''" x-cloak aria-live="polite" class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="macError"></p>
                            <p id="err-mac_address" x-show="macError === '' && hasFieldError('mac_address')" x-cloak aria-live="polite" class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('mac_address')"></p>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="brand_router" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                    Merek router / ONT <span class="text-[#B91C1C]">*</span>
                                </label>
                                <input
                                    id="brand_router"
                                    name="brand_router"
                                    aria-describedby="err-brand_router"
                                    :aria-invalid="hasFieldError('brand_router') ? 'true' : 'false'"
                                    type="text"
                                    x-model="brandRouter"
                                    required
                                    list="brand_router_presets"
                                    placeholder="ZTE F609 / Huawei"
                                    class="block min-h-[44px] w-full rounded-md border px-3 py-2.5 text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                    :class="hasFieldError('brand_router') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                                <datalist id="brand_router_presets">
                                    <option value="ZTE F609"></option>
                                    <option value="ZTE F670L"></option>
                                    <option value="Huawei HG8245H"></option>
                                    <option value="Huawei EG8145V5"></option>
                                    <option value="FiberHome HG6145D2"></option>
                                    <option value="Nokia G-2425G-A"></option>
                                </datalist>
                                <p id="err-brand_router" x-show="hasFieldError('brand_router')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('brand_router')"></p>
                            </div>

                            <div>
                                <label for="jarak_kabel" class="mb-1.5 block text-sm font-medium text-[#18181B]">
                                    Panjang kabel dropcore <span class="text-[#B91C1C]">*</span>
                                </label>
                                <div class="relative flex items-center">
                                    <input
                                        id="jarak_kabel"
                                        name="jarak_kabel"
                                        aria-describedby="err-jarak_kabel"
                                        :aria-invalid="hasFieldError('jarak_kabel') ? 'true' : 'false'"
                                        type="text"
                                        inputmode="numeric"
                                        x-model="jarakKabel"
                                        @blur="normalizeDistanceUnit()"
                                        required
                                        placeholder="120m"
                                        class="block min-h-[44px] w-full rounded-md border py-2.5 pl-3 pr-14 font-mono text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                        :class="hasFieldError('jarak_kabel') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                                    <span class="pointer-events-none absolute right-3 font-mono text-xs text-ink-muted">meter</span>
                                </div>
                                <p id="err-jarak_kabel" x-show="hasFieldError('jarak_kabel')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('jarak_kabel')"></p>
                            </div>
                        </div>

                        <div>
                            <div class="grid grid-cols-2 gap-3 sm:gap-4">
                                <div>
                                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-1">
                                        <label for="signal_odp" class="text-sm font-medium text-[#18181B]">
                                            Redaman ODP <span class="text-[#B91C1C]">*</span>
                                        </label>
                                        <template x-if="opticalBadge(signalOdp)">
                                            <span class="rounded border px-1.5 py-0.5 font-mono text-xs font-medium" :class="opticalBadge(signalOdp).classes" x-text="opticalBadge(signalOdp).label"></span>
                                        </template>
                                    </div>
                                    <input
                                        id="signal_odp"
                                        name="signal_odp"
                                        aria-describedby="err-signal_odp hint-redaman"
                                        :aria-invalid="hasFieldError('signal_odp') ? 'true' : 'false'"
                                        type="text"
                                        inputmode="decimal"
                                        x-model="signalOdp"
                                        @blur="signalOdp = normalizeOpticalValue(signalOdp)"
                                        required
                                        placeholder="-18.4 dBm"
                                        class="block min-h-[44px] w-full rounded-md border px-3 py-2.5 font-mono text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                        :class="hasFieldError('signal_odp') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                                    <p id="err-signal_odp" x-show="hasFieldError('signal_odp')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('signal_odp')"></p>
                                </div>

                                <div>
                                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-1">
                                        <label for="signal_ont" class="text-sm font-medium text-[#18181B]">
                                            Redaman ONT <span class="text-[#B91C1C]">*</span>
                                        </label>
                                        <template x-if="opticalBadge(signalOnt)">
                                            <span class="rounded border px-1.5 py-0.5 font-mono text-xs font-medium" :class="opticalBadge(signalOnt).classes" x-text="opticalBadge(signalOnt).label"></span>
                                        </template>
                                    </div>
                                    <input
                                        id="signal_ont"
                                        name="signal_ont"
                                        aria-describedby="err-signal_ont hint-redaman"
                                        :aria-invalid="hasFieldError('signal_ont') ? 'true' : 'false'"
                                        type="text"
                                        inputmode="decimal"
                                        x-model="signalOnt"
                                        @blur="signalOnt = normalizeOpticalValue(signalOnt)"
                                        required
                                        placeholder="-20.1 dBm"
                                        class="block min-h-[44px] w-full rounded-md border px-3 py-2.5 font-mono text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm"
                                        :class="hasFieldError('signal_ont') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white'">
                                    <p id="err-signal_ont" x-show="hasFieldError('signal_ont')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('signal_ont')"></p>
                                </div>
                            </div>
                            <p id="hint-redaman" class="mt-1.5 text-xs text-ink-muted">Satuan dBm. Sinyal bagus -8 sampai -22,9 dBm, batas wajar sampai -24,9 dBm.</p>
                        </div>
                    </div>
                </section>

                {{-- 04 DOKUMENTASI (5 MANDATORY PHOTOS) --}}
                <section aria-labelledby="sec-dokumentasi">
                    <div class="mb-2.5 flex items-center justify-between gap-2 border-b border-[#E4E4E7] pb-2">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-semibold text-ink-muted">04</span>
                            <h2 id="sec-dokumentasi" class="text-[15px] font-semibold text-[#18181B]">Dokumentasi</h2>
                        </div>
                        <span
                            class="font-mono text-[13px] font-semibold tabular-nums"
                            :class="uploadedPhotosCount() === 5 ? 'text-[#15803D]' : 'text-[#393681]'"
                            x-text="uploadedPhotosCount() + '/5'">0/5</span>
                    </div>

                    <div class="mb-3 h-[3px] w-full overflow-hidden rounded-full bg-[#E4E4E7]" aria-hidden="true">
                        <div
                            class="h-full transition-all duration-200"
                            :class="uploadedPhotosCount() === 5 ? 'bg-[#15803D]' : 'bg-[#393681]'"
                            :style="`width: ${(uploadedPhotosCount() / 5) * 100}%`"></div>
                    </div>

                    <p class="mb-3 text-xs text-ink-muted">
                        Foto dikompresi otomatis di perangkat Anda agar hemat kuota saat di lapangan.
                    </p>

                    <div class="divide-y divide-[#E4E4E7] overflow-hidden rounded-lg border border-[#E4E4E7] bg-white">
                        @foreach ($photoItems as $item)
                        <div
                            class="flex items-center gap-3 px-3 py-2.5 transition"
                            :class="hasFieldError('{{ $item['field'] }}') ? 'bg-[#FEF2F2]' : ''">
                            {{-- Thumbnail Preview Slot --}}
                            <div
                                class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-md border"
                                :class="photoPreviews['{{ $item['field'] }}'] ? 'border-[#CBD5E1] bg-[#F1F5F9]' : 'border-[#E4E4E7] bg-[#F7F8FA] text-ink-muted'">
                                <template x-if="photoPreviews['{{ $item['field'] }}']">
                                    <img
                                        :src="photoPreviews['{{ $item['field'] }}']"
                                        alt="Pratinjau {{ $item['title'] }}"
                                        class="h-full w-full object-cover">
                                </template>
                                <template x-if="!photoPreviews['{{ $item['field'] }}']">
                                    <x-gn-icon name="plus" class="h-[18px] w-[18px]" />
                                </template>
                            </div>

                            {{-- Photo Info & Status --}}
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium text-[#18181B]">
                                    @if ($item['field'] === 'foto_mac_ont')
                                    <span x-text="photo1Title().replace(/^1\.\s*Foto\s+/i, '')">MAC / SN ONT</span>
                                    @else
                                    {{ $item['title'] }}
                                    @endif
                                    <span class="text-[#B91C1C]">*</span>
                                </div>

                                <div
                                    x-show="photoPreviews['{{ $item['field'] }}']"
                                    x-cloak
                                    class="mt-0.5 flex flex-wrap items-center gap-1 text-xs font-medium text-[#15803D]">
                                    <x-gn-icon name="check" class="h-3.5 w-3.5" />
                                    <span x-text="'Tersedia · ' + (photoMeta['{{ $item['field'] }}'] || 'Siap')"></span>
                                </div>

                                <div
                                    x-show="!photoPreviews['{{ $item['field'] }}']"
                                    class="mt-0.5 flex items-center gap-1 text-xs text-ink-muted">
                                    @if ($item['sensitive'])
                                    <x-gn-icon name="lock" class="h-3 w-3 shrink-0 text-[#52525B]" />
                                    @endif
                                    @if ($item['field'] === 'foto_mac_ont')
                                    <span class="truncate" x-text="photo1Hint()">{{ $item['hint'] }}</span>
                                    @else
                                    <span @class(['truncate' => ! $item['sensitive']])>{{ $item['hint'] }}</span>
                                    @endif
                                </div>

                                @if ($item['field'] === 'foto_ktp_pelanggan' && ($ktpOcrEnabled ?? false))
                                <p
                                    x-show="ktpScanStatus !== ''"
                                    x-cloak
                                    aria-live="polite"
                                    class="mt-1 text-xs font-medium"
                                    :class="ktpScanTone === 'success' ? 'text-[#15803D]' : (ktpScanTone === 'warning' ? 'text-[#A16207]' : 'text-[#393681]')"
                                    x-text="ktpNameLocked && namaPelanggan ? ('Nama terbaca: ' + namaPelanggan) : ktpScanStatus"></p>
                                @endif

                                <p id="err-{{ $item['field'] }}" x-show="hasFieldError('{{ $item['field'] }}')" x-cloak class="mt-1 text-xs font-medium text-[#B91C1C]" x-text="firstFieldError('{{ $item['field'] }}')"></p>
                            </div>

                            {{-- Native Accessible File Trigger --}}
                            <div class="shrink-0">
                                <input
                                    id="{{ $item['field'] }}"
                                    name="{{ $item['field'] }}"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    required
                                    aria-describedby="err-{{ $item['field'] }}"
                                    :aria-invalid="hasFieldError('{{ $item['field'] }}') ? 'true' : 'false'"
                                    @change="handlePhotoSelect($event, '{{ $item['field'] }}')"
                                    class="peer sr-only">
                                <label
                                    for="{{ $item['field'] }}"
                                    class="inline-flex min-h-[44px] sm:min-h-[40px] min-w-[68px] cursor-pointer items-center justify-center rounded-md border px-3 text-[13px] transition peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[#393681]"
                                    :class="photoPreviews['{{ $item['field'] }}'] ? 'border-[#D4D4D8] bg-white font-medium text-[#18181B] hover:bg-[#F4F4F5]' : 'border-[#D6DAF0] bg-[#EEF0FA] font-semibold text-[#393681] hover:bg-[#E2E5F6]'">
                                    <span x-text="photoPreviews['{{ $item['field'] }}'] ? 'Ganti' : 'Ambil'">Ambil</span>
                                    <span class="sr-only">&nbsp;foto {{ $item['title'] }}</span>
                                </label>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </section>

                {{-- SUBMIT ACTION & UPLOAD PROGRESS --}}
                <div class="pt-1">
                    <div x-show="submitting" x-cloak class="mb-3 rounded-md border border-[#E4E4E7] bg-white p-3">
                        <div class="flex items-center justify-between text-xs font-medium text-[#18181B]">
                            <span x-text="uploadProgress < 100 ? 'Mengunggah 5 foto dokumentasi...' : 'Menghubungi RouterOS MikroTik & Telegram...'"></span>
                            <span class="font-mono tabular-nums text-[#393681]" x-text="uploadProgress + '%'"></span>
                        </div>
                        <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-[#E4E4E7]">
                            <div
                                class="h-full bg-[#393681] transition-all duration-200"
                                :style="`width: ${uploadProgress}%`"></div>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="submitting || compressingCount > 0 || scanningKtp || scanningOnt"
                        class="flex min-h-[46px] w-full items-center justify-center gap-2 rounded-md bg-[#393681] px-5 py-3 text-sm font-medium text-white transition hover:bg-[#2D296B] active:bg-[#242159] disabled:cursor-not-allowed disabled:opacity-60">
                        <svg
                            x-show="submitting || compressingCount > 0 || scanningKtp || scanningOnt"
                            x-cloak
                            class="h-4 w-4 animate-spin text-white"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span x-text="compressingCount > 0 ? 'Mengompresi foto...' : (scanningKtp ? 'Membaca nama KTP...' : (scanningOnt ? 'Memindai MAC / SN ONT...' : (submitting ? 'Memproses konfigurasi PSB...' : 'Kirim data PSB')))">
                            Kirim data PSB
                        </span>
                    </button>
                </div>
            </form>

            {{-- DESKTOP STICKY TELEGRAM PREVIEW --}}
            <aside class="hidden lg:col-span-5 lg:sticky lg:top-[72px] lg:block xl:col-span-4">
                <div class="rounded-lg border border-[#E4E4E7] bg-white p-4">
                    <div class="flex items-center justify-between gap-2 border-b border-[#E4E4E7] pb-3">
                        <div>
                            <h2 class="text-sm font-semibold text-[#18181B]">Pratinjau laporan Telegram</h2>
                            <div class="mt-0.5 text-xs text-ink-muted">
                                Tujuan:
                                <span class="font-mono text-[#52525B]">{{ $targetGroup?->nama_grup ?? 'ALL TEAM PSB' }}</span>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="copyPreviewToClipboard()"
                            class="inline-flex min-h-[44px] sm:min-h-[32px] items-center gap-1.5 rounded-md border border-[#D4D4D8] bg-white px-2.5 text-xs font-medium text-[#18181B] transition hover:bg-[#F4F4F5]">
                            <x-gn-icon name="copy" class="h-3.5 w-3.5 text-[#52525B]" />
                            <span x-text="copiedPreview ? 'Tersalin' : 'Salin'">Salin</span>
                        </button>
                    </div>

                    <pre
                        class="mt-3 overflow-x-auto rounded-md border border-[#E4E4E7] bg-[#F7F8FA] p-3 font-mono text-xs leading-relaxed text-[#18181B]"
                        x-text="liveTelegramPreview()"></pre>

                    <div class="mt-3 flex items-center justify-between border-t border-[#E4E4E7] pt-3 text-xs text-[#52525B]">
                        <span>Dokumentasi siap</span>
                        <span class="font-mono font-semibold tabular-nums text-[#18181B]" x-text="uploadedPhotosCount() + '/5 foto'">0/5 foto</span>
                    </div>
                    <p class="mt-2 text-xs leading-relaxed text-ink-muted">
                        Baris <code class="font-mono text-[#18181B]">POE/IP</code> diisi otomatis setelah provisioning MikroTik, lalu dikirim bersama 5 foto ke Telegram tim.
                    </p>
                </div>
            </aside>
        </div>
    </main>

    {{-- MOBILE STICKY BOTTOM BAR --}}
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-[#E4E4E7] bg-white px-4 py-2.5 lg:hidden">
        <div class="mx-auto flex max-w-xl items-center justify-between gap-3">
            <div class="flex min-w-0 items-center gap-2 text-[13px] text-[#52525B]">
                <x-gn-icon name="camera" class="h-4 w-4 text-[#52525B]" />
                <div class="min-w-0 truncate tabular-nums">
                    <span class="font-medium text-[#18181B]" x-text="uploadedPhotosCount() + '/5 foto'">0/5 foto</span>
                    <span class="text-ink-muted" x-text="currentOdp() ? (' · ' + (currentOdp().status_upgrade === 'upgrade' ? 'PPPoE' : 'IP Static')) : ''"></span>
                </div>
            </div>
            <button
                type="button"
                @click="showMobilePreview = true"
                class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 rounded-md border border-[#D4D4D8] bg-white px-3.5 text-[13px] font-medium text-[#18181B] transition hover:bg-[#F4F4F5]">
                <span>Pratinjau</span>
                <x-gn-icon name="arrow-right" class="h-3.5 w-3.5" />
            </button>
        </div>
    </div>

    {{-- ONT BARCODE / QR CAMERA SCANNER MODAL --}}
    <div
        x-show="showOntScannerModal"
        x-cloak
        x-trap.inert.noscroll="showOntScannerModal"
        @keydown.escape.window="closeOntScanner()"
        class="fixed inset-0 z-50 flex items-end justify-center bg-[#18181B]/60 p-3 sm:items-center"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ont-scanner-modal-title">
        <div class="w-full max-w-md rounded-xl border border-[#E4E4E7] bg-white p-4 shadow-2xl sm:p-5">
            <div class="flex items-start justify-between gap-3 border-b border-[#E4E4E7] pb-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 id="ont-scanner-modal-title" class="text-[15px] font-semibold text-[#18181B]" x-text="ontScannerModalTitle()">Scan Barcode / QR ONT</h3>
                        <span
                            class="rounded border px-2 py-0.5 font-mono text-xs font-medium"
                            :class="ontScanMode() === 'sn' ? 'border-[#D6DAF0] bg-[#EEF0FA] text-[#393681]' : (ontScanMode() === 'mac' ? 'border-[#FDE68A] bg-[#FEFCE8] text-[#A16207]' : 'border-[#E4E4E7] bg-[#F2F3F7] text-[#52525B]')"
                            x-text="ontScanMode() === 'sn' ? 'MODE SN' : (ontScanMode() === 'mac' ? 'MODE MAC' : 'AUTO MAC / SN')"></span>
                    </div>
                    <p class="mt-1 text-xs text-[#52525B]">
                        Arahkan kamera ke barcode atau QR Code pada stiker belakang ONT.
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeOntScanner()"
                    aria-label="Tutup scanner"
                    class="inline-flex h-11 w-11 sm:h-9 sm:w-9 shrink-0 items-center justify-center rounded-md text-[#52525B] hover:bg-[#F4F4F5] hover:text-[#18181B]">
                    <x-gn-icon name="x" class="h-[18px] w-[18px]" />
                </button>
            </div>

            <div class="relative mt-3 aspect-[4/3] w-full overflow-hidden rounded-lg border border-[#E4E4E7] bg-[#202127]">
                <video
                    x-ref="ontScannerVideo"
                    playsinline
                    muted
                    autoplay
                    class="h-full w-full object-cover"
                    x-show="ontScannerCameraError === ''"></video>

                <div
                    x-show="ontScannerCameraError === ''"
                    class="pointer-events-none absolute inset-0 flex items-center justify-center p-5">
                    <div class="relative h-32 w-full max-w-[300px] rounded-lg border border-[#F28B12]/80 shadow-[0_0_0_9999px_rgba(24,24,27,0.45)]">
                        <span class="absolute -left-0.5 -top-0.5 h-5 w-5 rounded-tl-md border-l-2 border-t-2 border-white"></span>
                        <span class="absolute -right-0.5 -top-0.5 h-5 w-5 rounded-tr-md border-r-2 border-t-2 border-white"></span>
                        <span class="absolute -bottom-0.5 -left-0.5 h-5 w-5 rounded-bl-md border-b-2 border-l-2 border-white"></span>
                        <span class="absolute -bottom-0.5 -right-0.5 h-5 w-5 rounded-br-md border-b-2 border-r-2 border-white"></span>
                        <div class="absolute inset-x-3 top-1/2 h-px -translate-y-1/2 bg-[#F28B12]"></div>
                    </div>
                </div>

                <div
                    x-show="ontScannerCameraError !== ''"
                    x-cloak
                    class="flex h-full flex-col items-center justify-center p-5 text-center text-white">
                    <x-gn-icon name="camera" class="h-9 w-9 text-[#A1A1AA]" />
                    <p class="mt-2.5 text-xs font-medium text-[#FDE68A]" x-text="ontScannerCameraError"></p>
                    <p class="mt-1 text-xs text-[#A1A1AA]">
                        Gunakan tombol "Scan dari Foto" di bawah untuk membaca barcode atau teks stiker.
                    </p>
                </div>
            </div>

            <p
                x-show="ontScannerModalStatus !== ''"
                x-cloak
                aria-live="polite"
                class="mt-2.5 rounded-md border px-3 py-2 text-xs font-medium"
                :class="ontScannerModalTone === 'warning' ? 'border-[#FDE68A] bg-[#FEFCE8] text-[#A16207]' : (ontScannerModalTone === 'error' ? 'border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C]' : 'border-[#E4E4E7] bg-[#F7F8FA] text-[#18181B]')"
                x-text="ontScannerModalStatus"></p>

            <input
                x-ref="ontPhotoScanInput"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                capture="environment"
                class="hidden"
                @change="handleOntPhotoScan($event)">

            <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        x-show="ontScannerTorchSupported"
                        x-cloak
                        type="button"
                        @click="toggleOntScannerTorch()"
                        class="inline-flex min-h-[44px] sm:min-h-[42px] items-center rounded-md border px-3 text-xs font-medium transition"
                        :class="ontScannerTorchOn ? 'border-[#FDE68A] bg-[#FEFCE8] text-[#A16207]' : 'border-[#D4D4D8] bg-white text-[#18181B] hover:bg-[#F4F4F5]'">
                        <span x-text="ontScannerTorchOn ? 'Senter: ON' : 'Senter: OFF'">Senter: OFF</span>
                    </button>

                    <button
                        type="button"
                        @click="$refs.ontPhotoScanInput.click()"
                        :disabled="scanningOnt"
                        class="inline-flex min-h-[44px] sm:min-h-[42px] items-center gap-1.5 rounded-md bg-[#393681] px-3.5 text-xs font-medium text-white transition hover:bg-[#2D296B] disabled:opacity-60">
                        <span x-text="scanningOnt ? 'Memindai Foto...' : 'Scan dari Foto'">Scan dari Foto</span>
                    </button>
                </div>

                <button
                    type="button"
                    @click="closeOntScanner()"
                    class="inline-flex min-h-[44px] sm:min-h-[42px] items-center rounded-md border border-[#D4D4D8] bg-white px-3.5 text-xs font-medium text-[#18181B] hover:bg-[#F4F4F5]">
                    Batal
                </button>
            </div>
        </div>
    </div>

    {{-- MOBILE TELEGRAM PREVIEW BOTTOM SHEET --}}
    <div
        x-show="showMobilePreview"
        x-cloak
        x-trap.inert.noscroll="showMobilePreview"
        @keydown.escape.window="showMobilePreview = false"
        @click.self="showMobilePreview = false"
        class="fixed inset-0 z-50 flex flex-col justify-end bg-[#18181B]/45 lg:hidden"
        role="dialog"
        aria-modal="true"
        aria-labelledby="mobile-preview-title">
        <div class="flex max-h-[82vh] w-full flex-col rounded-t-[14px] bg-white shadow-2xl">
            <div class="mx-auto mb-1 mt-2.5 h-1 w-9 rounded-full bg-[#D4D4D8]" aria-hidden="true"></div>
            <div class="flex items-center justify-between gap-2 border-b border-[#E4E4E7] px-4 pb-3 pt-1.5">
                <div>
                    <h3 id="mobile-preview-title" class="text-[15px] font-semibold text-[#18181B]">Pratinjau laporan Telegram</h3>
                    <div class="mt-0.5 text-xs text-ink-muted">
                        Tujuan: <span class="font-mono text-[#52525B]">{{ $targetGroup?->nama_grup ?? 'ALL TEAM PSB' }}</span>
                    </div>
                </div>
                <button
                    type="button"
                    @click="showMobilePreview = false"
                    aria-label="Tutup pratinjau"
                    class="inline-flex h-11 w-11 sm:h-9 sm:w-9 items-center justify-center rounded-md text-[#52525B] hover:bg-[#F4F4F5]">
                    <x-gn-icon name="x" class="h-[18px] w-[18px]" />
                </button>
            </div>
            <div class="overflow-y-auto px-4 py-3.5">
                <pre
                    class="whitespace-pre-wrap break-words rounded-md border border-[#E4E4E7] bg-[#F7F8FA] p-3 font-mono text-xs leading-relaxed text-[#18181B]"
                    x-text="liveTelegramPreview()"></pre>
            </div>
            <div class="flex items-center gap-2 border-t border-[#E4E4E7] px-4 py-3">
                <button
                    type="button"
                    @click="copyPreviewToClipboard()"
                    class="inline-flex min-h-[44px] sm:min-h-[42px] flex-1 items-center justify-center gap-1.5 rounded-md border border-[#D4D4D8] bg-white px-3 text-[13px] font-medium text-[#18181B] hover:bg-[#F4F4F5]">
                    <x-gn-icon name="copy" class="h-4 w-4 text-[#52525B]" />
                    <span x-text="copiedPreview ? 'Tersalin' : 'Salin teks'">Salin teks</span>
                </button>
                <button
                    type="button"
                    @click="showMobilePreview = false"
                    class="inline-flex min-h-[44px] sm:min-h-[42px] items-center justify-center rounded-md bg-[#393681] px-5 text-[13px] font-medium text-white hover:bg-[#2D296B]">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    {{-- PROVISIONING RESULT MODAL --}}
    @if ($psbResult !== null)
    <div
        x-show="showResultModal"
        x-cloak
        x-trap.inert.noscroll="showResultModal"
        @keydown.escape.window="showResultModal = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#18181B]/60 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="psb-result-title">
        <div class="w-full max-w-md rounded-xl border border-[#E4E4E7] bg-white p-5 shadow-2xl sm:p-6">
            @if (($psbResult['status_sync'] ?? '') === 'success')
            <div class="flex items-center gap-3">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-[#BBF7D0] bg-[#F0FDF4] text-[#15803D]">
                    <x-gn-icon name="check" class="h-5 w-5" />
                </span>
                <div>
                    <h3 id="psb-result-title" class="text-base font-semibold text-[#18181B]">Konfigurasi MikroTik selesai</h3>
                    <p class="text-xs text-[#52525B]">
                        {{ ($psbResult['tipe_koneksi'] ?? '') === 'pppoe' ? 'PPPoE Secret berhasil dibuat di router utama.' : 'Simple Queue siap. MAC ONT dikunci otomatis setelah ONT online di IP ini.' }}
                    </p>
                </div>
            </div>

            <div class="mt-4 rounded-lg border border-[#D6DAF0] bg-[#EEF0FA]/60 p-3.5">
                <div class="text-xs font-medium text-[#52525B]">
                    {{ ($psbResult['tipe_koneksi'] ?? '') === 'pppoe' ? 'Username PPPoE pelanggan' : 'IP Address Static pelanggan' }}
                </div>
                <div class="mt-1 break-all font-mono text-base font-semibold text-[#18181B]">
                    {{ $psbResult['raw_poe_ip'] }}
                </div>

                <button
                    type="button"
                    @click="copyResultToClipboard()"
                    class="mt-3 flex min-h-[44px] sm:min-h-[42px] w-full items-center justify-center gap-2 rounded-md bg-[#393681] px-4 py-2 text-[13px] font-medium text-white transition hover:bg-[#2D296B]">
                    <x-gn-icon name="copy" class="h-4 w-4" />
                    <span x-text="copied ? 'Tersalin ke clipboard' : 'Salin POE / IP'">Salin POE / IP</span>
                </button>
            </div>
            @else
            <div class="flex items-center gap-3">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-[#FDE68A] bg-[#FEFCE8] text-[#A16207]">
                    <x-gn-icon name="alert-triangle" class="h-5 w-5" />
                </span>
                <div>
                    <h3 id="psb-result-title" class="text-base font-semibold text-[#18181B]">Data PSB tersimpan (menunggu NOC)</h3>
                    <p class="text-xs text-[#A16207]">Laporan telah dikirim ke Telegram dengan penanda CEK NOC.</p>
                </div>
            </div>

            <div class="mt-4 rounded-md border border-[#FECACA] bg-[#FEF2F2] p-3.5 text-xs text-[#B91C1C]">
                <div class="font-semibold">{{ $psbResult['hasil_poe_ip'] }}</div>
                @if (! empty($psbResult['error_log']))
                <div class="mt-1.5 font-mono">Pesan RouterOS: {{ $psbResult['error_log'] }}</div>
                @else
                <div class="mt-1.5">Tim NOC telah menerima notifikasi otomatis untuk tindak lanjut konfigurasi.</div>
                @endif
            </div>
            @endif

            <dl class="mt-4 divide-y divide-[#E4E4E7] text-xs">
                <div class="flex justify-between gap-3 py-2">
                    <dt class="text-ink-muted">Pelanggan</dt>
                    <dd class="font-medium text-[#18181B]">{{ $psbResult['nama_pelanggan'] }}</dd>
                </div>
                <div class="flex justify-between gap-3 py-2">
                    <dt class="text-ink-muted">ODP / Port</dt>
                    <dd class="font-mono font-medium text-[#18181B]">{{ $psbResult['odp_nama'] }} / Port {{ $psbResult['port'] }}</dd>
                </div>
                <div class="flex justify-between gap-3 py-2">
                    <dt class="text-ink-muted">Paket / Sales</dt>
                    <dd class="font-medium text-[#18181B]">{{ $psbResult['paket_nama'] }} / {{ $psbResult['sales_kode'] }}</dd>
                </div>
                <div class="flex justify-between gap-3 py-2">
                    <dt class="text-ink-muted">{{ ($psbResult['tipe_koneksi'] ?? '') === 'pppoe' ? 'SN ONT' : 'MAC Address' }}</dt>
                    <dd class="font-mono font-medium text-[#18181B]">{{ $psbResult['mac_address'] }}</dd>
                </div>
                <div class="flex justify-between gap-3 py-2">
                    <dt class="text-ink-muted">Teknisi</dt>
                    <dd class="font-medium text-[#18181B]">{{ $psbResult['nama_teknisi'] }}</dd>
                </div>
            </dl>

            <div class="mt-5">
                <button
                    type="button"
                    @click="showResultModal = false"
                    class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-[#D4D4D8] bg-white px-4 py-2.5 text-[13px] font-medium text-[#18181B] hover:bg-[#F4F4F5]">
                    Tutup &amp; input pelanggan berikutnya
                </button>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection
