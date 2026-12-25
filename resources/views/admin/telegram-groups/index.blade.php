@extends('layouts.admin', ['title' => 'Master Grup Telegram'])

@section('content')
<div class="gn-page" x-data="{ editingGroup: null }">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Integrasi" icon="send" title="Grup Telegram PSB">
                    Atur 1 grup utama <code class="gn-hero-code">ALL TEAM PSB</code> dan grup khusus tiap tim teknisi (<code class="gn-hero-code">TEAM 1 s/d TEAM 4</code>).
                </x-noc.page-heading>
            </div>
        </div>
    </div>

    {{-- Two-Pane Layout --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)] xl:items-start">
        {{-- Create Form --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Tambah grup Telegram</h2>
            </div>

            <form method="POST" action="{{ route('admin.telegram-groups.store') }}" class="space-y-3.5 p-4">
                @csrf
                <input type="hidden" name="_form" value="create">
                <div>
                    <label for="nama_grup" class="gn-label">Nama grup</label>
                    <input
                        id="nama_grup"
                        type="text"
                        name="nama_grup"
                        required
                        placeholder="Contoh: TEAM 1 atau ALL TEAM PSB"
                        class="gn-input mt-1">
                </div>

                <div>
                    <label for="chat_id" class="gn-label">Chat ID</label>
                    <input
                        id="chat_id"
                        type="text"
                        name="chat_id"
                        required
                        placeholder="Contoh: -1001234567890"
                        class="gn-input mt-1 font-mono">
                </div>

                <div>
                    <label for="thread_id" class="gn-label">Thread ID / Topic (opsional)</label>
                    <input
                        id="thread_id"
                        type="number"
                        name="thread_id"
                        placeholder="Kosongkan jika grup tidak memakai fitur Topics"
                        class="gn-input mt-1 font-mono tabular-nums">
                </div>

                <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                    <label for="create_is_all_team" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                        <input
                            id="create_is_all_team"
                            type="checkbox"
                            name="is_all_team"
                            value="1"
                            class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                        <span>Jadikan grup utama ALL TEAM PSB</span>
                    </label>
                </div>

                <button type="submit" class="gn-btn gn-btn-primary w-full">
                    <x-gn-icon name="plus" class="h-4 w-4" />
                    <span>Simpan grup Telegram</span>
                </button>
            </form>
        </section>

        {{-- Group List --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar grup Telegram</h2>
                <span class="text-xs tabular-nums text-ink-muted">{{ $groups->count() }} grup</span>
            </div>

            <div class="overflow-x-auto">
                <table class="gn-table gn-table-responsive">
                    <thead>
                        <tr>
                            <th scope="col">Nama grup</th>
                            <th scope="col">Chat ID</th>
                            <th scope="col">Thread ID</th>
                            <th scope="col">Tipe routing</th>
                            <th scope="col" class="text-right">Teknisi</th>
                            <th scope="col" class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($groups as $group)
                            <tr>
                                <td data-label="Nama grup" class="font-medium text-[#18181B]">
                                    {{ $group->nama_grup }}
                                </td>

                                <td data-label="Chat ID" class="whitespace-nowrap font-mono text-xs font-medium text-[#393681]">
                                    {{ $group->chat_id }}
                                </td>

                                <td data-label="Thread ID" class="whitespace-nowrap font-mono text-xs tabular-nums text-[#52525B]">
                                    {{ $group->thread_id ?? '-' }}
                                </td>

                                <td data-label="Tipe routing" class="whitespace-nowrap">
                                    @if ($group->is_all_team)
                                        <span class="gn-chip gn-chip-warning font-mono">ALL TEAM PSB (Non-tim)</span>
                                    @else
                                        <span class="gn-chip gn-chip-success font-mono">TEAM PSB ONLY</span>
                                    @endif
                                </td>

                                <td data-label="Teknisi" class="whitespace-nowrap text-right font-mono text-xs tabular-nums text-[#18181B]">
                                    {{ $group->users_count }} akun
                                </td>

                                <td class="gn-cell-actions whitespace-nowrap text-right">
                                    <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                        <button
                                            type="button"
                                            data-opens-form="edit-{{ $group->id }}"
                                            @click="editingGroup = @js($group)"
                                            class="gn-btn gn-btn-secondary gn-btn-sm">
                                            Edit
                                        </button>
                                        <x-noc.connection-test
                                            :action="route('admin.telegram-groups.test-connection')"
                                            label="Tes Koneksi Bot" />
                                        @if (! $group->is_all_team)
                                            <form
                                                method="POST"
                                                action="{{ route('admin.telegram-groups.destroy', $group) }}"
                                                class="inline-flex"
                                                data-confirm="Hapus grup {{ $group->nama_grup }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="gn-btn gn-btn-danger gn-btn-sm">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr class="gn-empty-row">
                                <td colspan="6" class="px-6 py-12 text-center">
                                    <div class="text-sm font-medium text-[#18181B]">Belum ada grup Telegram terdaftar</div>
                                    <p class="mt-1 text-[13px] text-ink-muted">
                                        Tambahkan grup menggunakan formulir di samping.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Edit Group Modal --}}
    <div
        x-show="editingGroup !== null"
        x-cloak
        x-trap.inert.noscroll="editingGroup !== null"
        @keydown.escape.window="editingGroup = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-group-modal-title">
        <template x-if="editingGroup">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="edit-group-modal-title" class="truncate text-sm font-semibold text-[#18181B]" x-text="'Edit grup: ' + editingGroup.nama_grup"></h3>
                    <button
                        type="button"
                        @click="editingGroup = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 shrink-0 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form method="POST" :action="'/admin/telegram-groups/' + editingGroup.id" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" :value="'edit-' + editingGroup.id">
                    <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                        <div>
                            <label for="edit_nama_grup" class="gn-label">Nama grup</label>
                            <input
                                id="edit_nama_grup"
                                type="text"
                                name="nama_grup"
                                x-model="editingGroup.nama_grup"
                                required
                                class="gn-input mt-1">
                        </div>

                        <div>
                            <label for="edit_chat_id" class="gn-label">Chat ID</label>
                            <input
                                id="edit_chat_id"
                                type="text"
                                name="chat_id"
                                x-model="editingGroup.chat_id"
                                required
                                class="gn-input mt-1 font-mono">
                        </div>

                        <div>
                            <label for="edit_thread_id" class="gn-label">Thread ID (opsional)</label>
                            <input
                                id="edit_thread_id"
                                type="number"
                                name="thread_id"
                                x-model="editingGroup.thread_id"
                                class="gn-input mt-1 font-mono tabular-nums">
                        </div>

                        <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                            <label for="edit_is_all_team" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                                <input
                                    id="edit_is_all_team"
                                    type="checkbox"
                                    name="is_all_team"
                                    value="1"
                                    x-model="editingGroup.is_all_team"
                                    class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                                <span>Grup utama ALL TEAM PSB</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                        <button type="button" @click="editingGroup = null" class="gn-btn gn-btn-secondary">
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
