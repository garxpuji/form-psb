<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\PsbOrder;
use Illuminate\Console\Command;

class GoogleSheetsRetryFailed extends Command
{
    protected $signature = 'gsheets:retry-failed
        {--include-skipped : Sertakan order sukses yang sebelumnya skipped atau belum pernah disinkron}';

    protected $description = 'Jadwalkan ulang sinkronisasi Google Sheets untuk order PSB yang gagal';

    public function handle(): int
    {
        if (! (bool) config('services.google_sheets.enabled', false)) {
            $this->error('GOOGLE_SHEETS_ENABLED bernilai false. Aktifkan di .env terlebih dahulu.');

            return self::FAILURE;
        }

        $includeSkipped = (bool) $this->option('include-skipped');

        $query = PsbOrder::query()
            ->where('status_sync', 'success')
            ->where(function ($q) use ($includeSkipped): void {
                $q->where('gsheet_status', PsbOrder::GSHEET_STATUS_FAILED);

                if ($includeSkipped) {
                    $q->orWhere('gsheet_status', PsbOrder::GSHEET_STATUS_SKIPPED)
                        ->orWhereNull('gsheet_status');
                }
            })
            ->orderBy('id');

        $orders = $query->get();
        if ($orders->isEmpty()) {
            $this->info('Tidak ada order PSB yang perlu di-retry ke Google Sheets.');

            return self::SUCCESS;
        }

        $queued = 0;
        foreach ($orders as $order) {
            SyncPsbOrderToGoogleSheetJob::queueOrderIfEnabled($order);
            $queued++;
        }

        $this->info("Dijadwalkan ulang ke Google Sheets: {$queued} order.");

        return self::SUCCESS;
    }
}
