@extends('layouts.admin', ['title' => 'Master Data Router MikroTik'])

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

<div class="gn-page" x-data="{ editingRouter: null }">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Master data" icon="server" title="Router MikroTik">
                    Koneksi RouterOS API untuk PPPoE Server dan router distribusi Simple Queue. Port <code class="gn-hero-code">8729</code> otomatis memakai TLS.
                </x-noc.page-heading>
            </div>
        </div>
    </div>

    {{-- Two-Pane Layout --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)] xl:items-start">
        {{-- Create Form --}}
        <section class="gn-panel overflow-hidden" x-data="{ isPppoe: false, createPort: 8728 }">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Tambah router baru</h2>
            </div>

            <form method="POST" action="{{ route('admin.routers.store') }}" class="space-y-3.5 p-4">
                @csrf
                <input type="hidden" name="_form" value="create">
                <div>
                    <label for="nama_router" class="gn-label">Nama router</label>
                    <input
                        id="nama_router"
                        type="text"
                        name="nama_router"
                        required
                        placeholder="Contoh: RO_POS1, RO_FK, RO_GAYUH"
                        class="gn-input mt-1">
                </div>

                <div class="grid grid-cols-3 gap-2.5">
                    <div class="col-span-2">
                        <label for="ip_host" class="gn-label">IP / host</label>
                        <input
                            id="ip_host"
                            type="text"
                            name="ip_host"
                            required
                            placeholder="10.10.1.1"
                            class="gn-input mt-1 font-mono">
                    </div>
                    <div>
                        <label for="api_port" class="gn-label">Port API</label>
                        <input
                            id="api_port"
                            type="number"
                            name="api_port"
                            x-model="createPort"
                            required
                            class="gn-input mt-1 font-mono tabular-nums">
                    </div>
                </div>

                <div class="flex items-center justify-between gap-2 rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 py-2 text-xs">
                    <span class="text-[#52525B]" x-text="Number(createPort) === 8729 ? 'Transport: API-SSL (TLS aktif)' : 'Transport: Standar (8728)'"></span>
                    <button
                        type="button"
                        @click="createPort = Number(createPort) === 8729 ? 8728 : 8729"
                        class="gn-btn gn-btn-secondary gn-btn-sm shrink-0 font-mono"
                        x-text="Number(createPort) === 8729 ? 'Pakai 8728' : 'Pakai 8729 (TLS)'"></button>
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label for="router_username" class="gn-label">Username API</label>
                        <input
                            id="router_username"
                            type="text"
                            name="username"
                            required
                            autocomplete="off"
                            placeholder="api-psb"
                            class="gn-input mt-1">
                    </div>
                    <div>
                        <label for="router_password" class="gn-label">Password API</label>
                        <input
                            id="router_password"
                            type="password"
                            name="password"
                            required
                            autocomplete="new-password"
                            placeholder="Sandi API"
                            class="gn-input mt-1">
                    </div>
                </div>

                <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                    <label for="create_is_pppoe_server" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                        <input
                            id="create_is_pppoe_server"
                            type="checkbox"
                            name="is_pppoe_server"
                            value="1"
                            x-model="isPppoe"
                            class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                        <span>Jadikan server PPPoE utama</span>
                    </label>
                </div>

                <div x-show="!isPppoe">
                    <label for="lan_interface" class="gn-label">LAN interface (Static ARP)</label>
                    <input
                        id="lan_interface"
                        type="text"
                        name="lan_interface"
                        value="bridge-local"
                        placeholder="Contoh: bridge-local"
                        class="gn-input mt-1 font-mono">
                </div>

                <button type="submit" class="gn-btn gn-btn-primary w-full">
                    <x-gn-icon name="plus" class="h-4 w-4" />
                    <span>Tambah router</span>
                </button>
            </form>
        </section>

        {{-- Router List --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar router MikroTik</h2>
                <span class="text-xs tabular-nums text-ink-muted">{{ $routers->count() }} router</span>
            </div>

            <div class="overflow-x-auto">
                <table class="gn-table gn-table-responsive">
                    <thead>
                        <tr>
                            <th scope="col">Router</th>
                            <th scope="col">Kode queue / sales</th>
                            <th scope="col">Host &amp; port</th>
                            <th scope="col">Slot IP</th>
                            <th scope="col" class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($routers as $router)
                            <tr>
                                <td data-label="Router" class="whitespace-nowrap">
                                    <div class="font-medium text-[#18181B]">{{ $router->nama_router }}</div>
                                    <div class="mt-1">
                                        @if ($router->is_pppoe_server)
                                            <span class="gn-chip gn-chip-brand">PPPoE Server</span>
                                        @else
                                            <span class="gn-chip gn-chip-warning">Distribusi IP</span>
                                        @endif
                                    </div>
                                </td>

                                <td data-label="Kode queue / sales">
                                    @php
                                        $slotMeta = $routerSlotDescriptions[$router->id] ?? ['pppoe_summary' => null, 'badges' => []];
                                    @endphp
                                    @if ($slotMeta['pppoe_summary'])
                                        <span class="gn-chip gn-chip-brand font-mono">
                                            {{ $slotMeta['pppoe_summary'] }}
                                        </span>
                                    @else
                                        <div class="flex flex-wrap gap-1">
                                            @forelse ($slotMeta['badges'] as $badge)
                                                <span class="gn-chip {{ $resolveChipTone($badge['classes'] ?? '') }} font-mono">{{ $badge['label'] }}</span>
                                            @empty
                                                <span class="text-xs text-ink-muted">-</span>
                                            @endforelse
                                        </div>
                                    @endif
                                </td>

                                <td data-label="Host & port" class="whitespace-nowrap">
                                    <div class="font-mono text-[13px] font-medium text-[#18181B]">
                                        {{ $router->ip_host }}:{{ $router->api_port }}
                                    </div>
                                    <div class="mt-0.5 text-xs text-ink-muted">
                                        {{ $router->username }}
                                        @if (! $router->is_pppoe_server && $router->lan_interface)
                                            &middot; <span class="font-mono">{{ $router->lan_interface }}</span>
                                        @endif
                                    </div>
                                </td>

                                <td data-label="Slot IP" class="whitespace-nowrap text-xs">
                                    @if ($router->is_pppoe_server)
                                        <span class="text-ink-muted">Khusus PPPoE</span>
                                    @else
                                        <div class="font-mono font-semibold tabular-nums {{ (int) $router->available_slots_count === 0 ? 'text-[#B91C1C]' : 'text-[#15803D]' }}">
                                            {{ $router->available_slots_count }} kosong
                                        </div>
                                        <div class="mt-0.5 font-mono tabular-nums text-ink-muted">
                                            {{ $router->used_slots_count }} terpakai
                                        </div>
                                    @endif
                                </td>

                                <td class="gn-cell-actions whitespace-nowrap text-right">
                                    <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                        <x-noc.connection-test
                                            :action="route('admin.routers.test-connection', $router)"
                                            label="Tes Koneksi"
                                            :target="$router->nama_router" />
                                        <button
                                            type="button"
                                            data-opens-form="edit-{{ $router->id }}"
                                            @click="editingRouter = @js([
                                                'id' => $router->id,
                                                'nama_router' => $router->nama_router,
                                                'ip_host' => $router->ip_host,
                                                'api_port' => $router->api_port,
                                                'username' => $router->username,
                                                'lan_interface' => $router->lan_interface,
                                                'is_pppoe_server' => $router->is_pppoe_server,
                                            ])"
                                            class="gn-btn gn-btn-secondary gn-btn-sm">
                                            Edit
                                        </button>
                                        <form
                                            method="POST"
                                            action="{{ route('admin.routers.destroy', $router) }}"
                                            class="inline-flex"
                                            data-confirm="Hapus router {{ $router->nama_router }}?">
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
                                    <div class="text-sm font-medium text-[#18181B]">Belum ada router terdaftar</div>
                                    <p class="mt-1 text-[13px] text-ink-muted">
                                        Tambahkan router MikroTik melalui formulir di samping.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Edit Router Modal --}}
    <div
        x-show="editingRouter !== null"
        x-cloak
        x-trap.inert.noscroll="editingRouter !== null"
        @keydown.escape.window="editingRouter = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-router-modal-title">
        <template x-if="editingRouter">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="edit-router-modal-title" class="text-sm font-semibold text-[#18181B]" x-text="'Edit router: ' + editingRouter.nama_router"></h3>
                    <button
                        type="button"
                        @click="editingRouter = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form method="POST" :action="'/admin/routers/' + editingRouter.id" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" :value="'edit-' + editingRouter.id">
                    <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                        <div>
                            <label for="edit_nama_router" class="gn-label">Nama router</label>
                            <input
                                id="edit_nama_router"
                                type="text"
                                name="nama_router"
                                x-model="editingRouter.nama_router"
                                required
                                class="gn-input mt-1">
                        </div>

                        <div class="grid grid-cols-3 gap-2.5">
                            <div class="col-span-2">
                                <label for="edit_ip_host" class="gn-label">IP / host</label>
                                <input
                                    id="edit_ip_host"
                                    type="text"
                                    name="ip_host"
                                    x-model="editingRouter.ip_host"
                                    required
                                    class="gn-input mt-1 font-mono">
                            </div>
                            <div>
                                <label for="edit_api_port" class="gn-label">Port API</label>
                                <input
                                    id="edit_api_port"
                                    type="number"
                                    name="api_port"
                                    x-model="editingRouter.api_port"
                                    required
                                    class="gn-input mt-1 font-mono tabular-nums">
                            </div>
                        </div>

                        <div>
                            <label for="edit_router_username" class="gn-label">Username API</label>
                            <input
                                id="edit_router_username"
                                type="text"
                                name="username"
                                x-model="editingRouter.username"
                                required
                                class="gn-input mt-1">
                        </div>

                        <div>
                            <label for="edit_router_password" class="gn-label">
                                Password API baru (kosongkan jika tidak diubah)
                            </label>
                            <input
                                id="edit_router_password"
                                type="password"
                                name="password"
                                autocomplete="new-password"
                                placeholder="Biarkan kosong untuk mempertahankan password lama"
                                class="gn-input mt-1">
                        </div>

                        <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                            <label for="edit_is_pppoe_server" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                                <input
                                    id="edit_is_pppoe_server"
                                    type="checkbox"
                                    name="is_pppoe_server"
                                    value="1"
                                    x-model="editingRouter.is_pppoe_server"
                                    class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                                <span>Server PPPoE utama</span>
                            </label>
                        </div>

                        <div x-show="!editingRouter.is_pppoe_server">
                            <label for="edit_lan_interface" class="gn-label">LAN interface</label>
                            <input
                                id="edit_lan_interface"
                                type="text"
                                name="lan_interface"
                                x-model="editingRouter.lan_interface"
                                class="gn-input mt-1 font-mono">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                        <button type="button" @click="editingRouter = null" class="gn-btn gn-btn-secondary">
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
