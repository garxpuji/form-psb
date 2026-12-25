@extends('layouts.admin', ['title' => 'Slot Monitor & Sinkronisasi IP'])

@section('content')
@php
    $hasActiveFilter = ($filters['router_id'] ?? '') !== ''
        || ($filters['status'] ?? '') !== ''
        || ($filters['q'] ?? '') !== '';
@endphp

<div class="gn-page">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Operasional" icon="layers" title="Monitor slot IP Simple Queue">
                    Antrean <code class="gn-hero-code">CLIENT-*</code> bebas Static ARP dan tidak masuk isolir <code class="gn-hero-code">EXPIRED</code>.
                </x-noc.page-heading>

                <div class="gn-page-head-actions">
                    <form method="POST" action="{{ route('admin.slots.sync') }}">
                        @csrf
                        <button type="submit" class="gn-btn gn-btn-hero-primary">
                            <x-gn-icon name="refresh" class="h-[15px] w-[15px]" />
                            <span>Sync semua router</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="space-y-4">
        {{-- Distribution Router Capacity Cards --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($distributionRouters as $router)
                @php
                    $avail = (int) $router->available_slots_count;
                    $used = (int) $router->used_slots_count;
                    $totalSlots = max(1, $avail + $used);
                    $usedPercent = min(100, (int) round(($used / $totalSlots) * 100));

                    if ($avail === 0) {
                        $statusKey = 'failed';
                        $statusLabel = 'Habis';
                        $barColor = 'bg-[#B91C1C]';
                        $availTextClass = 'text-[#B91C1C]';
                    } elseif ($avail <= 5) {
                        $statusKey = 'pending';
                        $statusLabel = 'Menipis';
                        $barColor = 'bg-[#CA8A04]';
                        $availTextClass = 'text-[#A16207]';
                    } else {
                        $statusKey = 'success';
                        $statusLabel = 'Aman';
                        $barColor = 'bg-[#15803D]';
                        $availTextClass = 'text-[#15803D]';
                    }
                @endphp

                <section class="gn-panel flex flex-col justify-between p-4">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="truncate text-sm font-semibold text-[#18181B]">{{ $router->nama_router }}</h2>
                                    <x-gn-status :status="$statusKey" :label="$statusLabel" class="text-xs" />
                                </div>
                                <p class="mt-0.5 truncate font-mono text-xs text-[#71717A]">
                                    {{ $router->ip_host }}:{{ $router->api_port }} ({{ $router->lan_interface ?? '-' }})
                                </p>
                            </div>

                            <form method="POST" action="{{ route('admin.slots.sync') }}" class="shrink-0">
                                @csrf
                                <input type="hidden" name="router_id" value="{{ $router->id }}">
                                <button type="submit" class="gn-btn gn-btn-secondary gn-btn-sm">
                                    <x-gn-icon name="refresh" class="h-3.5 w-3.5 text-[#52525B]" />
                                    <span>Sync</span>
                                </button>
                            </form>
                        </div>

                        <div class="mt-2.5 text-xs text-[#52525B]">
                            Sales:
                            @if ($router->sales->isNotEmpty())
                                <span class="font-mono font-medium text-[#18181B]">{{ $router->sales->pluck('kode_sales_ip')->join(', ') }}</span>
                            @else
                                <span class="text-[#71717A]">Belum dipetakan</span>
                            @endif
                        </div>
                    </div>

                    <div class="mt-3">
                        <div
                            class="h-1.5 w-full overflow-hidden rounded-full bg-[#E4E4E7]"
                            role="progressbar"
                            aria-valuenow="{{ $usedPercent }}"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-label="Pemakaian Slot {{ $router->nama_router }}">
                            <div class="h-full rounded-full {{ $barColor }}" style="width: {{ $usedPercent }}%"></div>
                        </div>

                        <div class="mt-2.5 flex items-center justify-between border-t border-[#F4F4F5] pt-2.5 text-xs tabular-nums">
                            <div>
                                <span class="text-[#71717A]">Tersedia:</span>
                                <span class="ml-1 font-mono font-semibold {{ $availTextClass }}">{{ $avail }}</span>
                            </div>
                            <div>
                                <span class="text-[#71717A]">Terpakai:</span>
                                <span class="ml-1 font-mono font-semibold text-[#18181B]">{{ $used }}</span>
                            </div>
                            <span class="font-mono text-[#71717A]">{{ $usedPercent }}%</span>
                        </div>
                    </div>
                </section>
            @empty
                <div class="gn-panel col-span-full px-6 py-8 text-center text-[13px] text-[#52525B]">
                    Belum ada router distribusi terdaftar. Tambahkan router distribusi melalui menu Master Router.
                </div>
            @endforelse
        </div>

        {{-- Filter Bar --}}
        <form method="GET" action="{{ route('admin.slots.index') }}" class="gn-panel p-4">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-3">
                    <label for="router_id" class="gn-label">Router distribusi</label>
                    <div class="mt-1">
                        <select id="router_id" name="router_id" class="gn-select">
                            <option value="">Semua Router</option>
                            @foreach ($distributionRouters as $r)
                                <option value="{{ $r->id }}" @selected($filters['router_id'] === (string) $r->id)>
                                    {{ $r->nama_router }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="lg:col-span-3">
                    <label for="status" class="gn-label">Status slot</label>
                    <div class="mt-1">
                        <select id="status" name="status" class="gn-select">
                            <option value="">Semua Status</option>
                            <option value="available" @selected($filters['status'] === 'available')>Available (Kosong)</option>
                            <option value="used" @selected($filters['status'] === 'used')>Used (Terpakai)</option>
                        </select>
                    </div>
                </div>

                <div class="lg:col-span-4">
                    <label for="q" class="gn-label">Cari IP / Simple Queue</label>
                    <div class="relative mt-1">
                        <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-[#71717A]">
                            <x-gn-icon name="search" class="h-[15px] w-[15px]" />
                        </span>
                        <input
                            id="q"
                            name="q"
                            type="text"
                            value="{{ $filters['q'] }}"
                            placeholder="Contoh: 172.16.103"
                            class="gn-input pl-8 font-mono">
                    </div>
                </div>

                <div class="flex items-center gap-2 lg:col-span-2 lg:justify-end">
                    <button type="submit" class="gn-btn gn-btn-primary flex-1 lg:flex-none">Saring</button>
                    @if ($hasActiveFilter)
                        <a href="{{ route('admin.slots.index') }}" class="gn-btn gn-btn-ghost">Reset</a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Slots Table --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar slot IP</h2>
                <span class="text-xs tabular-nums text-[#71717A]">
                    @if ($slots->total() > 0)
                        Menampilkan {{ $slots->firstItem() }}–{{ $slots->lastItem() }} dari {{ $slots->total() }} slot
                    @else
                        0 slot
                    @endif
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="gn-table gn-table-responsive">
                    <thead>
                        <tr>
                            <th scope="col">Status</th>
                            <th scope="col">IP address</th>
                            <th scope="col">Simple Queue</th>
                            <th scope="col">Router distribusi</th>
                            <th scope="col">Queue .id</th>
                            <th scope="col">Order PSB terkait</th>
                            <th scope="col">Sinkronisasi terakhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($slots as $slot)
                            <tr>
                                <td data-label="Status" class="whitespace-nowrap">
                                    @if ($slot->status === 'available')
                                        <x-gn-status status="success" label="Available" />
                                    @else
                                        <x-gn-status status="unmatched" label="Used" />
                                    @endif
                                </td>
                                <td data-label="IP address" class="whitespace-nowrap font-mono font-medium text-[#18181B]">
                                    {{ $slot->ip_address }}
                                </td>
                                <td data-label="Simple Queue" class="font-mono text-xs text-[#18181B]">
                                    {{ $slot->queue_name }}
                                </td>
                                <td data-label="Router distribusi" class="whitespace-nowrap font-medium text-[#18181B]">
                                    {{ $slot->router?->nama_router }}
                                </td>
                                <td data-label="Queue .id" class="whitespace-nowrap font-mono text-xs text-[#71717A]">
                                    {{ $slot->queue_mk_id }}
                                </td>
                                <td data-label="Order PSB terkait" class="text-xs text-[#52525B]">
                                    @if ($slot->psbOrder)
                                        <span class="font-medium text-[#18181B]">{{ $slot->psbOrder->nama_pelanggan }}</span>
                                        <span class="font-mono text-[#71717A]">(#{{ $slot->psbOrder->id }})</span>
                                    @else
                                        <span class="text-[#71717A]">Belum terpakai</span>
                                    @endif
                                </td>
                                <td data-label="Sinkronisasi terakhir" class="whitespace-nowrap font-mono text-xs tabular-nums text-[#71717A]">
                                    {{ $slot->updated_at?->format('d/m/Y H:i') }}
                                </td>
                            </tr>
                        @empty
                            <tr class="gn-empty-row">
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <div class="text-sm font-medium text-[#18181B]">Belum ada slot IP yang cocok</div>
                                    <p class="mt-1 text-[13px] text-[#71717A]">
                                        Ubah saringan atau tekan tombol Sync semua router di kanan atas untuk menarik daftar antrean dari MikroTik.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($slots->hasPages())
                <div class="gn-pagination">
                    {{ $slots->links() }}
                </div>
            @endif
        </section>
    </div>
</div>
@endsection
