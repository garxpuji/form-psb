@extends('layouts.admin', ['title' => 'Master Data Paket Internet'])

@section('content')
<div class="gn-page" x-data="{ editingPaket: null }">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Master data" icon="tag" title="Paket internet">
                    Atur paket kecepatan pelanggan beserta nilai <code class="gn-hero-code">max-limit</code> Simple Queue dan nama <code class="gn-hero-code">profile</code> PPPoE di MikroTik.
                </x-noc.page-heading>
            </div>
        </div>
    </div>

    {{-- Two-Pane Layout --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)] xl:items-start">
        {{-- Create Form --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Tambah paket baru</h2>
            </div>

            <form method="POST" action="{{ route('admin.pakets.store') }}" class="space-y-3.5 p-4">
                @csrf
                <input type="hidden" name="_form" value="create">
                <div>
                    <label for="nama_paket" class="gn-label">Nama paket</label>
                    <input
                        id="nama_paket"
                        type="text"
                        name="nama_paket"
                        required
                        placeholder="Contoh: 10mbps / 20mbps"
                        class="gn-input mt-1">
                </div>

                <div>
                    <label for="queue_max_limit" class="gn-label">Simple Queue max-limit</label>
                    <input
                        id="queue_max_limit"
                        type="text"
                        name="queue_max_limit"
                        required
                        placeholder="Contoh: 10M/10M"
                        class="gn-input mt-1 font-mono">
                </div>

                <div>
                    <label for="pppoe_profile" class="gn-label">Nama profile PPPoE MikroTik</label>
                    <input
                        id="pppoe_profile"
                        type="text"
                        name="pppoe_profile"
                        required
                        placeholder="Contoh: PAKET-10M"
                        class="gn-input mt-1 font-mono">
                </div>

                <button type="submit" class="gn-btn gn-btn-primary w-full">
                    <x-gn-icon name="plus" class="h-4 w-4" />
                    <span>Simpan paket</span>
                </button>
            </form>
        </section>

        {{-- Paket List --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar paket internet</h2>
                <span class="text-xs tabular-nums text-ink-muted">{{ $pakets->count() }} paket</span>
            </div>

            <div class="overflow-x-auto">
                <table class="gn-table gn-table-responsive">
                    <thead>
                        <tr>
                            <th scope="col">Nama paket</th>
                            <th scope="col">Simple Queue max-limit</th>
                            <th scope="col">PPPoE profile</th>
                            <th scope="col" class="text-right">Total PSB</th>
                            <th scope="col" class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pakets as $paket)
                            <tr>
                                <td data-label="Nama paket" class="font-medium text-[#18181B]">
                                    {{ $paket->nama_paket }}
                                </td>

                                <td data-label="Simple Queue max-limit" class="whitespace-nowrap">
                                    <span class="gn-chip gn-chip-warning font-mono">{{ $paket->queue_max_limit }}</span>
                                </td>

                                <td data-label="PPPoE profile" class="whitespace-nowrap">
                                    <span class="gn-chip gn-chip-brand font-mono">{{ $paket->pppoe_profile }}</span>
                                </td>

                                <td data-label="Total PSB" class="whitespace-nowrap text-right font-mono text-xs font-medium tabular-nums text-[#18181B]">
                                    {{ $paket->psb_orders_count }}
                                </td>

                                <td class="gn-cell-actions whitespace-nowrap text-right">
                                    <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                        <button
                                            type="button"
                                            data-opens-form="edit-{{ $paket->id }}"
                                            @click="editingPaket = @js($paket)"
                                            class="gn-btn gn-btn-secondary gn-btn-sm">
                                            Edit
                                        </button>
                                        <form
                                            method="POST"
                                            action="{{ route('admin.pakets.destroy', $paket) }}"
                                            class="inline-flex"
                                            data-confirm="Hapus paket {{ $paket->nama_paket }}?">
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
                                    <div class="text-sm font-medium text-[#18181B]">Belum ada paket internet terdaftar</div>
                                    <p class="mt-1 text-[13px] text-ink-muted">
                                        Tambahkan paket melalui formulir di samping.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Edit Paket Modal --}}
    <div
        x-show="editingPaket !== null"
        x-cloak
        x-trap.inert.noscroll="editingPaket !== null"
        @keydown.escape.window="editingPaket = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-paket-modal-title">
        <template x-if="editingPaket">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="edit-paket-modal-title" class="text-sm font-semibold text-[#18181B]" x-text="'Edit paket: ' + editingPaket.nama_paket"></h3>
                    <button
                        type="button"
                        @click="editingPaket = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form method="POST" :action="'/admin/pakets/' + editingPaket.id" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" :value="'edit-' + editingPaket.id">
                    <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                        <div>
                            <label for="edit_nama_paket" class="gn-label">Nama paket</label>
                            <input
                                id="edit_nama_paket"
                                type="text"
                                name="nama_paket"
                                x-model="editingPaket.nama_paket"
                                required
                                class="gn-input mt-1">
                        </div>

                        <div>
                            <label for="edit_queue_max_limit" class="gn-label">Simple Queue max-limit</label>
                            <input
                                id="edit_queue_max_limit"
                                type="text"
                                name="queue_max_limit"
                                x-model="editingPaket.queue_max_limit"
                                required
                                class="gn-input mt-1 font-mono">
                        </div>

                        <div>
                            <label for="edit_pppoe_profile" class="gn-label">PPPoE profile</label>
                            <input
                                id="edit_pppoe_profile"
                                type="text"
                                name="pppoe_profile"
                                x-model="editingPaket.pppoe_profile"
                                required
                                class="gn-input mt-1 font-mono">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                        <button type="button" @click="editingPaket = null" class="gn-btn gn-btn-secondary">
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
