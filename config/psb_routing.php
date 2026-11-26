<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Centralized PSB MikroTik Routing Policy
    |--------------------------------------------------------------------------
    | Single source of truth for sales overrides, dynamic Simple Queue prefix
    | selection, and Admin/Form UI preview badges.
    */

    'default_pppoe_sales_code' => '01',
    'default_speed_mbps' => 10,
    'default_queue_prefix' => 'CLIENT',
    'default_static_router' => 'RO_POS1',
    'pppoe_sales_summary' => 'Semua Sales (PPPoE 01–17)',

    'sales_overrides' => [
        '01' => [
            'strategy' => 'speed_split',
            'fallback_for_null_sales' => true,
            'speed_threshold_mbps' => 20,
            'low_speed' => [
                'router_name' => 'RO_POS1',
                'queue_prefix' => 'LITE',
                'label' => 'LITE (≤20M)',
                'badge_classes' => 'bg-[#FEF3C7] text-[#92400E]',
            ],
            'high_speed' => [
                'router_name' => 'RO_GAYUH',
                'queue_prefix' => 'GAMER',
                'label' => 'GAMER (>20M)',
                'badge_classes' => 'bg-[#FEE2E2] text-[#991B1B]',
            ],
            'router_hint' => 'RO_POS1 (≤20M) / RO_GAYUH (>20M)',
            'router_hint_class' => 'text-[#075985]',
        ],
        '09' => [
            'strategy' => 'odp_prefix_split',
            'fallback_for_null_sales' => false,
            'router_name' => 'RO_POS1',
            'odp_prefix' => 'GSMA',
            'matched' => [
                'queue_prefix' => 'SKM',
                'label' => 'SKM (GSMA)',
                'badge_classes' => 'bg-[#D1FAE5] text-[#065F46]',
            ],
            'fallback' => [
                'queue_prefix' => 'SEWAN',
                'label' => 'SEWAN (GSA/B)',
                'badge_classes' => 'bg-[#D1FAE5] text-[#065F46]',
            ],
            'router_hint' => 'RO_POS1',
            'router_hint_class' => 'text-[#065F46]',
        ],
    ],

    'router_badge_groups' => [
        'POS1' => [
            ['label' => 'PS', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'SALES', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'BOY', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'ND', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'LITE', 'classes' => 'bg-[#FEF3C7] text-[#92400E]'],
            ['label' => 'SANURI', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'SEWAN', 'classes' => 'bg-[#D1FAE5] text-[#065F46]'],
            ['label' => 'SKM', 'classes' => 'bg-[#D1FAE5] text-[#065F46]'],
            ['label' => 'RK', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'KN', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
        ],
        'FK' => [
            ['label' => 'FK', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'SN', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'JB', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'JN', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'KD', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'PN', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
            ['label' => 'PGB', 'classes' => 'bg-[#E0F2FE] text-[#005F99]'],
        ],
        'GAYUH' => [
            ['label' => 'GAMER (>20M)', 'classes' => 'bg-[#FEE2E2] text-[#991B1B]'],
        ],
    ],
];
