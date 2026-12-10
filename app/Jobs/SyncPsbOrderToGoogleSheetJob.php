<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\PsbOrder;
use App\Services\GoogleSheetsClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SyncPsbOrderToGoogleSheetJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 90;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [15, 60, 180, 600, 1800];
    }

    public function __construct(
        public readonly int $orderId,
    ) {}

    public static function queueOrderIfEnabled(PsbOrder $order): void
    {
        if (! (bool) config('services.google_sheets.enabled', false)) {
            $order->update([
                'gsheet_status' => PsbOrder::GSHEET_STATUS_SKIPPED,
                'gsheet_error_log' => null,
            ]);

            return;
        }

        $order->update([
            'gsheet_status' => PsbOrder::GSHEET_STATUS_PENDING,
            'gsheet_error_log' => null,
        ]);

        self::dispatch($order->id)->afterCommit();
    }

    public function handle(GoogleSheetsClient $client): void
    {
        if (! $client->isEnabled()) {
            return;
        }

        $lock = Cache::lock("psb-gsheet-sync-{$this->orderId}", 120);
        if (! $lock->get()) {
            $this->release(15);

            return;
        }

        try {
            $order = PsbOrder::with(['odp', 'paket', 'sales', 'provisionedRouter', 'ipSlot', 'billingTenant'])
                ->find($this->orderId);

            if ($order === null || $order->status_sync !== 'success') {
                return;
            }

            if ($order->gsheet_status === PsbOrder::GSHEET_STATUS_SUCCESS) {
                return;
            }

            $result = $client->syncOrder($order);

            if ($result['ok']) {
                $order->update([
                    'gsheet_status' => PsbOrder::GSHEET_STATUS_SUCCESS,
                    'gsheet_tab_name' => $result['tab_name'],
                    'gsheet_row_range' => $result['row_range'],
                    'gsheet_synced_at' => now(),
                    'gsheet_error_log' => null,
                ]);

                return;
            }

            $order->update([
                'gsheet_status' => PsbOrder::GSHEET_STATUS_FAILED,
                'gsheet_tab_name' => $result['tab_name'],
                'gsheet_error_log' => Str::limit($result['message'], 1000),
            ]);

            Log::warning('Sinkronisasi PSB ke Google Sheets gagal.', [
                'order_id' => $order->id,
                'tab_name' => $result['tab_name'],
                'http_status' => $result['http_status'],
                'permanent' => $result['permanent'],
                'error' => $result['message'],
            ]);

            if (! $result['permanent']) {
                throw new RuntimeException($result['message']);
            }
        } finally {
            $lock->release();
        }
    }

    public function failed(Throwable $exception): void
    {
        $order = PsbOrder::find($this->orderId);

        if ($order === null || $order->gsheet_status === PsbOrder::GSHEET_STATUS_SUCCESS) {
            return;
        }

        $order->update([
            'gsheet_status' => PsbOrder::GSHEET_STATUS_FAILED,
            'gsheet_error_log' => Str::limit($exception->getMessage(), 1000),
        ]);
    }
}
