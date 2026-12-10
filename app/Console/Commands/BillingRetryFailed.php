<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SyncPsbOrderToBillingJob;
use App\Models\BillingTenant;
use App\Models\PsbOrder;
use App\Services\BillingTenantResolver;
use Illuminate\Console\Command;

class BillingRetryFailed extends Command
{
    protected $signature = 'billing:retry-failed
        {--tenant= : Filter kode tenant spesifik}
        {--include-unmatched : Sertakan order berstatus unmatched untuk dievaluasi ulang}';

    protected $description = 'Jadwalkan ulang sinkronisasi billing CI3 untuk order PSB yang gagal atau belum cocok rule';

    public function handle(BillingTenantResolver $resolver): int
    {
        $tenantCode = trim((string) $this->option('tenant'));
        $includeUnmatched = (bool) $this->option('include-unmatched');

        $statuses = [PsbOrder::BILLING_STATUS_FAILED];
        if ($includeUnmatched) {
            $statuses[] = PsbOrder::BILLING_STATUS_UNMATCHED;
        }

        $query = PsbOrder::query()
            ->with(['odp', 'sales', 'provisionedRouter', 'ipSlot'])
            ->where('status_sync', 'success')
            ->whereIn('billing_status', $statuses)
            ->orderBy('id');

        if ($tenantCode !== '') {
            $tenant = BillingTenant::where('code', $tenantCode)->first();
            if ($tenant === null) {
                $this->error("Tenant dengan kode '{$tenantCode}' tidak ditemukan.");

                return self::FAILURE;
            }
            $query->where('billing_tenant_id', $tenant->id);
        }

        $orders = $query->get();

        if ($orders->isEmpty()) {
            $this->info('Tidak ada order PSB yang perlu di-retry ke billing.');

            return self::SUCCESS;
        }

        $queued = 0;
        $unmatched = 0;

        foreach ($orders as $order) {
            $rule = $resolver->resolveForOrder($order);
            if ($rule === null || $rule->tenant === null) {
                $order->update([
                    'billing_tenant_id' => null,
                    'billing_status' => PsbOrder::BILLING_STATUS_UNMATCHED,
                ]);
                $unmatched++;

                continue;
            }

            $order->update([
                'billing_tenant_id' => $rule->billing_tenant_id,
                'billing_status' => PsbOrder::BILLING_STATUS_PENDING,
                'billing_error_log' => null,
            ]);

            SyncPsbOrderToBillingJob::dispatch($order->id);
            $queued++;
        }

        $this->info("Dijadwalkan ulang: {$queued} order. Masih unmatched: {$unmatched} order.");

        return self::SUCCESS;
    }
}
