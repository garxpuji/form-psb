@extends('layouts.admin', ['title' => 'Pusat Sinkronisasi'])

@section('content')
<div class="gn-page">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Operasional" icon="refresh" title="Pusat Sinkronisasi">
                    Sinkronisasi MikroTik, Billing CI3, Google Sheets, dan pantau antrean background worker.
                </x-noc.page-heading>

                <div class="gn-page-head-actions">
                    <form
                        method="POST"
                        action="{{ route('admin.sync.all') }}"
                        data-confirm="Jalankan sinkronisasi menyeluruh untuk MikroTik, Billing CI3, dan Google Sheets sekarang?">
                        @csrf
                        <button type="submit" class="gn-btn gn-btn-hero-primary">
                            <x-gn-icon name="refresh" class="h-[15px] w-[15px]" />
                            <span>Sync Semua Sekaligus</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Integration Panels Grid --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        {{-- 1. MikroTik Slot IP --}}
        <section class="gn-panel flex flex-col justify-between overflow-hidden">
            <div>
                <div class="gn-panel-head">
                    <div class="flex min-w-0 items-center gap-2">
                        <x-gn-icon name="layers" class="h-4 w-4 shrink-0 text-[#393681]" />
                        <h2 class="text-sm font-semibold text-[#18181B]">Sinkronisasi slot IP MikroTik</h2>
                    </div>
                    <span class="gn-chip font-mono tabular-nums">{{ $slotStats['routers_count'] }} router</span>
                </div>

                <div class="p-4">
                    <p class="text-[13px] text-[#52525B]">
                        Tarik ulang daftar Simple Queue &amp; Static ARP dari router distribusi.
                    </p>

                    <div class="mt-3.5 grid grid-cols-3 divide-x divide-[#E4E4E7] rounded-md border border-[#E4E4E7] bg-[#FAFAFB]">
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Tersedia</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#15803D]">{{ $slotStats['available'] }}</div>
                        </div>
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Terpakai</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#18181B]">{{ $slotStats['used'] }}</div>
                        </div>
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Sync terakhir</div>
                            <div class="mt-1 truncate font-mono text-xs font-medium text-[#18181B]">
                                {{ $slotStats['last_synced_at'] ? \Illuminate\Support\Carbon::parse($slotStats['last_synced_at'])->diffForHumans() : 'Belum pernah' }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.sync.mikrotik') }}" class="border-t border-[#E4E4E7] px-4 py-3.5">
                @csrf
                <div>
                    <label for="sync_router_id" class="gn-label">Target router distribusi</label>
                    <div class="mt-1">
                        <select
                            id="sync_router_id"
                            name="router_id"
                            placeholder="Ketik nama router atau pilih semua..."
                            class="gn-select">
                            <option value="">Semua Router Distribusi ({{ $slotStats['routers_count'] }})</option>
                            @foreach ($distributionRouters as $router)
                                <option value="{{ $router->id }}">
                                    {{ $router->nama_router }} ({{ $router->ip_host }}) — {{ $router->available_slots_count }} kosong / {{ $router->used_slots_count }} terpakai
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2">
                    <a href="{{ route('admin.slots.index') }}" class="inline-flex min-h-[44px] items-center gap-1 text-xs font-medium text-[#393681] hover:underline sm:min-h-0">
                        <span>Lihat monitor slot IP</span>
                        <x-gn-icon name="arrow-right" class="h-3.5 w-3.5" />
                    </a>
                    <button type="submit" class="gn-btn gn-btn-primary">
                        <x-gn-icon name="refresh" class="h-3.5 w-3.5" />
                        <span>Sync slot MikroTik</span>
                    </button>
                </div>
            </form>
        </section>

        {{-- 2. Billing CI3 --}}
        <section class="gn-panel flex flex-col justify-between overflow-hidden">
            <div>
                <div class="gn-panel-head">
                    <div class="flex min-w-0 items-center gap-2">
                        <x-gn-icon name="receipt" class="h-4 w-4 shrink-0 text-[#393681]" />
                        <h2 class="text-sm font-semibold text-[#18181B]">Sinkronisasi Billing CI3</h2>
                    </div>
                    <x-gn-status
                        :status="$billingStats['active_tenants'] > 0 ? 'success' : 'unmatched'"
                        :label="$billingStats['active_tenants'] . ' tenant aktif'"
                        class="text-xs" />
                </div>

                <div class="p-4">
                    <p class="text-[13px] text-[#52525B]">
                        Kirim ulang order PSB sukses yang gagal atau belum cocok routing ke tenant billing.
                    </p>

                    <div class="mt-3.5 grid grid-cols-2 divide-y divide-[#E4E4E7] rounded-md border border-[#E4E4E7] bg-[#FAFAFB] sm:grid-cols-4 sm:divide-x sm:divide-y-0">
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Sukses</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#15803D]">{{ $billingStats['success'] }}</div>
                        </div>
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Antre</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#A16207]">{{ $billingStats['pending'] }}</div>
                        </div>
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Gagal</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums {{ $billingStats['failed'] > 0 ? 'text-[#B91C1C]' : 'text-[#18181B]' }}">{{ $billingStats['failed'] }}</div>
                        </div>
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Unmatched</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#52525B]">{{ $billingStats['unmatched'] }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="border-t border-[#E4E4E7]">
                <form method="POST" action="{{ route('admin.sync.billing') }}" class="px-4 py-3.5">
                    @csrf
                    <div>
                        <label for="sync_billing_tenant_id" class="gn-label">Filter tenant billing</label>
                        <div class="mt-1">
                            <select
                                id="sync_billing_tenant_id"
                                name="billing_tenant_id"
                                placeholder="Ketik nama atau kode tenant billing..."
                                class="gn-select">
                                <option value="">Semua Tenant Billing</option>
                                @foreach ($billingTenants as $tenant)
                                    <option value="{{ $tenant->id }}">
                                        {{ $tenant->name }} ({{ $tenant->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <label class="mt-3 flex min-h-[44px] items-center gap-2 text-xs sm:min-h-0 sm:items-start text-[#52525B]">
                        <input
                            type="checkbox"
                            name="include_unmatched"
                            value="1"
                            checked
                            class="mt-0.5 h-4 w-4 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                        <span>Sertakan order berstatus <strong class="font-medium text-[#18181B]">Unmatched</strong> untuk dievaluasi ulang dengan rule terbaru</span>
                    </label>

                    <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2">
                        <a href="{{ route('admin.billing-tenants.index') }}" class="inline-flex min-h-[44px] items-center gap-1 text-xs font-medium text-[#393681] hover:underline sm:min-h-0">
                            <span>Kelola master billing</span>
                            <x-gn-icon name="arrow-right" class="h-3.5 w-3.5" />
                        </a>
                        <button type="submit" class="gn-btn gn-btn-primary">
                            <x-gn-icon name="refresh" class="h-3.5 w-3.5" />
                            <span>Sync / retry billing</span>
                        </button>
                    </div>
                </form>

                <div class="flex items-center justify-end border-t border-[#E4E4E7] bg-[#FAFAFB] px-4 py-2.5">
                    <form
                        method="POST"
                        action="{{ route('admin.billing-tenants.test-all') }}"
                        data-confirm="Jalankan tes koneksi ke seluruh {{ $billingStats['active_tenants'] }} tenant billing aktif sekarang?">
                        @csrf
                        <button
                            type="submit"
                            @disabled($billingStats['active_tenants'] === 0)
                            class="gn-btn gn-btn-secondary gn-btn-sm">
                            Tes semua koneksi billing ({{ $billingStats['active_tenants'] }})
                        </button>
                    </form>
                </div>
            </div>
        </section>

        {{-- 3. Google Sheets --}}
        <section class="gn-panel flex flex-col justify-between overflow-hidden">
            <div>
                <div class="gn-panel-head">
                    <div class="flex min-w-0 items-center gap-2">
                        <x-gn-icon name="external-link" class="h-4 w-4 shrink-0 text-[#393681]" />
                        <h2 class="text-sm font-semibold text-[#18181B]">Sinkronisasi Google Sheets</h2>
                    </div>
                    <x-gn-status
                        :status="$gsheetStats['enabled'] ? 'success' : 'pending'"
                        :label="$gsheetStats['enabled'] ? 'Aktif' : 'Nonaktif'"
                        class="text-xs" />
                </div>

                <div class="p-4">
                    <p class="text-[13px] text-[#52525B]">
                        Kirim ulang order ke tab ALL_PSB, tab per prefix ODP, dan bangun ulang rumus REKAP_SALES dan DATA_PER_TANGGAL.
                    </p>

                    <div class="mt-3.5 grid grid-cols-2 divide-y divide-[#E4E4E7] rounded-md border border-[#E4E4E7] bg-[#FAFAFB] sm:grid-cols-4 sm:divide-x sm:divide-y-0">
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Sukses</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#15803D]">{{ $gsheetStats['success'] }}</div>
                        </div>
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Antre</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#A16207]">{{ $gsheetStats['pending'] }}</div>
                        </div>
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Gagal</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums {{ $gsheetStats['failed'] > 0 ? 'text-[#B91C1C]' : 'text-[#18181B]' }}">{{ $gsheetStats['failed'] }}</div>
                        </div>
                        <div class="px-3 py-2.5">
                            <div class="text-xs text-ink-muted">Belum sync</div>
                            <div class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#52525B]">{{ $gsheetStats['unsynced'] }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="border-t border-[#E4E4E7]">
                <form method="POST" action="{{ route('admin.sync.gsheets') }}" class="px-4 py-3.5">
                    @csrf
                    <label class="flex min-h-[44px] items-center gap-2 text-xs sm:min-h-0 sm:items-start text-[#52525B]">
                        <input
                            type="checkbox"
                            name="include_unsynced"
                            value="1"
                            checked
                            class="mt-0.5 h-4 w-4 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                        <span>Sertakan order sukses yang berstatus <strong class="font-medium text-[#18181B]">Skipped / belum sync</strong></span>
                    </label>

                    <div class="mt-3.5 flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="submit"
                            @disabled(! $gsheetStats['enabled'])
                            class="gn-btn gn-btn-primary">
                            <x-gn-icon name="refresh" class="h-3.5 w-3.5" />
                            <span>Sync / retry Google Sheets</span>
                        </button>
                    </div>
                </form>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-4 py-2.5">
                    <form method="POST" action="{{ route('admin.odps.test-gsheet') }}">
                        @csrf
                        <button type="submit" class="gn-btn gn-btn-secondary gn-btn-sm">
                            Tes koneksi Google Sheet
                        </button>
                    </form>

                    <form
                        method="POST"
                        action="{{ route('admin.sync.gsheets-rekap') }}"
                        data-confirm="Tulis ulang rumus dan format pada tab REKAP_SALES dan DATA_PER_TANGGAL di Google Sheets?">
                        @csrf
                        <button
                            type="submit"
                            @disabled(! $gsheetStats['enabled'])
                            class="gn-btn gn-btn-secondary gn-btn-sm">
                            Rebuild tab rekap
                        </button>
                    </form>
                </div>
            </div>
        </section>

        {{-- 4. Background Worker Queue --}}
        <section class="gn-panel flex flex-col justify-between overflow-hidden">
            <div>
                <div class="gn-panel-head">
                    <div class="flex min-w-0 items-center gap-2">
                        <x-gn-icon name="activity" class="h-4 w-4 shrink-0 text-[#393681]" />
                        <h2 class="text-sm font-semibold text-[#18181B]">Status antrean background worker</h2>
                    </div>
                    <span class="gn-chip font-mono">{{ strtoupper($queueStats['connection']) }}</span>
                </div>

                <div class="p-4">
                    <p class="text-[13px] text-[#52525B]">
                        Memantau antrean pengiriman foto Telegram, sync billing, Google Sheets, dan slot IP.
                    </p>

                    <div class="mt-3.5 grid grid-cols-2 divide-x divide-[#E4E4E7] rounded-md border border-[#E4E4E7] bg-[#FAFAFB]">
                        <div class="px-4 py-3">
                            <div class="text-xs text-ink-muted">Job dalam antrean</div>
                            <div class="mt-0.5 font-mono text-2xl font-semibold tabular-nums text-[#18181B]">{{ $queueStats['pending_jobs'] }}</div>
                        </div>
                        <div class="px-4 py-3 {{ $queueStats['failed_jobs'] > 0 ? 'bg-[#FEF2F2]' : '' }}">
                            <div class="text-xs {{ $queueStats['failed_jobs'] > 0 ? 'text-[#B91C1C]' : 'text-ink-muted' }}">Failed jobs</div>
                            <div class="mt-0.5 font-mono text-2xl font-semibold tabular-nums {{ $queueStats['failed_jobs'] > 0 ? 'text-[#B91C1C]' : 'text-[#15803D]' }}">
                                {{ $queueStats['failed_jobs'] }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-4 py-3">
                <a href="{{ route('admin.dashboard') }}" class="inline-flex min-h-[44px] items-center gap-1 text-xs font-medium text-[#393681] hover:underline sm:min-h-0">
                    <span>Lihat log PSB &amp; retry</span>
                    <x-gn-icon name="arrow-right" class="h-3.5 w-3.5" />
                </a>
                <form method="POST" action="{{ route('admin.sync.failed-jobs') }}">
                    @csrf
                    <button
                        type="submit"
                        @disabled($queueStats['failed_jobs'] === 0)
                        class="gn-btn {{ $queueStats['failed_jobs'] > 0 ? 'gn-btn-danger' : 'gn-btn-secondary' }}">
                        Retry semua failed jobs ({{ $queueStats['failed_jobs'] }})
                    </button>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
