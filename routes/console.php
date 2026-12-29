<?php

declare(strict_types=1);

use App\Services\BackupMonitor;
use App\Services\TelegramService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('mikrotik:sync-slots')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Locks ARP soon after the technician brings the ONT online.
Schedule::command('mikrotik:lock-arp')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('queue:prune-batches --hours=48')
    ->daily();

Schedule::call(function (TelegramService $telegramService): void {
    if (! Schema::hasTable('failed_jobs')) {
        return;
    }

    $notifiedCountKey = 'failed-jobs:noc-notified-count';
    $failedCount = DB::table('failed_jobs')->count();

    if ($failedCount === 0) {
        Cache::forget($notifiedCountKey);

        return;
    }

    Log::warning('Antrean produksi memiliki failed_jobs yang perlu diperiksa NOC.', [
        'failed_jobs_count' => $failedCount,
    ]);

    if ((int) Cache::get($notifiedCountKey, 0) === $failedCount) {
        return;
    }

    // Counts only: job payloads and exceptions can contain customer data.
    $sent = $telegramService->sendNocAlert(
        "⚠️ [AUTO-NOC] {$failedCount} job antrean gagal dan perlu diperiksa.\n"
        .'Buka menu Pusat Sinkronisasi di aplikasi PSB untuk melihat status dan menjalankan retry.'
    );

    // Remember the count only after delivery so a Telegram outage is retried on the next run.
    if ($sent) {
        Cache::forever($notifiedCountKey, $failedCount);
    }
})->name('monitor-failed-jobs')->hourly()->withoutOverlapping();

// Uploads can take minutes, so they must not hold up the other scheduled tasks.
Schedule::command('backup:send-telegram')
    ->everyFiveMinutes()
    ->withoutOverlapping(60)
    ->runInBackground();

Schedule::call(function (BackupMonitor $backupMonitor, TelegramService $telegramService): void {
    $notifiedKey = 'backup-monitor:noc-notified';
    $problem = $backupMonitor->problem();

    if ($problem === null) {
        Cache::forget($notifiedKey);

        return;
    }

    Log::warning('Backup aplikasi bermasalah.', ['problem' => $problem['message']]);

    if (Cache::get($notifiedKey) === $problem['key']) {
        return;
    }

    if ($telegramService->sendNocAlert("⚠️ [AUTO-NOC] {$problem['message']}\nBuka menu Backup di aplikasi PSB untuk melihat status.")) {
        Cache::forever($notifiedKey, $problem['key']);
    }
})->name('monitor-backup')->hourly()->withoutOverlapping();
