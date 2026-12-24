@extends('layouts.admin', ['title' => 'Pusat Sinkronisasi'])

@section('content')
<div class="space-y-5">
    {{-- HERO: SYNC SEMUA SEKALIGUS --}}
    <div class="rounded-2xl border-2 border-[#072A47] bg-[#072A47] p-5 text-white shadow-sm sm:p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <div class="inline-flex items-center rounded-md border border-[#7DD3FC] bg-[#0B3B63] px-2.5 py-0.5 font-mono text-xs font-bold text-[#BAE6FD]">
                    PUSAT SINKRONISASI TERPADU
                </div>
                <h1 class="mt-2 text-xl font-extrabold text-white sm:text-2xl">Sinkronisasi MikroTik, Billing CI3 & Google Sheets</h1>
                <p class="mt-1 text-xs leading-relaxed text-[#E0F2FE] sm:text-sm">
                    Jalankan sinkronisasi seluruh integrasi dalam satu klik atau pilih layanan tertentu di bawah ini.
                </p>
            </div>

            <form
                method="POST"
                action="{{ route('admin.sync.all') }}"
                data-confirm="Jalankan sinkronisasi menyeluruh untuk MikroTik, Billing CI3, dan Google Sheets sekarang?">
                @csrf
                <button
                    type="submit"
                    class="inline-flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl border-2 border-[#7DD3FC] bg-[#005F99] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-[#054A78] active:bg-[#043A5E] lg:w-auto">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span>Sync Semua Sekaligus</span>
                </button>
            </form>
        </div>
    </div>

    {{-- GRID KARTU INTEGRASI --}}
    <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
        {{-- 1. MIKROTIK SLOT IP --}}
        <section class="flex flex-col justify-between rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-5 shadow-sm">
            <div>
                <div class="flex items-start justify-between gap-2 border-b border-[#7FA6C9] pb-3">
                    <div>
                        <h2 class="text-base font-extrabold text-[#06233B]">1. Sinkronisasi Slot IP MikroTik</h2>
                        <p class="mt-0.5 text-xs font-medium text-[#2C5270]">Tarik ulang daftar Simple Queue & Static ARP dari router distribusi.</p>
                    </div>
                    <span class="shrink-0 rounded-md border border-[#0284C7] bg-[#E0F2FE] px-2.5 py-1 font-mono text-xs font-bold text-[#075985]">
                        {{ $slotStats['routers_count'] }} Router
                    </span>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2.5 text-center">
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-3">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Tersedia</div>
                        <div class="mt-1 font-mono text-lg font-extrabold text-[#065F46]">{{ $slotStats['available'] }}</div>
                    </div>
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-3">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Terpakai</div>
                        <div class="mt-1 font-mono text-lg font-extrabold text-[#06233B]">{{ $slotStats['used'] }}</div>
                    </div>
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-3">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Sync Terakhir</div>
                        <div class="mt-1 font-mono text-xs font-bold text-[#06233B]">
                            {{ $slotStats['last_synced_at'] ? \Illuminate\Support\Carbon::parse($slotStats['last_synced_at'])->diffForHumans() : 'Belum Pernah' }}
                        </div>
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.sync.mikrotik') }}" class="mt-4 space-y-3 border-t border-[#E2EEF8] pt-4">
                @csrf
                <div>
                    <label for="sync_router_id" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                        Target Router Distribusi
                    </label>
                    <select
                        id="sync_router_id"
                        name="router_id"
                        placeholder="Ketik nama router atau pilih semua..."
                        class="mt-1.5 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                        <option value="">-- Semua Router Distribusi ({{ $slotStats['routers_count'] }}) --</option>
                        @foreach ($distributionRouters as $router)
                        <option value="{{ $router->id }}">
                            {{ $router->nama_router }} ({{ $router->ip_host }}) — {{ $router->available_slots_count }} kosong / {{ $router->used_slots_count }} terpakai
                        </option>
                        @endforeach
                    </select>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <a href="{{ route('admin.slots.index') }}" class="text-xs font-bold text-[#005F99] hover:underline">
                        Lihat Slot Monitor IP &rarr;
                    </a>
                    <button
                        type="submit"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-[#005F99] px-4 py-2 text-xs font-bold text-white transition hover:bg-[#054A78]">
                        Sync Slot MikroTik
                    </button>
                </div>
            </form>
        </section>

        {{-- 2. BILLING CI3 --}}
        <section class="flex flex-col justify-between rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-5 shadow-sm">
            <div>
                <div class="flex items-start justify-between gap-2 border-b border-[#7FA6C9] pb-3">
                    <div>
                        <h2 class="text-base font-extrabold text-[#06233B]">2. Sinkronisasi Billing CI3</h2>
                        <p class="mt-0.5 text-xs font-medium text-[#2C5270]">Kirim ulang order PSB sukses yang gagal atau belum cocok routing ke tenant billing.</p>
                    </div>
                    <span class="shrink-0 rounded-md border border-[#059669] bg-[#D1FAE5] px-2.5 py-1 font-mono text-xs font-bold text-[#065F46]">
                        {{ $billingStats['active_tenants'] }} Tenant Aktif
                    </span>
                </div>

                <div class="mt-4 grid grid-cols-4 gap-2 text-center">
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-2.5">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Sukses</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#065F46]">{{ $billingStats['success'] }}</div>
                    </div>
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-2.5">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Antre</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#005F99]">{{ $billingStats['pending'] }}</div>
                    </div>
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#FEF2F2] p-2.5">
                        <div class="text-[11px] font-bold uppercase text-[#991B1B]">Gagal</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#991B1B]">{{ $billingStats['failed'] }}</div>
                    </div>
                    <div class="rounded-xl border border-[#D97706] bg-[#FEF3C7] p-2.5">
                        <div class="text-[11px] font-bold uppercase text-[#78350F]">Unmatched</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#78350F]">{{ $billingStats['unmatched'] }}</div>
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.sync.billing') }}" class="mt-4 space-y-3 border-t border-[#E2EEF8] pt-4">
                @csrf
                <div>
                    <label for="sync_billing_tenant_id" class="block text-xs font-bold uppercase tracking-wider text-[#06233B]">
                        Filter Tenant Billing
                    </label>
                    <select
                        id="sync_billing_tenant_id"
                        name="billing_tenant_id"
                        placeholder="Ketik nama atau kode tenant billing..."
                        class="mt-1.5 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                        <option value="">-- Semua Tenant Billing --</option>
                        @foreach ($billingTenants as $tenant)
                        <option value="{{ $tenant->id }}">
                            {{ $tenant->name }} ({{ $tenant->code }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <label class="flex items-center gap-2 text-xs font-semibold text-[#06233B]">
                    <input type="checkbox" name="include_unmatched" value="1" checked class="h-4 w-4 rounded border-[#4A7396] text-[#005F99]">
                    <span>Sertakan order berstatus <strong>UNMATCHED</strong> untuk dievaluasi ulang dengan rule terbaru</span>
                </label>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <a href="{{ route('admin.billing-tenants.index') }}" class="text-xs font-bold text-[#005F99] hover:underline">
                        Kelola Master Billing &rarr;
                    </a>
                    <button
                        type="submit"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-[#005F99] px-4 py-2 text-xs font-bold text-white transition hover:bg-[#054A78]">
                        Sync / Retry Billing
                    </button>
                </div>
            </form>

            <div class="mt-3 flex items-center justify-end border-t border-[#E2EEF8] pt-3">
                <form
                    method="POST"
                    action="{{ route('admin.billing-tenants.test-all') }}"
                    data-confirm="Jalankan tes koneksi ke seluruh {{ $billingStats['active_tenants'] }} tenant billing aktif sekarang?">
                    @csrf
                    <button
                        type="submit"
                        @disabled($billingStats['active_tenants'] === 0)
                        class="inline-flex min-h-[40px] items-center justify-center rounded-lg border border-[#059669] bg-[#D1FAE5] px-3 py-1.5 text-xs font-bold text-[#065F46] hover:bg-[#A7F3D0] disabled:opacity-50">
                        Tes Semua Koneksi Billing ({{ $billingStats['active_tenants'] }})
                    </button>
                </form>
            </div>
        </section>

        {{-- 3. GOOGLE SHEETS --}}
        <section class="flex flex-col justify-between rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-5 shadow-sm">
            <div>
                <div class="flex items-start justify-between gap-2 border-b border-[#7FA6C9] pb-3">
                    <div>
                        <h2 class="text-base font-extrabold text-[#06233B]">3. Sinkronisasi Google Sheets</h2>
                        <p class="mt-0.5 text-xs font-medium text-[#2C5270]">Kirim ulang order ke tab ALL_PSB, tab per prefix ODP, dan bangun ulang rumus REKAP_SALES.</p>
                    </div>
                    @if ($gsheetStats['enabled'])
                    <span class="shrink-0 rounded-md border border-[#059669] bg-[#D1FAE5] px-2.5 py-1 font-mono text-xs font-bold text-[#065F46]">
                        AKTIF
                    </span>
                    @else
                    <span class="shrink-0 rounded-md border border-[#D97706] bg-[#FEF3C7] px-2.5 py-1 font-mono text-xs font-bold text-[#78350F]">
                        NONAKTIF
                    </span>
                    @endif
                </div>

                <div class="mt-4 grid grid-cols-4 gap-2 text-center">
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-2.5">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Sukses</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#065F46]">{{ $gsheetStats['success'] }}</div>
                    </div>
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-2.5">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Antre</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#005F99]">{{ $gsheetStats['pending'] }}</div>
                    </div>
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#FEF2F2] p-2.5">
                        <div class="text-[11px] font-bold uppercase text-[#991B1B]">Gagal</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#991B1B]">{{ $gsheetStats['failed'] }}</div>
                    </div>
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-2.5">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Belum Sync</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#78350F]">{{ $gsheetStats['unsynced'] }}</div>
                    </div>
                </div>
            </div>

            <div class="mt-4 space-y-3 border-t border-[#E2EEF8] pt-4">
                <form method="POST" action="{{ route('admin.sync.gsheets') }}" class="space-y-3">
                    @csrf
                    <label class="flex items-center gap-2 text-xs font-semibold text-[#06233B]">
                        <input type="checkbox" name="include_unsynced" value="1" checked class="h-4 w-4 rounded border-[#4A7396] text-[#005F99]">
                        <span>Sertakan order sukses yang berstatus <strong>SKIPPED / Belum Sync</strong></span>
                    </label>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <button
                            type="submit"
                            @disabled(! $gsheetStats['enabled'])
                            class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-[#005F99] px-4 py-2 text-xs font-bold text-white transition hover:bg-[#054A78] disabled:opacity-50">
                            Sync / Retry Google Sheets
                        </button>
                    </div>
                </form>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#E2EEF8] pt-3">
                    <form method="POST" action="{{ route('admin.odps.test-gsheet') }}">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex min-h-[40px] items-center justify-center rounded-lg border border-[#4A7396] bg-[#EDF5FC] px-3 py-1.5 text-xs font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                            Tes Koneksi Google Sheet
                        </button>
                    </form>

                    <form
                        method="POST"
                        action="{{ route('admin.sync.gsheets-rekap') }}"
                        data-confirm="Tulis ulang rumus dan format pada tab REKAP_SALES di Google Sheets?">
                        @csrf
                        <button
                            type="submit"
                            @disabled(! $gsheetStats['enabled'])
                            class="inline-flex min-h-[40px] items-center justify-center rounded-lg border border-[#4A7396] bg-white px-3 py-1.5 text-xs font-bold text-[#06233B] hover:bg-[#EDF5FC] disabled:opacity-50">
                            Rebuild Tab REKAP_SALES
                        </button>
                    </form>
                </div>
            </div>
        </section>

        {{-- 4. STATUS ANTREAN QUEUE --}}
        <section class="flex flex-col justify-between rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-5 shadow-sm">
            <div>
                <div class="flex items-start justify-between gap-2 border-b border-[#7FA6C9] pb-3">
                    <div>
                        <h2 class="text-base font-extrabold text-[#06233B]">4. Status Antrean Background Worker</h2>
                        <p class="mt-0.5 text-xs font-medium text-[#2C5270]">Memantau antrean pengiriman foto Telegram, sync billing, Google Sheets, dan slot IP.</p>
                    </div>
                    <span class="shrink-0 rounded-md border border-[#4A7396] bg-[#EDF5FC] px-2.5 py-1 font-mono text-xs font-bold text-[#06233B]">
                        {{ strtoupper($queueStats['connection']) }}
                    </span>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-3 text-center">
                    <div class="rounded-xl border border-[#7FA6C9] bg-[#EDF5FC] p-3.5">
                        <div class="text-[11px] font-bold uppercase text-[#2C5270]">Job Dalam Antrean</div>
                        <div class="mt-1 font-mono text-2xl font-extrabold text-[#005F99]">{{ $queueStats['pending_jobs'] }}</div>
                    </div>
                    <div class="rounded-xl border p-3.5 {{ $queueStats['failed_jobs'] > 0 ? 'border-[#DC2626] bg-[#FEE2E2]' : 'border-[#059669] bg-[#D1FAE5]' }}">
                        <div class="text-[11px] font-bold uppercase {{ $queueStats['failed_jobs'] > 0 ? 'text-[#991B1B]' : 'text-[#065F46]' }}">Failed Jobs</div>
                        <div class="mt-1 font-mono text-2xl font-extrabold {{ $queueStats['failed_jobs'] > 0 ? 'text-[#991B1B]' : 'text-[#065F46]' }}">{{ $queueStats['failed_jobs'] }}</div>
                    </div>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-[#E2EEF8] pt-4">
                <a href="{{ route('admin.dashboard') }}" class="text-xs font-bold text-[#005F99] hover:underline">
                    Lihat Log PSB & Retry &rarr;
                </a>
                <form method="POST" action="{{ route('admin.sync.failed-jobs') }}">
                    @csrf
                    <button
                        type="submit"
                        @disabled($queueStats['failed_jobs'] === 0)
                        class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-[#005F99] px-4 py-2 text-xs font-bold text-white transition hover:bg-[#054A78] disabled:opacity-50">
                        Retry Semua Failed Jobs ({{ $queueStats['failed_jobs'] }})
                    </button>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
