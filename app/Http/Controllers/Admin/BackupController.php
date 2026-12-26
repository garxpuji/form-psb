<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BackupMonitor;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BackupController extends Controller
{
    /** Every backup contains all photos, so repeated clicks must not fill the disk. */
    private const COOLDOWN_MINUTES = 10;

    public function index(BackupMonitor $monitor): View
    {
        return view('admin.backups.index', [
            'backup' => $monitor->status(),
            'problem' => $monitor->problem(),
            'offsitePending' => count($monitor->pendingOffsiteFiles()),
            'offsiteSentAt' => $monitor->lastOffsiteSentAt(),
        ]);
    }

    public function store(Request $request, BackupMonitor $monitor): RedirectResponse
    {
        $status = $monitor->status();
        $latest = $status['backups'][0]['created_at'] ?? null;

        $error = match (true) {
            $status['state'] === BackupMonitor::STATE_UNAVAILABLE => 'Backup belum terpasang di server ini.',
            $status['state'] === BackupMonitor::STATE_REQUESTED => 'Permintaan backup sebelumnya masih menunggu diproses.',
            $status['state'] === BackupMonitor::STATE_RUNNING => 'Backup sedang berjalan.',
            $latest !== null && $latest->gt(now()->subMinutes(self::COOLDOWN_MINUTES)) => 'Backup terakhir baru saja dibuat. Coba lagi '.self::COOLDOWN_MINUTES.' menit setelahnya.',
            ! $monitor->request() => 'Permintaan backup tidak bisa disimpan. Periksa izin folder status backup di server.',
            default => null,
        };

        if ($error !== null) {
            return redirect()->route('admin.backups.index')->with('error', $error);
        }

        AuditLogger::record('backup.requested', [], $request);

        return redirect()
            ->route('admin.backups.index')
            ->with('success', 'Backup diminta dan mulai diproses paling lama satu menit lagi.');
    }
}
