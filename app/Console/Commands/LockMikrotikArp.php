<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PsbOrder;
use App\Services\ArpLockService;
use App\Services\MikrotikProvisionerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class LockMikrotikArp extends Command
{
    /**
     * @var string
     */
    protected $signature = 'mikrotik:lock-arp';

    /**
     * @var string
     */
    protected $description = 'Kunci ARP pelanggan Static IP ke MAC WAN ONT yang terbaca di router';

    public function handle(MikrotikProvisionerService $provisioner, ArpLockService $arpLock): int
    {
        $groups = PsbOrder::query()
            ->with('provisionedRouter')
            ->where('status_sync', 'success')
            ->where('tipe_koneksi', 'static_ip')
            ->whereIn('arp_status', [PsbOrder::ARP_STATUS_WAITING, PsbOrder::ARP_STATUS_CONFLICT])
            ->whereNotNull('provisioned_router_id')
            ->orderBy('id')
            ->get()
            ->groupBy('provisioned_router_id');

        foreach ($groups as $routerId => $orders) {
            $router = $orders->first()?->provisionedRouter;
            if ($router === null) {
                continue;
            }

            try {
                $client = $provisioner->createClient($router);
            } catch (Throwable $e) {
                $this->warnOncePerHour("router-{$routerId}", 'Kunci ARP: router tidak bisa dihubungi.', [
                    'router' => $router->nama_router, 'error' => $e->getMessage(),
                ]);

                continue;
            }

            foreach ($orders as $order) {
                // Shared with the provisioning retry and Ganti ONT.
                $lock = Cache::lock("psb-retry-order-{$order->id}", 60);
                if (! $lock->get()) {
                    continue;
                }

                try {
                    $order->refresh();
                    if (in_array($order->arp_status, [PsbOrder::ARP_STATUS_WAITING, PsbOrder::ARP_STATUS_CONFLICT], true)) {
                        $this->line("PSB #{$order->id}: ".$arpLock->sync($order, $client));
                    }
                } catch (Throwable $e) {
                    $this->warnOncePerHour("order-{$order->id}", 'Kunci ARP gagal, dicoba lagi pada menit berikutnya.', [
                        'order_id' => $order->id, 'error' => $e->getMessage(),
                    ]);
                } finally {
                    $lock->release();
                }
            }
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function warnOncePerHour(string $key, string $message, array $context): void
    {
        $this->warn($message);

        if (Cache::add("lock-arp-warned:{$key}", true, now()->addHour())) {
            Log::warning($message, $context);
        }
    }
}
