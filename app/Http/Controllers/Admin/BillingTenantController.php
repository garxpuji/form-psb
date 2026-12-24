<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BillingTenantRequest;
use App\Models\BillingTenant;
use App\Services\Ci3BillingClient;
use App\Support\AuditLogger;
use App\Support\SqlLikeHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BillingTenantController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $query = BillingTenant::query()
            ->withCount(['routingRules', 'psbOrders'])
            ->orderBy('code');

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'inactive') {
            $query->where('is_active', false);
        } elseif ($statusFilter === 'healthy') {
            $query->where('last_health_status', 'healthy');
        } elseif ($statusFilter === 'unhealthy') {
            $query->where('last_health_status', 'unhealthy');
        }

        SqlLikeHelper::whereAnyLike($query, ['code', 'name', 'base_url'], $search);

        $tenants = $query->paginate(25)->withQueryString();

        $aggregates = BillingTenant::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN last_health_status = 'healthy' THEN 1 ELSE 0 END) as healthy,
                SUM(CASE WHEN last_health_status = 'unhealthy' THEN 1 ELSE 0 END) as unhealthy
            ")
            ->first();

        return view('admin.billing-tenants.index', [
            'tenants' => $tenants,
            'stats' => [
                'total' => (int) ($aggregates->total ?? 0),
                'active' => (int) ($aggregates->active ?? 0),
                'healthy' => (int) ($aggregates->healthy ?? 0),
                'unhealthy' => (int) ($aggregates->unhealthy ?? 0),
            ],
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function store(BillingTenantRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $tenant = BillingTenant::create($validated);

        AuditLogger::record('billing_tenant.created', [
            'tenant_id' => $tenant->id,
            'tenant_code' => $tenant->code,
            'base_url' => $tenant->base_url,
        ], $request);

        return redirect()
            ->route('admin.billing-tenants.index')
            ->with('success', "Tenant billing {$tenant->code} berhasil ditambahkan.");
    }

    public function update(BillingTenantRequest $request, BillingTenant $billingTenant): RedirectResponse
    {
        $validated = $request->validated();
        $secretRotated = ! empty($validated['api_secret']);

        if (! $secretRotated) {
            unset($validated['api_secret']);
        }

        $billingTenant->update($validated);

        AuditLogger::record('billing_tenant.updated', [
            'tenant_id' => $billingTenant->id,
            'tenant_code' => $billingTenant->code,
            'secret_rotated' => $secretRotated,
            'is_active' => $billingTenant->is_active,
        ], $request);

        return redirect()
            ->route('admin.billing-tenants.index')
            ->with('success', "Tenant billing {$billingTenant->code} berhasil diperbarui.");
    }

    public function destroy(BillingTenant $billingTenant): RedirectResponse
    {
        if ($billingTenant->routingRules()->exists()) {
            return back()->with(
                'error',
                "Tenant {$billingTenant->code} masih memiliki rule routing aktif. Hapus rule terkait terlebih dahulu."
            );
        }

        $code = $billingTenant->code;
        $tenantId = $billingTenant->id;
        $billingTenant->delete();

        AuditLogger::record('billing_tenant.deleted', [
            'tenant_id' => $tenantId,
            'tenant_code' => $code,
        ]);

        return redirect()
            ->route('admin.billing-tenants.index')
            ->with('success', "Tenant billing {$code} berhasil dihapus.");
    }

    public function testConnection(BillingTenant $billingTenant, Ci3BillingClient $client): RedirectResponse
    {
        $result = $client->checkHealth($billingTenant, true);

        return redirect()
            ->route('admin.billing-tenants.index')
            ->with('connection_test', [
                'successful' => $result['ok'],
                'message' => "Billing {$billingTenant->code}: {$result['message']}",
            ]);
    }

    public function testAllConnections(Ci3BillingClient $client): RedirectResponse
    {
        $activeTenants = BillingTenant::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        if ($activeTenants->isEmpty()) {
            return back()->with('error', 'Belum ada tenant billing aktif yang bisa dites.');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $summary = $client->checkHealthBatch($activeTenants, true, 15);

        return back()->with('connection_test', [
            'successful' => $summary['unhealthy'] === 0,
            'message' => "Tes semua tenant billing selesai: {$summary['healthy']} healthy, {$summary['unhealthy']} unhealthy dari {$summary['total']} tenant aktif.",
        ]);
    }

    /**
     * Bulk import or update CI3 billing tenants from the CSV generated by the rollout script.
     * Expected header: code,name,base_url,endpoint_path,health_path,api_secret,is_active
     */
    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], [
            'csv_file.required' => 'Pilih file CSV daftar tenant terlebih dahulu.',
        ]);

        $file = $request->file('csv_file');
        if ($file === null) {
            return back()->with('error', 'File CSV tidak terbaca.');
        }

        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            return back()->with('error', 'Gagal membuka file CSV.');
        }

        $created = 0;
        $updated = 0;
        $errors = [];

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return back()->with('error', 'File CSV kosong.');
            }

            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
            $headers = array_map(
                static fn (string $h): string => strtolower(trim($h)),
                str_getcsv($firstLine, $delimiter)
            );

            $colIndex = array_flip($headers);
            foreach (['code', 'name', 'base_url'] as $requiredCol) {
                if (! isset($colIndex[$requiredCol])) {
                    return back()->with(
                        'error',
                        "Kolom wajib '{$requiredCol}' tidak ditemukan pada header CSV. Gunakan format: code,name,base_url,endpoint_path,health_path,api_secret,is_active"
                    );
                }
            }

            $rowNum = 1;
            DB::beginTransaction();

            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rowNum++;
                if ($row === [null] || count(array_filter($row, static fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $get = static fn (string $key, string $default = ''): string => isset($colIndex[$key], $row[$colIndex[$key]])
                    ? trim((string) $row[$colIndex[$key]])
                    : $default;

                $code = strtolower($get('code'));
                $name = $get('name');
                $baseUrl = rtrim($get('base_url'), '/');
                $endpointPath = $get('endpoint_path', '/api/psb/customers');
                $healthPath = $get('health_path', '/api/psb/health');
                $secret = $get('api_secret');
                $isActiveRaw = strtolower($get('is_active', '1'));
                $isActive = ! in_array($isActiveRaw, ['0', 'false', 'no', 'nonaktif'], true);
                $timeout = max(3, min(60, (int) ($get('timeout_seconds', '10') ?: 10)));

                if ($code === '' || preg_match('/^[a-z0-9._-]+$/', $code) !== 1) {
                    $errors[] = "Baris {$rowNum}: kode tenant tidak valid.";

                    continue;
                }

                if ($name === '') {
                    $errors[] = "Baris {$rowNum} ({$code}): nama tenant kosong.";

                    continue;
                }

                $urlError = Ci3BillingClient::validateTenantUrl($baseUrl);
                if ($urlError !== null) {
                    $errors[] = "Baris {$rowNum} ({$code}): {$urlError}";

                    continue;
                }

                $existing = BillingTenant::where('code', $code)->first();

                if ($existing === null) {
                    if (strlen($secret) < 16) {
                        $errors[] = "Baris {$rowNum} ({$code}): api_secret wajib diisi minimal 16 karakter untuk tenant baru.";

                        continue;
                    }

                    BillingTenant::create([
                        'code' => $code,
                        'name' => $name,
                        'base_url' => $baseUrl,
                        'endpoint_path' => '/'.ltrim($endpointPath !== '' ? $endpointPath : '/api/psb/customers', '/'),
                        'health_path' => '/'.ltrim($healthPath !== '' ? $healthPath : '/api/psb/health', '/'),
                        'api_secret' => $secret,
                        'timeout_seconds' => $timeout,
                        'is_active' => $isActive,
                    ]);
                    $created++;
                } else {
                    $updatePayload = [
                        'name' => $name,
                        'base_url' => $baseUrl,
                        'endpoint_path' => '/'.ltrim($endpointPath !== '' ? $endpointPath : $existing->endpoint_path, '/'),
                        'health_path' => '/'.ltrim($healthPath !== '' ? $healthPath : $existing->health_path, '/'),
                        'timeout_seconds' => $timeout,
                        'is_active' => $isActive,
                    ];

                    if ($secret !== '') {
                        if (strlen($secret) < 16) {
                            $errors[] = "Baris {$rowNum} ({$code}): api_secret baru kurang dari 16 karakter.";

                            continue;
                        }
                        $updatePayload['api_secret'] = $secret;
                    }

                    $existing->update($updatePayload);
                    $updated++;
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->with('error', 'Gagal memproses CSV tenant: '.$e->getMessage());
        } finally {
            fclose($handle);
        }

        AuditLogger::record('billing_tenant.imported_csv', [
            'created' => $created,
            'updated' => $updated,
            'skipped' => count($errors),
        ], $request);

        $summary = "Import CSV selesai: {$created} tenant ditambahkan, {$updated} diperbarui.";
        if ($errors !== []) {
            $summary .= ' '.count($errors).' baris dilewati ('.implode(' | ', array_slice($errors, 0, 3)).').';

            return redirect()->route('admin.billing-tenants.index')->with('error', $summary);
        }

        return redirect()->route('admin.billing-tenants.index')->with('success', $summary);
    }
}
