<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BillingTenant;
use App\Services\Ci3BillingClient;
use Illuminate\Console\Command;

class BillingHealthCheck extends Command
{
    protected $signature = 'billing:health-check {--tenant= : Kode tenant spesifik yang ingin diperiksa}';

    protected $description = 'Periksa koneksi dan autentikasi HMAC ke endpoint /api/psb/health semua tenant billing CI3 aktif';

    public function handle(Ci3BillingClient $client): int
    {
        $tenantCode = trim((string) $this->option('tenant'));

        $query = BillingTenant::query()
            ->where('is_active', true)
            ->orderBy('code');

        if ($tenantCode !== '') {
            $query->where('code', $tenantCode);
        }

        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->warn('Tidak ada tenant billing aktif yang ditemukan.');

            return self::SUCCESS;
        }

        $rows = [];
        $failedCount = 0;

        foreach ($tenants as $tenant) {
            $result = $client->checkHealth($tenant, true);

            if (! $result['ok']) {
                $failedCount++;
            }

            $rows[] = [
                $tenant->code,
                $tenant->healthEndpointUrl(),
                $result['ok'] ? 'HEALTHY' : 'UNHEALTHY (HTTP '.$result['http_status'].')',
                $result['message'],
            ];
        }

        $this->table(['Tenant', 'Health URL', 'Status', 'Keterangan'], $rows);
        $this->info('Ringkasan: '.($tenants->count() - $failedCount).' healthy, '.$failedCount.' unhealthy.');

        return $failedCount === 0 ? self::SUCCESS : self::FAILURE;
    }
}
