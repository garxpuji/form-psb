<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BillingRoutingRuleRequest;
use App\Models\BillingRoutingRule;
use App\Models\BillingTenant;
use App\Models\Paket;
use App\Models\Router;
use App\Models\Sale;
use App\Services\BillingTenantResolver;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BillingRoutingRuleController extends Controller
{
    public function index(Request $request, BillingTenantResolver $resolver): View
    {
        $tenantFilter = trim((string) $request->query('billing_tenant_id', ''));

        $rulesQuery = BillingRoutingRule::query()
            ->with(['tenant', 'sales', 'router', 'paket'])
            ->orderBy('priority')
            ->orderBy('id');

        if ($tenantFilter !== '' && is_numeric($tenantFilter)) {
            $rulesQuery->where('billing_tenant_id', (int) $tenantFilter);
        }

        $rules = $rulesQuery->paginate(25)->withQueryString();
        $tenants = BillingTenant::query()->orderBy('code')->get();
        $salesList = Sale::query()->orderBy('kode_sales_ip')->get();
        $routers = Router::query()->orderByDesc('is_pppoe_server')->orderBy('nama_router')->get();
        $pakets = Paket::query()->orderBy('id')->get();

        $simulation = null;
        if ($request->boolean('simulate')) {
            $simSalesRaw = trim((string) $request->query('sim_sales', ''));
            $simSalesId = ($simSalesRaw === '' || $simSalesRaw === 'tanpa_sales')
                ? null
                : (is_numeric($simSalesRaw) ? (int) $simSalesRaw : null);

            $simRouterRaw = trim((string) $request->query('sim_router_id', ''));
            $simRouterId = ($simRouterRaw !== '' && is_numeric($simRouterRaw)) ? (int) $simRouterRaw : null;

            $simOdpStatus = trim((string) $request->query('sim_odp_status', BillingRoutingRule::ODP_STATUS_BELUM_UPGRADE));
            if (! in_array($simOdpStatus, [BillingRoutingRule::ODP_STATUS_UPGRADE, BillingRoutingRule::ODP_STATUS_BELUM_UPGRADE], true)) {
                $simOdpStatus = BillingRoutingRule::ODP_STATUS_BELUM_UPGRADE;
            }

            $simOdpName = trim((string) $request->query('sim_odp_name', ''));

            $simPaketRaw = trim((string) $request->query('sim_paket_id', ''));
            $simPaketId = is_numeric($simPaketRaw) ? (int) $simPaketRaw : null;

            $matchedRule = $resolver->simulate(
                salesId: $simSalesId,
                routerId: $simRouterId,
                odpStatus: $simOdpStatus,
                odpName: $simOdpName !== '' ? $simOdpName : null,
                odpCode: $simOdpName !== '' ? $simOdpName : null,
                paketId: $simPaketId,
            );

            $simulation = [
                'inputs' => [
                    'sim_sales' => $simSalesRaw,
                    'sim_router_id' => $simRouterRaw,
                    'sim_odp_status' => $simOdpStatus,
                    'sim_odp_name' => $simOdpName,
                    'sim_paket_id' => $simPaketRaw,
                ],
                'matched' => $matchedRule,
            ];
        }

        return view('admin.billing-rules.index', [
            'rules' => $rules,
            'tenants' => $tenants,
            'salesList' => $salesList,
            'routers' => $routers,
            'pakets' => $pakets,
            'tenantFilter' => $tenantFilter,
            'simulation' => $simulation,
        ]);
    }

    public function store(BillingRoutingRuleRequest $request): RedirectResponse
    {
        BillingRoutingRule::create($request->validated());

        return redirect()
            ->route('admin.billing-rules.index')
            ->with('success', 'Rule routing billing berhasil ditambahkan.');
    }

    public function update(BillingRoutingRuleRequest $request, BillingRoutingRule $billingRule): RedirectResponse
    {
        $billingRule->update($request->validated());

        return redirect()
            ->route('admin.billing-rules.index')
            ->with('success', 'Rule routing billing berhasil diperbarui.');
    }

    public function destroy(BillingRoutingRule $billingRule): RedirectResponse
    {
        $billingRule->delete();

        return redirect()
            ->route('admin.billing-rules.index')
            ->with('success', 'Rule routing billing berhasil dihapus.');
    }

    /**
     * Bulk import routing rules from CSV.
     * Expected header: tenant_code,sales_code,router_name,paket_name,odp_status,odp_prefix,priority,is_active,notes
     */
    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $file = $request->file('csv_file');
        if ($file === null) {
            return back()->with('error', 'File CSV tidak terbaca.');
        }

        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            return back()->with('error', 'Gagal membuka file CSV.');
        }

        $tenantsByCode = BillingTenant::query()->get()->keyBy(static fn (BillingTenant $t) => strtolower($t->code));
        $salesAll = Sale::query()->get();
        $routersAll = Router::query()->get();
        $paketsAll = Paket::query()->get();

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

            if (! isset($colIndex['tenant_code'])) {
                return back()->with(
                    'error',
                    'Header CSV wajib memuat kolom tenant_code. Format: tenant_code,sales_code,router_name,paket_name,odp_status,odp_prefix,priority,is_active,notes'
                );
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

                $tenantCode = strtolower($get('tenant_code'));
                /** @var BillingTenant|null $tenant */
                $tenant = $tenantsByCode->get($tenantCode);
                if ($tenant === null) {
                    $errors[] = "Baris {$rowNum}: tenant '{$tenantCode}' tidak ditemukan.";

                    continue;
                }

                $salesCode = strtoupper($get('sales_code'));
                $salesId = null;
                $matchTanpaSales = false;

                if (in_array($salesCode, ['TANPA_SALES', 'TANPA SALES', 'NONE'], true)) {
                    $matchTanpaSales = true;
                } elseif ($salesCode !== '' && $salesCode !== 'ANY' && $salesCode !== '*') {
                    $matchedSale = $salesAll->first(static fn (Sale $s): bool => strtoupper($s->kode_sales_ip) === $salesCode
                        || strtoupper($s->kode_sales_pppoe) === $salesCode
                        || strtoupper($s->nama_sales) === $salesCode);
                    if ($matchedSale === null) {
                        $errors[] = "Baris {$rowNum}: sales '{$salesCode}' tidak ditemukan.";

                        continue;
                    }
                    $salesId = $matchedSale->id;
                }

                $routerName = $get('router_name');
                $routerId = null;
                if ($routerName !== '' && ! in_array(strtoupper($routerName), ['ANY', '*'], true)) {
                    $matchedRouter = $routersAll->first(static fn (Router $r): bool => strcasecmp($r->nama_router, $routerName) === 0
                        || strcasecmp($r->ip_host, $routerName) === 0);
                    if ($matchedRouter === null) {
                        $errors[] = "Baris {$rowNum}: router '{$routerName}' tidak ditemukan.";

                        continue;
                    }
                    $routerId = $matchedRouter->id;
                }

                $paketName = $get('paket_name');
                $paketId = null;
                if ($paketName !== '' && ! in_array(strtoupper($paketName), ['ANY', '*'], true)) {
                    $matchedPaket = $paketsAll->first(static fn (Paket $p): bool => strcasecmp(trim($p->nama_paket), $paketName) === 0);
                    if ($matchedPaket === null) {
                        $errors[] = "Baris {$rowNum}: paket '{$paketName}' tidak ditemukan.";

                        continue;
                    }
                    $paketId = $matchedPaket->id;
                }

                $odpStatus = strtolower($get('odp_status', 'any'));
                if ($odpStatus === '' || $odpStatus === '*') {
                    $odpStatus = BillingRoutingRule::ODP_STATUS_ANY;
                }
                if (! in_array($odpStatus, [
                    BillingRoutingRule::ODP_STATUS_ANY,
                    BillingRoutingRule::ODP_STATUS_UPGRADE,
                    BillingRoutingRule::ODP_STATUS_BELUM_UPGRADE,
                ], true)) {
                    $errors[] = "Baris {$rowNum}: odp_status '{$odpStatus}' harus any, upgrade, atau belum_upgrade.";

                    continue;
                }

                $odpPrefix = strtoupper($get('odp_prefix'));
                $priority = max(1, min(9999, (int) ($get('priority', '100') ?: 100)));
                $isActiveRaw = strtolower($get('is_active', '1'));
                $isActive = ! in_array($isActiveRaw, ['0', 'false', 'no', 'nonaktif'], true);
                $notes = $get('notes');

                $existing = BillingRoutingRule::query()
                    ->where('billing_tenant_id', $tenant->id)
                    ->where('match_tanpa_sales', $matchTanpaSales)
                    ->where('odp_status', $odpStatus)
                    ->when(
                        $salesId === null,
                        static fn ($q) => $q->whereNull('sales_id'),
                        static fn ($q) => $q->where('sales_id', $salesId)
                    )
                    ->when(
                        $routerId === null,
                        static fn ($q) => $q->whereNull('router_id'),
                        static fn ($q) => $q->where('router_id', $routerId)
                    )
                    ->when(
                        $paketId === null,
                        static fn ($q) => $q->whereNull('paket_id'),
                        static fn ($q) => $q->where('paket_id', $paketId)
                    )
                    ->when(
                        $odpPrefix === '',
                        static fn ($q) => $q->whereNull('odp_prefix'),
                        static fn ($q) => $q->where('odp_prefix', $odpPrefix)
                    )
                    ->first();

                if ($existing !== null) {
                    $existing->update([
                        'priority' => $priority,
                        'is_active' => $isActive,
                        'notes' => $notes !== '' ? $notes : $existing->notes,
                    ]);
                    $updated++;
                } else {
                    BillingRoutingRule::create([
                        'billing_tenant_id' => $tenant->id,
                        'sales_id' => $salesId,
                        'match_tanpa_sales' => $matchTanpaSales,
                        'router_id' => $routerId,
                        'paket_id' => $paketId,
                        'odp_status' => $odpStatus,
                        'odp_prefix' => $odpPrefix !== '' ? $odpPrefix : null,
                        'priority' => $priority,
                        'is_active' => $isActive,
                        'notes' => $notes !== '' ? $notes : null,
                    ]);
                    $created++;
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->with('error', 'Gagal memproses CSV rule: '.$e->getMessage());
        } finally {
            fclose($handle);
        }

        AuditLogger::record('billing_rule.imported_csv', [
            'created' => $created,
            'updated' => $updated,
            'skipped' => count($errors),
        ], $request);

        $summary = "Import CSV selesai: {$created} rule ditambahkan, {$updated} diperbarui.";
        if ($errors !== []) {
            $summary .= ' '.count($errors).' baris dilewati ('.implode(' | ', array_slice($errors, 0, 3)).').';

            return redirect()->route('admin.billing-rules.index')->with('error', $summary);
        }

        return redirect()->route('admin.billing-rules.index')->with('success', $summary);
    }
}
