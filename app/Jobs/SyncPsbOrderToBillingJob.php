<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\PsbOrder;
use App\Services\BillingTenantResolver;
use App\Services\Ci3BillingClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SyncPsbOrderToBillingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [15, 60, 180, 600, 1800];
    }

    public function __construct(
        public readonly int $orderId,
    ) {
    }

    public function handle(Ci3BillingClient $client, BillingTenantResolver $resolver): void
    {
        $lock = Cache::lock("psb-billing-sync-{$this->orderId}", 60);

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

            if ($order->billing_status === PsbOrder::BILLING_STATUS_SUCCESS) {
                return;
            }

            $tenant = ($order->billingTenant !== null && $order->billingTenant->is_active)
                ? $order->billingTenant
                : $resolver->resolveForOrder($order)?->tenant;

            if ($tenant === null) {
                $order->update([
                    'billing_tenant_id' => null,
                    'billing_status' => PsbOrder::BILLING_STATUS_UNMATCHED,
                    'billing_error_log' => 'Tenant billing aktif tidak ditemukan untuk order ini.',
                ]);

                return;
            }

            $result = $client->syncCustomer($tenant, $order);

            if ($result['ok']) {
                $order->update([
                    'billing_tenant_id' => $tenant->id,
                    'billing_status' => PsbOrder::BILLING_STATUS_SUCCESS,
                    'billing_customer_id' => $result['no_services'],
                    'billing_synced_at' => now(),
                    'billing_error_log' => null,
                ]);

                return;
            }

            $order->update([
                'billing_tenant_id' => $tenant->id,
                'billing_status' => PsbOrder::BILLING_STATUS_FAILED,
                'billing_error_log' => Str::limit($result['message'], 1000),
            ]);

            Log::warning('Sinkronisasi PSB ke billing CI3 gagal.', [
                'order_id' => $order->id,
                'tenant_code' => $tenant->code,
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

        if ($order === null || $order->billing_status === PsbOrder::BILLING_STATUS_SUCCESS) {
            return;
        }

        $order->update([
            'billing_status' => PsbOrder::BILLING_STATUS_FAILED,
            'billing_error_log' => Str::limit($exception->getMessage(), 1000),
        ]);
    }
}
