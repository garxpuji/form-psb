<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\Sale;

class PsbRoutingResolver
{
    /**
     * Resolve target distribution router and queue prefix using centralized routing policy.
     *
     * @return array{router: Router, queue_prefix: string}
     */
    public function resolveStaticIpContext(PsbOrder $order): array
    {
        $order->loadMissing(['odp', 'paket', 'sales.ipRouter']);

        $sales = $order->sales;
        $salesCode = $sales?->kode_sales_pppoe;
        $overrides = (array) config('psb_routing.sales_overrides', []);

        if ($sales === null) {
            foreach ($overrides as $rule) {
                if (! empty($rule['fallback_for_null_sales'])) {
                    return $this->applyOverrideRule($order, $sales, $rule);
                }
            }
        } elseif ($salesCode !== null && isset($overrides[$salesCode])) {
            return $this->applyOverrideRule($order, $sales, $overrides[$salesCode]);
        }

        $router = $sales?->ipRouter
            ?? Router::where('is_pppoe_server', false)->orderBy('id')->firstOrFail();

        $defaultPrefix = (string) config('psb_routing.default_queue_prefix', 'CLIENT');
        $salesPrefix = strtoupper(trim((string) ($sales?->kode_sales_ip ?? '')));

        return [
            'router' => $router,
            'queue_prefix' => $salesPrefix !== '' ? $salesPrefix : $defaultPrefix,
        ];
    }

    public function defaultPppoeSalesCode(?Sale $sales): string
    {
        return $sales?->kode_sales_pppoe
            ?? (string) config('psb_routing.default_pppoe_sales_code', '01');
    }

    /**
     * Build JSON-serializable routing metadata for the technician PSB live preview UI.
     *
     * @return array<string, mixed>
     */
    public function clientRoutingConfig(): array
    {
        return [
            'defaultPppoeSalesCode' => (string) config('psb_routing.default_pppoe_sales_code', '01'),
            'defaultSpeedMbps' => (int) config('psb_routing.default_speed_mbps', 10),
            'defaultQueuePrefix' => (string) config('psb_routing.default_queue_prefix', 'CLIENT'),
            'defaultStaticRouter' => (string) config('psb_routing.default_static_router', 'RO_POS1'),
            'salesOverrides' => (array) config('psb_routing.sales_overrides', []),
        ];
    }

    /**
     * Build badge and router hint metadata for a Sales record in the Admin Sales table.
     *
     * @return array{badges: list<array{label: string, classes: string}>, router_hint: ?string, router_hint_class: string}
     */
    public function describeSaleRouting(Sale $sale): array
    {
        $overrides = (array) config('psb_routing.sales_overrides', []);
        $rule = $overrides[$sale->kode_sales_pppoe] ?? null;

        if (! is_array($rule)) {
            return [
                'badges' => [
                    [
                        'label' => $sale->kode_sales_ip,
                        'classes' => 'bg-[#E0F2FE] text-[#005F99]',
                    ],
                ],
                'router_hint' => null,
                'router_hint_class' => 'text-[#06233B]',
            ];
        }

        $badges = [];
        if (($rule['strategy'] ?? '') === 'speed_split') {
            $badges[] = [
                'label' => (string) $rule['low_speed']['label'],
                'classes' => (string) $rule['low_speed']['badge_classes'],
            ];
            $badges[] = [
                'label' => (string) $rule['high_speed']['label'],
                'classes' => (string) $rule['high_speed']['badge_classes'],
            ];
        } elseif (($rule['strategy'] ?? '') === 'odp_prefix_split') {
            $badges[] = [
                'label' => (string) $rule['fallback']['label'],
                'classes' => (string) $rule['fallback']['badge_classes'],
            ];
            $badges[] = [
                'label' => (string) $rule['matched']['label'],
                'classes' => (string) $rule['matched']['badge_classes'],
            ];
        }

        return [
            'badges' => $badges,
            'router_hint' => (string) ($rule['router_hint'] ?? ''),
            'router_hint_class' => (string) ($rule['router_hint_class'] ?? 'text-[#06233B]'),
        ];
    }

    /**
     * Build queue/service badge metadata for a Router row in the Admin Routers table.
     *
     * @return array{pppoe_summary: ?string, badges: list<array{label: string, classes: string}>}
     */
    public function describeRouterSlots(Router $router): array
    {
        if ($router->is_pppoe_server) {
            return [
                'pppoe_summary' => (string) config('psb_routing.pppoe_sales_summary', 'Semua Sales (PPPoE 01–17)'),
                'badges' => [],
            ];
        }

        $upperName = strtoupper($router->nama_router);
        $groups = (array) config('psb_routing.router_badge_groups', []);

        foreach ($groups as $token => $badges) {
            if (str_contains($upperName, strtoupper((string) $token))) {
                return [
                    'pppoe_summary' => null,
                    'badges' => $badges,
                ];
            }
        }

        return [
            'pppoe_summary' => null,
            'badges' => $router->sales->map(fn (Sale $sale): array => [
                'label' => $sale->kode_sales_ip,
                'classes' => 'bg-[#EDF5FC] text-[#005F99]',
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array{router: Router, queue_prefix: string}
     */
    private function applyOverrideRule(PsbOrder $order, ?Sale $sales, array $rule): array
    {
        $strategy = (string) ($rule['strategy'] ?? '');

        if ($strategy === 'speed_split') {
            $speed = $this->extractPackageSpeedMbps($order->paket);
            $threshold = (int) ($rule['speed_threshold_mbps'] ?? 20);
            $branch = $speed <= $threshold ? $rule['low_speed'] : $rule['high_speed'];

            return [
                'router' => $this->findDistributionRouterByName((string) $branch['router_name'], $sales),
                'queue_prefix' => (string) $branch['queue_prefix'],
            ];
        }

        if ($strategy === 'odp_prefix_split') {
            $router = $this->findDistributionRouterByName((string) $rule['router_name'], $sales);
            $odpName = strtoupper(trim((string) ($order->odp_label ?: $order->odp?->nama_odp ?? '')));
            $odpPrefix = strtoupper((string) ($rule['odp_prefix'] ?? ''));

            $branch = ($odpPrefix !== '' && str_starts_with($odpName, $odpPrefix))
                ? $rule['matched']
                : $rule['fallback'];

            return [
                'router' => $router,
                'queue_prefix' => (string) $branch['queue_prefix'],
            ];
        }

        $router = $sales?->ipRouter
            ?? Router::where('is_pppoe_server', false)->orderBy('id')->firstOrFail();

        return [
            'router' => $router,
            'queue_prefix' => (string) config('psb_routing.default_queue_prefix', 'CLIENT'),
        ];
    }

    private function extractPackageSpeedMbps(?Paket $paket): int
    {
        $defaultSpeed = (int) config('psb_routing.default_speed_mbps', 10);

        if ($paket === null) {
            return $defaultSpeed;
        }

        if (preg_match('/(\d+)\s*(?:mbps|m)/i', $paket->nama_paket, $m)) {
            return (int) $m[1];
        }

        if (preg_match('/(\d+)\s*M/i', (string) $paket->queue_max_limit, $m)) {
            return (int) $m[1];
        }

        return $defaultSpeed;
    }

    private function findDistributionRouterByName(string $routerName, ?Sale $sales): Router
    {
        return Router::where('nama_router', $routerName)->first()
            ?? $sales?->ipRouter
            ?? Router::where('is_pppoe_server', false)->orderBy('id')->firstOrFail();
    }
}
