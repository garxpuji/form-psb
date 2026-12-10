<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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

Schedule::command('queue:prune-batches --hours=48')
    ->daily();

Schedule::call(function (): void {
    if (! Schema::hasTable('failed_jobs')) {
        return;
    }

    $failedCount = DB::table('failed_jobs')->count();
    if ($failedCount > 0) {
        Log::warning('Antrean produksi memiliki failed_jobs yang perlu diperiksa NOC.', [
            'failed_jobs_count' => $failedCount,
        ]);
    }
})->name('monitor-failed-jobs')->hourly()->withoutOverlapping();
