<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1E2A44">
    <title>@yield('title', __('app.platform_administration').' — BookResa')</title>
    <meta name="robots" content="noindex,nofollow,noarchive">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if (request()->routeIs('admin.two-factor.index'))
        <link rel="stylesheet" href="{{ asset('css/platform-two-factor.css') }}?v=20261204-1">
    @endif
    @if (request()->routeIs('admin.businesses.index'))
        <link rel="stylesheet" href="{{ asset('css/platform-businesses.css') }}?v=20261204-1">
    @endif
    @if (request()->routeIs('admin.users.index'))
        <link rel="stylesheet" href="{{ asset('css/platform-users.css') }}?v=20261204-1">
    @endif
    @if (request()->routeIs('admin.subscriptions.index'))
        <link rel="stylesheet" href="{{ asset('css/platform-subscriptions.css') }}?v=20261204-2">
    @endif
    @if (request()->routeIs('admin.payments.*', 'admin.feature-invoices.*'))
        <link rel="stylesheet" href="{{ asset('css/platform-payments.css') }}?v=20261204-1">
    @endif
    @if (request()->routeIs('admin.usage.index'))
        <link rel="stylesheet" href="{{ asset('css/platform-usage.css') }}?v=20261204-1">
    @endif
    @if (request()->routeIs('admin.commissions.*'))
        <link rel="stylesheet" href="{{ asset('css/platform-commissions.css') }}?v=20261204-1">
    @endif
    @if (request()->routeIs('admin.sales.*'))
        <link rel="stylesheet" href="{{ asset('css/platform-sales.css') }}?v=20261208-4">
    @endif
