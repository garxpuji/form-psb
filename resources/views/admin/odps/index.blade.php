@extends('layouts.admin', ['title' => 'Master Data ODP'])

@section('content')
<div class="space-y-4 sm:space-y-5" x-data="{ editingOdp: null, confirmingToggleOdp: null }">
    <div class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-[clamp(1.125rem,2vw,1.35rem)] font-extrabold text-[#06233B]">Master Data ODP & Mode Koneksi</h1>
                    @if ($googleSheetsEnabled)
                    @php
                    $extraTabs = array_values(array_filter([$googleSheetsAllTab, $googleSheetsRekapTab]));
                    @endphp
                    <span class="rounded-md border border-[#059669] bg-[#D1FAE5] px-2 py-0.5 font-mono text-xs font-bold text-[#065F46]">
                        Google Sheets Aktif{{ $extraTabs !== [] ? ' (+ '.implode(', ', $extraTabs).')' : '' }}
                    </span>
                    @else
                    <span class="rounded-md border border-[#7FA6C9] bg-[#EDF5FC] px-2 py-0.5 font-mono text-xs font-bold text-[#2C5270]">
                        Google Sheets Nonaktif
                    </span>
                    @endif
                </div>
                <p class="mt-0.5 text-xs font-medium text-[#2C5270]">
                    Atur daftar grup/prefix ODP (misal U, B, AA, GSA) dan pemetaan tab Google Sheet. Detail nomor ODP (misal 15A, 4, 16C) diisi teknisi saat pemasangan. Saat jalur ODP dimigrasikan ke PPPoE, ubah status pada baris ODP agar PSB berikutnya langsung membuat PPPoE Secret.
                </p>
            </div>
            <form method="POST" action="{{ route('admin.odps.test-gsheet') }}" class="shrink-0">
                @csrf
                <button
                    type="submit"
                    class="inline-flex min-h-[44px] items-center justify-center rounded-xl border-[1.5px] border-[#005F99] bg-[#EDF5FC] px-3.5 py-2 text-xs font-bold text-[#06233B] hover:bg-[#005F99] hover:text-white active:bg-[#043A5E]">
                    Test Koneksi Google Sheet
                </button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:gap-5 xl:grid-cols-12 xl:items-start">
        <div class="rounded-2xl border-[1.5px] border-[#4A7396] bg-white p-4 shadow-sm sm:p-5 xl:col-span-4">
            <h2 class="text-base font-extrabold text-[#06233B]">Tambah ODP Baru</h2>
            <form method="POST" action="{{ route('admin.odps.store') }}" class="mt-4 space-y-4">
                @csrf
                <div>
                    <label for="nama_odp" class="block text-xs font-bold uppercase text-[#06233B]">Nama Grup / Prefix ODP</label>
                    <input
                        id="nama_odp"
                        name="nama_odp"
                        type="text"
                        required
                        autocapitalize="characters"
                        placeholder="Contoh: U, B, AA, GSA"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold uppercase text-[#06233B]">
                </div>

                <div>
                    <label for="kode_odp" class="block text-xs font-bold uppercase text-[#06233B]">Kode ODP (Awalan PPPoE)</label>
                    <input
                        id="kode_odp"
                        name="kode_odp"
                        type="text"
                        required
                        placeholder="Contoh: 12"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                </div>

                <div>
                    <label for="status_upgrade" class="block text-xs font-bold uppercase text-[#06233B]">Status Upgrade</label>
                    <select
                        id="status_upgrade"
                        name="status_upgrade"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                        <option value="belum_upgrade">Belum Upgrade [Static IP]</option>
                        <option value="upgrade">Sudah Upgrade [PPPoE]</option>
                    </select>
                </div>

                <div>
                    <label for="last_seq" class="block text-xs font-bold uppercase text-[#06233B]">Nomor Urut Terakhir PPPoE (last_seq)</label>
                    <input
                        id="last_seq"
                        name="last_seq"
                        type="number"
                        min="0"
                        value="0"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                </div>

                <div>
                    <label for="google_sheet_tab_name" class="block text-xs font-bold uppercase text-[#06233B]">Tab Google Sheet (Opsional)</label>
                    <input
                        id="google_sheet_tab_name"
                        name="google_sheet_tab_name"
                        type="text"
                        placeholder="Kosongkan = otomatis per prefix (mis. ODP U)"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                </div>

                <div>
                    <label for="google_spreadsheet_id" class="block text-xs font-bold uppercase text-[#06233B]">Spreadsheet ID Override (Opsional)</label>
                    <input
                        id="google_spreadsheet_id"
                        name="google_spreadsheet_id"
                        type="text"
                        placeholder="Kosongkan = pakai GOOGLE_SHEETS_SPREADSHEET_ID"
                        class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-xs font-bold text-[#06233B]">
                </div>

                <button
                    type="submit"
                    class="flex min-h-[46px] w-full items-center justify-center rounded-xl bg-[#005F99] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#054A78] active:bg-[#043A5E]">
                    Simpan ODP Baru
                </button>
            </form>
        </div>

        <div class="overflow-hidden rounded-2xl border-[1.5px] border-[#4A7396] bg-white shadow-sm xl:col-span-8">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[#7FA6C9] text-left text-sm">
                    <thead class="bg-[#072A47] text-xs font-bold uppercase tracking-wider text-white">
                        <tr>
                            <th scope="col" class="px-4 py-3.5">Nama ODP</th>
                            <th scope="col" class="px-4 py-3.5">Kode PPPoE</th>
                            <th scope="col" class="px-4 py-3.5">Status & Ubah Mode</th>
                            <th scope="col" class="px-4 py-3.5">Last Seq</th>
                            <th scope="col" class="px-4 py-3.5">Total PSB</th>
                            <th scope="col" class="px-4 py-3.5 text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#7FA6C9] bg-white">
                        @forelse ($odps as $odp)
                        <tr class="hover:bg-[#EDF5FC]/70">
                            <td class="px-4 py-3">
                                <div class="font-extrabold text-[#06233B]">{{ $odp->nama_odp }}</div>
                                <div class="mt-0.5 font-mono text-[11px] text-[#2C5270]">
                                    Sheet: {{ $googleSheetsClient->resolveTargetTabName($odp) }}
                                </div>
                            </td>
                            <td class="px-4 py-3 font-mono font-bold text-[#005F99]">{{ $odp->kode_odp }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($odp->status_upgrade === 'upgrade')
                                    <span class="inline-flex rounded-md border border-[#0284C7] bg-[#E0F2FE] px-2.5 py-1 font-mono text-xs font-bold text-[#075985]">
                                        [PPPoE] UPGRADE
                                    </span>
                                    @else
                                    <span class="inline-flex rounded-md border border-[#D97706] bg-[#FEF3C7] px-2.5 py-1 font-mono text-xs font-bold text-[#78350F]">
                                        [IP] BELUM UPGRADE
                                    </span>
                                    @endif

                                    <button
                                        type="button"
                                        @click="confirmingToggleOdp = @js($odp)"
                                        class="inline-flex min-h-[44px] items-center rounded-lg border-[1.5px] border-[#005F99] bg-[#EDF5FC] px-3 py-2 text-xs font-bold text-[#06233B] hover:bg-[#005F99] hover:text-white active:bg-[#043A5E]">
                                        {{ $odp->status_upgrade === 'upgrade' ? 'Ubah ke [IP]' : 'Set [PPPoE] Upgrade' }}
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-bold text-[#2C5270]">
                                {{ str_pad((string) $odp->last_seq, 5, '0', STR_PAD_LEFT) }} ({{ $odp->last_seq }})
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-bold text-[#06233B]">{{ $odp->psb_orders_count }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-xs">
                                <div class="inline-flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="editingOdp = @js($odp)"
                                        class="inline-flex min-h-[44px] items-center rounded-lg border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-3 py-2 font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                                        Edit
                                    </button>
                                    <form
                                        method="POST"
                                        action="{{ route('admin.odps.destroy', $odp) }}"
                                        class="inline-block"
                                        data-confirm="Hapus ODP {{ $odp->nama_odp }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="inline-flex min-h-[44px] items-center rounded-lg border border-[#DC2626] bg-[#FEE2E2] px-3 py-2 font-bold text-[#991B1B] hover:bg-[#FECACA]">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-sm text-[#2C5270]">
                                Belum ada data ODP terdaftar. Tambahkan ODP baru melalui formulir di sebelah kiri.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- CONFIRM TOGGLE ODP MODE MODAL (Prevents Accidental 1-Tap Production Routing Flips) --}}
    <div
        x-show="confirmingToggleOdp !== null"
        x-cloak
        x-trap.inert.noscroll="confirmingToggleOdp !== null"
        @keydown.escape.window="confirmingToggleOdp = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#06233B]/80 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="toggle-odp-modal-title">
        <template x-if="confirmingToggleOdp">
            <div class="w-full max-w-md rounded-2xl border-2 border-[#005F99] bg-white p-5 shadow-2xl sm:p-6">
                <h3 id="toggle-odp-modal-title" class="text-base font-extrabold text-[#06233B]" x-text="'Konfirmasi Ubah Mode ODP ' + confirmingToggleOdp.nama_odp"></h3>
                <p class="mt-2 text-xs leading-relaxed text-[#2C5270]">
                    Anda akan mengubah mode koneksi ODP <strong class="text-[#06233B]" x-text="confirmingToggleOdp.nama_odp"></strong> menjadi
                    <strong class="font-mono text-[#005F99]" x-text="confirmingToggleOdp.status_upgrade === 'upgrade' ? 'BELUM UPGRADE [Static IP]' : 'UPGRADE [PPPoE Secret]'"></strong>.
                    Seluruh penginputan PSB teknisi berikutnya pada ODP ini akan langsung mengikuti mode baru tersebut.
                </p>

                <form method="POST" :action="'/admin/odps/' + confirmingToggleOdp.id + '/toggle-upgrade'" class="mt-5 flex justify-end gap-2">
                    @csrf
                    @method('PATCH')
                    <button
                        type="button"
                        @click="confirmingToggleOdp = null"
                        class="min-h-[44px] rounded-lg border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-4 py-2 text-xs font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="min-h-[44px] rounded-lg bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">
                        Ya, Ubah Mode ODP
                    </button>
                </form>
            </div>
        </template>
    </div>

    {{-- EDIT ODP MODAL --}}
    <div
        x-show="editingOdp !== null"
        x-cloak
        x-trap.inert.noscroll="editingOdp !== null"
        @keydown.escape.window="editingOdp = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#06233B]/80 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-odp-modal-title">
        <template x-if="editingOdp">
            <div class="w-full max-w-md rounded-2xl border-2 border-[#005F99] bg-white p-5 shadow-2xl sm:p-6">
                <h3 id="edit-odp-modal-title" class="text-base font-extrabold text-[#06233B]" x-text="'Edit ODP: ' + editingOdp.nama_odp"></h3>
                <form method="POST" :action="'/admin/odps/' + editingOdp.id" class="mt-4 space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="edit_nama_odp" class="block text-xs font-bold uppercase text-[#06233B]">Nama Grup / Prefix ODP</label>
                        <input
                            id="edit_nama_odp"
                            type="text"
                            name="nama_odp"
                            x-model="editingOdp.nama_odp"
                            required
                            autocapitalize="characters"
                            placeholder="Contoh: U, B, AA, GSA"
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold uppercase text-[#06233B]">
                    </div>
                    <div>
                        <label for="edit_kode_odp" class="block text-xs font-bold uppercase text-[#06233B]">Kode ODP</label>
                        <input
                            id="edit_kode_odp"
                            type="text"
                            name="kode_odp"
                            x-model="editingOdp.kode_odp"
                            required
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                    </div>
                    <div>
                        <label for="edit_status_upgrade" class="block text-xs font-bold uppercase text-[#06233B]">Status Upgrade</label>
                        <select
                            id="edit_status_upgrade"
                            name="status_upgrade"
                            x-model="editingOdp.status_upgrade"
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                            <option value="belum_upgrade">Belum Upgrade [Static IP]</option>
                            <option value="upgrade">Sudah Upgrade [PPPoE]</option>
                        </select>
                    </div>
                    <div>
                        <label for="edit_last_seq" class="block text-xs font-bold uppercase text-[#06233B]">Last Sequence PPPoE</label>
                        <input
                            id="edit_last_seq"
                            type="number"
                            name="last_seq"
                            min="0"
                            x-model="editingOdp.last_seq"
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-sm font-bold text-[#06233B]">
                    </div>
                    <div>
                        <label for="edit_google_sheet_tab_name" class="block text-xs font-bold uppercase text-[#06233B]">Tab Google Sheet (Opsional)</label>
                        <input
                            id="edit_google_sheet_tab_name"
                            type="text"
                            name="google_sheet_tab_name"
                            x-model="editingOdp.google_sheet_tab_name"
                            placeholder="Kosongkan = otomatis per prefix"
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 text-sm font-semibold text-[#06233B]">
                    </div>
                    <div>
                        <label for="edit_google_spreadsheet_id" class="block text-xs font-bold uppercase text-[#06233B]">Spreadsheet ID Override (Opsional)</label>
                        <input
                            id="edit_google_spreadsheet_id"
                            type="text"
                            name="google_spreadsheet_id"
                            x-model="editingOdp.google_spreadsheet_id"
                            placeholder="Kosongkan = pakai .env"
                            class="mt-1 block min-h-[44px] w-full rounded-lg border-[1.5px] border-[#4A7396] bg-white px-3 py-2 font-mono text-xs font-bold text-[#06233B]">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="editingOdp = null"
                            class="min-h-[44px] rounded-lg border-[1.5px] border-[#4A7396] bg-[#EDF5FC] px-4 py-2 text-xs font-bold text-[#06233B]">
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="min-h-[44px] rounded-lg bg-[#005F99] px-4 py-2 text-xs font-bold text-white hover:bg-[#054A78]">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</div>
@endsection
