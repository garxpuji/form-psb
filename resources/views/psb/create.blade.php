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
@endphp

<script id="psb-form-config" type="application/json">@json($psbFormConfig)</script>

<div
    class="min-h-screen pb-24 lg:pb-14"
    x-data="psbFormApp()">
    <header class="border-b border-[#124670] bg-[#072A47] text-white">
        <div class="mx-auto flex w-full max-w-[1600px] flex-wrap items-center justify-between gap-3 px-3.5 py-3 sm:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-11 w-14 shrink-0 items-center justify-center rounded-lg bg-white p-1">
                    <img
                        src="{{ asset('images/gayuhnet-logo.png') }}"
                        alt="Gayuhnet"
                        width="480"
                        height="420"
                        class="h-full w-auto object-contain">
                </span>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-base font-extrabold text-white sm:text-lg">{{ $user->name }}</h1>
                        <span class="rounded border border-[#7DD3FC] bg-[#0B3B63] px-2 py-0.5 font-mono text-xs font-bold text-[#BAE6FD]">
                            {{ strtoupper($user->role) }}
                        </span>
                    </div>
                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-[#E0F2FE]">
                        <span>Tujuan laporan Telegram:</span>
                        @if (! $isNonTeam && $targetGroup)
                        <span class="inline-flex items-center rounded bg-[#D1FAE5] px-2 py-0.5 font-mono text-xs font-bold text-[#065F46]">
                            {{ $targetGroup->nama_grup }}
                        </span>
                        @else
                        <span class="inline-flex items-center rounded bg-[#FEF3C7] px-2 py-0.5 font-mono text-xs font-bold text-[#78350F]">
                            {{ $targetGroup?->nama_grup ?? 'ALL TEAM PSB' }} [NON-TIM PSB]
                        </span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                @if ($user->isAdmin())
                <a
                    href="{{ route('admin.dashboard') }}"
                    class="inline-flex min-h-[44px] items-center rounded-lg border border-[#7DD3FC] bg-[#005F99] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#054A78] active:bg-[#043A5E]">
                    Panel Admin NOC
                </a>
                @endif

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex min-h-[44px] items-center rounded-lg border border-[#7DD3FC]/80 bg-[#0B3B63] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#991B1B] active:bg-[#7F1D1D]">
                        Keluar
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto w-full max-w-[1600px] px-3.5 pt-4 sm:px-6 sm:pt-5 lg:px-8">
        {{-- 3-Step Outdoor Completion Progress Bar --}}
        <div class="mb-4 grid grid-cols-3 gap-2 rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-2.5 shadow-sm sm:gap-3 sm:p-3.5" aria-label="Progres Pengisian Formulir PSB">
            <div class="flex items-center gap-2 rounded-xl border px-2.5 py-2 text-xs transition" :class="step1Complete() ? 'border-[#059669] bg-[#D1FAE5] text-[#065F46]' : 'border-[#7FA6C9] bg-[#EDF5FC] text-[#06233B]'">
                <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full font-mono text-xs font-extrabold" :class="step1Complete() ? 'bg-[#059669] text-white' : 'bg-[#005F99] text-white'" x-text="step1Complete() ? '✓' : '1'">1</span>
                <div class="min-w-0">
                    <div class="truncate font-extrabold sm:hidden">Data</div>
                    <div class="hidden truncate font-extrabold sm:block">Pelanggan</div>
                    <div class="hidden truncate text-[11px] sm:block">Nama, WA & GPS</div>
                </div>
            </div>

            <div class="flex items-center gap-2 rounded-xl border px-2.5 py-2 text-xs transition" :class="step2Complete() ? 'border-[#059669] bg-[#D1FAE5] text-[#065F46]' : 'border-[#7FA6C9] bg-[#EDF5FC] text-[#06233B]'">
                <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full font-mono text-xs font-extrabold" :class="step2Complete() ? 'bg-[#059669] text-white' : 'bg-[#005F99] text-white'" x-text="step2Complete() ? '✓' : '2'">2</span>
                <div class="min-w-0">
                    <div class="truncate font-extrabold sm:hidden">Optik</div>
                    <div class="hidden truncate font-extrabold sm:block">ODP & Optik</div>
                    <div class="hidden truncate text-[11px] sm:block" x-text="step2Subtitle()">MAC / SN & Redaman dBm</div>
                </div>
            </div>

            <div class="flex items-center gap-2 rounded-xl border px-2.5 py-2 text-xs transition" :class="uploadedPhotosCount() === 5 ? 'border-[#059669] bg-[#D1FAE5] text-[#065F46]' : 'border-[#7FA6C9] bg-[#EDF5FC] text-[#06233B]'">
                <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full font-mono text-xs font-extrabold" :class="uploadedPhotosCount() === 5 ? 'bg-[#059669] text-white' : 'bg-[#005F99] text-white'" x-text="uploadedPhotosCount() === 5 ? '✓' : '3'">3</span>
                <div class="min-w-0">
                    <div class="truncate font-extrabold" x-text="uploadedPhotosCount() + '/5 Foto'">0/5 Foto</div>
                    <div class="hidden truncate text-[11px] sm:block">Kompresi Otomatis</div>
                </div>
            </div>
        </div>

        <template x-if="errorList().length > 0">
            <div id="psb-error-summary" class="mb-4 rounded-xl border-2 border-[#DC2626] bg-[#FEE2E2] p-3.5 text-xs text-[#991B1B]" role="alert" tabindex="-1">
                <div class="font-bold">Periksa kembali isian formulir PSB berikut (foto yang sudah Anda pilih tetap aman):</div>
                <ul class="mt-1.5 list-inside list-disc space-y-1 font-semibold">
                    <template x-for="(msg, index) in errorList()" :key="index">
                        <li x-text="msg"></li>
                    </template>
                </ul>
            </div>
        </template>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:items-start">
            <form
                x-ref="psbForm"
                method="POST"
                action="{{ route('psb.store') }}"
                enctype="multipart/form-data"
                @submit="handleFormSubmit($event)"
                class="space-y-4 sm:space-y-5 lg:col-span-8"
                novalidate>
                @csrf

                <div class="grid grid-cols-1 gap-4 sm:gap-5 md:grid-cols-2">
                    {{-- SECTION 1: CUSTOMER & LOCATION --}}
                    <section class="flex flex-col justify-between rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between border-b border-[#7FA6C9] pb-2.5">
                                <h2 class="text-[clamp(1rem,1.6vw,1.125rem)] font-extrabold text-[#06233B]">1. Data Pelanggan & Lokasi</h2>
                                <span class="rounded bg-[#EDF5FC] px-2 py-0.5 font-mono text-xs font-bold text-[#005F99]">Wajib *</span>
                            </div>

                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <label for="nama_pelanggan" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                        Nama Pelanggan <span class="text-[#991B1B]">*</span>
                                    </label>
                                    <div class="flex items-center gap-1.5">
                                        <span
                                            x-show="ktpNameLocked"
                                            x-cloak
                                            class="inline-flex items-center rounded border border-[#059669] bg-[#D1FAE5] px-2 py-0.5 font-mono text-[11px] font-bold text-[#065F46]">
                                            Terbaca dari KTP
                                        </span>
                                        <button
                                            x-show="ktpNameLocked"
                                            x-cloak
                                            type="button"
                                            @click="unlockKtpName()"
                                            class="inline-flex min-h-[34px] items-center rounded-lg border border-[#4A7396] bg-[#EDF5FC] px-2.5 py-1 text-[11px] font-bold text-[#06233B] transition hover:bg-[#E0F2FE]">
                                            Koreksi Manual
                                        </button>
                                        @if ($ktpOcrEnabled ?? false)
                                        <button
                                            type="button"
                                            @click="triggerKtpScan()"
                                            :disabled="scanningKtp"
                                            class="inline-flex min-h-[38px] items-center gap-1.5 rounded-lg bg-[#005F99] px-3 py-1.5 text-xs font-bold text-white transition hover:bg-[#054A78] active:bg-[#043A5E] disabled:opacity-60">
                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h3l2-2h4l2 2h3a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                                                <circle cx="12" cy="12" r="3" />
                                            </svg>
                                            <span x-text="scanningKtp ? 'Memindai KTP...' : 'Scan KTP'">Scan KTP</span>
                                        </button>
                                        @endif
                                    </div>
                                </div>
                                <input
                                    id="nama_pelanggan"
                                    name="nama_pelanggan"
                                    type="text"
                                    x-model="namaPelanggan"
                                    :readonly="ktpNameLocked"
                                    required
                                    :aria-invalid="hasFieldError('nama_pelanggan') ? 'true' : 'false'"
                                    placeholder="{{ ($ktpOcrEnabled ?? false) ? 'Klik Scan KTP atau ketik nama sesuai KTP' : 'Contoh: ASTONI / NURHAIDA' }}"
                                    class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2.5 text-sm font-semibold text-[#06233B]"
                                    :class="hasFieldError('nama_pelanggan') ? 'border-[#DC2626] bg-[#FEF2F2]' : (ktpNameLocked ? 'border-[#059669] bg-[#ECFDF5]' : 'border-[#4A7396] bg-white')">
                                <p
                                    x-show="ktpScanStatus !== ''"
                                    x-cloak
                                    aria-live="polite"
                                    class="mt-1.5 text-xs font-bold"
                                    :class="ktpScanTone === 'success' ? 'text-[#065F46]' : (ktpScanTone === 'warning' ? 'text-[#92400E]' : 'text-[#005F99]')"
                                    x-text="ktpScanStatus"></p>
                                <p x-show="hasFieldError('nama_pelanggan')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('nama_pelanggan')"></p>
                            </div>

                            <div>
                                <label for="no_tlp" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    No. Telepon / WhatsApp <span class="text-[#991B1B]">*</span>
                                </label>
                                <input
                                    id="no_tlp"
                                    name="no_tlp"
                                    type="tel"
                                    inputmode="tel"
                                    x-model="noTlp"
                                    required
                                    :aria-invalid="hasFieldError('no_tlp') ? 'true' : 'false'"
                                    placeholder="Contoh: 081234567890"
                                    class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2.5 text-sm font-semibold text-[#06233B]"
                                    :class="hasFieldError('no_tlp') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                <p x-show="hasFieldError('no_tlp')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('no_tlp')"></p>
                            </div>

                            <div>
                                <label for="alamat" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    Alamat Pemasangan <span class="text-[#991B1B]">*</span>
                                </label>
                                <textarea
                                    id="alamat"
                                    name="alamat"
                                    rows="2"
                                    x-model="alamat"
                                    required
                                    :aria-invalid="hasFieldError('alamat') ? 'true' : 'false'"
                                    placeholder="Tulis alamat rumah atau patokan lokasi pemasangan"
                                    class="mt-1.5 block w-full rounded-lg border-[1.5px] px-3.5 py-2.5 text-sm font-semibold text-[#06233B]"
                                    :class="hasFieldError('alamat') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'"></textarea>
                                <p x-show="hasFieldError('alamat')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('alamat')"></p>
                            </div>

                            <div class="rounded-xl border border-[#4A7396] bg-[#EDF5FC] p-3.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <label for="shareloc" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                        Link Shareloc / Koordinat GPS <span class="text-[#991B1B]">*</span>
                                    </label>
                                    <button
                                        type="button"
                                        @click="fetchCurrentGpsLocation()"
                                        :disabled="fetchingGps"
                                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg bg-[#005F99] px-3 py-2 text-xs font-bold text-white transition hover:bg-[#054A78] active:bg-[#043A5E] disabled:opacity-60">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        <span x-text="fetchingGps ? 'Mengambil GPS...' : 'Ambil Titik GPS Saat Ini'">Ambil Titik GPS Saat Ini</span>
                                    </button>
                                </div>
                                <input
                                    id="shareloc"
                                    name="shareloc"
                                    type="url"
                                    x-model="shareloc"
                                    required
                                    :aria-invalid="hasFieldError('shareloc') ? 'true' : 'false'"
                                    placeholder="https://www.google.com/maps?q=-6.200,106.816"
                                    class="mt-2 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2 font-mono text-xs font-bold text-[#06233B]"
                                    :class="hasFieldError('shareloc') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                <p x-show="gpsStatus !== ''" x-cloak class="mt-1.5 text-xs font-bold" :class="gpsError ? 'text-[#991B1B]' : 'text-[#065F46]'" x-text="gpsStatus"></p>
                                <p x-show="hasFieldError('shareloc')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('shareloc')"></p>
                            </div>

                            <div>
                                <label for="sales_id" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    Kode Sales (Pilih Sales atau Tanpa Sales)
                                </label>
                                <select
                                    id="sales_id"
                                    name="sales_id"
                                    x-model="selectedSalesId"
                                    class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3.5 py-2.5 text-sm font-semibold text-[#06233B]">
                                    <option value="">-- Tanpa Sales (Langsung / Kantor) --</option>
                                    @foreach ($salesList as $s)
                                    <option value="{{ $s->id }}">
                                        {{ $s->kode_sales_pppoe }} - {{ $s->nama_sales }} (Queue: {{ $s->kode_sales_ip }})
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mt-5 border-t border-[#7FA6C9] pt-4">
                            <label for="rekan_teknisi" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                Rekan Teknisi (Opsional)
                            </label>
                            <input
                                id="rekan_teknisi"
                                name="rekan_teknisi"
                                type="text"
                                x-model="rekanTeknisi"
                                placeholder="Kosongkan jika sendiri (contoh: nopal)"
                                class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3.5 py-2.5 text-sm font-semibold text-[#06233B]">
                            <p class="mt-1.5 text-xs font-semibold text-[#2C5270]">
                                Nama teknisi di laporan: <span class="font-mono font-bold text-[#06233B]" x-text="formattedTechnicianPreview()"></span>
                            </p>
                        </div>
                    </section>

                    {{-- SECTION 2: ODP, PACKAGE & OPTICAL TELEMETRY --}}
                    <section class="space-y-4 rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5">
                        <div class="border-b border-[#7FA6C9] pb-2.5">
                            <h2 class="text-[clamp(1rem,1.6vw,1.125rem)] font-extrabold text-[#06233B]">2. ODP, Paket & Parameter Optik ONT</h2>
                        </div>

                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <label for="odp_id" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    Grup ODP (Ketik untuk Cari) <span class="text-[#991B1B]">*</span>
                                </label>
                                <div class="mt-1.5">
                                    <select
                                        id="odp_id"
                                        name="odp_id"
                                        required
                                        x-ref="odpSelect"
                                        @change="handleOdpChange($event.target.value)"
                                        placeholder="Pilih grup ODP (misal: U, B, AA)...">
                                        <option value="">-- Pilih Grup ODP --</option>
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
                                </div>
                                <p x-show="hasFieldError('odp_id')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('odp_id')"></p>
                            </div>

                            <div>
                                <label for="odp_detail" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    Nomor / Detail ODP <span class="text-[#991B1B]">*</span>
                                </label>
                                <div class="mt-1.5 flex min-h-[46px] items-stretch overflow-hidden rounded-lg border-[1.5px]" :class="hasFieldError('odp_detail') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                    <span
                                        class="inline-flex min-w-[44px] shrink-0 items-center justify-center border-r border-[#7FA6C9] bg-[#EDF5FC] px-2.5 font-mono text-sm font-extrabold text-[#005F99]"
                                        x-text="currentOdp() ? currentOdp().nama_odp : '-'">-</span>
                                    <input
                                        id="odp_detail"
                                        name="odp_detail"
                                        type="text"
                                        x-model="odpDetail"
                                        @input="clearOdpDetailError()"
                                        required
                                        maxlength="50"
                                        autocapitalize="characters"
                                        spellcheck="false"
                                        :aria-invalid="hasFieldError('odp_detail') ? 'true' : 'false'"
                                        placeholder="Misal: 15A, 4, 16C"
                                        class="block w-full border-0 bg-transparent px-3 py-2.5 font-mono text-sm font-bold uppercase text-[#06233B] focus:outline-none focus:ring-0">
                                </div>
                                <p x-show="hasFieldError('odp_detail')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('odp_detail')"></p>
                            </div>
                        </div>

                        <template x-if="currentOdp()">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#4A7396] bg-[#EDF5FC] px-3 py-2 text-xs">
                                <div class="font-bold text-[#2C5270]">
                                    ODP Lengkap:
                                    <span class="font-mono font-extrabold text-[#06233B]" x-text="formattedOdpLabel()"></span>
                                    <span x-show="port" x-cloak class="font-mono font-bold text-[#005F99]" x-text="' / Port ' + port"></span>
                                </div>
                                <span
                                    x-show="currentOdp().status_upgrade === 'upgrade'"
                                    class="inline-flex items-center rounded border border-[#0284C7] bg-[#E0F2FE] px-2 py-0.5 font-mono font-bold text-[#075985]">
                                    [PPPoE] Buat Secret Baru
                                </span>
                                <span
                                    x-show="currentOdp().status_upgrade !== 'upgrade'"
                                    class="inline-flex items-center rounded border border-[#D97706] bg-[#FEF3C7] px-2 py-0.5 font-mono font-bold text-[#78350F]">
                                    [IP] Simple Queue + Static ARP
                                </span>
                            </div>
                        </template>

                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <label for="port" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    Port ODP (1-32) <span class="text-[#991B1B]">*</span>
                                </label>
                                <input
                                    id="port"
                                    name="port"
                                    type="number"
                                    inputmode="numeric"
                                    min="1"
                                    max="32"
                                    x-model="port"
                                    required
                                    :aria-invalid="hasFieldError('port') ? 'true' : 'false'"
                                    placeholder="1 s/d 32"
                                    class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2.5 font-mono text-sm font-bold text-[#06233B]"
                                    :class="hasFieldError('port') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                <p x-show="hasFieldError('port')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('port')"></p>
                            </div>

                            <div>
                                <label for="paket_id" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    Paket Internet <span class="text-[#991B1B]">*</span>
                                </label>
                                <select
                                    id="paket_id"
                                    name="paket_id"
                                    x-model="selectedPaketId"
                                    required
                                    :aria-invalid="hasFieldError('paket_id') ? 'true' : 'false'"
                                    class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2.5 text-sm font-semibold text-[#06233B]"
                                    :class="hasFieldError('paket_id') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                    <option value="">-- Pilih Paket --</option>
                                    @foreach ($pakets as $paket)
                                    <option value="{{ $paket->id }}">
                                        {{ $paket->nama_paket }} ({{ $paket->queue_max_limit }})
                                    </option>
                                    @endforeach
                                </select>
                                <p x-show="hasFieldError('paket_id')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('paket_id')"></p>
                            </div>
                        </div>

                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label for="mac_address" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    <span x-text="deviceIdentifierLabel()">MAC Address / SN ONT</span> <span class="text-[#991B1B]">*</span>
                                </label>
                                <div class="flex items-center gap-1.5">
                                    <span
                                        class="shrink-0 rounded border px-2 py-0.5 font-mono text-xs font-bold"
                                        :class="deviceIdentifierBadgeClass()"
                                        x-text="deviceIdentifierBadgeText()">PILIH ODP</span>
                                    <button
                                        type="button"
                                        @click="openOntScanner()"
                                        :disabled="scanningOnt"
                                        class="inline-flex min-h-[38px] items-center gap-1.5 rounded-lg bg-[#005F99] px-3 py-1.5 text-xs font-bold text-white transition hover:bg-[#054A78] active:bg-[#043A5E] disabled:opacity-60">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 7V5a2 2 0 012-2h2m10 0h2a2 2 0 012 2v2m0 10v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 8v8m3-8v8m4-8v8m3-8v8" />
                                        </svg>
                                        <span x-text="scanningOnt ? 'Memindai...' : ontScanButtonLabel()">Scan Barcode</span>
                                    </button>
                                </div>
                            </div>
                            <input
                                id="mac_address"
                                name="mac_address"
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
                                class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2.5 font-mono text-sm font-bold uppercase text-[#06233B]"
                                :class="(macError !== '' || hasFieldError('mac_address')) ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                            <p
                                x-show="ontScanStatus !== ''"
                                x-cloak
                                aria-live="polite"
                                class="mt-1.5 text-xs font-bold"
                                :class="ontScanTone === 'success' ? 'text-[#065F46]' : (ontScanTone === 'warning' ? 'text-[#92400E]' : 'text-[#005F99]')"
                                x-text="ontScanStatus"></p>
                            <p x-show="macError !== ''" x-cloak aria-live="polite" class="mt-1 text-xs font-bold text-[#991B1B]" x-text="macError"></p>
                            <p x-show="macError === '' && hasFieldError('mac_address')" x-cloak aria-live="polite" class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('mac_address')"></p>
                        </div>

                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <label for="brand_router" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    Brand Router / ONT <span class="text-[#991B1B]">*</span>
                                </label>
                                <input
                                    id="brand_router"
                                    name="brand_router"
                                    type="text"
                                    x-model="brandRouter"
                                    required
                                    list="brand_router_presets"
                                    placeholder="ZTE F609 / Huawei"
                                    class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2.5 text-sm font-semibold text-[#06233B]"
                                    :class="hasFieldError('brand_router') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                <datalist id="brand_router_presets">
                                    <option value="ZTE F609"></option>
                                    <option value="ZTE F670L"></option>
                                    <option value="Huawei HG8245H"></option>
                                    <option value="Huawei EG8145V5"></option>
                                    <option value="FiberHome HG6145D2"></option>
                                    <option value="Nokia G-2425G-A"></option>
                                </datalist>
                                <p x-show="hasFieldError('brand_router')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('brand_router')"></p>
                            </div>

                            <div>
                                <label for="jarak_kabel" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                    Jarak Kabel Dropcore <span class="text-[#991B1B]">*</span>
                                </label>
                                <div class="relative mt-1.5 flex items-center">
                                    <input
                                        id="jarak_kabel"
                                        name="jarak_kabel"
                                        type="text"
                                        inputmode="numeric"
                                        x-model="jarakKabel"
                                        @blur="normalizeDistanceUnit()"
                                        required
                                        placeholder="Contoh: 120m"
                                        class="block min-h-[46px] w-full rounded-lg border-[1.5px] py-2.5 pl-3.5 pr-12 font-mono text-sm font-bold text-[#06233B]"
                                        :class="hasFieldError('jarak_kabel') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                    <span class="pointer-events-none absolute right-3 font-mono text-xs font-bold text-[#2C5270]">meter</span>
                                </div>
                                <p x-show="hasFieldError('jarak_kabel')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('jarak_kabel')"></p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <div class="flex items-center justify-between gap-1">
                                    <label for="signal_odp" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                        Signal ODP (dBm) <span class="text-[#991B1B]">*</span>
                                    </label>
                                    <template x-if="opticalBadge(signalOdp)">
                                        <span class="rounded border px-1.5 py-0.5 font-mono text-[11px] font-bold" :class="opticalBadge(signalOdp).classes" x-text="opticalBadge(signalOdp).label"></span>
                                    </template>
                                </div>
                                <input
                                    id="signal_odp"
                                    name="signal_odp"
                                    type="text"
                                    inputmode="decimal"
                                    x-model="signalOdp"
                                    @blur="signalOdp = normalizeOpticalValue(signalOdp)"
                                    required
                                    placeholder="Contoh: -17.4 dBm"
                                    class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2.5 font-mono text-sm font-bold text-[#06233B]"
                                    :class="hasFieldError('signal_odp') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                <p x-show="hasFieldError('signal_odp')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('signal_odp')"></p>
                            </div>

                            <div>
                                <div class="flex items-center justify-between gap-1">
                                    <label for="signal_ont" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                                        Signal ONT (dBm) <span class="text-[#991B1B]">*</span>
                                    </label>
                                    <template x-if="opticalBadge(signalOnt)">
                                        <span class="rounded border px-1.5 py-0.5 font-mono text-[11px] font-bold" :class="opticalBadge(signalOnt).classes" x-text="opticalBadge(signalOnt).label"></span>
                                    </template>
                                </div>
                                <input
                                    id="signal_ont"
                                    name="signal_ont"
                                    type="text"
                                    inputmode="decimal"
                                    x-model="signalOnt"
                                    @blur="signalOnt = normalizeOpticalValue(signalOnt)"
                                    required
                                    placeholder="Contoh: -18.2 dBm"
                                    class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] px-3.5 py-2.5 font-mono text-sm font-bold text-[#06233B]"
                                    :class="hasFieldError('signal_ont') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white'">
                                <p x-show="hasFieldError('signal_ont')" x-cloak class="mt-1 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('signal_ont')"></p>
                            </div>
                        </div>
                    </section>
                </div>

                {{-- SECTION 3: 5 MANDATORY INSTALLATION PHOTOS WITH AUTO-COMPRESSION --}}
                <section class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#7FA6C9] pb-2.5">
                        <div>
                            <h2 class="text-[clamp(1rem,1.6vw,1.125rem)] font-extrabold text-[#06233B]">3. Lampiran 5 Foto Wajib Instalasi</h2>
                            <p class="text-xs font-medium text-[#2C5270]">Foto kamera dikompresi otomatis di perangkat Anda agar hemat kuota & cepat terkirim di jaringan lapangan.</p>
                        </div>
                        <span
                            class="inline-flex items-center rounded-md border px-2.5 py-1 font-mono text-xs font-bold"
                            :class="uploadedPhotosCount() === 5 ? 'border-[#059669] bg-[#D1FAE5] text-[#065F46]' : 'border-[#D97706] bg-[#FEF3C7] text-[#78350F]'"
                            x-text="uploadedPhotosCount() + '/5 FOTO SIAP'"></span>
                    </div>

                    @php
                    $photoItems = [
                        ['field' => 'foto_mac_ont', 'title' => '1. Foto MAC ONT', 'hint' => 'Label serial & MAC di belakang ONT'],
                        ['field' => 'foto_odp', 'title' => '2. Foto ODP', 'hint' => 'Port ODP & redaman OPM terpasang'],
                        ['field' => 'foto_kertas_registrasi', 'title' => '3. Foto Kertas Registrasi', 'hint' => 'Formulir registrasi fisik pelanggan'],
                        ['field' => 'foto_ktp_pelanggan', 'title' => '4. Foto KTP Pelanggan', 'hint' => ($ktpOcrEnabled ?? false) ? 'Otomatis scan nama & disimpan privat' : 'Disimpan terenkripsi privat (bukan publik)'],
                        ['field' => 'foto_rumah_pelanggan', 'title' => '5. Foto Rumah Pelanggan', 'hint' => 'Tampak depan rumah lokasi pasang'],
                    ];
                    @endphp

                    <div class="mt-4 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5">
                        @foreach ($photoItems as $item)
                        <div
                            class="flex flex-col justify-between rounded-xl border-[1.5px] p-3.5 transition"
                            :class="hasFieldError('{{ $item['field'] }}') ? 'border-[#DC2626] bg-[#FEF2F2]' : (photoPreviews['{{ $item['field'] }}'] ? 'border-[#059669] bg-[#EDF5FC]' : 'border-[#4A7396] bg-[#EDF5FC]')">
                            <div>
                                <div class="flex items-start justify-between gap-1.5">
                                    <label for="{{ $item['field'] }}" class="text-xs font-extrabold uppercase text-[#06233B]">
                                        @if ($item['field'] === 'foto_mac_ont')
                                        <span x-text="photo1Title()">1. Foto MAC / SN ONT</span> <span class="text-[#991B1B]">*</span>
                                        @else
                                        {{ $item['title'] }} <span class="text-[#991B1B]">*</span>
                                        @endif
                                    </label>
                                    <span
                                        x-show="photoMeta['{{ $item['field'] }}']"
                                        x-cloak
                                        class="shrink-0 rounded border border-[#059669] bg-[#D1FAE5] px-1.5 py-0.5 font-mono text-[11px] font-bold text-[#065F46]"
                                        x-text="photoMeta['{{ $item['field'] }}']">
                                    </span>
                                </div>
                                @if ($item['field'] === 'foto_mac_ont')
                                <p class="mt-0.5 text-xs font-medium text-[#2C5270]" x-text="photo1Hint()">{{ $item['hint'] }}</p>
                                @else
                                <p class="mt-0.5 text-xs font-medium text-[#2C5270]">{{ $item['hint'] }}</p>
                                @endif

                                <template x-if="photoPreviews['{{ $item['field'] }}']">
                                    <div class="mt-2.5 overflow-hidden rounded-lg border border-[#4A7396] bg-white">
                                        <img
                                            :src="photoPreviews['{{ $item['field'] }}']"
                                            alt="Pratinjau {{ $item['title'] }}"
                                            class="h-32 w-full object-cover">
                                    </div>
                                </template>
                            </div>

                            <div class="mt-3">
                                <input
                                    id="{{ $item['field'] }}"
                                    name="{{ $item['field'] }}"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    required
                                    @change="handlePhotoSelect($event, '{{ $item['field'] }}')"
                                    class="block w-full text-xs font-semibold text-[#06233B] file:mr-2.5 file:min-h-[44px] file:cursor-pointer file:rounded-lg file:border-0 file:bg-[#005F99] file:px-3.5 file:py-2 file:text-xs file:font-bold file:text-white hover:file:bg-[#054A78]">
                                @if ($item['field'] === 'foto_ktp_pelanggan' && ($ktpOcrEnabled ?? false))
                                <p
                                    x-show="ktpScanStatus !== ''"
                                    x-cloak
                                    aria-live="polite"
                                    class="mt-1.5 text-xs font-bold"
                                    :class="ktpScanTone === 'success' ? 'text-[#065F46]' : (ktpScanTone === 'warning' ? 'text-[#92400E]' : 'text-[#005F99]')"
                                    x-text="ktpNameLocked && namaPelanggan ? ('Nama terbaca: ' + namaPelanggan) : ktpScanStatus"></p>
                                @endif
                                <p x-show="hasFieldError('{{ $item['field'] }}')" x-cloak class="mt-1.5 text-xs font-bold text-[#991B1B]" x-text="firstFieldError('{{ $item['field'] }}')"></p>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </section>

                {{-- SUBMIT ACTION & LIVE UPLOAD PROGRESS BAR --}}
                <div class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm">
                    <div x-show="submitting" x-cloak class="mb-3.5">
                        <div class="flex items-center justify-between text-xs font-bold text-[#06233B]">
                            <span x-text="uploadProgress < 100 ? 'Mengunggah 5 Foto Dokumentasi...' : 'Menghubungi RouterOS MikroTik & Telegram...'"></span>
                            <span class="font-mono" x-text="uploadProgress + '%'"></span>
                        </div>
                        <div class="mt-1.5 h-3 w-full overflow-hidden rounded-full border border-[#4A7396] bg-[#EDF5FC]">
                            <div
                                class="h-full bg-[#005F99] transition-all duration-200"
                                :style="`width: ${uploadProgress}%`"></div>
                        </div>
                    </div>

                    <div class="sm:flex sm:items-center sm:justify-between sm:gap-4">
                        <div class="mb-3 text-xs font-medium text-[#2C5270] sm:mb-0">
                            Pastikan titik Shareloc, redaman optik, dan kelima foto dokumentasi sudah sesuai sebelum dikirim.
                        </div>
                        <button
                            type="submit"
                            :disabled="submitting || compressingCount > 0 || scanningKtp || scanningOnt"
                            class="flex min-h-[50px] w-full shrink-0 items-center justify-center gap-2.5 rounded-xl bg-[#005F99] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#054A78] active:bg-[#043A5E] disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto">
                            <svg
                                x-show="submitting || compressingCount > 0 || scanningKtp || scanningOnt"
                                x-cloak
                                class="h-5 w-5 animate-spin text-white"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <span x-text="compressingCount > 0 ? 'Mengompresi Foto...' : (scanningKtp ? 'Membaca Nama KTP...' : (scanningOnt ? 'Memindai MAC / SN ONT...' : (submitting ? 'Memproses Konfigurasi PSB...' : 'Kirim Data PSB & Buat Konfigurasi MikroTik')))">
                                Kirim Data PSB & Buat Konfigurasi MikroTik
                            </span>
                        </button>
                    </div>
                </div>
            </form>

            {{-- DESKTOP STICKY TELEGRAM PREVIEW --}}
            <aside class="hidden space-y-4 lg:col-span-4 lg:sticky lg:top-5 lg:block">
                <div class="rounded-2xl border-2 border-[#072A47] bg-[#072A47] p-4 text-white shadow-sm sm:p-5">
                    <div class="flex items-center justify-between border-b border-[#174E7C] pb-3">
                        <h2 class="text-base font-extrabold text-white">Pratinjau Laporan Telegram</h2>
                        <span class="rounded border border-[#7DD3FC] bg-[#005F99] px-2 py-0.5 font-mono text-xs font-bold text-white">
                            [AUTO-NOC]
                        </span>
                    </div>

                    <pre
                        class="mt-3.5 overflow-x-auto rounded-xl border border-[#174E7C] bg-[#051F36] p-3.5 font-mono text-xs leading-relaxed text-[#E0F2FE]"
                        x-text="liveTelegramPreview()"></pre>

                    <div class="mt-3.5 rounded-xl border border-[#174E7C] bg-[#0B3B63] p-3 text-xs text-[#E0F2FE]">
                        <div class="font-bold text-white">Pengiriman Teks & 5 Foto Dokumentasi</div>
                        <p class="mt-1 leading-relaxed">
                            Aplikasi mengisi baris <code class="font-mono text-white">POE/IP</code> dengan username PPPoE atau IP Static dari MikroTik, lalu mengirimkannya bersama album 5 foto ke grup Telegram tim Anda.
                        </p>
                    </div>
                </div>
            </aside>
        </div>
    </main>

    {{-- MOBILE STICKY BOTTOM BAR FOR INSTANT TELEGRAM PREVIEW --}}
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-[#124670] bg-[#072A47] px-3.5 py-2.5 text-white shadow-lg lg:hidden">
        <div class="mx-auto flex max-w-xl items-center justify-between gap-2">
            <div class="min-w-0 text-xs">
                <div class="font-extrabold text-white" x-text="uploadedPhotosCount() + '/5 Foto · ' + (currentOdp() ? (currentOdp().status_upgrade === 'upgrade' ? 'Mode PPPoE' : 'Mode Static IP') : 'ODP Belum Dipilih')"></div>
                <div class="truncate text-[#BAE6FD]" x-text="namaPelanggan ? ('Pelanggan: ' + namaPelanggan) : 'Isi data & cek pratinjau Telegram'"></div>
            </div>
            <button
                type="button"
                @click="showMobilePreview = true"
                class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 rounded-xl border border-[#7DD3FC] bg-[#005F99] px-3.5 py-2 text-xs font-bold text-white hover:bg-[#054A78]">
                <span>Cek Laporan</span>
            </button>
        </div>
    </div>

    {{-- ONT BARCODE / QR CAMERA SCANNER MODAL --}}
    <div
        x-show="showOntScannerModal"
        x-cloak
        x-trap.inert.noscroll="showOntScannerModal"
        @keydown.escape.window="closeOntScanner()"
        class="fixed inset-0 z-50 flex items-end justify-center bg-[#06233B]/85 p-3 sm:items-center"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ont-scanner-modal-title">
        <div class="w-full max-w-md rounded-2xl border-2 border-[#005F99] bg-white p-4 shadow-2xl sm:p-5">
            <div class="flex items-start justify-between gap-3 border-b border-[#7FA6C9] pb-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 id="ont-scanner-modal-title" class="text-sm font-extrabold text-[#06233B]" x-text="ontScannerModalTitle()">Scan Barcode / QR ONT</h3>
                        <span
                            class="rounded border px-2 py-0.5 font-mono text-[11px] font-bold"
                            :class="ontScanMode() === 'sn' ? 'border-[#0284C7] bg-[#E0F2FE] text-[#075985]' : (ontScanMode() === 'mac' ? 'border-[#D97706] bg-[#FEF3C7] text-[#78350F]' : 'border-[#7FA6C9] bg-[#EDF5FC] text-[#06233B]')"
                            x-text="ontScanMode() === 'sn' ? 'MODE SN' : (ontScanMode() === 'mac' ? 'MODE MAC' : 'AUTO MAC / SN')"></span>
                    </div>
                    <p class="mt-0.5 text-xs font-medium text-[#2C5270]">
                        Arahkan kamera ke barcode atau QR Code pada stiker belakang ONT.
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeOntScanner()"
                    class="min-h-[40px] shrink-0 rounded-lg border border-[#4A7396] bg-[#EDF5FC] px-3 py-1.5 text-xs font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                    Tutup
                </button>
            </div>

            <div class="relative mt-3 aspect-[4/3] w-full overflow-hidden rounded-xl border-2 border-[#072A47] bg-[#051F36]">
                <video
                    x-ref="ontScannerVideo"
                    playsinline
                    muted
                    autoplay
                    class="h-full w-full object-cover"
                    x-show="ontScannerCameraError === ''"></video>

                {{-- Barcode targeting frame overlay --}}
                <div
                    x-show="ontScannerCameraError === ''"
                    class="pointer-events-none absolute inset-0 flex items-center justify-center p-5">
                    <div class="relative h-32 w-full max-w-[300px] rounded-xl border-2 border-[#38BDF8] shadow-[0_0_0_9999px_rgba(5,31,54,0.45)]">
                        <span class="absolute -left-0.5 -top-0.5 h-5 w-5 rounded-tl-lg border-l-4 border-t-4 border-[#7DD3FC]"></span>
                        <span class="absolute -right-0.5 -top-0.5 h-5 w-5 rounded-tr-lg border-r-4 border-t-4 border-[#7DD3FC]"></span>
                        <span class="absolute -bottom-0.5 -left-0.5 h-5 w-5 rounded-bl-lg border-b-4 border-l-4 border-[#7DD3FC]"></span>
                        <span class="absolute -bottom-0.5 -right-0.5 h-5 w-5 rounded-br-lg border-b-4 border-r-4 border-[#7DD3FC]"></span>
                        <div class="absolute inset-x-3 top-1/2 h-0.5 -translate-y-1/2 bg-[#38BDF8]/90"></div>
                    </div>
                </div>

                {{-- Fallback notice when camera stream is blocked/unavailable (e.g. non-HTTPS) --}}
                <div
                    x-show="ontScannerCameraError !== ''"
                    x-cloak
                    class="flex h-full flex-col items-center justify-center p-5 text-center text-white">
                    <svg class="h-10 w-10 text-[#7DD3FC]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h3l2-2h4l2 2h3a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                        <circle cx="12" cy="12" r="3" />
                    </svg>
                    <p class="mt-2.5 text-xs font-bold text-[#FEF3C7]" x-text="ontScannerCameraError"></p>
                    <p class="mt-1 text-[11px] text-[#BAE6FD]">
                        Anda tetap bisa memindai barcode/QR atau teks stiker menggunakan tombol "Scan dari Foto" di bawah.
                    </p>
                </div>
            </div>

            <p
                x-show="ontScannerModalStatus !== ''"
                x-cloak
                aria-live="polite"
                class="mt-2.5 rounded-lg border px-3 py-2 text-xs font-bold"
                :class="ontScannerModalTone === 'warning' ? 'border-[#D97706] bg-[#FEF3C7] text-[#78350F]' : (ontScannerModalTone === 'error' ? 'border-[#DC2626] bg-[#FEE2E2] text-[#991B1B]' : 'border-[#7FA6C9] bg-[#EDF5FC] text-[#06233B]')"
                x-text="ontScannerModalStatus"></p>

            <input
                x-ref="ontPhotoScanInput"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                capture="environment"
                class="hidden"
                @change="handleOntPhotoScan($event)">

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        x-show="ontScannerTorchSupported"
                        x-cloak
                        type="button"
                        @click="toggleOntScannerTorch()"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border-[1.5px] px-3.5 py-2 text-xs font-bold transition"
                        :class="ontScannerTorchOn ? 'border-[#D97706] bg-[#FEF3C7] text-[#78350F]' : 'border-[#4A7396] bg-[#EDF5FC] text-[#06233B] hover:bg-[#E0F2FE]'">
                        <span x-text="ontScannerTorchOn ? 'Senter: ON' : 'Senter: OFF'">Senter: OFF</span>
                    </button>

                    <button
                        type="button"
                        @click="$refs.ontPhotoScanInput.click()"
                        :disabled="scanningOnt"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-[#005F99] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#054A78] active:bg-[#043A5E] disabled:opacity-60">
                        <span x-text="scanningOnt ? 'Memindai Foto...' : 'Scan dari Foto'">Scan dari Foto</span>
                    </button>
                </div>

                <button
                    type="button"
                    @click="closeOntScanner()"
                    class="inline-flex min-h-[44px] items-center rounded-xl border-[1.5px] border-[#4A7396] bg-white px-3.5 py-2 text-xs font-bold text-[#06233B] hover:bg-[#EDF5FC]">
                    Batal
                </button>
            </div>
        </div>
    </div>

    {{-- MOBILE TELEGRAM PREVIEW DRAWER --}}
    <div
        x-show="showMobilePreview"
        x-cloak
        x-trap.inert.noscroll="showMobilePreview"
        @keydown.escape.window="showMobilePreview = false"
        class="fixed inset-0 z-50 flex items-end justify-center bg-[#06233B]/80 p-3 sm:items-center lg:hidden"
        role="dialog"
        aria-modal="true"
        aria-labelledby="mobile-preview-title">
        <div class="w-full max-w-lg rounded-2xl border-2 border-[#7DD3FC] bg-[#072A47] p-4 text-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-[#174E7C] pb-2.5">
                <h3 id="mobile-preview-title" class="text-sm font-extrabold">Pratinjau Laporan Telegram [AUTO-NOC]</h3>
                <button
                    type="button"
                    @click="showMobilePreview = false"
                    class="min-h-[44px] rounded-lg border border-[#7DD3FC] bg-[#0B3B63] px-3 py-1.5 text-xs font-bold text-white">
                    Tutup
                </button>
            </div>
            <pre
                class="mt-3 max-h-[60vh] overflow-auto rounded-xl border border-[#174E7C] bg-[#051F36] p-3 font-mono text-xs leading-relaxed text-[#E0F2FE]"
                x-text="liveTelegramPreview()"></pre>
        </div>
    </div>

    {{-- PROVISIONING RESULT MODAL --}}
    @if ($psbResult !== null)
    <div
        x-show="showResultModal"
        x-cloak
        x-trap.inert.noscroll="showResultModal"
        @keydown.escape.window="showResultModal = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#06233B]/80 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="psb-result-title">
        <div class="w-full max-w-md rounded-2xl border-2 border-[#005F99] bg-white p-5 shadow-2xl sm:p-6">
            @if (($psbResult['status_sync'] ?? '') === 'success')
            <div class="flex items-center gap-3">
                <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[#059669] bg-[#D1FAE5] text-[#065F46]">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </span>
                <div>
                    <h3 id="psb-result-title" class="text-base font-extrabold text-[#06233B]">Konfigurasi MikroTik Selesai</h3>
                    <p class="text-xs font-medium text-[#2C5270]">
                        {{ ($psbResult['tipe_koneksi'] ?? '') === 'pppoe' ? 'Aplikasi telah membuat PPPoE Secret di router utama' : 'Aplikasi telah mengaktifkan Simple Queue dan Static ARP' }}
                    </p>
                </div>
            </div>

            <div class="mt-5 rounded-xl border-2 border-[#005F99] bg-[#EDF5FC] p-4">
                <div class="text-xs font-bold uppercase tracking-wider text-[#2C5270]">
                    {{ ($psbResult['tipe_koneksi'] ?? '') === 'pppoe' ? 'Username PPPoE Pelanggan' : 'IP Address Static Pelanggan' }}
                </div>
                <div class="mt-1.5 break-all font-mono text-lg font-extrabold text-[#06233B]">
                    {{ $psbResult['raw_poe_ip'] }}
                </div>

                <button
                    type="button"
                    @click="copyResultToClipboard()"
                    class="mt-3 flex min-h-[46px] w-full items-center justify-center gap-2 rounded-xl bg-[#005F99] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#054A78] active:bg-[#043A5E]">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                    </svg>
                    <span x-text="copied ? 'Tersalin ke Clipboard!' : 'Salin POE / IP ke Clipboard'">Salin POE / IP ke Clipboard</span>
                </button>
            </div>
            @else
            <div class="flex items-center gap-3">
                <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[#D97706] bg-[#FEF3C7] text-[#78350F]">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
                    </svg>
                </span>
                <div>
                    <h3 id="psb-result-title" class="text-base font-extrabold text-[#06233B]">Data PSB Tersimpan (Menunggu NOC)</h3>
                    <p class="text-xs font-semibold text-[#78350F]">Aplikasi telah mengirim laporan ke Telegram dengan penanda CEK NOC.</p>
                </div>
            </div>

            <div class="mt-4 rounded-xl border-2 border-[#DC2626] bg-[#FEE2E2] p-4 text-xs text-[#991B1B]">
                <div class="font-bold">{{ $psbResult['hasil_poe_ip'] }}</div>
                @if (! empty($psbResult['error_log']))
                <div class="mt-1.5 font-mono text-xs">Pesan RouterOS: {{ $psbResult['error_log'] }}</div>
                @else
                <div class="mt-1.5 font-medium text-xs">Tim NOC telah menerima notifikasi otomatis untuk tindak lanjut konfigurasi.</div>
                @endif
            </div>
            @endif

            <dl class="mt-4 divide-y divide-[#7FA6C9] text-xs">
                <div class="flex justify-between py-2">
                    <dt class="font-semibold text-[#2C5270]">Pelanggan</dt>
                    <dd class="font-bold text-[#06233B]">{{ $psbResult['nama_pelanggan'] }}</dd>
                </div>
                <div class="flex justify-between py-2">
                    <dt class="font-semibold text-[#2C5270]">ODP / Port</dt>
                    <dd class="font-bold text-[#06233B]">{{ $psbResult['odp_nama'] }} / Port {{ $psbResult['port'] }}</dd>
                </div>
                <div class="flex justify-between py-2">
                    <dt class="font-semibold text-[#2C5270]">Paket / Sales</dt>
                    <dd class="font-bold text-[#06233B]">{{ $psbResult['paket_nama'] }} / {{ $psbResult['sales_kode'] }}</dd>
                </div>
                <div class="flex justify-between py-2">
                    <dt class="font-semibold text-[#2C5270]">{{ ($psbResult['tipe_koneksi'] ?? '') === 'pppoe' ? 'SN ONT' : 'MAC Address' }}</dt>
                    <dd class="font-mono font-bold text-[#06233B]">{{ $psbResult['mac_address'] }}</dd>
                </div>
                <div class="flex justify-between py-2">
                    <dt class="font-semibold text-[#2C5270]">Teknisi</dt>
                    <dd class="font-bold text-[#06233B]">{{ $psbResult['nama_teknisi'] }}</dd>
                </div>
            </dl>

            <div class="mt-5">
                <button
                    type="button"
                    @click="showResultModal = false"
                    class="flex min-h-[46px] w-full items-center justify-center rounded-xl border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-4 py-2.5 text-sm font-bold text-[#06233B] hover:bg-[#E0F2FE] active:bg-[#D0E6F8]">
                    Tutup & Input Pelanggan Berikutnya
                </button>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection
