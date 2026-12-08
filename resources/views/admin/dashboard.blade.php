@extends('layouts.admin')

@section('title', __('platform.platform_command_center').' — BookResa')
@section('heading', __('platform.platform_command_center'))

@section('content')
    @php
        $money = static fn (int|float $minor, string $currency): string => number_format($minor / 100, 2).' '.$currency;
        $workspaceStatus = static fn ($status): string => __('platform.statuses.'.(string) ($status?->value ?? $status));
        $platformAdmin = auth()->user()?->platformAdmin;
        $canViewFinance = $platformAdmin?->hasPlatformPermission('finance.view') === true
            || $platformAdmin?->hasPlatformPermission('finance.manage') === true;
        $canManageFinance = $platformAdmin?->hasPlatformPermission('finance.manage') === true;
        $canManageSettings = $platformAdmin?->hasPlatformPermission('settings.manage') === true;
        $canViewWorkspaces = $platformAdmin?->hasPlatformPermission('workspaces.view') === true;
        $canViewReports = $platformAdmin?->hasPlatformPermission('reports.view') === true;
        $canViewHealth = $platformAdmin?->hasPlatformPermission('health.view') === true;
        $canViewAudit = $platformAdmin?->hasPlatformPermission('audit.view') === true;
        $canViewSubscriptions = $platformAdmin?->hasPlatformPermission('finance.view') === true;
        $canViewPayments = $platformAdmin?->hasPlatformPermission('finance.view') === true;
        $canViewUsers = $platformAdmin?->hasPlatformPermission('users.view') === true;
        $canViewCustomers = $platformAdmin?->hasPlatformPermission('customers.view') === true;
        $canCreateWorkspaces = $platformAdmin?->hasPlatformPermission('workspaces.create') === true;
    @endphp

    <div class="space-y-7">
        <section class="relative isolate overflow-hidden rounded-[1.75rem] bg-slate-950 px-5 py-7 text-white shadow-xl sm:px-8 sm:py-9">
            <div class="pointer-events-none absolute -end-20 -top-28 -z-10 h-72 w-72 rounded-full bg-indigo-500/25 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-36 start-1/3 -z-10 h-72 w-72 rounded-full bg-cyan-400/15 blur-3xl"></div>
            <div class="flex flex-col gap-7 xl:flex-row xl:items-end xl:justify-between">
                <div class="max-w-2xl">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-semibold text-slate-200">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                            {{ __('Live platform overview') }}
                        </span>
                        <span class="rounded-full border border-white/10 px-3 py-1 text-xs text-slate-300">{{ $currentMonthLabel }}</span>
                    </div>
                    <h2 class="mt-4 text-3xl font-black tracking-tight sm:text-4xl">{{ __('Your platform. One control center.') }}</h2>
                    <p class="mt-3 max-w-xl text-sm leading-7 text-slate-300 sm:text-base">{{ __('A unified view of workspaces, subscriptions, bookings, customer activity, finance, settlements and platform operations.') }}</p>
                </div>
                <div class="br-admin-actions flex flex-wrap gap-2">
                    @if ($canCreateWorkspaces)
                        <a href="{{ route('admin.businesses.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-slate-950 transition hover:bg-slate-100">{{ __('Create workspace') }}</a>
                    @endif
                    @if ($canViewReports)
                        <a href="{{ route('admin.reports.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-white/20 bg-white/5 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-white/10">{{ __('Platform reports') }}</a>
                    @endif
                    @if ($canViewHealth)
                        <a href="{{ route('admin.health.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-white/20 bg-white/5 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-white/10">{{ __('System health') }}</a>
                    @endif
                </div>
            </div>

            <div class="mt-8 grid gap-3 border-t border-white/10 pt-5 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="text-xs font-medium text-slate-400">{{ __('Workspaces active') }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($metrics['activeBusinesses']) }} <span class="text-sm font-medium text-slate-400">/ {{ number_format($metrics['businesses']) }}</span></p>
                </div>
                <div>
                    <p class="text-xs font-medium text-slate-400">{{ __('Monthly confirmed bookings') }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($metrics['monthlyBookings']) }}</p>
                </div>
                <div>
                    <p class="text-xs font-medium text-slate-400">{{ __('Active trials') }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($metrics['trialBusinesses']) }}</p>
                </div>
                <div>
                    <p class="text-xs font-medium text-slate-400">{{ __('Open support tickets') }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($metrics['openSupportTickets']) }}</p>
                </div>
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                [__('Total workspaces'), $metrics['businesses'], __('platform.workspaces'), $canViewWorkspaces ? 'admin.businesses.index' : null],
                [__('Total users'), $metrics['users'], __('Platform accounts'), $canViewUsers ? 'admin.users.index' : null],
                [__('Total customers'), $metrics['customers'], __('platform.customer_intelligence'), $canViewCustomers ? 'admin.customers.index' : null],
                [__('Total bookings'), $metrics['bookings'], __('Booking operations'), $canViewReports ? 'admin.reports.index' : null],
            ] as [$label, $value, $hint, $target])
                @if ($target)
                <a href="{{ route($target) }}" class="group rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-lg dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-800">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">{{ $label }}</p>
                        <span class="rounded-xl bg-indigo-50 p-2 text-indigo-700 transition group-hover:bg-indigo-100 dark:bg-indigo-950/60 dark:text-indigo-300 dark:group-hover:bg-indigo-900/70">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h16M8 15v-4m4 4V7m4 8v-6"/></svg>
                        </span>
                    </div>
                    <p class="mt-4 text-3xl font-black tracking-tight text-slate-950 dark:text-white">{{ number_format($value) }}</p>
                    <p class="mt-2 text-xs font-medium text-slate-400">{{ $hint }}</p>
                </a>
                @else
                    <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">{{ $label }}</p>
                        <p class="mt-4 text-3xl font-black tracking-tight text-slate-950 dark:text-white">{{ number_format($value) }}</p>
                        <p class="mt-2 text-xs font-medium text-slate-400">{{ $hint }}</p>
                    </article>
                @endif
            @endforeach
        </section>

        <section class="grid gap-4 lg:grid-cols-3">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">{{ __('Workspace health') }}</p>
                    <span class="rounded-lg bg-emerald-50 p-2 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 12h4l2.2-6 3.6 12 2.2-6H20"/></svg></span>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div><p class="text-2xl font-bold text-emerald-600">{{ number_format($metrics['activeBusinesses']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Active') }}</p></div>
                    <div><p class="text-2xl font-bold text-rose-600">{{ number_format($metrics['suspendedBusinesses']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Suspended') }}</p></div>
                    <div><p class="text-2xl font-bold text-amber-600">{{ number_format($metrics['trialBusinesses']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('On trial') }}</p></div>
                    <div><p class="text-2xl font-bold text-slate-700 dark:text-slate-200">{{ number_format($metrics['expiredBusinesses']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Expired') }}</p></div>
                </div>
                @if ($canViewWorkspaces)
                    <a href="{{ route('admin.businesses.index') }}" class="mt-5 inline-flex text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Manage workspaces') }} <span class="ms-1" aria-hidden="true">→</span></a>
                @endif
            </article>

            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">{{ __('Subscription intelligence') }}</p>
                    <span class="rounded-lg bg-violet-50 p-2 text-violet-700 dark:bg-violet-950/50 dark:text-violet-300"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path stroke-linecap="round" d="M3 10h18M7 15h3"/></svg></span>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div><p class="text-2xl font-bold">{{ number_format($metrics['subscriptions']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('All subscriptions') }}</p></div>
                    <div><p class="text-2xl font-bold text-emerald-600">{{ number_format($metrics['activeSubscriptions']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Active / trial') }}</p></div>
                    <div><p class="text-2xl font-bold text-amber-600">{{ number_format($metrics['trialsEndingSoon']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Trials ending in 7 days') }}</p></div>
                    <div><p class="text-2xl font-bold text-rose-600">{{ number_format($metrics['failedPayments']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Failed payments') }}</p></div>
                </div>
                @if ($canViewSubscriptions)
                    <a href="{{ route('admin.subscriptions.index') }}" class="mt-5 inline-flex text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Review subscriptions') }} <span class="ms-1" aria-hidden="true">→</span></a>
                @endif
            </article>

            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">{{ __('Platform activity') }}</p>
                    <span class="rounded-lg bg-cyan-50 p-2 text-cyan-700 dark:bg-cyan-950/50 dark:text-cyan-300"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M4 19V5m0 14h16"/><path stroke-linejoin="round" d="m7 15 4-4 3 2 5-6"/></svg></span>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div><p class="text-2xl font-bold">{{ number_format($metrics['newWorkspaces30d']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('New workspaces · 30d') }}</p></div>
                    <div><p class="text-2xl font-bold">{{ number_format($metrics['newCustomers30d']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('New customers · 30d') }}</p></div>
                    <div><p class="text-2xl font-bold">{{ number_format($metrics['bookings30d']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Bookings · 30d') }}</p></div>
                    <div><p class="text-2xl font-bold">{{ number_format($metrics['connectedPaymentAccounts']) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Connected payment accounts') }}</p></div>
                </div>
                @if ($canViewAudit)
                    <a href="{{ route('admin.audit.index') }}" class="mt-5 inline-flex text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Open activity log') }} <span class="ms-1" aria-hidden="true">→</span></a>
                @endif
            </article>
        </section>

        @if ($canViewFinance)
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-3 border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-lg font-bold">{{ __('Monthly booking commission control') }}</h3>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $commissionPolicy['enabled'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200' }}">
                            {{ $commissionPolicy['enabled'] ? __('Policy enabled for new confirmations') : __('Policy currently disabled') }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Booking allowance and commission snapshots for the current business-local calendar month.') }} · {{ $currentMonthLabel }}</p>
                </div>
                @if ($canManageSettings)
                    <a href="{{ route('admin.settings.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('Manage commission policy') }}</a>
                @endif
            </div>

            <div class="grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-5 sm:px-6">
                @foreach ([
                    [__('Qualifying bookings'), $metrics['monthlyBookings']],
                    [__('Within free allowance'), $metrics['monthlyBookingsWithinAllowance']],
                    [__('Beyond allowance'), $metrics['monthlyBookingsBeyondAllowance']],
                    [__('Commission eligible'), $metrics['monthlyCommissionEligibleBookings']],
                    [__('Free monthly allowance'), $commissionPolicy['freeBookingAllowance']],
                ] as [$label, $value])
                    <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-950/60">
                        <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                        <p class="mt-2 text-2xl font-black tabular-nums">{{ number_format($value) }}</p>
                    </div>
                @endforeach
            </div>
            <div class="grid gap-4 border-t border-slate-200 p-5 dark:border-slate-800 sm:grid-cols-2 sm:px-6">
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Commission rate') }}</p>
                    <p class="mt-1 text-2xl font-black">{{ number_format($commissionPolicy['ratePercent'], 2) }}%</p>
                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('Applied to eligible bookings after the monthly allowance. Historical allocations keep their saved policy snapshot.') }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Important separation') }}</p>
                    <p class="mt-1 text-sm font-bold">{{ __('Subscription customer usage is not the booking allowance.') }}</p>
                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('A customer remains one subscription profile even when they create multiple bookings. Cash and online bookings use the same monthly booking counter.') }}</p>
                </div>
            </div>

            <div class="border-t border-slate-200 dark:border-slate-800">
                <div class="px-5 py-4 sm:px-6">
                    <h4 class="font-bold">{{ __('Monthly allocation by currency') }}</h4>
                    <p class="mt-1 text-xs text-slate-500">{{ __('Money is intentionally kept separate by currency.') }}</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="br-data-table min-w-full text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-950/60">
                            <tr><th class="px-5 py-3 text-start">{{ __('Currency') }}</th><th class="px-5 py-3 text-start">{{ __('Bookings') }}</th><th class="px-5 py-3 text-start">{{ __('Eligible') }}</th><th class="px-5 py-3 text-end">{{ __('Saved commission cap') }}</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($monthlyBookingAllocationsByCurrency as $row)
                                <tr><td class="px-5 py-3 font-bold">{{ $row->currency }}</td><td class="px-5 py-3">{{ number_format($row->booking_count) }}</td><td class="px-5 py-3">{{ number_format($row->eligible_booking_count) }}</td><td class="px-5 py-3 text-end font-semibold">{{ $money((int) $row->commission_snapshot_minor, $row->currency) }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="px-5 py-8 text-center text-sm text-slate-500">{{ __('No booking allocations have been recorded for this month yet.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="grid gap-4 xl:grid-cols-3">
            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h3 class="font-bold">{{ __('Online commission reconciled') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('Paid online booking payments, adjusted for refunds.') }}</p>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($onlineCommissionsByCurrency as $row)
                        <div class="flex items-center justify-between gap-3 px-5 py-4">
                            <div><p class="text-sm font-bold">{{ $row->currency }}</p><p class="mt-1 text-xs text-slate-500">{{ number_format($row->booking_count) }} {{ __('bookings') }}</p></div>
                            <div class="text-end"><p class="font-bold">{{ $money((int) $row->commission_minor, $row->currency) }}</p><p class="mt-1 text-xs text-slate-500">{{ __('Commission') }}</p></div>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('No online commission reconciled this month.') }}</p>
                    @endforelse
                </div>
                @if ($canManageFinance)
                    <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800"><a href="{{ route('admin.commissions.index') }}" class="text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Open finance ledger') }} →</a></div>
                @endif
            </article>

            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h3 class="font-bold">{{ __('Cash commission receivables') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('Due from cash actually retained, less recorded remittances.') }}</p>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($cashCommissionByCurrency as $row)
                        <div class="px-5 py-4">
                            <div class="flex items-center justify-between gap-3"><p class="text-sm font-bold">{{ $row->currency }} · {{ number_format($row->booking_count) }} {{ __('bookings') }}</p><p class="font-bold">{{ $money((int) $row->outstanding_minor, $row->currency) }}</p></div>
                            <div class="mt-2 flex flex-wrap justify-between gap-2 text-xs text-slate-500"><span>{{ __('Commission due') }}: {{ $money((int) $row->commission_due_minor, $row->currency) }}</span><span>{{ __('Received') }}: {{ $money((int) $row->remitted_minor, $row->currency) }}</span></div>
                            @if ((int) $row->workspace_credit_minor > 0)
                                <p class="mt-2 text-xs font-semibold text-amber-700 dark:text-amber-300">{{ __('Workspace credit after cash refunds') }}: {{ $money((int) $row->workspace_credit_minor, $row->currency) }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('No eligible cash receivables this month.') }}</p>
                    @endforelse
                </div>
                @if ($canManageFinance)
                    <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800"><a href="{{ route('admin.commissions.index') }}" class="text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Manage cash remittances') }} →</a></div>
                @endif
            </article>

            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h3 class="font-bold">{{ __('Workspace payouts') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('External transfers are recorded separately from reservations.') }}</p>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($payoutsByCurrency as $row)
                        <div class="px-5 py-4">
                            <div class="flex items-center justify-between gap-3"><p class="text-sm font-bold">{{ $row->currency }}</p><p class="text-xs text-slate-500">{{ number_format($row->payout_count) }} {{ __('records') }}</p></div>
                            <div class="mt-2 grid grid-cols-2 gap-3">
                                <div><p class="text-lg font-bold">{{ $money((int) $row->pending_minor, $row->currency) }}</p><p class="text-xs text-slate-500">{{ __('Pending reservation') }}</p></div>
                                <div><p class="text-lg font-bold">{{ $money((int) $row->paid_minor, $row->currency) }}</p><p class="text-xs text-slate-500">{{ __('Marked paid') }}</p></div>
                            </div>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('No payout records yet.') }}</p>
                    @endforelse
                </div>
                @if ($canManageFinance)
                    <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800"><a href="{{ route('admin.commissions.index') }}" class="text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Review settlements') }} →</a></div>
                @endif
            </article>
        </section>

        <section class="grid gap-4 xl:grid-cols-3">
            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h3 class="font-bold">{{ __('Monthly recurring revenue by currency') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('Active paid subscriptions normalized to a monthly value. No currency conversion is applied.') }}</p>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($metrics['mrrByCurrency'] as $currency => $minor)
                        <div class="flex items-center justify-between gap-3 px-5 py-4">
                            <p class="text-sm font-bold">{{ $currency }}</p>
                            <p class="text-lg font-black">{{ $money((int) $minor, $currency) }}</p>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('No active paid subscriptions yet.') }}</p>
                    @endforelse
                </div>
                <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    @if ($canViewSubscriptions)
                        <a href="{{ route('admin.subscriptions.index') }}" class="text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Review subscriptions') }} →</a>
                    @endif
                </div>
            </article>

            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <div>
                        <h3 class="font-bold">{{ __('Subscription revenue by currency') }}</h3>
                        <p class="mt-1 text-xs text-slate-500">{{ __('Net of recorded refunds. No cross-currency conversion is applied.') }}</p>
                    </div>
                    @if ($canViewPayments)
                        <a href="{{ route('admin.payments.index') }}" class="text-sm font-bold text-indigo-700 dark:text-indigo-300">{{ __('Payments') }}</a>
                    @endif
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($subscriptionRevenueByCurrency as $row)
                        <div class="flex items-center justify-between gap-3 px-5 py-4"><div><p class="font-bold">{{ $row->currency }}</p><p class="mt-1 text-xs text-slate-500">{{ number_format($row->payment_count) }} {{ __('payments') }}</p></div><p class="font-bold">{{ $money((int) $row->total_minor, $row->currency) }}</p></div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('No subscription revenue recorded yet.') }}</p>
                    @endforelse
                </div>
            </article>
            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <div><h3 class="font-bold">{{ __('Online booking collections by currency') }}</h3><p class="mt-1 text-xs text-slate-500">{{ __('Paid customer payments less provider-confirmed refunds.') }}</p></div>
                    @if ($canViewReports)
                        <a href="{{ route('admin.reports.index') }}" class="text-sm font-bold text-indigo-700 dark:text-indigo-300">{{ __('Reports') }}</a>
                    @endif
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($bookingRevenueByCurrency as $row)
                        <div class="flex items-center justify-between gap-3 px-5 py-4"><div><p class="font-bold">{{ $row->currency }}</p><p class="mt-1 text-xs text-slate-500">{{ number_format($row->payment_count) }} {{ __('payments') }}</p></div><p class="font-bold">{{ $money((int) $row->total_minor, $row->currency) }}</p></div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('No online booking collections recorded yet.') }}</p>
                    @endforelse
                </div>
            </article>
        </section>

        @endif

        @if ($canViewWorkspaces)
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                <div><h3 class="font-bold">{{ __('Workspace 360') }}</h3><p class="mt-1 text-xs text-slate-500">{{ __('Latest workspaces with their live operational footprint.') }}</p></div>
                <a href="{{ route('admin.businesses.index') }}" class="text-sm font-bold text-indigo-700 dark:text-indigo-300">{{ __('View all workspaces') }} →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-950/60">
                        <tr><th class="px-5 py-3 text-start">{{ __('Workspace') }}</th><th class="px-5 py-3 text-start">{{ __('Status') }}</th><th class="px-5 py-3 text-start">{{ __('Customers') }}</th><th class="px-5 py-3 text-start">{{ __('Bookings') }}</th><th class="px-5 py-3 text-start">{{ __('Team') }}</th><th class="px-5 py-3 text-start">{{ __('Created') }}</th><th class="px-5 py-3 text-end">{{ __('Actions') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($recentBusinesses as $business)
                            <tr class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="px-5 py-4"><p class="font-bold">{{ data_get($business->profile?->name, app()->getLocale()) ?? $business->slug }}</p><p class="mt-1 text-xs text-slate-500">{{ $business->slug }} · {{ $business->businessType?->slug }}</p></td>
                                <td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $business->status === \App\Domain\Tenant\Enums\TenantStatus::Active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300' }}">{{ $workspaceStatus($business->status) }}</span></td>
                                <td class="px-5 py-4 tabular-nums">{{ number_format($business->customers_count) }}</td>
                                <td class="px-5 py-4 tabular-nums">{{ number_format($business->bookings_count) }}</td>
                                <td class="px-5 py-4 tabular-nums">{{ number_format($business->memberships_count) }}</td>
                                <td class="px-5 py-4 text-xs text-slate-500">{{ $business->created_at?->format('Y-m-d') }}</td>
                                <td class="px-5 py-4 text-end"><a href="{{ route('admin.businesses.show', $business) }}" class="font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Open 360') }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">{{ __('No workspaces found.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @endif

        @if ($canViewAudit)
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                <div><h3 class="font-bold">{{ __('Recent security and platform activity') }}</h3><p class="mt-1 text-xs text-slate-500">{{ __('Sensitive actions and operational changes from the audit trail.') }}</p></div>
                <a href="{{ route('admin.audit.index') }}" class="text-sm font-bold text-indigo-700 dark:text-indigo-300">{{ __('Full audit log') }} →</a>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($recentActivity as $activity)
                    <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0"><p class="break-words text-sm font-semibold">{{ $activity->description }}</p><p class="mt-1 text-xs text-slate-500">{{ $activity->causer?->name ?? __('System') }}</p></div>
                        <time class="shrink-0 text-xs text-slate-500">{{ $activity->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</time>
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('No activity has been recorded yet.') }}</p>
                @endforelse
            </div>
        </section>
        @endif
    </div>
@endsection
