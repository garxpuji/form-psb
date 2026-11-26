<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncMikrotikSlotsJob;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\Sale;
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
        $koneksiFilter = trim((string) $request->query('tipe_koneksi', ''));
        $salesFilter = trim((string) $request->query('sales_id', ''));
        $search = trim((string) $request->query('q', ''));

        $ordersQuery = PsbOrder::query()
            ->with(['user', 'odp', 'paket', 'sales.ipRouter'])
            ->latest('id');

        if (in_array($statusFilter, ['success', 'failed', 'pending'], true)) {
            $ordersQuery->where('status_sync', $statusFilter);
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
            ['nama_pelanggan', 'hasil_poe_ip', 'mac_address', 'nama_teknisi', 'no_tlp'],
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
        TelegramService $telegramService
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
                $hasilPoeIp = $provisioner->provisionOrder($order);

                $order->update([
                    'tipe_koneksi' => $order->tipe_koneksi,
                    'hasil_poe_ip' => $hasilPoeIp,
                    'status_sync' => 'success',
                    'error_log' => null,
                ]);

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
