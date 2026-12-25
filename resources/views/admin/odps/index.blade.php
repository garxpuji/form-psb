@extends('layouts.admin', ['title' => 'Master Data ODP'])

@section('content')
<div class="gn-page" x-data="{ editingOdp: null, confirmingToggleOdp: null }">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Master data" icon="box" title="ODP & mode koneksi">
                    <x-slot:meta>
                        @if ($googleSheetsEnabled)
                            @php
                                $extraTabs = array_values(array_filter([$googleSheetsAllTab, $googleSheetsRekapTab]));
                            @endphp
                            <x-gn-status
                                status="success"
                                :label="'Google Sheets aktif' . ($extraTabs !== [] ? ' (+ ' . implode(', ', $extraTabs) . ')' : '')" />
                        @else
                            <x-gn-status status="unmatched" label="Google Sheets nonaktif" />
                        @endif
                    </x-slot:meta>
                    Atur grup/prefix ODP, mode koneksi (Static IP / PPPoE), dan pemetaan tab Google Sheet. Detail nomor ODP diisi teknisi saat PSB.
                </x-noc.page-heading>

                <div class="gn-page-head-actions">
                    <form method="POST" action="{{ route('admin.odps.test-gsheet') }}">
                        @csrf
                        <button type="submit" class="gn-btn gn-btn-hero-secondary">
                            Tes koneksi Google Sheet
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Two-Pane Layout --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)] xl:items-start">
        {{-- Create Form --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Tambah ODP baru</h2>
            </div>

            <form method="POST" action="{{ route('admin.odps.store') }}" class="space-y-3.5 p-4">
                @csrf
                <input type="hidden" name="_form" value="create">
                <div>
                    <label for="nama_odp" class="gn-label">Nama grup / prefix ODP</label>
                    <input
                        id="nama_odp"
                        name="nama_odp"
                        type="text"
                        required
                        autocapitalize="characters"
                        placeholder="Contoh: U, B, AA, GSA"
                        class="gn-input mt-1 uppercase">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="kode_odp" class="gn-label">Kode ODP (PPPoE)</label>
                        <input
                            id="kode_odp"
                            name="kode_odp"
                            type="text"
                            required
                            placeholder="Contoh: 12"
                            class="gn-input mt-1 font-mono">
                    </div>

                    <div>
                        <label for="last_seq" class="gn-label">Last seq PPPoE</label>
                        <input
                            id="last_seq"
                            name="last_seq"
                            type="number"
                            min="0"
                            value="0"
                            class="gn-input mt-1 font-mono tabular-nums">
                    </div>
                </div>

                <div>
                    <label for="status_upgrade" class="gn-label">Status upgrade</label>
                    <div class="mt-1">
                        <select id="status_upgrade" name="status_upgrade" class="gn-select">
                            <option value="belum_upgrade">Belum Upgrade [Static IP]</option>
                            <option value="upgrade">Sudah Upgrade [PPPoE]</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label for="google_sheet_tab_name" class="gn-label">Tab Google Sheet (opsional)</label>
                    <input
                        id="google_sheet_tab_name"
                        name="google_sheet_tab_name"
                        type="text"
                        placeholder="Kosongkan = otomatis per prefix (mis. ODP U)"
                        class="gn-input mt-1">
                </div>

                <div>
                    <label for="google_spreadsheet_id" class="gn-label">Spreadsheet ID override (opsional)</label>
                    <input
                        id="google_spreadsheet_id"
                        name="google_spreadsheet_id"
                        type="text"
                        placeholder="Kosongkan = pakai GOOGLE_SHEETS_SPREADSHEET_ID"
                        class="gn-input mt-1 font-mono text-xs">
                </div>

                <button type="submit" class="gn-btn gn-btn-primary w-full">
                    <x-gn-icon name="plus" class="h-4 w-4" />
                    <span>Simpan ODP baru</span>
                </button>
            </form>
        </section>

        {{-- ODP List --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar ODP</h2>
                <span class="text-xs tabular-nums text-ink-muted">{{ $odps->count() }} prefix</span>
            </div>

            <div class="overflow-x-auto">
                <table class="gn-table gn-table-responsive">
                    <thead>
                        <tr>
                            <th scope="col">Nama ODP</th>
                            <th scope="col">Kode PPPoE</th>
                            <th scope="col">Mode koneksi</th>
                            <th scope="col">Last seq</th>
                            <th scope="col" class="text-right">Total PSB</th>
                            <th scope="col" class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($odps as $odp)
                            <tr>
                                <td data-label="Nama ODP">
                                    <div class="font-medium text-[#18181B]">{{ $odp->nama_odp }}</div>
                                    <div class="mt-0.5 font-mono text-xs text-ink-muted">
                                        Sheet: {{ $googleSheetsClient->resolveTargetTabName($odp) }}
                                    </div>
                                </td>

                                <td data-label="Kode PPPoE" class="whitespace-nowrap font-mono font-medium text-[#393681]">
                                    {{ $odp->kode_odp }}
                                </td>

                                <td data-label="Mode koneksi">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($odp->status_upgrade === 'upgrade')
                                            <span class="gn-chip gn-chip-brand font-mono">PPPoE · Upgrade</span>
                                        @else
                                            <span class="gn-chip gn-chip-warning font-mono">Static IP · Belum</span>
                                        @endif

                                        <button
                                            type="button"
                                            @click="confirmingToggleOdp = @js($odp)"
                                            class="gn-btn gn-btn-secondary gn-btn-sm">
                                            {{ $odp->status_upgrade === 'upgrade' ? 'Ubah ke IP' : 'Set PPPoE' }}
                                        </button>
                                    </div>
                                </td>

                                <td data-label="Last seq" class="whitespace-nowrap font-mono text-xs tabular-nums text-[#52525B]">
                                    {{ str_pad((string) $odp->last_seq, 5, '0', STR_PAD_LEFT) }}
                                    <span class="text-ink-muted">({{ $odp->last_seq }})</span>
                                </td>

                                <td data-label="Total PSB" class="whitespace-nowrap text-right font-mono text-xs font-medium tabular-nums text-[#18181B]">
                                    {{ $odp->psb_orders_count }}
                                </td>

                                <td class="gn-cell-actions whitespace-nowrap text-right">
                                    <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                        <button
                                            type="button"
                                            data-opens-form="edit-{{ $odp->id }}"
                                            @click="editingOdp = @js($odp)"
                                            class="gn-btn gn-btn-secondary gn-btn-sm">
                                            Edit
                                        </button>
                                        <form
                                            method="POST"
                                            action="{{ route('admin.odps.destroy', $odp) }}"
                                            class="inline-flex"
                                            data-confirm="Hapus ODP {{ $odp->nama_odp }}?">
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
                                    <div class="text-sm font-medium text-[#18181B]">Belum ada data ODP terdaftar</div>
                                    <p class="mt-1 text-[13px] text-ink-muted">
                                        Tambahkan prefix ODP baru melalui formulir di samping.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Confirm Toggle ODP Mode Modal --}}
    <div
        x-show="confirmingToggleOdp !== null"
        x-cloak
        x-trap.inert.noscroll="confirmingToggleOdp !== null"
        @keydown.escape.window="confirmingToggleOdp = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="toggle-odp-modal-title">
        <template x-if="confirmingToggleOdp">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="toggle-odp-modal-title" class="text-sm font-semibold text-[#18181B]" x-text="'Konfirmasi ubah mode ODP ' + confirmingToggleOdp.nama_odp"></h3>
                    <button
                        type="button"
                        @click="confirmingToggleOdp = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <div class="overflow-y-auto px-5 py-4 text-[13px] leading-relaxed text-[#52525B]">
                    Anda akan mengubah mode koneksi ODP <strong class="font-semibold text-[#18181B]" x-text="confirmingToggleOdp.nama_odp"></strong> menjadi
                    <strong class="font-mono font-semibold text-[#393681]" x-text="confirmingToggleOdp.status_upgrade === 'upgrade' ? 'BELUM UPGRADE [Static IP]' : 'UPGRADE [PPPoE Secret]'"></strong>.
                    Seluruh penginputan PSB teknisi berikutnya pada ODP ini akan langsung mengikuti mode baru tersebut.
                </div>

                <form method="POST" :action="'/admin/odps/' + confirmingToggleOdp.id + '/toggle-upgrade'" class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                    @csrf
                    @method('PATCH')
                    <button type="button" @click="confirmingToggleOdp = null" class="gn-btn gn-btn-secondary">
                        Batal
                    </button>
                    <button type="submit" class="gn-btn gn-btn-primary">
                        Ya, ubah mode ODP
                    </button>
                </form>
            </div>
        </template>
    </div>

    {{-- Edit ODP Modal --}}
    <div
        x-show="editingOdp !== null"
        x-cloak
        x-trap.inert.noscroll="editingOdp !== null"
        @keydown.escape.window="editingOdp = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-odp-modal-title">
        <template x-if="editingOdp">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="edit-odp-modal-title" class="text-sm font-semibold text-[#18181B]" x-text="'Edit ODP: ' + editingOdp.nama_odp"></h3>
                    <button
                        type="button"
                        @click="editingOdp = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form method="POST" :action="'/admin/odps/' + editingOdp.id" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" :value="'edit-' + editingOdp.id">
                    <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                        <div>
                            <label for="edit_nama_odp" class="gn-label">Nama grup / prefix ODP</label>
                            <input
                                id="edit_nama_odp"
                                type="text"
                                name="nama_odp"
                                x-model="editingOdp.nama_odp"
                                required
                                autocapitalize="characters"
                                placeholder="Contoh: U, B, AA, GSA"
                                class="gn-input mt-1 uppercase">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="edit_kode_odp" class="gn-label">Kode ODP</label>
                                <input
                                    id="edit_kode_odp"
                                    type="text"
                                    name="kode_odp"
                                    x-model="editingOdp.kode_odp"
                                    required
                                    class="gn-input mt-1 font-mono">
                            </div>

                            <div>
                                <label for="edit_last_seq" class="gn-label">Last sequence PPPoE</label>
                                <input
                                    id="edit_last_seq"
                                    type="number"
                                    name="last_seq"
                                    min="0"
                                    x-model="editingOdp.last_seq"
                                    class="gn-input mt-1 font-mono tabular-nums">
                            </div>
                        </div>

                        <div>
                            <label for="edit_status_upgrade" class="gn-label">Status upgrade</label>
                            <select
                                id="edit_status_upgrade"
                                name="status_upgrade"
                                x-model="editingOdp.status_upgrade"
                                class="gn-select mt-1">
                                <option value="belum_upgrade">Belum Upgrade [Static IP]</option>
                                <option value="upgrade">Sudah Upgrade [PPPoE]</option>
                            </select>
                        </div>

                        <div>
                            <label for="edit_google_sheet_tab_name" class="gn-label">Tab Google Sheet (opsional)</label>
                            <input
                                id="edit_google_sheet_tab_name"
                                type="text"
                                name="google_sheet_tab_name"
                                x-model="editingOdp.google_sheet_tab_name"
                                placeholder="Kosongkan = otomatis per prefix"
                                class="gn-input mt-1">
                        </div>

                        <div>
                            <label for="edit_google_spreadsheet_id" class="gn-label">Spreadsheet ID override (opsional)</label>
                            <input
                                id="edit_google_spreadsheet_id"
                                type="text"
                                name="google_spreadsheet_id"
                                x-model="editingOdp.google_spreadsheet_id"
                                placeholder="Kosongkan = pakai .env"
                                class="gn-input mt-1 font-mono text-xs">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                        <button type="button" @click="editingOdp = null" class="gn-btn gn-btn-secondary">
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
