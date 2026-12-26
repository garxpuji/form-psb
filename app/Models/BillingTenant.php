<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingTenant extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'base_url',
        'endpoint_path',
        'health_path',
        'api_secret',
        'timeout_seconds',
        'is_active',
        'last_health_check_at',
        'last_health_status',
        'last_health_message',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'api_secret',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_secret' => 'encrypted',
            'timeout_seconds' => 'integer',
            'is_active' => 'boolean',
            'last_health_check_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<BillingRoutingRule, $this>
     */
    public function routingRules(): HasMany
    {
        return $this->hasMany(BillingRoutingRule::class, 'billing_tenant_id');
    }

    /**
     * @return HasMany<BillingPackageMap, $this>
     */
    public function packageMaps(): HasMany
    {
        return $this->hasMany(BillingPackageMap::class, 'billing_tenant_id');
    }

    /**
     * @return HasMany<PsbOrder, $this>
     */
    public function psbOrders(): HasMany
    {
        return $this->hasMany(PsbOrder::class, 'billing_tenant_id');
    }

    public function fullUrl(string $path): string
    {
        return rtrim($this->base_url, '/').'/'.ltrim($path, '/');
    }

    public function customerEndpointUrl(): string
    {
        return $this->fullUrl($this->endpoint_path ?: '/api/psb/customers');
    }

    public function healthEndpointUrl(): string
    {
        return $this->fullUrl($this->health_path ?: '/api/psb/health');
    }

    public function maskedSecret(): string
    {
        $secret = (string) $this->api_secret;

        if ($secret === '') {
            return '-';
        }

        $tail = substr($secret, -4);

        return '••••••••'.$tail;
    }
}
