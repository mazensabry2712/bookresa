<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1E2A44">
    <title>@yield('title', config('app.name', 'BookResa'))</title>
    <meta name="robots" content="noindex,nofollow,noarchive">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="br-shell antialiased">
    <div class="br-drawer-backdrop lg:hidden" data-bookresa-sidebar-backdrop aria-hidden="true"></div>

    <div class="min-h-screen lg:flex">
        <aside id="bookresa-sidebar"
               class="br-sidebar br-drawer pointer-events-auto lg:static lg:z-auto lg:flex lg:flex-col lg:shrink-0 lg:transform-none"
               data-bookresa-sidebar
               aria-hidden="false"
               aria-label="{{ __('app.workspace') }}">
            <div class="br-sidebar-controls" data-sidebar-controls>
                <button type="button"
                        class="br-sidebar-collapse"
                        data-bookresa-sidebar-collapse
                        data-label-collapse="{{ __('app.collapse_sidebar') }}"
                        data-label-expand="{{ __('app.expand_sidebar') }}"
                        aria-expanded="true"
                        aria-controls="bookresa-sidebar"
                        aria-label="{{ __('app.collapse_sidebar') }}"
                        title="{{ __('app.collapse_sidebar') }}">
                    <svg class="h-5 w-5 rtl-flip" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m15 6-6 6 6 6"/>
                    </svg>
                </button>
            </div>

            <div class="br-sidebar-workspace px-2 pt-3 sm:px-3">
                <x-workspace-switcher :tenant="$tenant" />
            </div>

            <div class="flex-1 overflow-y-auto px-2 py-4 sm:px-3">
                @php
                    $workspacePaymentsEnabled = $tenant->modules->contains('key', 'payments');
                    $workspaceInventoryEnabled = $tenant->modules->contains(
                        fn ($module) => $module->key === 'inventory' && (bool) ($module->pivot->enabled ?? false),
                    );

                    $workspaceNavigationGroups = [
                        [
                            'key' => 'bookings-scheduling',
                            'icon_path' => 'M8 3v2M16 3v2M4 7h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1ZM8 11h.01M12 11h.01M16 11h.01M8 15h.01M12 15h.01M16 15h.01',
                            'label' => __('app.workspace_nav_bookings'),
                            'active_routes' => ['calendar.index', 'booking.management.*', 'scheduling.*'],
                            'links' => [
                                ['route' => 'calendar.index', 'active_routes' => ['calendar.index'], 'label' => __('app.calendar'), 'permission' => 'calendar.view'],
                                ['route' => 'booking.management.index', 'active_routes' => ['booking.management.*'], 'label' => __('app.bookings'), 'permission' => 'bookings.view'],
                                ['route' => 'scheduling.index', 'active_routes' => ['scheduling.*'], 'label' => __('app.scheduling'), 'permission' => 'calendar.view'],
                            ],
                        ],
                        [
                            'key' => 'customer-communication',
                            'icon_path' => 'M20 11.5a7.5 7.5 0 0 1-7.5 7.5H6l-3 2v-6.5A7.5 7.5 0 1 1 20 11.5ZM8 11h.01M12 11h.01M16 11h.01',
                            'label' => __('app.workspace_nav_customers'),
                            'active_routes' => ['business.whatsapp.inbox.*', 'customers.*', 'support.*', 'notifications.*'],
                            'links' => [
                                ['route' => 'business.whatsapp.inbox.index', 'active_routes' => ['business.whatsapp.inbox.*'], 'label' => __('app.whatsapp_inbox_ui.title'), 'permission' => 'whatsapp.inbox.view'],
                                ['route' => 'customers.index', 'active_routes' => ['customers.*'], 'label' => __('app.customers'), 'permission' => 'customers.view'],
                                ['route' => 'support.index', 'active_routes' => ['support.*'], 'label' => __('app.support'), 'permission' => 'support.view'],
                                ['route' => 'notifications.index', 'active_routes' => ['notifications.*'], 'label' => __('app.notification_ui.notifications'), 'permission' => 'notifications.view'],
                            ],
                        ],
                        [
                            'key' => 'services-resources',
                            'icon_path' => 'M9 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM3.5 20a5.5 5.5 0 0 1 11 0M16 7.5a3 3 0 1 1 0 5.8M16 15.5a4.5 4.5 0 0 1 4.5 4.5',
                            'label' => __('app.workspace_nav_resources'),
                            'active_routes' => ['services.*', 'staff.*', 'inventory.*'],
                            'links' => [
                                ['route' => 'services.index', 'active_routes' => ['services.*'], 'label' => __('app.services'), 'permission' => 'services.view'],
                                ['route' => 'staff.index', 'active_routes' => ['staff.*'], 'label' => __('app.staff'), 'permission' => 'staff.view'],
                                ['route' => 'inventory.index', 'active_routes' => ['inventory.index'], 'label' => __('app.inventory_ui.overview'), 'permission' => 'inventory.view', 'module' => 'inventory'],
                                ['route' => 'inventory.products.index', 'active_routes' => ['inventory.products.*'], 'label' => __('app.inventory_ui.products'), 'permission' => 'inventory.view', 'module' => 'inventory'],
                                ['route' => 'inventory.warehouses.index', 'active_routes' => ['inventory.warehouses.*'], 'label' => __('app.inventory_ui.warehouses'), 'permission' => 'inventory.view', 'module' => 'inventory'],
                                ['route' => 'inventory.categories.index', 'active_routes' => ['inventory.categories.*'], 'label' => __('app.inventory_ui.categories'), 'permission' => 'inventory.view', 'module' => 'inventory'],
                                ['route' => 'inventory.suppliers.index', 'active_routes' => ['inventory.suppliers.*'], 'label' => __('app.inventory_ui.suppliers'), 'permission' => 'inventory.view', 'module' => 'inventory'],
                                ['route' => 'inventory.transfers.index', 'active_routes' => ['inventory.transfers.*'], 'label' => __('app.inventory_ui.transfers'), 'permission' => 'inventory.view', 'module' => 'inventory'],
                                ['route' => 'inventory.stock-counts.index', 'active_routes' => ['inventory.stock-counts.*'], 'label' => __('app.inventory_ui.stock_counts'), 'permission' => 'inventory.view', 'module' => 'inventory'],
                                ['route' => 'inventory.purchase-orders.index', 'active_routes' => ['inventory.purchase-orders.*'], 'label' => __('app.inventory_ui.purchase_orders'), 'permission' => 'inventory.view', 'module' => 'inventory'],
                                ['route' => 'inventory.movements.index', 'active_routes' => ['inventory.movements.*'], 'label' => __('app.inventory_ui.movement_history'), 'permission' => 'inventory.reports.view', 'module' => 'inventory'],
                                ['route' => 'inventory.reports.index', 'active_routes' => ['inventory.reports.*'], 'label' => __('app.inventory_ui.reports'), 'permission' => 'inventory.reports.view', 'module' => 'inventory'],
                            ],
                        ],
                        [
                            'key' => 'finance-billing',
                            'icon_path' => 'M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6ZM3 9h18M16 14h2',
                            'label' => __('app.workspace_nav_finance'),
                            'active_routes' => ['payments.index', 'business.modules.*', 'billing.*'],
                            'links' => [
                                ['route' => 'payments.index', 'active_routes' => ['payments.index'], 'label' => __('app.payments'), 'permission' => 'billing.view', 'module' => 'payments'],
                                ['route' => 'business.modules.index', 'active_routes' => ['business.modules.*', 'billing.*'], 'label' => __('app.module_ui.feature_billing_nav'), 'permission' => 'billing.view'],
                            ],
                        ],
                        [
                            'key' => 'analytics-reporting',
                            'icon_path' => 'M4 19V9M12 19V5M20 19v-7M2 19h20',
                            'label' => __('app.workspace_nav_analytics'),
                            'active_routes' => ['reports.business'],
                            'links' => [
                                ['route' => 'reports.business', 'active_routes' => ['reports.business'], 'label' => __('app.reports'), 'permission' => 'reports.view'],
                            ],
                        ],
                        [
                            'key' => 'workspace-settings',
                            'icon_path' => 'M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1M15 6a2 2 0 1 0 0 .01M9 12a2 2 0 1 0 0 .01M17 18a2 2 0 1 0 0 .01',
                            'label' => __('app.workspace_nav_settings'),
                            'active_routes' => ['business.profile.*', 'business.whatsapp.index'],
                            'links' => [
                                ['route' => 'business.profile.edit', 'active_routes' => ['business.profile.*'], 'label' => __('app.business'), 'permission' => 'business.view'],
                                ['route' => 'business.whatsapp.index', 'active_routes' => ['business.whatsapp.index'], 'label' => __('app.whatsapp_ui.title'), 'permission' => 'settings.manage'],
                            ],
                        ],
                    ];

                    $workspaceUser = auth()->user();

                    foreach ($workspaceNavigationGroups as $groupIndex => $group) {
                        $visibleLinks = array_values(array_filter(
                            $group['links'],
                            static function (array $link) use ($workspaceUser, $workspacePaymentsEnabled, $workspaceInventoryEnabled): bool {
                                if (! $workspaceUser->can($link['permission'])) {
                                    return false;
                                }

                                if (($link['module'] ?? null) === 'payments' && ! $workspacePaymentsEnabled) {
                                    return false;
                                }

                                if (($link['module'] ?? null) === 'inventory' && ! $workspaceInventoryEnabled) {
                                    return false;
                                }

                                return true;
                            },
                        ));

                        foreach ($visibleLinks as $linkIndex => $link) {
                            $visibleLinks[$linkIndex]['is_active'] = request()->routeIs(...$link['active_routes']);
                        }

                        $workspaceNavigationGroups[$groupIndex]['links'] = $visibleLinks;
                        $workspaceNavigationGroups[$groupIndex]['is_active'] = request()->routeIs(...$group['active_routes']);
                    }

                    $workspaceNavigationGroups = array_values(array_filter(
                        $workspaceNavigationGroups,
                        static fn (array $group): bool => $group['links'] !== [],
                    ));
                @endphp

                <nav class="relative z-10 space-y-2 pointer-events-auto" aria-label="{{ __('app.workspace') }}">
                    <a href="{{ route('dashboard', ['tenant' => $tenant->slug]) }}"
                       data-active="{{ request()->routeIs('dashboard') ? 'true' : 'false' }}"
                       @if (request()->routeIs('dashboard')) aria-current="page" @endif
                       data-nav-item
                       class="br-nav-link mb-2"
                       title="{{ __('app.dashboard') }}">
                        <span class="br-nav-icon text-brand-indigo" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/>
                                <rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/>
                                <rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/>
                                <rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>
                            </svg>
                        </span>
                        <span class="br-sidebar-label">{{ __('app.dashboard') }}</span>
                    </a>

                    @foreach ($workspaceNavigationGroups as $group)
                        <details class="br-workspace-nav-group group rounded-xl"
                                 data-nav-group="{{ $group['key'] }}"
                                 data-active="{{ $group['is_active'] ? 'true' : 'false' }}"
                                 @if ($group['is_active']) open @endif>
                            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-xl px-2.5 py-2 text-xs font-bold text-slate-600 transition hover:bg-slate-100 group-open:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800/70 dark:group-open:bg-slate-800/50 [&::-webkit-details-marker]:hidden">
                                <span class="flex min-w-0 items-center gap-2.5">
                                    <span data-workspace-nav-icon class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 transition-colors dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="{{ $group['icon_path'] }}"/>
                                        </svg>
                                    </span>
                                    <span class="br-sidebar-label min-w-0 truncate">{{ $group['label'] }}</span>
                                </span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <span data-workspace-nav-count class="br-sidebar-label min-w-6 rounded-full bg-slate-100 px-1.5 py-0.5 text-center text-[10px] font-bold tabular-nums text-slate-500 dark:bg-slate-800 dark:text-slate-300">{{ count($group['links']) }}</span>
                                    <svg class="br-sidebar-label h-4 w-4 transition-transform duration-200 group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                    </svg>
                                </span>
                            </summary>

                            <div class="ms-3 mt-1 space-y-1 border-s border-slate-200 ps-2.5 dark:border-slate-700">
                                @foreach ($group['links'] as $link)
                                    <a href="{{ route($link['route'], ['tenant' => $tenant->slug]) }}"
                                       data-active="{{ $link['is_active'] ? 'true' : 'false' }}"
                                       @if ($link['is_active']) aria-current="page" @endif
                                       data-nav-item
                                       class="br-nav-link"
                                       title="{{ $link['label'] }}">
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-slate-300 dark:bg-slate-600" aria-hidden="true"></span>
                                        <span class="br-sidebar-label min-w-0 truncate">{{ $link['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </nav>
            </div>

            @php
                $userName = (string) auth()->user()->name;
                $userInitials = str($userName)->trim()->explode(' ')->filter()->take(2)->map(fn ($part) => str($part)->substr(0, 1)->upper())->implode('');
            @endphp
            <div class="border-t border-slate-200 p-2 dark:border-slate-800 sm:p-3">
                <details class="relative" data-user-menu>
                    <summary
                        class="flex min-h-11 w-full list-none cursor-pointer select-none items-center gap-3 rounded-xl br-surface-soft px-2.5 py-2.5 text-start transition hover:bg-white dark:hover:bg-slate-800"
                        data-user-menu-toggle
                        aria-controls="bookresa-user-menu-panel"
                        title="{{ __('app.user_menu') }}">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-navy text-xs font-extrabold text-white dark:bg-indigo-500">{{ $userInitials }}</span>
                        <span class="br-sidebar-label min-w-0 flex-1">
                            <span class="block truncate text-xs font-bold text-slate-900 dark:text-white">{{ $userName }}</span>
                            <span class="mt-0.5 block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ auth()->user()->email }}</span>
                        </span>
                        <svg class="br-sidebar-label h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 10 5 5 5-5"/></svg>
                    </summary>

                    <div id="bookresa-user-menu-panel" class="absolute bottom-full inset-inline-start-0 z-[80] mb-2 w-64 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900"
                         data-user-menu-panel>
                        <div class="px-3 py-2">
                            <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $userName }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ auth()->user()->email }}</p>
                        </div>
                        <div class="my-1 h-px bg-slate-100 dark:bg-slate-800"></div>
                        @can('business.view')
                            <a href="{{ route('business.profile.edit', ['tenant' => $tenant->slug]) }}" class="br-menu-item">{{ __('app.workspace_settings') }}</a>
                        @endcan
                    </div>
                </details>

                <form method="POST" action="{{ route('logout') }}" class="mt-2" data-sidebar-logout>
                    @csrf
                    <button type="submit"
                            class="flex min-h-11 w-full items-center gap-3 rounded-xl border border-rose-200 bg-rose-50/80 px-3 py-2.5 text-start text-sm font-bold text-rose-700 transition hover:bg-rose-100 dark:border-rose-900/80 dark:bg-rose-950/30 dark:text-rose-300 dark:hover:bg-rose-950/60">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 17l5-5-5-5M15 12H3"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3h5a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-5"/>
                        </svg>
                        <span class="br-sidebar-label">{{ __('app.logout') }}</span>
                    </button>
                </form>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            @if (session()->has('platform_impersonator_id'))
                <div class="border-b border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40">
                    <div class="mx-auto flex max-w-[1440px] flex-col gap-3 px-3 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5 lg:px-8">
                        <div>
                            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-amber-700 dark:text-amber-300">{{ __('platform.impersonation_active') }}</p>
                            <p class="mt-1 text-sm font-semibold text-amber-900 dark:text-amber-100">{{ __('platform.impersonation_active_help') }}</p>
                        </div>
                        <form method="POST" action="{{ route('platform.impersonation.stop') }}">
                            @csrf
                            <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-amber-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-amber-700">
                                {{ __('platform.stop_impersonation') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            <header class="sticky top-0 z-30 border-b border-slate-200/90 bg-white/95 backdrop-blur dark:border-slate-800/90 dark:bg-slate-900/95">
                <div class="flex min-h-16 items-center justify-between gap-3 px-3 sm:px-5 lg:px-8">
                    <div class="flex min-w-0 items-center gap-2.5 sm:gap-3">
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
                            <p class="hidden text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400 sm:block">{{ $tenant->slug }}</p>
                            <h1 class="truncate text-base font-bold tracking-tight text-slate-950 dark:text-white sm:text-lg">@yield('heading', __('app.dashboard'))</h1>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                        @if (auth()->user()->platformAdmin?->is_active)
                            <a href="{{ route('admin.dashboard') }}"
                               class="hidden rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-2 text-xs font-bold text-indigo-700 transition hover:bg-indigo-100 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-200 dark:hover:bg-indigo-950/70 sm:inline-flex">
                                {{ __('app.super_admin') }}
                            </a>
                        @endif
                        @can('notifications.view')
                            <a href="{{ route('notifications.index', ['tenant' => $tenant->slug]) }}"
                               class="relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                               aria-label="{{ __('app.notification_ui.notifications') }}"
                               title="{{ __('app.notification_ui.notifications') }}">
                                <svg class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4"/>
                                </svg>
                            </a>
                        @endcan
                        <x-locale-switcher />
                        <x-theme-toggle />
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-[1440px] px-3 py-5 sm:px-5 sm:py-6 lg:px-8 lg:py-8">
                @if (session('status'))
                    <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200" role="alert">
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