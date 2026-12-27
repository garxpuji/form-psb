@extends('layouts.admin', ['title' => 'Manajemen User & Teknisi'])

@section('content')
<div class="gn-page" x-data="{ editingUser: null, createRole: 'teknisi' }">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Sistem" icon="users" title="Manajemen pengguna">
                    Atur akun teknisi, umum, admin PSB, dan admin NOC. Jika grup Telegram dikosongkan, laporan dikirim ke <code class="gn-hero-code">ALL TEAM PSB</code> bertanda <code class="gn-hero-code">[NON-TIM PSB]</code>.
                </x-noc.page-heading>
            </div>
        </div>
    </div>

    {{-- Two-Pane Layout --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[340px_minmax(0,1fr)] xl:items-start">
        {{-- Create Form --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Tambah user / teknisi baru</h2>
            </div>

            <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-3.5 p-4">
                @csrf
                <input type="hidden" name="_form" value="create">
                <div>
                    <label for="user_name" class="gn-label">Nama tampilan teknisi</label>
                    <input
                        id="user_name"
                        type="text"
                        name="name"
                        required
                        placeholder="Contoh: andri"
                        class="gn-input mt-1">
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label for="user_username" class="gn-label">Username login</label>
                        <input
                            id="user_username"
                            type="text"
                            name="username"
                            required
                            placeholder="andri"
                            class="gn-input mt-1 font-mono lowercase">
                    </div>
                    <div>
                        <label for="user_password" class="gn-label">Password</label>
                        <input
                            id="user_password"
                            type="password"
                            name="password"
                            required
                            autocomplete="new-password"
                            :minlength="['admin', 'admin_psb'].includes(createRole) ? 12 : 8"
                            :placeholder="['admin', 'admin_psb'].includes(createRole) ? 'Min. 12 krktr' : 'Min. 8 krktr'"
                            class="gn-input mt-1">
                    </div>
                </div>

                <div>
                    <label for="user_role" class="gn-label">Role</label>
                    <div class="mt-1">
                        <select id="user_role" name="role" x-model="createRole" class="gn-select">
                            <option value="teknisi">Teknisi PSB (Min. 8 karakter)</option>
                            <option value="umum">Umum / Maintenance (Min. 8 karakter)</option>
                            <option value="admin_psb">Admin PSB (Min. 12 karakter)</option>
                            <option value="admin">Admin / NOC (Min. 12 karakter)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label for="user_telegram_group_id" class="gn-label">Penugasan grup Telegram</label>
                    <div class="mt-1">
                        <select id="user_telegram_group_id" name="telegram_group_id" class="gn-select">
                            <option value="">Tanpa Tim (ALL TEAM PSB)</option>
                            @foreach ($telegramGroups as $group)
                                @if (! $group->is_all_team)
                                    <option value="{{ $group->id }}">{{ $group->nama_grup }} ({{ $group->chat_id }})</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                    <label for="create_user_is_active" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                        <input
                            id="create_user_is_active"
                            type="checkbox"
                            name="is_active"
                            value="1"
                            checked
                            class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                        <span>Akun aktif (dapat login)</span>
                    </label>
                </div>

                <button type="submit" class="gn-btn gn-btn-primary w-full">
                    <x-gn-icon name="plus" class="h-4 w-4" />
                    <span>Simpan user baru</span>
                </button>
            </form>
        </section>

        {{-- Users List --}}
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Daftar pengguna</h2>
                <span class="text-xs tabular-nums text-ink-muted">{{ $users->count() }} akun</span>
            </div>

            <div class="overflow-x-auto">
                <table class="gn-table gn-table-responsive">
                    <thead>
                        <tr>
                            <th scope="col">Nama &amp; username</th>
                            <th scope="col">Role</th>
                            <th scope="col">Grup Telegram</th>
                            <th scope="col">Status akun</th>
                            <th scope="col" class="text-right">Total PSB</th>
                            <th scope="col" class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $u)
                            <tr>
                                <td data-label="Nama & username">
                                    <div class="font-medium text-[#18181B]">{{ $u->name }}</div>
                                    <div class="mt-0.5 font-mono text-xs text-[#393681]">@<span>{{ $u->username }}</span></div>
                                </td>

                                <td data-label="Role" class="whitespace-nowrap">
                                    @if ($u->role === 'admin')
                                        <span class="gn-chip gn-chip-brand font-mono">ADMIN</span>
                                    @elseif ($u->role === 'admin_psb')
                                        <span class="gn-chip gn-chip-brand font-mono">ADMIN PSB</span>
                                    @elseif ($u->role === 'teknisi')
                                        <span class="gn-chip gn-chip-success font-mono">TEKNISI</span>
                                    @else
                                        <span class="gn-chip font-mono">UMUM</span>
                                    @endif
                                </td>

                                <td data-label="Grup Telegram" class="whitespace-nowrap">
                                    @if ($u->telegramGroup && ! $u->telegramGroup->is_all_team)
                                        <span class="gn-chip gn-chip-success font-mono">{{ $u->telegramGroup->nama_grup }}</span>
                                    @else
                                        <span class="gn-chip gn-chip-warning font-mono">ALL TEAM PSB [NON-TIM PSB]</span>
                                    @endif
                                </td>

                                <td data-label="Status akun" class="whitespace-nowrap">
                                    <x-gn-status
                                        :status="$u->is_active ? 'success' : 'failed'"
                                        :label="$u->is_active ? 'Aktif' : 'Nonaktif'" />
                                </td>

                                <td data-label="Total PSB" class="whitespace-nowrap text-right font-mono text-xs font-medium tabular-nums text-[#18181B]">
                                    {{ $u->psb_orders_count }}
                                </td>

                                <td class="gn-cell-actions whitespace-nowrap text-right">
                                    <div class="flex flex-wrap items-center justify-start gap-1.5 md:justify-end">
                                        <button
                                            type="button"
                                            data-opens-form="edit-{{ $u->id }}"
                                            @click="editingUser = @js([
                                                'id' => $u->id,
                                                'name' => $u->name,
                                                'username' => $u->username,
                                                'role' => $u->role,
                                                'telegram_group_id' => $u->telegram_group_id ?? '',
                                                'is_active' => $u->is_active,
                                            ])"
                                            class="gn-btn gn-btn-secondary gn-btn-sm">
                                            Edit
                                        </button>
                                        @if (auth()->id() !== $u->id)
                                            <form
                                                method="POST"
                                                action="{{ route('admin.users.destroy', $u) }}"
                                                class="inline-flex"
                                                data-confirm="Hapus user {{ $u->name }}?">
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
                                    <div class="text-sm font-medium text-[#18181B]">Belum ada pengguna terdaftar</div>
                                    <p class="mt-1 text-[13px] text-ink-muted">
                                        Tambahkan akun baru menggunakan formulir di samping.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Edit User Modal --}}
    <div
        x-show="editingUser !== null"
        x-cloak
        x-trap.inert.noscroll="editingUser !== null"
        @keydown.escape.window="editingUser = null"
        class="gn-dialog-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-user-modal-title">
        <template x-if="editingUser">
            <div class="gn-dialog-panel max-w-md">
                <div class="flex items-center justify-between gap-3 border-b border-[#E4E4E7] px-5 py-3.5">
                    <h3 id="edit-user-modal-title" class="truncate text-sm font-semibold text-[#18181B]" x-text="'Edit user: ' + editingUser.name"></h3>
                    <button
                        type="button"
                        @click="editingUser = null"
                        aria-label="Tutup dialog"
                        class="inline-flex h-11 w-11 sm:h-8 sm:w-8 shrink-0 items-center justify-center rounded-md text-ink-muted transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <x-gn-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form method="POST" :action="'/admin/users/' + editingUser.id" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" :value="'edit-' + editingUser.id">
                    <div class="space-y-3.5 overflow-y-auto px-5 py-4">
                        <div>
                            <label for="edit_user_name" class="gn-label">Nama tampilan</label>
                            <input
                                id="edit_user_name"
                                type="text"
                                name="name"
                                x-model="editingUser.name"
                                required
                                class="gn-input mt-1">
                        </div>

                        <div>
                            <label for="edit_user_username" class="gn-label">Username</label>
                            <input
                                id="edit_user_username"
                                type="text"
                                name="username"
                                x-model="editingUser.username"
                                required
                                class="gn-input mt-1 font-mono lowercase">
                        </div>

                        <div>
                            <label
                                for="edit_user_password"
                                class="gn-label"
                                x-text="['admin', 'admin_psb'].includes(editingUser.role) ? 'Password baru (min. 12 karakter, kosongkan jika tetap)' : 'Password baru (min. 8 karakter, kosongkan jika tetap)'">
                                Password baru
                            </label>
                            <input
                                id="edit_user_password"
                                type="password"
                                name="password"
                                autocomplete="new-password"
                                placeholder="Biarkan kosong jika tidak mengubah password"
                                class="gn-input mt-1">
                        </div>

                        <div>
                            <label for="edit_user_role" class="gn-label">Role</label>
                            <select
                                id="edit_user_role"
                                name="role"
                                x-model="editingUser.role"
                                class="gn-select mt-1">
                                <option value="teknisi">Teknisi PSB</option>
                                <option value="umum">Umum / Maintenance</option>
                                <option value="admin_psb">Admin PSB</option>
                                <option value="admin">Admin / NOC</option>
                            </select>
                        </div>

                        <div>
                            <label for="edit_user_telegram_group" class="gn-label">Penugasan grup Telegram</label>
                            <select
                                id="edit_user_telegram_group"
                                name="telegram_group_id"
                                x-model="editingUser.telegram_group_id"
                                class="gn-select mt-1">
                                <option value="">Tanpa Tim (ALL TEAM PSB [NON-TIM PSB])</option>
                                @foreach ($telegramGroups as $group)
                                    @if (! $group->is_all_team)
                                        <option value="{{ $group->id }}">{{ $group->nama_grup }} ({{ $group->chat_id }})</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div class="rounded-md border border-[#E4E4E7] bg-[#FAFAFB] px-3 sm:py-2.5">
                            <label for="edit_user_is_active" class="flex min-h-[44px] cursor-pointer items-center gap-2.5 sm:min-h-0 text-[13px] font-medium text-[#18181B]">
                                <input
                                    id="edit_user_is_active"
                                    type="checkbox"
                                    name="is_active"
                                    value="1"
                                    x-model="editingUser.is_active"
                                    class="h-4 w-4 shrink-0 rounded border-border-control text-[#393681] focus:ring-[#393681]">
                                <span>Akun aktif</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#E4E4E7] bg-[#FAFAFB] px-5 py-3">
                        <button type="button" @click="editingUser = null" class="gn-btn gn-btn-secondary">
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
