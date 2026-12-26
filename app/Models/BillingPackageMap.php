<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillingPackageMap extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'billing_tenant_id',
        'paket_id',
        'sales_id',
        'package_name',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_tenant_id' => 'integer',
            'paket_id' => 'integer',
            'sales_id' => 'integer',
        ];
    }

    /**
     * Package name used by the tenant's billing: the sales override first, then the tenant default.
     */
    public static function resolveName(int $tenantId, int $paketId, ?int $salesId): ?string
    {
        $names = self::query()
            ->where('billing_tenant_id', $tenantId)
            ->where('paket_id', $paketId)
            ->get()
            ->pluck('package_name', 'sales_id');

        return ($salesId !== null ? $names->get($salesId) : null) ?? $names->get('');
    }
}
