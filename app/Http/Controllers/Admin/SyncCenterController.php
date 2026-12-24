<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncMikrotikSlotsJob;
use App\Jobs\SyncPsbOrderToBillingJob;
use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\BillingTenant;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\RouterIpSlot;
use App\Services\BillingTenantResolver;
use App\Services\GoogleSheetsClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SyncCenterController extends Controller
{
    public function index(): View
    {
        $distributionRouters = Router::query()
            ->where('is_pppoe_server', false)
            ->withCount([
                'ipSlots as available_slots_count' => fn ($q) => $q->where('status', 'available'),
                'ipSlots as used_slots_count' => fn ($q) => $q->where('status', 'used'),
            ])
            ->orderBy('nama_router')
            ->get();

        $slotStats = [
            'routers_count' => $distributionRouters->count(),
            'available' => RouterIpSlot::query()->where('status', 'available')->count(),
            'used' => RouterIpSlot::query()->where('status', 'used')->count(),
            'last_synced_at' => RouterIpSlot::query()->max('updated_at'),
        ];

        $billingTenants = BillingTenant::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $billingAgg = PsbOrder::query()
            ->where('status_sync', 'success')
            ->selectRaw("
                SUM(CASE WHEN billing_status = 'success' THEN 1 ELSE 0 END) as success_count,
                SUM(CASE WHEN billing_status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN billing_status = 'failed' THEN 1 ELSE 0 END) as failed_count,
                SUM(CASE WHEN billing_status = 'unmatched' THEN 1 ELSE 0 END) as unmatched_count
            ")
            ->first();

        $billingStats = [
            'active_tenants' => $billingTenants->count(),
            'success' => (int) ($billingAgg->success_count ?? 0),
            'pending' => (int) ($billingAgg->pending_count ?? 0),
            'failed' => (int) ($billingAgg->failed_count ?? 0),
            'unmatched' => (int) ($billingAgg->unmatched_count ?? 0),
        ];

        $gsheetAgg = PsbOrder::query()
            ->where('status_sync', 'success')
            ->selectRaw("
                SUM(CASE WHEN gsheet_status = 'success' THEN 1 ELSE 0 END) as success_count,
                SUM(CASE WHEN gsheet_status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN gsheet_status = 'failed' THEN 1 ELSE 0 END) as failed_count,
                SUM(CASE WHEN gsheet_status = 'skipped' OR gsheet_status IS NULL THEN 1 ELSE 0 END) as unsynced_count
            ")
            ->first();

        $gsheetStats = [
            'enabled' => (bool) config('services.google_sheets.enabled', false),
            'success' => (int) ($gsheetAgg->success_count ?? 0),
            'pending' => (int) ($gsheetAgg->pending_count ?? 0),
            'failed' => (int) ($gsheetAgg->failed_count ?? 0),
            'unsynced' => (int) ($gsheetAgg->unsynced_count ?? 0),
        ];

        $queueStats = [
            'connection' => (string) config('queue.default', 'database'),
            'pending_jobs' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0,
            'failed_jobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
        ];

        return view('admin.sync.index', [
            'distributionRouters' => $distributionRouters,
            'billingTenants' => $billingTenants,
            'slotStats' => $slotStats,
            'billingStats' => $billingStats,
            'gsheetStats' => $gsheetStats,
            'queueStats' => $queueStats,
        ]);
    }

    /**
     * Trigger unified sync across MikroTik slots, Billing CI3, and Google Sheets in one click.
     */
    public function syncAll(BillingTenantResolver $resolver): RedirectResponse
    {
        $summary = [];

        // 1. MikroTik IP Slots
        $routerCount = Router::query()->where('is_pppoe_server', false)->count();
        if ($routerCount > 0) {
            if (config('queue.default') !== 'sync') {
                SyncMikrotikSlotsJob::dispatch(null);
                $summary[] = "MikroTik: sync slot untuk {$routerCount} router distribusi dijadwalkan di antrean.";
            } else {
                Artisan::call('mikrotik:sync-slots');
                $summary[] = "MikroTik: sync slot untuk {$routerCount} router distribusi selesai dijalankan.";
            }
        } else {
            $summary[] = 'MikroTik: belum ada router distribusi terdaftar.';
        }

        // 2. Billing CI3 (failed + unmatched)
        [$billingQueued, $billingUnmatched] = $this->queueBillingSync($resolver, null, true);
        $summary[] = "Billing CI3: {$billingQueued} order dijadwalkan ulang".($billingUnmatched > 0 ? " ({$billingUnmatched} masih unmatched)." : '.');

        // 3. Google Sheets (failed + unsynced if enabled)
        if ((bool) config('services.google_sheets.enabled', false)) {
            $gsheetQueued = $this->queueGoogleSheetsSync(true);
            $summary[] = "Google Sheets: {$gsheetQueued} order dijadwalkan ulang.";
        } else {
            $summary[] = 'Google Sheets: nonaktif (GOOGLE_SHEETS_ENABLED=false).';
        }

        return back()->with('success', "Sinkronisasi menyeluruh selesai diproses:\n- ".implode("\n- ", $summary));
    }

    /**
     * Trigger MikroTik slot sync (all distribution routers or one selected router).
     */
    public function syncMikrotik(Request $request): RedirectResponse
    {
        $routerIdInput = $request->input('router_id');
        $routerId = ($routerIdInput !== null && $routerIdInput !== '') ? (int) $routerIdInput : null;

        if ($routerId !== null) {
            $router = Router::query()
                ->where('id', $routerId)
                ->where('is_pppoe_server', false)
                ->first();

            if ($router === null) {
                return back()->with('error', 'Router distribusi yang dipilih tidak ditemukan.');
            }
        }

        if (config('queue.default') !== 'sync') {
            SyncMikrotikSlotsJob::dispatch($routerId);

            return back()->with(
                'success',
                $routerId !== null
                    ? 'Sinkronisasi slot IP router terpilih telah dijadwalkan di antrean background.'
                    : 'Sinkronisasi slot IP seluruh router distribusi telah dijadwalkan di antrean background.'
            );
        }

        $options = $routerId !== null ? ['--router' => $routerId] : [];
        Artisan::call('mikrotik:sync-slots', $options);

        return back()->with('success', 'Sinkronisasi slot IP MikroTik selesai dijalankan.');
    }

    /**
     * Retry/sync failed (and optionally unmatched) PSB orders to Billing CI3.
     */
    public function syncBilling(Request $request, BillingTenantResolver $resolver): RedirectResponse
    {
        $tenantIdInput = $request->input('billing_tenant_id');
        $tenantId = ($tenantIdInput !== null && $tenantIdInput !== '') ? (int) $tenantIdInput : null;
        $includeUnmatched = $request->boolean('include_unmatched');

        if ($tenantId !== null && ! BillingTenant::query()->whereKey($tenantId)->exists()) {
            return back()->with('error', 'Tenant billing yang dipilih tidak ditemukan.');
        }

        [$queued, $unmatched] = $this->queueBillingSync($resolver, $tenantId, $includeUnmatched);

        if ($queued === 0 && $unmatched === 0) {
            return back()->with('success', 'Tidak ada order PSB yang perlu disinkron ulang ke Billing CI3.');
        }

        return back()->with(
            'success',
            "Sinkronisasi Billing CI3 dijadwalkan untuk {$queued} order.".($unmatched > 0 ? " ({$unmatched} order belum cocok rule routing.)" : '')
        );
    }

    /**
     * Retry/sync failed (and optionally unsynced/skipped) PSB orders to Google Sheets.
     */
    public function syncGoogleSheets(Request $request): RedirectResponse
    {
        if (! (bool) config('services.google_sheets.enabled', false)) {
            return back()->with('error', 'Integrasi Google Sheets belum diaktifkan (GOOGLE_SHEETS_ENABLED=false).');
        }

        $includeUnsynced = $request->boolean('include_unsynced');
        $queued = $this->queueGoogleSheetsSync($includeUnsynced);

        if ($queued === 0) {
            return back()->with('success', 'Semua order PSB sukses sudah tersinkron ke Google Sheets.');
        }

        return back()->with('success', "Sinkronisasi Google Sheets dijadwalkan untuk {$queued} order.");
    }

    /**
     * Rebuild canonical formulas & formatting on the REKAP_SALES Google Sheets tab.
     */
    public function rebuildGoogleSheetsRekap(GoogleSheetsClient $client): RedirectResponse
    {
        if (! (bool) config('services.google_sheets.enabled', false)) {
            return back()->with('error', 'Integrasi Google Sheets belum diaktifkan (GOOGLE_SHEETS_ENABLED=false).');
        }

        $result = $client->setupRekapSalesTab(null, true);

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Retry all failed queue jobs.
     */
    public function retryFailedJobs(): RedirectResponse
    {
        if (! Schema::hasTable('failed_jobs')) {
            return back()->with('error', 'Tabel failed_jobs tidak tersedia.');
        }

        $count = DB::table('failed_jobs')->count();
        if ($count === 0) {
            return back()->with('success', 'Tidak ada failed_jobs yang perlu di-retry.');
        }

        Artisan::call('queue:retry', ['id' => ['all']]);

        return back()->with('success', "{$count} failed job telah dijadwalkan ulang ke antrean.");
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function queueBillingSync(BillingTenantResolver $resolver, ?int $tenantId, bool $includeUnmatched): array
    {
        $statuses = [PsbOrder::BILLING_STATUS_FAILED];
        if ($includeUnmatched) {
            $statuses[] = PsbOrder::BILLING_STATUS_UNMATCHED;
        }

        $query = PsbOrder::query()
            ->with(['odp', 'sales', 'provisionedRouter', 'ipSlot'])
            ->where('status_sync', 'success')
            ->whereIn('billing_status', $statuses)
            ->orderBy('id');

        if ($tenantId !== null) {
            $query->where('billing_tenant_id', $tenantId);
        }

        $queued = 0;
        $unmatched = 0;

        foreach ($query->get() as $order) {
            $rule = $resolver->resolveForOrder($order);
            if ($rule === null || $rule->tenant === null) {
                $order->update([
                    'billing_tenant_id' => null,
                    'billing_status' => PsbOrder::BILLING_STATUS_UNMATCHED,
                ]);
                $unmatched++;

                continue;
            }

            $order->update([
                'billing_tenant_id' => $rule->billing_tenant_id,
                'billing_status' => PsbOrder::BILLING_STATUS_PENDING,
                'billing_error_log' => null,
            ]);

            SyncPsbOrderToBillingJob::dispatch($order->id);
            $queued++;
        }

        return [$queued, $unmatched];
    }

    private function queueGoogleSheetsSync(bool $includeUnsynced): int
    {
        $query = PsbOrder::query()
            ->where('status_sync', 'success')
            ->where(function ($q) use ($includeUnsynced): void {
                $q->where('gsheet_status', PsbOrder::GSHEET_STATUS_FAILED);

                if ($includeUnsynced) {
                    $q->orWhere('gsheet_status', PsbOrder::GSHEET_STATUS_SKIPPED)
                        ->orWhereNull('gsheet_status');
                }
            })
            ->orderBy('id');

        $queued = 0;
        foreach ($query->get() as $order) {
            SyncPsbOrderToGoogleSheetJob::queueOrderIfEnabled($order);
            $queued++;
        }

        return $queued;
    }
}
