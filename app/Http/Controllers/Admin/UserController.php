<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * Display the list of users and technicians with their Telegram Group assignments.
     */
    public function index(): View
    {
        $users = User::query()
            ->with('telegramGroup')
            ->withCount('psbOrders')
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        $telegramGroups = TelegramGroup::query()
            ->orderByDesc('is_all_team')
            ->orderBy('nama_grup')
            ->get();

        return view('admin.users.index', [
            'users' => $users,
            'telegramGroups' => $telegramGroups,
        ]);
    }

    /**
     * Store a newly created User.
     */
    public function store(UserRequest $request): RedirectResponse
    {
        $user = User::create($request->validated());
        AuditLogger::record('user.created', [
            'target_user_id' => $user->id,
            'target_username' => $user->username,
            'target_role' => $user->role,
        ], $request);

        return redirect()
            ->route('admin.users.index')
            ->with('success', "User {$user->name} ({$user->username}) berhasil ditambahkan.");
    }

    /**
     * Update an existing User (keeping password unchanged when left blank).
     */
    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();

        if ($request->user()?->id === $user->id) {
            if (! $validated['is_active'] || $validated['role'] !== 'admin') {
                return back()->with(
                    'error',
                    'Anda tidak dapat menonaktifkan atau menurunkan role akun Administrator Anda sendiri.'
                );
            }
        }

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $user->update($validated);
        AuditLogger::record('user.updated', [
            'target_user_id' => $user->id,
            'target_username' => $user->username,
            'target_role' => $user->role,
            'target_is_active' => $user->is_active,
        ], $request);

        return redirect()
            ->route('admin.users.index')
            ->with('success', "User {$user->name} ({$user->username}) berhasil diperbarui.");
    }

    /**
     * Delete a User if not self and not referenced by PSB orders.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()?->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if ($user->psbOrders()->exists()) {
            return back()->with(
                'error',
                "User {$user->name} memiliki riwayat PSB Order. Nonaktifkan akun (is_active = false) sebagai gantinya."
            );
        }

        $nama = $user->name;
        $targetId = $user->id;
        $targetUsername = $user->username;
        $user->delete();

        AuditLogger::record('user.deleted', [
            'target_user_id' => $targetId,
            'target_username' => $targetUsername,
        ], $request);

        return redirect()
            ->route('admin.users.index')
            ->with('success', "User {$nama} berhasil dihapus.");
    }
}
