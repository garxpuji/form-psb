<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\SyncPsbOrderToBillingJob;
use App\Models\BillingRoutingRule;
use App\Models\BillingTenant;
use App\Models\PsbOrder;

class BillingTenantResolver
{
    /**
     * Resolve the highest-priority active routing rule for a provisioned PSB order.
     */
    public function resolveForOrder(PsbOrder $order): ?BillingRoutingRule
    {
        $order->loadMissing(['odp', 'sales', 'provisionedRouter', 'ipSlot']);

        $odpStatus = $order->odp?->status_upgrade
            ?? ($order->tipe_koneksi === 'pppoe'
                ? BillingRoutingRule::ODP_STATUS_UPGRADE
                : BillingRoutingRule::ODP_STATUS_BELUM_UPGRADE);

        $routerId = $order->provisioned_router_id
            ?? ($order->ipSlot !== null ? (int) $order->ipSlot->router_id : null);

        return $this->simulate(
            salesId: $order->sales_id,
            routerId: $routerId,
            odpStatus: $odpStatus,
            odpName: $order->odp_label ?: $order->odp?->nama_odp,
            odpCode: $order->odp?->kode_odp,
            paketId: $order->paket_id,
        );
    }

    /**
     * Simulate routing evaluation for arbitrary Sales, Router, ODP status, and ODP name/code.
     */
    public function simulate(
        ?int $salesId,
        ?int $routerId,
        string $odpStatus,
        ?string $odpName = null,
        ?string $odpCode = null,
        ?int $paketId = null,
    ): ?BillingRoutingRule {
        $rules = BillingRoutingRule::query()
            ->with(['tenant', 'sales', 'router', 'paket'])
            ->where('is_active', true)
            ->whereHas('tenant', fn ($query) => $query->where('is_active', true))
            ->get();

        $normalizedOdpName = strtoupper(trim((string) $odpName));
        $normalizedOdpCode = strtoupper(trim((string) $odpCode));

        $matched = $rules->filter(function (BillingRoutingRule $rule) use (
            $salesId,
            $routerId,
            $odpStatus,
            $normalizedOdpName,
            $normalizedOdpCode,
            $paketId
        ): bool {
            // 1. Sales dimension
            if ($rule->match_tanpa_sales) {
                if ($salesId !== null) {
                    return false;
                }
            } elseif ($rule->sales_id !== null && $rule->sales_id !== $salesId) {
                return false;
            }

            // 2. Router dimension
            if ($rule->router_id !== null && $rule->router_id !== $routerId) {
                return false;
            }

            // 3. ODP status dimension
            if ($rule->odp_status !== BillingRoutingRule::ODP_STATUS_ANY && $rule->odp_status !== $odpStatus) {
                return false;
            }

            // 4. Optional ODP prefix dimension
            $prefix = strtoupper(trim((string) $rule->odp_prefix));
            if ($prefix !== '') {
                $matchesName = $normalizedOdpName !== '' && str_starts_with($normalizedOdpName, $prefix);
                $matchesCode = $normalizedOdpCode !== '' && str_starts_with($normalizedOdpCode, $prefix);

                if (! $matchesName && ! $matchesCode) {
                    return false;
                }
            }

            // 5. Paket dimension
            if ($rule->paket_id !== null && $rule->paket_id !== $paketId) {
                return false;
            }

            return true;
        });

        if ($matched->isEmpty()) {
            return null;
        }

        /** @var BillingRoutingRule|null $winner */
        $winner = $matched
            ->sort(function (BillingRoutingRule $a, BillingRoutingRule $b): int {
                $priorityCompare = $a->priority <=> $b->priority;
                if ($priorityCompare !== 0) {
                    return $priorityCompare;
                }

                $specificityCompare = $b->specificityScore() <=> $a->specificityScore();
                if ($specificityCompare !== 0) {
                    return $specificityCompare;
                }

                return $a->id <=> $b->id;
            })
            ->first();

        return $winner;
    }

    /**
     * Queue billing synchronization when at least one active tenant is configured and a rule matches.
     */
    public function queueOrderIfMatched(PsbOrder $order): bool
    {
        if ($order->status_sync !== 'success') {
            return false;
        }

        if ($order->billing_status === PsbOrder::BILLING_STATUS_SUCCESS) {
            return true;
        }

        if (! BillingTenant::query()->where('is_active', true)->exists()) {
            $order->update([
                'billing_tenant_id' => null,
                'billing_status' => PsbOrder::BILLING_STATUS_SKIPPED,
                'billing_error_log' => null,
            ]);

            return false;
        }

        $matchedRule = $this->resolveForOrder($order);

        if ($matchedRule === null || $matchedRule->tenant === null) {
            $order->update([
                'billing_tenant_id' => null,
                'billing_status' => PsbOrder::BILLING_STATUS_UNMATCHED,
                'billing_error_log' => 'Tidak ada rule routing billing yang cocok untuk kombinasi Sales, Router, Paket, dan Status ODP ini.',
            ]);

            return false;
        }

        $order->update([
            'billing_tenant_id' => $matchedRule->billing_tenant_id,
            'billing_status' => PsbOrder::BILLING_STATUS_PENDING,
            'billing_error_log' => null,
        ]);

        SyncPsbOrderToBillingJob::dispatch($order->id)->afterCommit();

        return true;
    }
}
