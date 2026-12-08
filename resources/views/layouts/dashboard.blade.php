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
                    $workspaceCanCalendar = auth()->user()->can('calendar.view');
                    $workspaceCanBookings = auth()->user()->can('bookings.view');
                    $workspaceCanInbox = auth()->user()->can('whatsapp.inbox.view');
                    $workspaceCanCustomers = auth()->user()->can('customers.view');
                    $workspaceCanSupport = auth()->user()->can('support.view');
                    $workspaceCanNotifications = auth()->user()->can('notifications.view');
                    $workspaceCanServices = auth()->user()->can('services.view');
                    $workspaceCanStaff = auth()->user()->can('staff.view');
                    $workspaceCanInventory = auth()->user()->can('inventory.view');
                    $workspaceCanBilling = auth()->user()->can('billing.view');
                    $workspaceCanReports = auth()->user()->can('reports.view');
                    $workspaceCanBusiness = auth()->user()->can('business.view');
                    $workspaceCanSettings = auth()->user()->can('settings.manage');
                    $workspacePaymentsEnabled = $tenant->modules->contains('key', 'payments');
                    $workspaceInventoryEnabled = $tenant->modules->contains(
                        fn ($module) => $module->key === 'inventory' && (bool) ($module->pivot->enabled ?? false),
                    );

                    $workspaceNavigationGroups = [
                        [
                            'key' => 'bookings-scheduling',
                            'icon' => 'calendar',
                            'label' => __('app.workspace_nav_bookings'),
                            'active_routes' => ['calendar.index', 'booking.management.*', 'scheduling.*'],
                            'count' => ($workspaceCanCalendar ? 2 : 0) + ($workspaceCanBookings ? 1 : 0),
                        ],
                        [
                            'key' => 'customer-communication',
                            'icon' => 'customers',
                            'label' => __('app.workspace_nav_customers'),
                            'active_routes' => ['business.whatsapp.inbox.*', 'customers.*', 'support.*', 'notifications.*'],
                            'count' => (int) $workspaceCanInbox + (int) $workspaceCanCustomers + (int) $workspaceCanSupport + (int) $workspaceCanNotifications,
                        ],
                        [
                            'key' => 'services-resources',
                            'icon' => 'resources',
                            'label' => __('app.workspace_nav_resources'),
                            'active_routes' => ['services.*', 'staff.*', 'inventory.*'],
                            'count' => (int) $workspaceCanServices + (int) $workspaceCanStaff + (int) ($workspaceCanInventory && $workspaceInventoryEnabled),
                        ],
                        [
                            'key' => 'finance-billing',
                            'icon' => 'finance',
                            'label' => __('app.workspace_nav_finance'),
                            'active_routes' => ['payments.index', 'business.modules.*', 'billing.*'],
                            'count' => $workspaceCanBilling ? 1 + (int) $workspacePaymentsEnabled : 0,
                        ],
                        [
                            'key' => 'analytics-reporting',
                            'icon' => 'analytics',
                            'label' => __('app.workspace_nav_analytics'),
                            'active_routes' => ['reports.business'],
                            'count' => (int) $workspaceCanReports,
                        ],
                        [
                            'key' => 'workspace-settings',
                            'icon' => 'settings',
                            'label' => __('app.workspace_nav_settings'),
                            'active_routes' => ['business.profile.*', 'business.whatsapp.index'],
                            'count' => (int) $workspaceCanBusiness + (int) $workspaceCanSettings,
                        ],
                    ];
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
                        @if ($group['count'] > 0)
                            @php($groupIsActive = request()->routeIs(...$group['active_routes']))
                            <details class="br-workspace-nav-group group rounded-xl"
                                     data-nav-group="{{ $group['key'] }}"
                                     data-active="{{ $groupIsActive ? 'true' : 'false' }}"
                                     @if ($groupIsActive) open @endif>
                                <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-xl px-2.5 py-2 text-xs font-bold text-slate-600 transition hover:bg-slate-100 group-open:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800/70 dark:group-open:bg-slate-800/50 [&::-webkit-details-marker]:hidden">
                                    <span class="flex min-w-0 items-center gap-2.5">
                                        <span data-workspace-nav-icon class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 transition-colors dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                                @switch ($group['icon'])
                                                    @case('calendar')
                                                        <rect x="3.5" y="5" width="17" height="16" rx="2"/>
                                                        <path d="M8 3v4M16 3v4M3.5 10h17M8 14h2M14 14h2"/>
                                                        @break
                                                    @case('customers')
                                                        <path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H6l-3 2v-6.5A7.5 7.5 0 1 1 20 11.5Z"/>
                                                        <path d="M8 11h.01M12 11h.01M16 11h.01"/>
                                                        @break
                                                    @case('resources')
                                                        <circle cx="9" cy="8" r="3"/>
                                                        <path d="M3.5 20a5.5 5.5 0 0 1 11 0M16 7.5a3 3 0 1 1 0 5.8M16 15.5a4.5 4.5 0 0 1 4.5 4.5"/>
                                                        @break
                                                    @case('finance')
                                                        <rect x="3" y="5" width="18" height="15" rx="2"/>
                                                        <path d="M3 9h18M16 14h2"/>
                                                        @break
                                                    @case('analytics')
                                                        <path d="M4 19V9M12 19V5M20 19v-7M2 19h20"/>
                                                        @break
                                                    @case('settings')
                                                        <path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/>
                                                        <circle cx="15" cy="6" r="2"/>
                                                        <circle cx="9" cy="12" r="2"/>
                                                        <circle cx="17" cy="18" r="2"/>
                                                        @break
                                                @endswitch
                                            </svg>
                                        </span>
                                        <span class="br-sidebar-label min-w-0 truncate">{{ $group['label'] }}</span>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-2">
                                        <span data-workspace-nav-count class="br-sidebar-label min-w-6 rounded-full bg-slate-100 px-1.5 py-0.5 text-center text-[10px] font-bold tabular-nums text-slate-500 dark:bg-slate-800 dark:text-slate-300">{{ $group['count'] }}</span>
                                        <svg class="br-sidebar-label h-4 w-4 transition-transform duration-200 group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                        </svg>
                                    </span>
                                </summary>

                                <div class="ms-3 mt-1 space-y-1 border-s border-slate-200 ps-2.5 dark:border-slate-700">
                                    @if ($group['key'] === 'bookings-scheduling')
                                        @can('calendar.view')
                                            <a href="{{ route('calendar.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('calendar.index') ? 'true' : 'false' }}" @if (request()->routeIs('calendar.index')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.calendar') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="5" width="17" height="16" rx="2"/><path stroke-linecap="round" d="M8 3v4M16 3v4M3.5 10h17M8 14h2M14 14h2M8 18h2M14 18h2"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.calendar') }}</span>
                                            </a>
                                        @endcan
                                        @can('bookings.view')
                                            <a href="{{ route('booking.management.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('booking.management.*') ? 'true' : 'false' }}" @if (request()->routeIs('booking.management.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.bookings') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="5" width="17" height="16" rx="2"/><path stroke-linecap="round" d="M8 3v4M16 3v4M3.5 10h17"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.bookings') }}</span>
                                            </a>
                                        @endcan
                                        @can('calendar.view')
                                            <a href="{{ route('scheduling.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('scheduling.*') ? 'true' : 'false' }}" @if (request()->routeIs('scheduling.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.scheduling') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path stroke-linecap="round" d="M19.4 15a1.8 1.8 0 0 0 .36 1.98l.06.06-1.7 1.7-.06-.06a1.8 1.8 0 0 0-1.98-.36 1.8 1.8 0 0 0-1.08 1.65V20h-2.4v-.03a1.8 1.8 0 0 0-1.08-1.65 1.8 1.8 0 0 0-1.98.36l-.06.06-1.7-1.7.06-.06A1.8 1.8 0 0 0 8.2 15a1.8 1.8 0 0 0-1.65-1.08H6v-2.4h.55A1.8 1.8 0 0 0 8.2 10a1.8 1.8 0 0 0-.36-1.98l-.06-.06 1.7-1.7.06.06a1.8 1.8 0 0 0 1.08.36 1.8 1.8 0 0 0 1.08-1.65V5h2.4v.03a1.8 1.8 0 0 0 1.08 1.65 1.8 1.8 0 0 0 1.08.36 1.8 1.8 0 0 0 1.98-.36l.06-.06 1.7 1.7-.06.06A1.8 1.8 0 0 0 19.4 10c.24.55.72.92 1.32.92H21v2.4h-.28c-.6 0-1.08.36-1.32.92Z"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.scheduling') }}</span>
                                            </a>
                                        @endcan
                                    @elseif ($group['key'] === 'customer-communication')
                                        @can('whatsapp.inbox.view')
                                            <a href="{{ route('business.whatsapp.inbox.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('business.whatsapp.inbox.*') ? 'true' : 'false' }}" @if (request()->routeIs('business.whatsapp.inbox.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.whatsapp_inbox_ui.title') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20 11.5a7.5 7.5 0 0 1-11.2 6.5L4 19l1-4.3A7.5 7.5 0 1 1 20 11.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 9.5c.6 2 2 3.4 4 4"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.whatsapp_inbox_ui.title') }}</span>
                                            </a>
                                        @endcan
                                        @can('customers.view')
                                            <a href="{{ route('customers.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('customers.*') ? 'true' : 'false' }}" @if (request()->routeIs('customers.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.customers') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="8" r="3"/><path stroke-linecap="round" d="M3.5 20a5.5 5.5 0 0 1 11 0M16 7.5a3 3 0 0 1 0 5.8M16 15.5a4.5 4.5 0 0 1 4.5 4.5"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.customers') }}</span>
                                            </a>
                                        @endcan
                                        @can('support.view')
                                            <a href="{{ route('support.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('support.*') ? 'true' : 'false' }}" @if (request()->routeIs('support.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.support') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M5 6h14v10H9l-4 3V6Z"/><path stroke-linecap="round" d="M8 10h8M8 13h5"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.support') }}</span>
                                            </a>
                                        @endcan
                                        @can('notifications.view')
                                            <a href="{{ route('notifications.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('notifications.*') ? 'true' : 'false' }}" @if (request()->routeIs('notifications.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.notification_ui.notifications') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.notification_ui.notifications') }}</span>
                                            </a>
                                        @endcan
                                    @elseif ($group['key'] === 'services-resources')
                                        @can('services.view')
                                            <a href="{{ route('services.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('services.*') ? 'true' : 'false' }}" @if (request()->routeIs('services.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.services') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M6 4.5h12M6 9h12M6 13.5h8M6 18h6"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.services') }}</span>
                                            </a>
                                        @endcan
                                        @can('staff.view')
                                            <a href="{{ route('staff.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('staff.*') ? 'true' : 'false' }}" @if (request()->routeIs('staff.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.staff') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3"/><path stroke-linecap="round" d="M6 20a6 6 0 0 1 12 0"/><path stroke-linecap="round" d="M4 11a3 3 0 0 1 2.5-2.95M20 11a3 3 0 0 0-2.5-2.95"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.staff') }}</span>
                                            </a>
                                        @endcan
                                        @can('inventory.view')
                                            @if ($workspaceInventoryEnabled)
                                                <a href="{{ route('inventory.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('inventory.*') ? 'true' : 'false' }}" @if (request()->routeIs('inventory.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.inventory_ui.title') }}">
                                                    <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 7.8 7.5 4.3 7.5-4.3M12 12.1V21M8 5.3l8 4.5"/></svg></span>
                                                    <span class="br-sidebar-label">{{ __('app.inventory_ui.title') }}</span>
                                                </a>
                                            @endif
                                        @endcan
                                    @elseif ($group['key'] === 'finance-billing')
                                        @can('billing.view')
                                            @if ($workspacePaymentsEnabled)
                                                <a href="{{ route('payments.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('payments.index') ? 'true' : 'false' }}" @if (request()->routeIs('payments.index')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.payments') }}">
                                                    <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path stroke-linecap="round" d="M3 10h18M7 15h4"/></svg></span>
                                                    <span class="br-sidebar-label">{{ __('app.payments') }}</span>
                                                </a>
                                            @endif
                                            <a href="{{ route('business.modules.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('business.modules.*') || request()->routeIs('billing.*') ? 'true' : 'false' }}" @if (request()->routeIs('business.modules.*', 'billing.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.module_ui.feature_billing_nav') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="2"/><path stroke-linecap="round" d="M7 8h10M7 12h10M7 16h5"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.module_ui.feature_billing_nav') }}</span>
                                            </a>
                                        @endcan
                                    @elseif ($group['key'] === 'analytics-reporting')
                                        @can('reports.view')
                                            <a href="{{ route('reports.business', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('reports.business') ? 'true' : 'false' }}" @if (request()->routeIs('reports.business')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.reports') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M5 19V9M12 19V5M19 19v-7M3 19h18"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.reports') }}</span>
                                            </a>
                                        @endcan
                                    @elseif ($group['key'] === 'workspace-settings')
                                        @can('business.view')
                                            <a href="{{ route('business.profile.edit', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('business.profile.*') ? 'true' : 'false' }}" @if (request()->routeIs('business.profile.*')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.business') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path stroke-linecap="round" d="M19 13.2a1.8 1.8 0 0 0 .3 1.95l.05.05-1.7 1.7-.05-.05a1.8 1.8 0 0 0-1.95-.3 1.8 1.8 0 0 0-1.25 1.7V20h-2.4v-.05a1.8 1.8 0 0 0-1.25-1.7 1.8 1.8 0 0 0-1.95.3l-.05.05-1.7-1.7.05-.05A1.8 1.8 0 0 0 6 13.2a1.8 1.8 0 0 0-1.7-1.25H4v-2.4h.3A1.8 1.8 0 0 0 6 8.3a1.8 1.8 0 0 0-.3-1.95l-.05-.05 1.7-1.7.05.05A1.8 1.8 0 0 0 9.35 5a1.8 1.8 0 0 0 1.25-1.7V3h2.4v.3A1.8 1.8 0 0 0 14.25 5a1.8 1.8 0 0 0 1.95-.3l-.05-.05 1.7 1.7-.05.05A1.8 1.8 0 0 0 17.7 8.3c.2.47.63.8 1.15.8H20v2.4h-.3c-.5 0-.95.32-1.15.8Z"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.business') }}</span>
                                            </a>
                                        @endcan
                                        @can('settings.manage')
                                            <a href="{{ route('business.whatsapp.index', ['tenant' => $tenant->slug]) }}" data-active="{{ request()->routeIs('business.whatsapp.index') ? 'true' : 'false' }}" @if (request()->routeIs('business.whatsapp.index')) aria-current="page" @endif data-nav-item class="br-nav-link" title="{{ __('app.whatsapp_ui.title') }}">
                                                <span class="br-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20 11.5a7.5 7.5 0 0 1-11.2 6.5L4 19l1-4.3A7.5 7.5 0 1 1 20 11.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 9.5c.6 2 2 3.4 4 4"/></svg></span>
                                                <span class="br-sidebar-label">{{ __('app.whatsapp_ui.title') }}</span>
                                            </a>
                                        @endcan
                                    @endif
                                </div>
                            </details>
                        @endif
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