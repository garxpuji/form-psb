<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\PsbOrder;
use Illuminate\Console\Command;

class GoogleSheetsBackfill extends Command
{
    protected $signature = 'gsheets:backfill
        {--from= : Tanggal awal filter created_at (format YYYY-MM-DD)}
        {--limit=100 : Maksimal jumlah order yang diantrekan per eksekusi}
        {--delay=4 : Jeda antar job dalam detik untuk menghindari rate-limit Google API}';

    protected $description = 'Kirim data PSB lama yang belum tersinkron ke Google Sheets secara bertahap lewat queue';

    public function handle(): int
    {
        if (! (bool) config('services.google_sheets.enabled', false)) {
            $this->error('GOOGLE_SHEETS_ENABLED bernilai false. Aktifkan di .env terlebih dahulu.');

            return self::FAILURE;
        }

        $from = trim((string) $this->option('from'));
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $delaySeconds = max(0, min(30, (int) $this->option('delay')));

        $query = PsbOrder::query()
            ->where('status_sync', 'success')
            ->where(function ($q): void {
                $q->whereNull('gsheet_status')
                    ->orWhereIn('gsheet_status', [PsbOrder::GSHEET_STATUS_SKIPPED, PsbOrder::GSHEET_STATUS_FAILED]);
            })
            ->orderBy('id')
            ->limit($limit);

        if ($from !== '') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1) {
                $this->error('Format --from tidak valid. Gunakan YYYY-MM-DD.');

                return self::FAILURE;
            }

            $query->whereDate('created_at', '>=', $from);
        }

        $orders = $query->get();
        if ($orders->isEmpty()) {
            $this->info('Tidak ada order PSB lama yang perlu di-backfill ke Google Sheets.');

            return self::SUCCESS;
        }

        $offset = 0;
        foreach ($orders as $order) {
            $order->update([
                'gsheet_status' => PsbOrder::GSHEET_STATUS_PENDING,
                'gsheet_error_log' => null,
            ]);

            $pendingDispatch = SyncPsbOrderToGoogleSheetJob::dispatch($order->id);
            if ($delaySeconds > 0 && $offset > 0) {
                $pendingDispatch->delay(now()->addSeconds($offset * $delaySeconds));
            }
            $offset++;
        }

        $this->info("Dijadwalkan backfill ke Google Sheets: {$offset} order (jeda {$delaySeconds} detik per order).");

        return self::SUCCESS;
    }
}
