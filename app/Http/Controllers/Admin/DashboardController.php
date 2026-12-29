<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncMikrotikSlotsJob;
use App\Jobs\SyncPsbOrderToBillingJob;
use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\Sale;
use App\Services\BillingTenantResolver;
use App\Services\MikrotikProvisionerService;
use App\Services\TelegramService;
use App\Support\SqlLikeHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the NOC / Admin Dashboard with PSB Orders Log and Router Slot summary.
     */
    public function index(Request $request): View
    {
        $statusFilter = trim((string) $request->query('status_sync', ''));
        $billingFilter = trim((string) $request->query('billing_status', ''));
        $gsheetFilter = trim((string) $request->query('gsheet_status', ''));
        $koneksiFilter = trim((string) $request->query('tipe_koneksi', ''));
        $salesFilter = trim((string) $request->query('sales_id', ''));
        $search = trim((string) $request->query('q', ''));

        $ordersQuery = PsbOrder::query()
            ->with(['user', 'odp', 'paket', 'sales.ipRouter', 'billingTenant', 'provisionedRouter'])
            ->latest('id');

        if (in_array($statusFilter, ['success', 'failed', 'pending'], true)) {
            $ordersQuery->where('status_sync', $statusFilter);
        }

        if (in_array($billingFilter, [
            PsbOrder::BILLING_STATUS_SUCCESS,
            PsbOrder::BILLING_STATUS_PENDING,
            PsbOrder::BILLING_STATUS_FAILED,
            PsbOrder::BILLING_STATUS_UNMATCHED,
            PsbOrder::BILLING_STATUS_SKIPPED,
        ], true)) {
            $ordersQuery->where('billing_status', $billingFilter);
        }

        if (in_array($gsheetFilter, [
            PsbOrder::GSHEET_STATUS_SUCCESS,
            PsbOrder::GSHEET_STATUS_PENDING,
            PsbOrder::GSHEET_STATUS_FAILED,
            PsbOrder::GSHEET_STATUS_SKIPPED,
        ], true)) {
            $ordersQuery->where('gsheet_status', $gsheetFilter);
        }

        if (in_array($koneksiFilter, ['pppoe', 'static_ip'], true)) {
            $ordersQuery->where('tipe_koneksi', $koneksiFilter);
        }

        if ($salesFilter === 'tanpa_sales') {
            $ordersQuery->whereNull('sales_id');
        } elseif ($salesFilter !== '' && is_numeric($salesFilter)) {
            $ordersQuery->where('sales_id', (int) $salesFilter);
        }

        SqlLikeHelper::whereAnyLike(
            $ordersQuery,
            ['nama_pelanggan', 'odp_label', 'hasil_poe_ip', 'mac_address', 'nama_teknisi', 'no_tlp'],
            $search
        );

        $orders = $ordersQuery->paginate(15)->withQueryString();

        $aggregates = PsbOrder::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status_sync = 'success' THEN 1 ELSE 0 END) as success,
                SUM(CASE WHEN status_sync = 'failed' THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN status_sync = 'pending' THEN 1 ELSE 0 END) as pending
            ")
            ->first();

        $stats = [
            'total' => (int) ($aggregates->total ?? 0),
            'success' => (int) ($aggregates->success ?? 0),
            'failed' => (int) ($aggregates->failed ?? 0),
            'pending' => (int) ($aggregates->pending ?? 0),
        ];

        $distributionRouters = Router::query()
            ->where('is_pppoe_server', false)
            ->with('sales')
            ->withCount([
                'ipSlots as available_slots_count' => fn ($q) => $q->where('status', 'available'),
                'ipSlots as used_slots_count' => fn ($q) => $q->where('status', 'used'),
            ])
            ->orderBy('nama_router')
            ->get();

        $salesList = Sale::query()->orderBy('kode_sales_ip')->get();

        return view('admin.dashboard', [
            'orders' => $orders,
            'stats' => $stats,
            'distributionRouters' => $distributionRouters,
            'salesList' => $salesList,
            'filters' => [
                'status_sync' => $statusFilter,
                'billing_status' => $billingFilter,
                'gsheet_status' => $gsheetFilter,
                'tipe_koneksi' => $koneksiFilter,
                'sales_id' => $salesFilter,
                'q' => $search,
            ],
        ]);
    }

    /**
     * Retry MikroTik auto-provisioning for a failed/pending PSB order and re-send the Telegram report.
     */
    public function retryProvisioning(
        PsbOrder $order,
        MikrotikProvisionerService $provisioner,
        TelegramService $telegramService,
        BillingTenantResolver $billingResolver
    ): RedirectResponse {
        if ($order->status_sync === 'success') {
            return back()->with(
                'error',
                "Order PSB {$order->nama_pelanggan} sudah berstatus SUCCESS ({$order->hasil_poe_ip}) sehingga tidak di-retry ulang."
            );
        }

        $lock = Cache::lock("psb-retry-order-{$order->id}", 30);

        if (! $lock->get()) {
            return back()->with(
                'error',
                "Proses Retry untuk {$order->nama_pelanggan} sedang berjalan. Mohon tunggu beberapa detik."
            );
        }

        try {
            $order->refresh();
            if ($order->status_sync === 'success') {
                return back()->with(
                    'success',
                    "Order PSB {$order->nama_pelanggan} telah berhasil dikonfigurasi ({$order->hasil_poe_ip})."
                );
            }

            $order->load(['odp', 'paket', 'sales.ipRouter', 'user.telegramGroup']);

            if ($order->odp !== null) {
                $order->tipe_koneksi = $order->odp->status_upgrade === 'upgrade' ? 'pppoe' : 'static_ip';
            }

            try {
                $provisioned = $provisioner->provisionOrderWithContext($order);
                $hasilPoeIp = $provisioned['poe_ip'];

                $order->update([
                    'tipe_koneksi' => $order->tipe_koneksi,
                    'hasil_poe_ip' => $hasilPoeIp,
                    'provisioned_router_id' => $provisioned['router_id'],
                    'queue_name' => $provisioned['queue_name'],
                    'wan_mac' => null,
                    'arp_status' => $order->usesSerialNumber() ? null : PsbOrder::ARP_STATUS_WAITING,
                    'status_sync' => 'success',
                    'error_log' => null,
                ]);

                $billingResolver->queueOrderIfMatched($order);
                SyncPsbOrderToGoogleSheetJob::queueOrderIfEnabled($order);

                $telegramService->sendPsbReport($order->fresh(), $order->user);

                return back()->with(
                    'success',
                    "Retry Provisioning berhasil untuk {$order->nama_pelanggan}. Hasil POE/IP: {$hasilPoeIp}"
                );
            } catch (\Throwable $e) {
                Log::warning('Retry provisioning MikroTik gagal.', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);

                $order->update([
                    'status_sync' => 'failed',
                    'error_log' => Str::limit($e->getMessage(), 1000),
                ]);

                return back()->with(
                    'error',
                    "Retry Provisioning gagal untuk {$order->nama_pelanggan}. Cek Error Log atau koneksi RouterOS API."
                );
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Re-evaluate billing routing rule and queue CI3 billing sync for a provisioned PSB order.
     */
    public function retryBilling(
        PsbOrder $order,
        BillingTenantResolver $billingResolver
    ): RedirectResponse {
        if ($order->status_sync !== 'success') {
            return back()->with(
                'error',
                "Order PSB {$order->nama_pelanggan} belum sukses provisioning MikroTik sehingga belum dapat dikirim ke billing."
            );
        }

        if ($order->billing_status === PsbOrder::BILLING_STATUS_SUCCESS) {
            return back()->with(
                'error',
                "Order PSB {$order->nama_pelanggan} sudah tersinkron ke billing ({$order->billing_customer_id})."
            );
        }

        $matchedRule = $billingResolver->resolveForOrder($order);

        if ($matchedRule === null || $matchedRule->tenant === null) {
            $order->update([
                'billing_tenant_id' => null,
                'billing_status' => PsbOrder::BILLING_STATUS_UNMATCHED,
                'billing_error_log' => 'Tidak ada rule routing billing yang cocok. Lengkapi rule di menu Routing Billing lalu klik Retry Billing.',
            ]);

            return back()->with(
                'error',
                "Belum ada rule routing billing yang cocok untuk {$order->nama_pelanggan}. Atur rule di menu Routing Billing terlebih dahulu."
            );
        }

        $order->update([
            'billing_tenant_id' => $matchedRule->billing_tenant_id,
            'billing_status' => PsbOrder::BILLING_STATUS_PENDING,
            'billing_error_log' => null,
        ]);

        SyncPsbOrderToBillingJob::dispatch($order->id)->afterCommit();

        return back()->with(
            'success',
            "Sinkronisasi billing untuk {$order->nama_pelanggan} telah dijadwalkan ke tenant {$matchedRule->tenant->name}."
        );
    }

    /**
     * Queue Google Sheets sync retry for a provisioned PSB order.
     */
    public function retryGoogleSheet(PsbOrder $order): RedirectResponse
    {
        if (! (bool) config('services.google_sheets.enabled', false)) {
            return back()->with(
                'error',
                'Integrasi Google Sheets belum diaktifkan (GOOGLE_SHEETS_ENABLED=false).'
            );
        }

        if ($order->status_sync !== 'success') {
            return back()->with(
                'error',
                "Order PSB {$order->nama_pelanggan} belum sukses provisioning MikroTik sehingga belum dapat dikirim ke Google Sheets."
            );
        }

        if ($order->gsheet_status === PsbOrder::GSHEET_STATUS_SUCCESS) {
            return back()->with(
                'error',
                "Order PSB {$order->nama_pelanggan} sudah tersinkron ke tab {$order->gsheet_tab_name}."
            );
        }

        SyncPsbOrderToGoogleSheetJob::queueOrderIfEnabled($order);

        return back()->with(
            'success',
            "Sinkronisasi Google Sheets untuk {$order->nama_pelanggan} telah dijadwalkan."
        );
    }

    /**
     * Trigger manual execution of `mikrotik:sync-slots` from the NOC Dashboard or Slot Monitor.
     */
    public function syncSlots(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'router_id' => ['nullable', 'integer', 'exists:routers,id'],
        ]);

        $routerId = isset($validated['router_id']) ? (int) $validated['router_id'] : null;

        if (config('queue.default') !== 'sync') {
            SyncMikrotikSlotsJob::dispatch($routerId);

            return back()->with(
                'success',
                'Sinkronisasi slot MikroTik telah dijadwalkan di background queue. Segarkan halaman beberapa saat lagi untuk melihat status terbaru.'
            );
        }

        $lockKey = 'mikrotik-sync-slots-'.($routerId ?? 'all');
        $lock = Cache::lock($lockKey, 120);

        if (! $lock->get()) {
            return back()->with(
                'error',
                'Sinkronisasi slot MikroTik sedang berjalan. Mohon tunggu beberapa saat.'
            );
        }

        try {
            $params = [];
            if ($routerId !== null) {
                $params['--router_id'] = $routerId;
            }

            $exitCode = Artisan::call('mikrotik:sync-slots', $params);
            $output = trim(Artisan::output());

            if ($exitCode === 0) {
                return back()->with(
                    'success',
                    'Sinkronisasi slot MikroTik selesai dijalankan. '.($output !== '' ? "({$output})" : '')
                );
            }

            return back()->with(
                'error',
                'Sinkronisasi slot selesai dengan peringatan/error. Periksa log aplikasi dan koneksi RouterOS API.'
            );
        } finally {
            $lock->release();
        }
    }
}
