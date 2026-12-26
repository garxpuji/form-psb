<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BillingPackageMapRequest;
use App\Models\BillingPackageMap;
use App\Models\BillingTenant;
use App\Models\Paket;
use App\Models\Sale;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BillingPackageMapController extends Controller
{
    public function index(Request $request): View
    {
        $tenants = BillingTenant::query()
            ->withCount([
                'packageMaps as default_maps_count' => fn ($query) => $query->whereNull('sales_id'),
                'packageMaps as sales_maps_count' => fn ($query) => $query->whereNotNull('sales_id'),
            ])
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get();
        $salesList = Sale::query()->orderBy('kode_sales_ip')->get();

        $tenant = $tenants->firstWhere('id', $request->integer('billing_tenant_id')) ?? $tenants->first();
        $sale = $salesList->firstWhere('id', $request->integer('sales_id'));

        $maps = BillingPackageMap::query()
            ->where('billing_tenant_id', $tenant?->id)
            ->where(fn ($query) => $query->whereNull('sales_id')->orWhere('sales_id', $sale?->id))
            ->get();

        return view('admin.billing-packages.index', [
            'tenants' => $tenants,
            'salesList' => $salesList,
            'pakets' => Paket::query()->orderBy('id')->get(),
            'tenant' => $tenant,
            'sale' => $sale,
            'defaultNames' => $maps->whereNull('sales_id')->pluck('package_name', 'paket_id'),
            'names' => $maps->where('sales_id', $sale?->id)->pluck('package_name', 'paket_id'),
        ]);
    }

    /**
     * Save every package name for one tenant and sales scope. An empty name removes the mapping.
     */
    public function update(BillingPackageMapRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $scope = [
            'billing_tenant_id' => (int) $validated['billing_tenant_id'],
            'sales_id' => isset($validated['sales_id']) ? (int) $validated['sales_id'] : null,
        ];
        $names = array_map(static fn (?string $name): string => trim((string) $name), $validated['names']);
        $paketIds = Paket::query()->whereKey(array_keys($names))->pluck('id');

        DB::transaction(function () use ($scope, $names, $paketIds): void {
            foreach ($paketIds as $paketId) {
                $key = [...$scope, 'paket_id' => $paketId];

                if ($names[$paketId] === '') {
                    BillingPackageMap::query()->where($key)->delete();
                } else {
                    BillingPackageMap::updateOrCreate($key, ['package_name' => $names[$paketId]]);
                }
            }
        });

        AuditLogger::record('billing_package_map.updated', [
            ...$scope,
            'names' => array_intersect_key($names, $paketIds->flip()->all()),
        ], $request);

        return redirect()
            ->route('admin.billing-packages.index', array_filter($scope))
            ->with('success', 'Pemetaan paket billing berhasil disimpan.');
    }
}