</head>
<body class="br-shell br-admin-shell antialiased overflow-x-hidden">
    <div class="br-drawer-backdrop lg:hidden" data-bookresa-sidebar-backdrop aria-hidden="true"></div>

    <div class="min-h-screen lg:flex">
        <aside id="bookresa-sidebar"
               class="br-drawer lg:static lg:z-auto lg:flex lg:w-64 lg:flex-col lg:shrink-0 lg:transform-none"
               data-bookresa-sidebar
               aria-label="{{ __('app.admin') }}">
            <div class="flex min-h-16 items-center justify-between gap-3 border-b border-slate-200 px-4 dark:border-slate-800 lg:px-5">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3 rounded-lg" aria-label="{{ __('app.platform_administration') }}">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-navy text-sm font-extrabold text-white">B</span>
                    <span>
                        <span class="block text-sm font-extrabold tracking-tight text-slate-950 dark:text-white">BookResa</span>
                        <span class="block text-[11px] font-semibold text-brand-indigo">{{ __('app.admin') }}</span>
                    </span>
                </a>
                <button type="button"
                        class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 lg:hidden"
                        data-bookresa-sidebar-close
                        aria-label="{{ __('app.close') }}">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
                    </svg>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-3 py-4">
                <p class="px-3 pb-3 text-[11px] font-bold uppercase tracking-[0.16em] text-slate-400">{{ __('app.platform') }}</p>

                @php
                    $navigationGroups = [
                        [
                            'key' => 'workspace-management',
                            'icon' => 'workspace',
                            'label' => __('platform.nav_workspace_management'),
                            'active_routes' => ['admin.businesses.*', 'admin.entitlements.*', 'admin.users.*'],
                            'links' => [
                                ['route' => 'admin.businesses.index', 'active' => 'admin.businesses.*', 'label' => __('platform.workspaces'), 'permission' => 'workspaces.view'],
                                ['route' => 'admin.entitlements.index', 'active' => 'admin.entitlements.*', 'label' => __('app.platform_entitlement_ledger_ui.title'), 'permission' => 'workspaces.modules'],
                                ['route' => 'admin.users.index', 'active' => 'admin.users.*', 'label' => __('app.users'), 'permission' => 'users.view'],
                            ],
                        ],
                        [
                            'key' => 'finance-billing',
                            'icon' => 'finance',
                            'label' => __('platform.nav_finance_billing'),
                            'active_routes' => ['admin.plans.*', 'admin.subscriptions.*', 'admin.payments.*', 'admin.feature-invoices.*', 'admin.usage.*', 'admin.commissions.*'],
                            'links' => [
                                ['route' => 'admin.plans.index', 'active' => 'admin.plans.*', 'label' => __('app.plans'), 'permission' => 'plans.manage'],
                                ['route' => 'admin.subscriptions.index', 'active' => 'admin.subscriptions.*', 'label' => __('app.subscriptions'), 'permission' => 'finance.view'],
                                ['route' => 'admin.payments.index', 'active' => 'admin.payments.*', 'label' => __('app.payments'), 'permission' => 'finance.view'],
                                ['route' => 'admin.feature-invoices.index', 'active' => 'admin.feature-invoices.*', 'label' => __('app.feature_invoices'), 'permission' => 'finance.view'],
                                ['route' => 'admin.usage.index', 'active' => 'admin.usage.*', 'label' => __('app.usage'), 'permission' => 'finance.view'],
                                ['route' => 'admin.commissions.index', 'active' => 'admin.commissions.*', 'label' => __('platform.booking_commissions'), 'permission' => 'finance.manage'],
                            ],
                        ],
                        [
                            'key' => 'sales-growth',
                            'icon' => 'sales',
                            'label' => __('platform.nav_sales_growth'),
                            'active_routes' => ['admin.sales.*'],
                            'links' => [
                                ['route' => 'admin.sales.index', 'active' => 'admin.sales.*', 'label' => __('sales.navigation'), 'permission' => 'sales.view'],
                            ],
                        ],
                        [
                            'key' => 'customer-experience',
                            'icon' => 'customers',
                            'label' => __('platform.nav_customer_success'),
                            'active_routes' => ['admin.customers.*', 'admin.support.*', 'admin.broadcasts.*'],
                            'links' => [
                                ['route' => 'admin.customers.index', 'active' => 'admin.customers.*', 'label' => __('platform.all_customers'), 'permission' => 'customers.view'],
                                ['route' => 'admin.support.index', 'active' => 'admin.support.*', 'label' => __('app.support'), 'permission' => 'support.view'],
                                ['route' => 'admin.broadcasts.index', 'active' => 'admin.broadcasts.*', 'label' => __('platform.broadcasts'), 'permission' => 'broadcast.manage'],
                            ],
                        ],
                        [
                            'key' => 'analytics-reporting',
                            'icon' => 'analytics',
                            'label' => __('platform.nav_analytics'),
                            'active_routes' => ['admin.reports.*'],
                            'links' => [
                                ['route' => 'admin.reports.index', 'active' => 'admin.reports.*', 'label' => __('app.reports'), 'permission' => 'reports.view'],
                            ],
                        ],
                        [
                            'key' => 'platform-operations',
                            'icon' => 'operations',
                            'label' => __('platform.nav_platform_operations'),
                            'active_routes' => ['admin.modules.*', 'admin.global-module-pricing.*', 'admin.commercial-catalog.*', 'admin.health.*', 'admin.settings.*'],
                            'links' => [
                                ['route' => 'admin.modules.index', 'active' => 'admin.modules.*', 'label' => __('platform.global_modules'), 'permission' => 'modules.manage'],
                                ['route' => 'admin.global-module-pricing.index', 'active' => 'admin.global-module-pricing.*', 'label' => app()->isLocale('ar') ? 'حوكمة الأسعار العامة' : 'Global Pricing Governance', 'permission' => 'modules.manage'],
                                ['route' => 'admin.commercial-catalog.index', 'active' => 'admin.commercial-catalog.*', 'label' => app()->isLocale('ar') ? 'كتالوج التسعير التجاري' : 'Commercial Catalog Studio', 'permission' => 'modules.manage'],
                                ['route' => 'admin.health.index', 'active' => 'admin.health.*', 'label' => __('platform.system_health'), 'permission' => 'health.view'],
                                ['route' => 'admin.settings.index', 'active' => 'admin.settings.*', 'label' => __('app.settings'), 'permission' => 'settings.manage'],
                            ],
                        ],
                        [
                            'key' => 'security-governance',
                            'icon' => 'security',
                            'label' => __('platform.nav_security_governance'),
                            'active_routes' => ['admin.two-factor.*', 'admin.audit.*', 'admin.security.*'],
                            'links' => [
                                ['route' => 'admin.two-factor.index', 'active' => 'admin.two-factor.*', 'label' => __('platform.account_security'), 'permission' => 'dashboard.view'],
                                ['route' => 'admin.audit.index', 'active' => 'admin.audit.*', 'label' => __('platform.activity_log'), 'permission' => 'audit.view'],
                                ['route' => 'admin.security.index', 'active' => 'admin.security.*', 'label' => __('platform.platform_security'), 'permission' => 'security.manage'],
                            ],
                        ],
                    ];

                    foreach ($navigationGroups as $groupIndex => $group) {
                        $navigationGroups[$groupIndex]['links'] = array_values(array_filter(
                            $group['links'],
                            static fn (array $link): bool => auth()->user()?->platformAdmin?->hasPlatformPermission($link['permission']) === true,
                        ));
                    }

                    $navigationGroups = array_values(array_filter(
                        $navigationGroups,
                        static fn (array $group): bool => $group['links'] !== [],
                    ));
                @endphp

                <nav class="space-y-2" aria-label="{{ __('app.platform_administration') }}">
                    @if (auth()->user()?->platformAdmin?->hasPlatformPermission('dashboard.view'))
                        <a href="{{ route('admin.dashboard') }}"
                           data-active="{{ request()->routeIs('admin.dashboard') ? 'true' : 'false' }}"
                           @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif
                           class="br-nav-link mb-3">
                            <span class="br-nav-icon text-brand-indigo" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/>
                                    <rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/>
                                    <rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/>
                                    <rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>
                                </svg>
                            </span>
                            <span>{{ __('app.dashboard') }}</span>
                        </a>
                    @endif

                    @foreach ($navigationGroups as $group)
                        @php($groupIsActive = request()->routeIs(...$group['active_routes']))
                        <details class="br-admin-nav-group group rounded-xl"
                                 data-nav-group="{{ $group['key'] }}"
                                 data-active="{{ $groupIsActive ? 'true' : 'false' }}"
                                 @if ($groupIsActive) open @endif>
                            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-xl px-2.5 py-2 text-xs font-bold text-slate-600 transition hover:bg-slate-100 group-open:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800/70 dark:group-open:bg-slate-800/50 [&::-webkit-details-marker]:hidden">
                                <span class="flex min-w-0 items-center gap-2.5">
                                    <span data-nav-group-icon class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 transition-colors dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                            @switch ($group['icon'])
                                                @case('workspace')
                                                    <rect x="4" y="3" width="16" height="18" rx="2"/>
                                                    <path d="M9 21v-5h6v5M8 7h.01M12 7h.01M16 7h.01M8 11h.01M12 11h.01M16 11h.01"/>
                                                    @break
                                                @case('finance')
                                                    <rect x="3" y="5" width="18" height="15" rx="2"/>
                                                    <path d="M3 9h18M16 14h2"/>
                                                    @break
                                                @case('sales')
                                                    <path d="M4 19V5M4 19h16M7 15l4-4 3 2 5-6"/>
                                                    <path d="M15 7h4v4"/>
                                                    @break
                                                @case('customers')
                                                    <path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H6l-3 2v-6.5A7.5 7.5 0 1 1 20 11.5Z"/>
                                                    <path d="M8 11h.01M12 11h.01M16 11h.01"/>
                                                    @break
                                                @case('analytics')
                                                    <rect x="4" y="11" width="3" height="9" rx="1"/>
                                                    <rect x="10.5" y="7" width="3" height="13" rx="1"/>
                                                    <rect x="17" y="3" width="3" height="17" rx="1"/>
                                                    @break
                                                @case('operations')
                                                    <path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/>
                                                    <circle cx="15" cy="6" r="2"/>
                                                    <circle cx="9" cy="12" r="2"/>
                                                    <circle cx="17" cy="18" r="2"/>
                                                    @break
                                                @case('security')
                                                    <path d="M12 3 20 6v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3Z"/>
                                                    <path d="m9 12 2 2 4-4"/>
                                                    @break
                                            @endswitch
                                        </svg>
                                    </span>
                                    <span class="truncate">{{ $group['label'] }}</span>
                                </span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <span data-nav-group-count class="min-w-6 rounded-full bg-slate-100 px-1.5 py-0.5 text-center text-[10px] font-bold tabular-nums text-slate-500 dark:bg-slate-800 dark:text-slate-300">{{ count($group['links']) }}</span>
                                    <svg class="h-4 w-4 transition-transform duration-200 group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                    </svg>
                                </span>
                            </summary>

                            <div class="ms-3 mt-1 space-y-1 border-s border-slate-200 ps-2.5 dark:border-slate-700">
                                @foreach ($group['links'] as $link)
                                    <a href="{{ route($link['route']) }}"
                                       data-active="{{ request()->routeIs($link['active']) ? 'true' : 'false' }}"
                                       data-nav-item
                                       title="{{ $link['label'] }}"
                                       @if (request()->routeIs($link['active'])) aria-current="page" @endif
                                       class="br-nav-link text-[13px]">
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-slate-300 dark:bg-slate-600" aria-hidden="true"></span>
                                        <span class="min-w-0 truncate">{{ $link['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @endforeach

                    <div class="my-3 border-t border-slate-200 dark:border-slate-800"></div>

                    <a href="{{ route('home') }}" data-active="false" class="br-nav-link">
                        <span class="br-nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" d="M4 10.5 12 4l8 6.5M6 9.5V20h12V9.5M10 20v-5h4v5"/>
                            </svg>
                        </span>
                        <span>{{ __('app.public_site') }}</span>
                    </a>
                </nav>
            </div>

            <div class="border-t border-slate-200 p-3 dark:border-slate-800">
                <div class="rounded-xl br-surface-soft p-3">
                    <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">{{ auth()->user()->name }}</p>
                    <p class="mt-0.5 truncate text-[11px] text-slate-500 dark:text-slate-400">{{ auth()->user()->email }}</p>
                    <form method="POST" action="{{ route('logout') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-start text-xs font-semibold text-slate-600 transition hover:bg-white dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                            {{ __('app.logout') }}
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-30 border-b border-slate-200/90 bg-white/95 backdrop-blur dark:border-slate-800/90 dark:bg-slate-900/95">
                <div class="flex min-h-16 items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 items-center gap-3">
                        <button type="button"
                                class="rounded-xl border border-slate-200 bg-white p-2.5 text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 lg:hidden"
                                data-bookresa-sidebar-toggle
                                aria-expanded="false"
                                aria-controls="bookresa-sidebar"
                                aria-label="{{ __('app.open_menu') }}">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/>
                            </svg>
                        </button>
                        <div class="min-w-0">
                            <p class="hidden text-[11px] font-bold uppercase tracking-[0.16em] text-slate-400 sm:block">{{ __('app.platform_administration') }}</p>
                            <h1 class="truncate text-base font-bold tracking-tight text-slate-950 dark:text-white sm:text-lg">@yield('heading', __('app.platform_administration'))</h1>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
                        <x-locale-switcher />
                        <x-theme-toggle />
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-[1440px] min-w-0 px-3 py-5 sm:px-5 sm:py-6 lg:px-8 lg:py-8">
                @if (session('status'))
                    <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                        <ul class="space-y-1">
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
</body>
</html>
