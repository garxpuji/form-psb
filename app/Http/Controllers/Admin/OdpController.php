<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OdpRequest;
use App\Models\Odp;
use App\Services\GoogleSheetsClient;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class OdpController extends Controller
{
    /**
     * Display the list of ODPs with 1-click status_upgrade toggle.
     */
    public function index(GoogleSheetsClient $googleSheets): View
    {
        $odps = Odp::query()
            ->withCount('psbOrders')
            ->orderBy('nama_odp')
            ->get();

        return view('admin.odps.index', [
            'odps' => $odps,
            'googleSheetsEnabled' => $googleSheets->isEnabled(),
            'googleSheetsAllTab' => (string) config('services.google_sheets.all_tab', 'ALL_PSB'),
            'googleSheetsRekapTab' => (string) config('services.google_sheets.rekap_tab', 'REKAP_SALES'),
            'googleSheetsClient' => $googleSheets,
        ]);
    }

    /**
     * Store a newly created ODP.
     */
    public function store(OdpRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['last_seq'] = (int) ($validated['last_seq'] ?? 0);
        $validated['google_spreadsheet_id'] = trim((string) ($validated['google_spreadsheet_id'] ?? '')) ?: null;
        $validated['google_sheet_tab_name'] = trim((string) ($validated['google_sheet_tab_name'] ?? '')) ?: null;

        $odp = Odp::create($validated);

        AuditLogger::record('odp.created', [
            'odp_id' => $odp->id,
            'nama_odp' => $odp->nama_odp,
            'status_upgrade' => $odp->status_upgrade,
        ]);

        return redirect()
            ->route('admin.odps.index')
            ->with('success', "ODP {$odp->nama_odp} berhasil ditambahkan.");
    }

    /**
     * Update an existing ODP.
     */
    public function update(OdpRequest $request, Odp $odp): RedirectResponse
    {
        $validated = $request->validated();
        $validated['last_seq'] = (int) ($validated['last_seq'] ?? $odp->last_seq);
        $validated['google_spreadsheet_id'] = trim((string) ($validated['google_spreadsheet_id'] ?? '')) ?: null;
        $validated['google_sheet_tab_name'] = trim((string) ($validated['google_sheet_tab_name'] ?? '')) ?: null;

        $odp->update($validated);

        AuditLogger::record('odp.updated', [
            'odp_id' => $odp->id,
            'nama_odp' => $odp->nama_odp,
            'status_upgrade' => $odp->status_upgrade,
            'google_sheet_tab_name' => $odp->google_sheet_tab_name,
        ]);

        return redirect()
            ->route('admin.odps.index')
            ->with('success', "ODP {$odp->nama_odp} berhasil diperbarui.");
    }

    /**
     * 1-click toggle between 'belum_upgrade' (Static IP) and 'upgrade' (PPPoE).
     */
    public function toggleUpgrade(Odp $odp): RedirectResponse
    {
        $previousStatus = $odp->status_upgrade;
        $newStatus = $previousStatus === 'upgrade' ? 'belum_upgrade' : 'upgrade';
        $odp->update(['status_upgrade' => $newStatus]);

        AuditLogger::record('odp.upgrade_toggled', [
            'odp_id' => $odp->id,
            'nama_odp' => $odp->nama_odp,
            'from' => $previousStatus,
            'to' => $newStatus,
        ]);

        $label = $newStatus === 'upgrade' ? 'UPGRADE [PPPoE]' : 'BELUM UPGRADE [Static IP]';

        return back()->with(
            'success',
            "Status ODP {$odp->nama_odp} berhasil diubah menjadi {$label}."
        );
    }

    /**
     * Delete an ODP if not referenced by any PSB order.
     */
    public function destroy(Odp $odp): RedirectResponse
    {
        if ($odp->psbOrders()->exists()) {
            return back()->with(
                'error',
                "ODP {$odp->nama_odp} tidak dapat dihapus karena memiliki riwayat PSB Order."
            );
        }

        $odpId = $odp->id;
        $nama = $odp->nama_odp;
        $odp->delete();

        AuditLogger::record('odp.deleted', [
            'odp_id' => $odpId,
            'nama_odp' => $nama,
        ]);

        return redirect()
            ->route('admin.odps.index')
            ->with('success', "ODP {$nama} berhasil dihapus.");
    }

    public function testGoogleSheets(GoogleSheetsClient $client): RedirectResponse
    {
        $result = $client->testConnection();

        AuditLogger::record('google_sheets.connection_tested', [
            'ok' => $result['ok'],
            'title' => $result['title'],
            'sheets_count' => $result['sheets_count'],
        ]);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}
