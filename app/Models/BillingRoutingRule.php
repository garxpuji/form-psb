<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingRoutingRule extends Model
{
    use HasFactory;

    public const ODP_STATUS_ANY = 'any';

    public const ODP_STATUS_UPGRADE = 'upgrade';

    public const ODP_STATUS_BELUM_UPGRADE = 'belum_upgrade';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'billing_tenant_id',
        'sales_id',
        'match_tanpa_sales',
        'router_id',
        'paket_id',
        'odp_status',
        'odp_prefix',
        'priority',
        'is_active',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_tenant_id' => 'integer',
            'sales_id' => 'integer',
            'match_tanpa_sales' => 'boolean',
            'router_id' => 'integer',
            'paket_id' => 'integer',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<BillingTenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(BillingTenant::class, 'billing_tenant_id');
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sales(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sales_id');
    }

    /**
     * @return BelongsTo<Router, $this>
     */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class, 'router_id');
    }

    /**
     * Paket filter (null = every paket).
     *
     * @return BelongsTo<Paket, $this>
     */
    public function paket(): BelongsTo
    {
        return $this->belongsTo(Paket::class, 'paket_id');
    }

    public function specificityScore(): int
    {
        $score = 0;

        if ($this->sales_id !== null || $this->match_tanpa_sales) {
            $score += 40;
        }

        if ($this->router_id !== null) {
            $score += 40;
        }

        if ($this->paket_id !== null) {
            $score += 40;
        }

        if ($this->odp_status !== self::ODP_STATUS_ANY) {
            $score += 20;
        }

        $prefix = trim((string) $this->odp_prefix);
        if ($prefix !== '') {
            $score += 10 + min(strlen($prefix), 20);
        }

        return $score;
    }
}
