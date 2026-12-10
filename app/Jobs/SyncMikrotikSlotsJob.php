<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncMikrotikSlotsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly ?int $routerId = null,
    ) {}

    public function handle(): int
    {
        $lockKey = 'mikrotik-sync-slots-'.($this->routerId ?? 'all');
        // Keep lock TTL above the 180s job timeout so overlapping workers cannot start mid-sync.
        $lock = Cache::lock($lockKey, 210);

        if (! $lock->get()) {
            Log::info('SyncMikrotikSlotsJob dilewati karena sinkronisasi sebelumnya masih berjalan.', [
                'router_id' => $this->routerId,
            ]);

            return 0;
        }

        try {
            $params = [];
            if ($this->routerId !== null) {
                $params['--router_id'] = $this->routerId;
            }

            return Artisan::call('mikrotik:sync-slots', $params);
        } finally {
            $lock->release();
        }
    }
}
