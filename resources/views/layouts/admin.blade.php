<!DOCTYPE html>
<html lang="id" class="h-full bg-[#F1F3F8] text-[#18181B]">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#202127">
    <link rel="icon" type="image/png" href="{{ asset('images/gayuhnet-icon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/gayuhnet-icon.png') }}">
    <link rel="manifest" href="/manifest.json">

    <title>{{ $title ?? 'Panel NOC' }} - {{ config('app.name', 'ISP Auto-PSB') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body
    class="noc-admin-shell min-h-full bg-[#F1F3F8] text-[#18181B] antialiased selection:bg-[#393681] selection:text-white"
    x-data="nocShellApp()"
    @keydown.escape.window="mobileMenuOpen = false; hideRailTip()">
    <a
        href="#admin-main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-[#393681] focus:px-4 focus:py-2.5 focus:text-xs focus:font-medium focus:text-white focus:shadow-lg">
        Lewati ke konten utama NOC
    </a>

    @php
    $failedOrderCount = (isset($stats) && is_array($stats) && isset($stats['failed'])) ? (int) $stats['failed'] : 0;

    $authUser = auth()->user();
    $canOpenPsbForm = $authUser?->canOpenPsbForm() ?? false;

    $navGroups = [
        [
            'label' => 'Operasional',
            'items' => [
                ['route' => 'admin.dashboard', 'label' => 'Pemasangan', 'icon' => 'activity', 'active' => request()->routeIs('admin.dashboard'), 'badge' => $failedOrderCount > 0 ? $failedOrderCount : null],
                ['route' => 'admin.riwayat.index', 'label' => 'Riwayat', 'icon' => 'clock', 'active' => request()->routeIs('admin.riwayat.*'), 'badge' => null],
                ['route' => 'admin.slots.index', 'label' => 'Slot IP', 'icon' => 'layers', 'active' => request()->routeIs('admin.slots.*'), 'badge' => null],
                ['route' => 'admin.sync.index', 'label' => 'Sinkronisasi', 'icon' => 'refresh', 'active' => request()->routeIs('admin.sync.*'), 'badge' => null],
            ],
        ],
        [
            'label' => 'Master data',
            'items' => [
                ['route' => 'admin.odps.index', 'label' => 'ODP', 'icon' => 'box', 'active' => request()->routeIs('admin.odps.*'), 'badge' => null],
                ['route' => 'admin.routers.index', 'label' => 'Router', 'icon' => 'server', 'active' => request()->routeIs('admin.routers.*'), 'badge' => null],
                ['route' => 'admin.pakets.index', 'label' => 'Paket', 'icon' => 'tag', 'active' => request()->routeIs('admin.pakets.*'), 'badge' => null],
                ['route' => 'admin.sales.index', 'label' => 'Sales', 'icon' => 'briefcase', 'active' => request()->routeIs('admin.sales.*'), 'badge' => null],
            ],
        ],
        [
            'label' => 'Integrasi',
            'items' => [
                ['route' => 'admin.billing-tenants.index', 'label' => 'Billing', 'icon' => 'receipt', 'active' => request()->routeIs('admin.billing-tenants.*'), 'badge' => null],
                ['route' => 'admin.billing-rules.index', 'label' => 'Routing billing', 'icon' => 'git-branch', 'active' => request()->routeIs('admin.billing-rules.*'), 'badge' => null],
                ['route' => 'admin.billing-packages.index', 'label' => 'Paket billing', 'icon' => 'tag', 'active' => request()->routeIs('admin.billing-packages.*'), 'badge' => null],
                ['route' => 'admin.telegram-groups.index', 'label' => 'Telegram', 'icon' => 'send', 'active' => request()->routeIs('admin.telegram-groups.*'), 'badge' => null],
            ],
        ],
    ];

    if ($authUser?->isAdmin()) {
        $navGroups[] = [
            'label' => 'Sistem',
            'items' => [
                ['route' => 'admin.users.index', 'label' => 'Pengguna', 'icon' => 'users', 'active' => request()->routeIs('admin.users.*'), 'badge' => null],
                ['route' => 'admin.backups.index', 'label' => 'Backup', 'icon' => 'copy', 'active' => request()->routeIs('admin.backups.*'), 'badge' => null],
            ],
        ];
    }

    $adminInitials = collect(preg_split('/\s+/', trim((string) ($authUser?->name ?? 'AD'))) ?: [])
        ->filter()
        ->take(2)
        ->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))
        ->implode('') ?: 'AD';
    @endphp

    <div class="flex min-h-screen flex-col lg:flex-row">
        {{-- Mobile Topbar (separate from desktop sidebar collapse state) --}}
        <header class="noc-dark-surface sticky top-0 z-40 flex items-center justify-between gap-2 border-b border-[#2F313B] bg-[#202127] px-3.5 py-2.5 text-[#FAFAFA] lg:hidden">
            <div class="flex min-h-[44px] min-w-0 items-center gap-2.5">
                <button
                    type="button"
                    @click="mobileMenuOpen = true"
                    :aria-expanded="mobileMenuOpen ? 'true' : 'false'"
                    aria-controls="mobile-noc-nav"
                    aria-label="Buka menu navigasi NOC"
                    class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md border border-[#3A3D49] bg-transparent text-[#FAFAFA] transition hover:bg-[#2A2C35]">
                    <x-gn-icon name="menu" class="h-[18px] w-[18px]" />
                </button>
                <a href="{{ route('admin.dashboard') }}" class="flex min-h-[44px] min-w-0 items-center gap-2.5">
                    <span class="gn-mark-tile" aria-hidden="true">
                        <span class="gn-mark">
                            <img src="{{ asset('images/gayuhnet-logo.png') }}" alt="" width="480" height="420">
                        </span>
                    </span>
                    <span class="truncate text-sm font-semibold text-[#FAFAFA]">GayuhNet NOC</span>
                </a>
            </div>

            @if ($canOpenPsbForm)
            <a
                href="{{ route('psb.create') }}"
                class="inline-flex min-h-[44px] shrink-0 items-center rounded-md border border-[#3A3D49] bg-[#2A2C35] px-3 text-xs font-medium text-[#FAFAFA] transition hover:bg-[#343744]">
                Form PSB
            </a>
            @endif
        </header>

        {{-- Mobile Slide-In Navigation Drawer (always full labels) --}}
        <div
            id="mobile-noc-nav"
            x-show="mobileMenuOpen"
            x-cloak
            x-trap.inert.noscroll="mobileMenuOpen"
            @click.self="mobileMenuOpen = false"
            class="noc-dark-surface fixed inset-0 z-50 flex bg-[#18181B]/55 lg:hidden"
            role="dialog"
            aria-modal="true"
            aria-label="Navigasi Mobile NOC">
            <div class="flex h-full w-[264px] max-w-[85vw] flex-col justify-between border-r border-[#2F313B] bg-[#202127] text-[#E4E4E7] shadow-2xl">
                <div class="flex min-h-0 flex-1 flex-col">
                    <div class="flex items-center justify-between gap-2 border-b border-[#2F313B] px-3.5 py-3.5">
                        <a href="{{ route('admin.dashboard') }}" class="flex min-h-[44px] min-w-0 items-center gap-2.5">
                            <span class="gn-mark-tile" aria-hidden="true">
                                <span class="gn-mark">
                                    <img src="{{ asset('images/gayuhnet-logo.png') }}" alt="" width="480" height="420">
                                </span>
                            </span>
                            <div class="min-w-0">
                                <div class="truncate text-sm font-semibold leading-tight text-[#FAFAFA]">GayuhNet</div>
                                <div class="mt-0.5 flex items-center gap-1.5 text-xs leading-tight text-[#A1A1AA]">
                                    <span class="inline-block h-[5px] w-[5px] rounded-full bg-[#F28B12]" aria-hidden="true"></span>
                                    <span>NOC Console</span>
                                </div>
                            </div>
                        </a>
                        <button
                            type="button"
                            @click="mobileMenuOpen = false"
                            aria-label="Tutup menu navigasi"
                            class="inline-flex h-11 w-11 items-center justify-center rounded-md text-[#A1A1AA] hover:bg-[#2A2C35] hover:text-white">
                            <x-gn-icon name="x" class="h-[18px] w-[18px]" />
                        </button>
                    </div>

                    <nav class="flex-1 overflow-y-auto px-2.5 py-3" aria-label="Menu utama mobile NOC">
                        @foreach ($navGroups as $group)
                        <div class="mb-4 last:mb-0">
                            <div class="px-2.5 pb-1.5 text-xs font-medium text-[#8E909B]">{{ $group['label'] }}</div>
                            <ul class="space-y-0.5">
                                @foreach ($group['items'] as $item)
                                <li>
                                    <a
                                        href="{{ route($item['route']) }}"
                                        @if ($item['active']) aria-current="page" @endif
                                        class="noc-nav-item relative flex min-h-[44px] items-center gap-2.5 rounded-md px-2.5 text-[13px] transition {{ $item['active'] ? 'is-active bg-[#393681]/35 font-medium text-white ring-1 ring-inset ring-[#6366F1]/35' : 'text-[#C7C9D1] hover:bg-[#2A2C35] hover:text-white' }}">
                                        <x-gn-icon :name="$item['icon']" class="h-[15px] w-[15px] shrink-0 {{ $item['active'] ? 'text-[#F28B12]' : '' }}" />
                                        <span class="truncate">{{ $item['label'] }}</span>
                                        @if ($item['badge'])
                                        <span class="ml-auto text-xs font-medium tabular-nums text-[#FCA5A5]">{{ $item['badge'] }}</span>
                                        @endif
                                    </a>
                                </li>
                                @endforeach
                            </ul>
                        </div>
                        @endforeach
                    </nav>
                </div>

                <div class="border-t border-[#2F313B] px-3 py-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex min-h-[44px] min-w-0 items-center gap-2.5">
                            <span class="inline-flex h-[30px] w-[30px] shrink-0 items-center justify-center rounded-md bg-[#313340] text-xs font-semibold text-[#F4F4F5]">
                                {{ $adminInitials }}
                            </span>
                            <div class="min-w-0">
                                <div class="truncate text-[13px] font-medium text-[#F4F4F5]">{{ $authUser?->name }}</div>
                                <div class="font-mono text-xs text-[#9A9CA6]">{{ $authUser?->roleLabel() ?? 'ADMIN' }}</div>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                aria-label="Keluar"
                                title="Keluar"
                                class="inline-flex h-11 w-11 items-center justify-center rounded-md text-[#A1A1AA] transition hover:bg-[#2A2C35] hover:text-white">
                                <x-gn-icon name="log-out" class="h-4 w-4" />
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Desktop Collapsible Charcoal Sidebar (224px <-> 64px icon rail) --}}
        <aside
            id="noc-desktop-sidebar"
            class="noc-sidebar sticky top-0 hidden h-screen shrink-0 flex-col justify-between border-r border-[#2F313B] bg-[#202127] text-[#E4E4E7] lg:flex"
            :class="sidebarCollapsed ? 'is-collapsed' : ''"
            aria-label="Navigasi NOC">
            <div class="flex min-h-0 flex-1 flex-col">
                <div class="noc-sidebar-brand flex items-center justify-between gap-2 border-b border-[#2F313B] py-3.5 pl-3.5 pr-3">
                    <a href="{{ route('admin.dashboard') }}" class="noc-brand-left flex min-w-0 items-center gap-2.5">
                        <span class="gn-mark-tile" aria-hidden="true">
                            <span class="gn-mark">
                                <img src="{{ asset('images/gayuhnet-logo.png') }}" alt="" width="480" height="420">
                            </span>
                        </span>
                        <div class="noc-brand-text min-w-0 overflow-hidden">
                            <div class="truncate whitespace-nowrap text-sm font-semibold leading-tight tracking-tight text-[#FAFAFA]">GayuhNet</div>
                            <div class="mt-0.5 flex items-center gap-1.5 whitespace-nowrap text-xs leading-tight text-[#A1A1AA]">
                                <span class="inline-block h-[5px] w-[5px] rounded-full bg-[#F28B12]" aria-hidden="true"></span>
                                <span>NOC Console</span>
                            </div>
                        </div>
                    </a>

                    <button
                        type="button"
                        id="btn-noc-sidebar-toggle"
                        @click="toggleSidebar()"
                        :aria-expanded="sidebarCollapsed ? 'false' : 'true'"
                        aria-controls="noc-desktop-sidebar"
                        :aria-label="sidebarCollapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'"
                        :title="sidebarCollapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'"
                        class="noc-collapse-btn inline-flex h-[30px] w-[30px] shrink-0 items-center justify-center rounded-md border border-[#383B47] bg-[#262830] text-[#D4D4D8] transition hover:border-[#4B4F60] hover:bg-[#323542] hover:text-white">
                        <span x-show="!sidebarCollapsed">
                            <x-gn-icon name="panel-left-close" class="h-4 w-4" />
                        </span>
                        <span x-show="sidebarCollapsed" x-cloak>
                            <x-gn-icon name="panel-left-open" class="h-4 w-4" />
                        </span>
                    </button>
                </div>

                <nav class="noc-nav-scroll flex-1 overflow-y-auto px-2.5 py-3" @scroll.passive="hideRailTip()" aria-label="Navigasi utama NOC">
                    @foreach ($navGroups as $group)
                    <div class="noc-nav-group mb-4 last:mb-0">
                        <div class="noc-nav-heading whitespace-nowrap px-2.5 pb-1.5 text-xs font-medium text-[#8E909B]">{{ $group['label'] }}</div>
                        <ul class="noc-nav-list flex flex-col gap-0.5">
                            @foreach ($group['items'] as $item)
                            @php
                                $tipText = $item['badge'] ? ($item['label'] . ' · ' . $item['badge'] . ' gagal') : $item['label'];
                            @endphp
                            <li>
                                <a
                                    href="{{ route($item['route']) }}"
                                    @if ($item['active']) aria-current="page" @endif
                                    @mouseenter="showRailTip($event, @js($tipText))"
                                    @mouseleave="hideRailTip()"
                                    @focus="showRailTip($event, @js($tipText))"
                                    @blur="hideRailTip()"
                                    class="noc-nav-item relative flex min-h-[34px] w-full items-center gap-2.5 rounded-md px-2.5 text-[13px] transition {{ $item['active'] ? 'is-active bg-[#393681]/35 font-medium text-white ring-1 ring-inset ring-[#6366F1]/35' : 'text-[#C7C9D1] hover:bg-[#2A2C35] hover:text-white' }}">
                                    <x-gn-icon :name="$item['icon']" class="h-[15px] w-[15px] shrink-0 {{ $item['active'] ? 'text-[#F28B12]' : '' }}" />
                                    <span class="noc-nav-label truncate whitespace-nowrap">{{ $item['label'] }}</span>
                                    @if ($item['badge'])
                                    <span class="noc-nav-badge ml-auto text-xs font-medium tabular-nums text-[#FCA5A5]" aria-label="{{ $item['badge'] }} gagal MikroTik">{{ $item['badge'] }}</span>
                                    @endif
                                </a>
                            </li>
                            @endforeach
                        </ul>
                    </div>
                    @endforeach
                </nav>
            </div>

            <div class="border-t border-[#2F313B]">
                @if ($canOpenPsbForm)
                {{-- Quick switch to technician PSB form --}}
                <div class="border-b border-[#2F313B]/70 px-2.5 py-2">
                    <a
                        href="{{ route('psb.create') }}"
                        @mouseenter="showRailTip($event, 'Form PSB Teknisi')"
                        @mouseleave="hideRailTip()"
                        @focus="showRailTip($event, 'Form PSB Teknisi')"
                        @blur="hideRailTip()"
                        class="noc-nav-item relative flex min-h-[34px] w-full items-center gap-2.5 rounded-md px-2.5 text-[13px] text-[#C7C9D1] transition hover:bg-[#2A2C35] hover:text-white">
                        <x-gn-icon name="external-link" class="h-[15px] w-[15px] shrink-0" />
                        <span class="noc-nav-label truncate whitespace-nowrap">Form PSB</span>
                    </a>
                </div>
                @endif

                <div class="noc-sidebar-foot flex items-center justify-between gap-2 p-3">
                    <div
                        class="noc-account flex min-w-0 items-center gap-2.5"
                        tabindex="0"
                        @mouseenter="showRailTip($event, @js(($authUser?->name ?? 'Admin NOC') . ' · ' . ($authUser?->roleLabel() ?? 'ADMIN')))"
                        @mouseleave="hideRailTip()"
                        @focus="showRailTip($event, @js(($authUser?->name ?? 'Admin NOC') . ' · ' . ($authUser?->roleLabel() ?? 'ADMIN')))"
                        @blur="hideRailTip()">
                        <span class="inline-flex h-[30px] w-[30px] shrink-0 items-center justify-center rounded-md bg-[#313340] text-xs font-semibold text-[#F4F4F5]">
                            {{ $adminInitials }}
                        </span>
                        <div class="noc-account-text min-w-0 overflow-hidden">
                            <div class="truncate whitespace-nowrap text-[13px] font-medium text-[#F4F4F5]">{{ $authUser?->name }}</div>
                            <div class="whitespace-nowrap font-mono text-xs leading-tight text-[#9A9CA6]">{{ $authUser?->roleLabel() ?? 'ADMIN' }}</div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button
                            type="submit"
                            aria-label="Keluar"
                            @mouseenter="showRailTip($event, 'Keluar')"
                            @mouseleave="hideRailTip()"
                            @focus="showRailTip($event, 'Keluar')"
                            @blur="hideRailTip()"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-[#A1A1AA] transition hover:bg-[#2A2C35] hover:text-white">
                            <x-gn-icon name="log-out" class="h-4 w-4" />
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Floating Tooltip for Collapsed Desktop Sidebar Rail --}}
        <div
            x-show="railTipVisible && sidebarCollapsed"
            x-cloak
            role="tooltip"
            class="noc-rail-tooltip"
            :style="`left:${railTipLeft}px;top:${railTipTop}px;`"
            x-text="railTipText"></div>

        {{-- Main Workspace --}}
        <div class="flex min-w-0 flex-1 flex-col">
            <main id="admin-main-content" class="w-full flex-1 px-4 py-4 sm:px-6 sm:py-5 lg:px-8">
                @if ($connectionTest = session('connection_test'))
                <div
                    @class([
                        'mb-4 break-words rounded-md border px-4 py-3 text-[13px]',
                        'border-[#BBF7D0] bg-[#F0FDF4] text-[#15803D]' => $connectionTest['successful'],
                        'border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C]' => ! $connectionTest['successful'],
                    ])
                    role="{{ $connectionTest['successful'] ? 'status' : 'alert' }}">
                    <div class="font-semibold">{{ $connectionTest['successful'] ? 'Koneksi Berhasil' : 'Tes Koneksi Gagal' }}</div>
                    <div class="mt-0.5">{{ $connectionTest['message'] }}</div>
                </div>
                @endif

                @if (session('success'))
                <div class="mb-4 rounded-md border border-[#BBF7D0] bg-[#F0FDF4] px-4 py-3 text-[13px] text-[#15803D]" role="status">
                    <div class="font-semibold">Perubahan tersimpan</div>
                    <div class="mt-0.5 whitespace-pre-line">{{ session('success') }}</div>
                </div>
                @endif

                @if (session('error'))
                <div class="mb-4 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-[13px] text-[#B91C1C]" role="alert">
                    <div class="font-semibold">Gagal memproses</div>
                    <div class="mt-0.5 whitespace-pre-line">{{ session('error') }}</div>
                </div>
                @endif

                @if ($errors->any())
                @php
                $formErrors = old('_form') === null ? null : json_encode([
                    'form' => old('_form'),
                    'errors' => $errors->getMessages(),
                    'old' => (object) \Illuminate\Support\Arr::except(old(), ['_form', '_token', '_method']),
                ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                @endphp
                <div id="admin-error-summary" @if ($formErrors) data-form-errors="{{ $formErrors }}" @endif class="mb-4 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-[13px] text-[#B91C1C]" role="alert">
                    <div class="font-semibold">Periksa kembali isian berikut:</div>
                    <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs">
                        @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    @stack('scripts')
</body>

</html>
