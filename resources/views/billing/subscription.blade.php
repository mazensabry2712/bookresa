@extends('layouts.dashboard')

@section('title', __('app.billing_ui.subscription').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.billing_ui.subscription'))

@section('content')
    @php
        $localized = static fn (?array $values): string => (string) (
            data_get($values, app()->getLocale())
            ?? data_get($values, 'en')
            ?? data_get($values, 'ar')
            ?? '—'
        );

        $statusLabels = [
            'trial' => __('app.billing_ui.trial'),
            'active' => __('app.billing_ui.active'),
            'expired' => __('app.billing_ui.expired'),
            'suspended' => __('app.billing_ui.suspended'),
            'cancelled' => __('app.billing_ui.cancelled'),
        ];

        $paymentLabels = [
            'pending' => __('app.billing_ui.payment_pending'),
            'processing' => __('app.billing_ui.payment_processing'),
            'paid' => __('app.billing_ui.payment_paid'),
            'failed' => __('app.billing_ui.payment_failed'),
            'cancelled' => __('app.billing_ui.payment_cancelled'),
            'refunded' => __('app.billing_ui.payment_refunded'),
            'expired' => __('app.billing_ui.payment_expired'),
        ];

        $paymentStatusClasses = [
            'pending' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/70 dark:bg-amber-950/30 dark:text-amber-200',
            'processing' => 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900/70 dark:bg-indigo-950/30 dark:text-indigo-200',
            'paid' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-300',
            'failed' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/70 dark:bg-rose-950/30 dark:text-rose-200',
            'cancelled' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
            'refunded' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        ];

        $billingPeriodLabels = [
            'monthly' => __('app.billing_ui.period_monthly'),
            '3_months' => __('app.billing_ui.period_three_months'),
            '6_months' => __('app.billing_ui.period_six_months'),
            'yearly' => __('app.billing_ui.period_yearly'),
        ];

        $statusClasses = [
            'trial' => 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900 dark:bg-indigo-950/30 dark:text-indigo-300',
            'active' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300',
            'expired' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200',
            'suspended' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300',
            'cancelled' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        ];

        $usagePercent = $usageSummary && $usageSummary->includedCustomerLimit > 0
            ? min(100, (int) round(($usageSummary->uniqueCustomerCount / $usageSummary->includedCustomerLimit) * 100))
            : 0;
    @endphp

    <div class="space-y-6">
        <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-brand-indigo">{{ $tenant->slug }}</p>
                <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-950 dark:text-white">{{ __('app.billing_ui.title') }}</h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.billing_ui.page_help') }}</p>
            </div>
        </section>

        @cannot('subscription.manage')
            <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-600 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-300" role="status">
                {{ __('app.billing_ui.read_only_notice') }}
            </div>
        @endcannot

        @if ($subscription)
            @php
                $planName = data_get($subscription->pricing_snapshot, 'name.'.app()->getLocale())
                    ?? data_get($subscription->pricing_snapshot, 'name.en')
                    ?? $localized($subscription->plan?->name);
                $status = $subscription->status->value;
                $paymentStatus = $subscription->payment_status->value;
                $hasTrialPricing = (int) $subscription->price_minor === 0
                    && (int) data_get($subscription->pricing_snapshot, 'trial_days', 0) > 0;
                $isActiveTrial = $status === 'trial' && $subscription->isUsable();
                $isExpiredFreeTrial = $hasTrialPricing
                    && ($status === 'expired' || ($status === 'trial' && ! $subscription->isUsable()));
                $displayStatus = $isExpiredFreeTrial ? 'expired' : $status;
                $workspaceTimezone = (string) data_get($tenant->profile, 'timezone', 'UTC');
                $formatBillingDate = static fn ($date): string => $date?->setTimezone($workspaceTimezone)
                    ->locale(app()->getLocale())
                    ->translatedFormat('d M Y') ?? '—';
                $trialDaysRemaining = $isActiveTrial
                    ? max(0, (int) now($workspaceTimezone)->startOfDay()->diffInDays(
                        $subscription->end_at->setTimezone($workspaceTimezone)->startOfDay(),
                        false,
                    ))
                    : null;
            @endphp

            @if ($status === 'expired' || $isExpiredFreeTrial)
                <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-900/70 dark:bg-amber-950/30">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-amber-700 dark:text-amber-300">{{ __('app.billing_ui.subscription_expired') }}</p>
                    <h3 class="mt-2 text-lg font-bold text-amber-950 dark:text-amber-100">{{ $isExpiredFreeTrial ? __('app.billing_ui.trial_expired_title') : __('app.billing_ui.renew_title') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-amber-800 dark:text-amber-200">{{ $isExpiredFreeTrial ? __('app.billing_ui.trial_expired_help') : __('app.billing_ui.renew_help') }}</p>
                    @can('subscription.manage')
                        @if (! $isExpiredFreeTrial)
                            <form method="POST" action="{{ route('billing.subscription.renew', ['tenant' => $tenant->slug, 'subscription' => $subscription]) }}" class="mt-4">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-navy px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2">
                                    {{ __('app.billing_ui.renew') }}
                                </button>
                            </form>
                        @endif
                    @endcan
                </section>
            @endif

            @if ($isActiveTrial)
                <section class="rounded-2xl border border-emerald-200 bg-emerald-50/80 p-5 dark:border-emerald-900/70 dark:bg-emerald-950/25" role="status">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-emerald-700 dark:text-emerald-300">{{ __('app.billing_ui.trial') }}</p>
                            <h3 class="mt-1 text-lg font-bold text-emerald-950 dark:text-emerald-100">{{ __('app.billing_ui.trial_active') }}</h3>
                            <p class="mt-1 text-sm leading-6 text-emerald-800 dark:text-emerald-200">{{ __('app.billing_ui.trial_no_payment') }}</p>
                        </div>
                        <span class="shrink-0 rounded-xl bg-white/80 px-3 py-2 text-sm font-bold text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
                            {{ trans_choice('app.dashboard_ui.subscription_days_left', $trialDaysRemaining, ['count' => $trialDaysRemaining]) }}
                        </span>
                    </div>
                </section>
            @endif

            <section class="relative isolate overflow-hidden rounded-[1.75rem] border border-slate-800 bg-gradient-to-br from-slate-950 via-slate-900 to-indigo-950 p-5 text-white shadow-xl sm:p-7">
                <div class="pointer-events-none absolute -top-24 end-0 h-72 w-72 rounded-full bg-indigo-500/15 blur-3xl" aria-hidden="true"></div>
                <div class="pointer-events-none absolute -bottom-28 start-1/3 h-64 w-64 rounded-full bg-cyan-400/10 blur-3xl" aria-hidden="true"></div>

                <div class="relative grid min-w-0 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(17rem,0.72fr)] xl:items-end">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-xs font-bold uppercase tracking-[0.16em] text-indigo-200">{{ __('app.billing_ui.current_plan') }}</p>
                            <span class="rounded-full border px-2.5 py-1 text-xs font-bold {{ $statusClasses[$displayStatus] ?? $statusClasses['cancelled'] }}">
                                {{ $statusLabels[$displayStatus] ?? str($displayStatus)->headline() }}
                            </span>
                        </div>

                        <h3 class="mt-3 break-words text-3xl font-extrabold tracking-tight sm:text-4xl">{{ $planName }}</h3>
                        @php
                            $planDescription = $localized(data_get($subscription->pricing_snapshot, 'description') ?? $subscription->plan?->description);
                        @endphp
                        @if ($planDescription !== '—')
                            <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-300">{{ $planDescription }}</p>
                        @endif

                        <div class="mt-5 flex min-w-0 flex-wrap gap-2 text-xs font-semibold text-slate-200">
                            <span class="inline-flex min-h-9 items-center gap-2 rounded-xl border border-white/10 bg-white/5 px-3 py-2">
                                <svg class="h-4 w-4 shrink-0 text-indigo-200" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 3v3m10-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z"/>
                                </svg>
                                <span>{{ $formatBillingDate($subscription->start_at) }} — {{ $formatBillingDate($subscription->end_at) }}</span>
                            </span>
                            <span class="inline-flex min-h-9 items-center rounded-xl border border-white/10 bg-white/5 px-3 py-2">
                                {{ $billingPeriodLabels[$subscription->billing_period->value] ?? str($subscription->billing_period->value)->replace('_', ' ')->title() }}
                            </span>
                        </div>
                    </div>

                    <div class="min-w-0 rounded-2xl border border-white/10 bg-white/[0.07] p-5 shadow-inner backdrop-blur-sm sm:p-6">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-300">{{ __('app.billing_ui.subscription_payment') }}</p>
                        @if ($hasTrialPricing)
                            <p class="mt-3 text-sm font-semibold leading-6 text-emerald-200">{{ __('app.billing_ui.trial_payment_note') }}</p>
                        @else
                            <div class="mt-3 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                <span class="text-3xl font-extrabold tracking-tight tabular-nums sm:text-4xl">{{ number_format($subscription->price_minor / 100, 2) }}</span>
                                <span class="text-sm font-semibold text-slate-300">{{ $subscription->currency }} / {{ $billingPeriodLabels[$subscription->billing_period->value] ?? str($subscription->billing_period->value)->replace('_', ' ')->title() }}</span>
                            </div>
                            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                                <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-bold {{ $paymentStatusClasses[$paymentStatus] ?? $paymentStatusClasses['pending'] }}">
                                    {{ $paymentLabels[$paymentStatus] ?? str($paymentStatus)->headline() }}
                                </span>
                                @can('subscription.manage')
                                    @if ($status === 'active' && $paymentStatus !== 'paid')
                                        <form method="POST" action="{{ route('billing.subscription.checkout', ['tenant' => $tenant->slug, 'subscription' => $subscription]) }}" class="w-full sm:w-auto">
                                            @csrf
                                            <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-white px-4 py-2.5 text-sm font-extrabold text-slate-950 shadow-sm transition hover:-translate-y-0.5 hover:bg-indigo-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-slate-900 sm:w-auto">
                                                {{ __('app.billing_ui.continue_payment') }}
                                            </button>
                                        </form>
                                    @endif
                                @endcan
                            </div>
                        @endif
                    </div>
                </div>

                @if ($subscription->cancelled_at)
                    <div class="relative mt-5 rounded-xl border border-amber-300/30 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100">
                        {{ __('app.billing_ui.cancellation_scheduled', ['date' => $formatBillingDate($subscription->cancelled_at)]) }}
                    </div>
                @endif

                @if ($subscription->nextPlan)
                    <div class="relative mt-3 rounded-xl border border-indigo-300/25 bg-indigo-400/10 px-4 py-3 text-sm leading-6 text-indigo-100">
                        {{ __('app.billing_ui.next_plan', [
                            'plan' => $localized($subscription->nextPlan->name),
                            'date' => $formatBillingDate($subscription->plan_change_effective_at),
                        ]) }}
                    </div>
                @endif
            </section>

            @if ($usageSummary)
                <section class="br-panel p-5 sm:p-6">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.billing_ui.usage') }}</p>
                            <h3 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white">{{ number_format($usageSummary->uniqueCustomerCount) }} <span class="text-base font-semibold text-slate-400">/ {{ number_format($usageSummary->includedCustomerLimit) }} {{ __('app.billing_ui.customers') }}</span></h3>
                            <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.billing_ui.usage_help') }}</p>
                        </div>
                        <p class="text-3xl font-extrabold tabular-nums text-brand-indigo dark:text-indigo-300">{{ $usagePercent }}%</p>
                    </div>

                    <div class="mt-5 h-3 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-label="{{ __('app.billing_ui.usage') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $usagePercent }}">
                        <div class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-violet-500 transition-[width] duration-500" style="width: {{ $usagePercent }}%"></div>
                    </div>

                    <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <article class="min-w-0 rounded-2xl br-surface-soft p-4">
                            <p class="text-xs font-bold text-slate-400">{{ __('app.billing_ui.customers') }}</p>
                            <p class="mt-2 break-words text-2xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($usageSummary->uniqueCustomerCount) }}</p>
                        </article>
                        <article class="min-w-0 rounded-2xl br-surface-soft p-4">
                            <p class="text-xs font-bold text-slate-400">{{ __('app.billing_ui.included_customer_limit') }}</p>
                            <p class="mt-2 break-words text-2xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($usageSummary->includedCustomerLimit) }}</p>
                        </article>
                        <article class="min-w-0 rounded-2xl br-surface-soft p-4">
                            <p class="text-xs font-bold text-slate-400">{{ __('app.billing_ui.additional') }}</p>
                            <p class="mt-2 break-words text-2xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($usageSummary->additionalCustomerCount) }}</p>
                        </article>
                    </div>

                    <p class="mt-4 text-xs leading-5 text-slate-500">{{ __('app.billing_ui.usage_meter_note') }}</p>
                </section>
            @endif

            @if ($isActiveTrial || $status === 'active')
                <div class="grid gap-5 lg:grid-cols-2">
                    <section class="br-panel p-5 sm:p-6">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.billing_ui.plan_change') }}</p>
                            <h3 class="mt-2 text-lg font-bold text-slate-950 dark:text-white">{{ __('app.billing_ui.plan_change_title') }}</h3>
                            <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.billing_ui.plan_change_help') }}</p>
                        </div>

                        @can('subscription.manage')
                            @if ($subscription->nextPlan)
                                <p class="mt-4 rounded-xl br-surface-soft px-4 py-3 text-sm font-semibold">
                                    {{ __('app.billing_ui.scheduled_plan', ['plan' => $localized($subscription->nextPlan->name)]) }}
                                </p>
                                <form method="POST" action="{{ route('billing.subscription.plan.clear', ['tenant' => $tenant->slug, 'subscription' => $subscription]) }}" class="mt-3">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('app.billing_ui.clear_change') }}</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('billing.subscription.plan', ['tenant' => $tenant->slug, 'subscription' => $subscription]) }}" class="mt-4 flex flex-col gap-3 sm:flex-row">
                                    @csrf
                                    <select name="plan_id" required class="min-h-12 min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm focus:border-brand-indigo focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                        <option value="">{{ __('app.billing_ui.select_plan') }}</option>
                                        @foreach ($plans as $plan)
                                            @continue($plan->id === $subscription->plan_id)
                                            <option value="{{ $plan->id }}">{{ $localized($plan->name) }} — {{ number_format($plan->price_minor / 100, 2) }} {{ $plan->currency }} / {{ $billingPeriodLabels[$plan->billing_period->value] ?? str($plan->billing_period->value)->replace('_', ' ')->title() }} — {{ number_format($plan->included_customer_limit) }} {{ __('app.billing_ui.customers') }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-navy px-4 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2">{{ __('app.billing_ui.schedule_change') }}</button>
                                </form>
                            @endif
                        @else
                            <p class="mt-4 rounded-xl br-surface-soft px-4 py-3 text-sm leading-6 text-slate-500">{{ __('app.billing_ui.manage_permission_required') }}</p>
                        @endcan
                    </section>

                    <section class="br-panel p-5 sm:p-6">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.billing_ui.cancellation') }}</p>
                        <h3 class="mt-2 text-lg font-bold text-slate-950 dark:text-white">{{ __('app.billing_ui.cancellation_title') }}</h3>

                        @can('subscription.manage')
                            @if ($subscription->cancelled_at)
                                <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.billing_ui.cancellation_restore_help') }}</p>
                                <form method="POST" action="{{ route('billing.subscription.reactivate', ['tenant' => $tenant->slug, 'subscription' => $subscription]) }}" class="mt-4">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-navy px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2">{{ __('app.billing_ui.reactivate') }}</button>
                                </form>
                            @else
                                <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.billing_ui.cancellation_help') }}</p>
                                <form method="POST" action="{{ route('billing.subscription.cancel', ['tenant' => $tenant->slug, 'subscription' => $subscription]) }}" class="mt-4" onsubmit="return confirm(@json(__('app.billing_ui.cancel_confirm')))">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-rose-200 px-4 py-2.5 text-sm font-bold text-rose-700 transition hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-300 focus-visible:ring-offset-2 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/30">{{ __('app.billing_ui.cancel_at_period_end') }}</button>
                                </form>
                            @endif
                        @else
                            <p class="mt-4 rounded-xl br-surface-soft px-4 py-3 text-sm leading-6 text-slate-500">{{ __('app.billing_ui.manage_permission_required') }}</p>
                        @endcan
                    </section>
                </div>
            @endif

            @if ($usagePeriods->isNotEmpty())
                <section class="br-panel overflow-hidden">
                    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                        <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.billing_ui.usage_history') }}</h3>
                    </div>
                    <div class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($usagePeriods as $period)
                            <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="font-semibold">{{ $formatBillingDate($period->period_start) }} — {{ $formatBillingDate($period->period_end) }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ number_format($period->unique_customer_count) }} {{ __('app.billing_ui.customers') }} · {{ number_format($period->additional_customer_count) }} {{ __('app.billing_ui.additional') }}</p>
                                </div>
                                <p class="font-bold">{{ number_format($period->total_charge_minor / 100, 2) }} {{ $period->currency }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="br-panel overflow-hidden">
                <div class="flex flex-col gap-1 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.billing_ui.payment_history') }}</h3>
                        <p class="mt-1 text-xs text-slate-500">{{ __('app.billing_ui.payment_history_help') }}</p>
                    </div>
                    <span class="text-xs font-semibold text-slate-400">{{ number_format($payments->count()) }}</span>
                </div>
                <div class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($payments as $payment)
                        @php
                            $paymentStatusValue = $payment->status->value;
                            $paymentDate = $payment->paid_at ?? $payment->created_at;
                            $paymentMethod = $payment->method
                                ? str($payment->method)->headline()
                                : str($payment->provider)->headline();
                        @endphp
                        <article class="grid min-w-0 gap-3 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                            <div class="min-w-0">
                                <p class="break-all font-mono text-xs font-bold text-slate-700 dark:text-slate-200">{{ $payment->reference }}</p>
                                <div class="mt-2 flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                                    <span>{{ str($payment->provider)->headline() }}</span>
                                    <span>{{ $paymentMethod }}</span>
                                    <span>{{ $formatBillingDate($paymentDate) }}</span>
                                </div>
                            </div>
                            <div class="flex min-w-0 flex-wrap items-center justify-between gap-3 sm:justify-end">
                                <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-bold {{ $paymentStatusClasses[$paymentStatusValue] ?? $paymentStatusClasses['pending'] }}">
                                    {{ $paymentLabels[$paymentStatusValue] ?? str($paymentStatusValue)->headline() }}
                                </span>
                                <div class="text-start sm:text-end">
                                    <p class="text-[11px] font-semibold text-slate-400">{{ __('app.billing_ui.payment_amount') }}</p>
                                    <p class="mt-0.5 whitespace-nowrap text-sm font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($payment->amount_minor / 100, 2) }} {{ $payment->currency }}</p>
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="px-5 py-12 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800" aria-hidden="true">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M6 3v4m12-4v4M5 5h14a1 1 0 0 1 1 1v14H4V6a1 1 0 0 1 1-1Zm3 7h8m-8 4h5"/></svg>
                            </span>
                            <p class="mt-3 text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('app.billing_ui.no_subscription_payments') }}</p>
                        </div>
                    @endforelse
                </div>
            </section>

            @if ($isExpiredFreeTrial || in_array($status, ['expired', 'cancelled'], true))
                <section class="br-panel p-5 sm:p-6">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.billing_ui.choose_plan') }}</p>
                        <h3 class="mt-2 text-xl font-bold text-slate-950 dark:text-white">{{ __('app.billing_ui.choose_plan_title') }}</h3>
                        <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.billing_ui.choose_plan_help') }}</p>
                    </div>

                    <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @forelse ($plans as $plan)
                            <article class="group flex h-full min-w-0 flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-lg dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-900">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <h4 class="min-w-0 break-words text-lg font-extrabold text-slate-950 dark:text-white">{{ $localized($plan->name) }}</h4>
                                        @if ($plan->trial_days > 0)
                                            <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">{{ $plan->trial_days }} {{ __('app.billing_ui.trial_days') }}</span>
                                        @endif
                                    </div>
                                    @php $planDescription = $localized($plan->description); @endphp
                                    @if ($planDescription !== '—')
                                        <p class="mt-2 min-h-10 text-sm leading-5 text-slate-500">{{ $planDescription }}</p>
                                    @endif
                                    <div class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
                                        <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                            <span class="text-3xl font-extrabold tracking-tight tabular-nums text-slate-950 dark:text-white">{{ number_format($plan->price_minor / 100, 2) }}</span>
                                            <span class="text-sm font-semibold text-slate-500">{{ $plan->currency }} / {{ $billingPeriodLabels[$plan->billing_period->value] ?? str($plan->billing_period->value)->replace('_', ' ')->title() }}</span>
                                        </p>
                                        <p class="mt-3 flex items-center gap-2 text-xs font-semibold text-slate-500">
                                            <svg class="h-4 w-4 shrink-0 text-brand-indigo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m16 0v-2a4 4 0 0 0-3-3.87M14 3.13a4 4 0 0 1 0 7.75M10 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"/></svg>
                                            <span>{{ number_format($plan->included_customer_limit) }} {{ __('app.billing_ui.customers') }} {{ __('app.billing_ui.included') }}</span>
                                        </p>
                                    </div>
                                </div>
                                @can('subscription.manage')
                                    <form method="POST" action="{{ route('billing.subscribe', ['tenant' => $tenant->slug, 'plan' => $plan]) }}" class="mt-5">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-4 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2">{{ __('app.billing_ui.select_plan') }}</button>
                                    </form>
                                @endcan
                            </article>
                        @empty
                            <div class="md:col-span-2 xl:col-span-3 rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-700">{{ $hasUsedTrial ? __('app.billing_ui.no_eligible_plans') : __('app.billing_ui.no_plans') }}</div>
                        @endforelse
                    </div>
                </section>
            @endif
        @else
            @if (! $onboardingCompleted)
                <section class="rounded-2xl border border-indigo-200 bg-indigo-50/80 p-5 dark:border-indigo-900/70 dark:bg-indigo-950/25" role="status">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-brand-indigo dark:bg-slate-900" aria-hidden="true">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        </span>
                        <div class="min-w-0">
                            <h3 class="font-bold text-indigo-950 dark:text-indigo-100">{{ __('app.billing_ui.trial') }}</h3>
                            <p class="mt-1 text-sm leading-6 text-indigo-900 dark:text-indigo-200">{{ __('app.billing_ui.trial_after_setup_help') }}</p>
                        </div>
                    </div>
                </section>
            @else
                <section class="br-panel p-5 sm:p-6">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.billing_ui.choose_plan') }}</p>
                        <h3 class="mt-2 text-xl font-bold text-slate-950 dark:text-white">{{ __('app.billing_ui.choose_plan_title') }}</h3>
                        <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.billing_ui.choose_plan_help') }}</p>
                    </div>

                    <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @forelse ($plans as $plan)
                        <article class="group flex h-full min-w-0 flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-lg dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-900">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <h4 class="min-w-0 break-words text-lg font-extrabold text-slate-950 dark:text-white">{{ $localized($plan->name) }}</h4>
                                    @if ($plan->trial_days > 0)
                                        <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">{{ $plan->trial_days }} {{ __('app.billing_ui.trial_days') }}</span>
                                    @endif
                                </div>
                                @php $planDescription = $localized($plan->description); @endphp
                                @if ($planDescription !== '—')
                                    <p class="mt-2 min-h-10 text-sm leading-5 text-slate-500">{{ $planDescription }}</p>
                                @endif
                                <div class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
                                    <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                        <span class="text-3xl font-extrabold tracking-tight tabular-nums text-slate-950 dark:text-white">{{ number_format($plan->price_minor / 100, 2) }}</span>
                                        <span class="text-sm font-semibold text-slate-500">{{ $plan->currency }} / {{ $billingPeriodLabels[$plan->billing_period->value] ?? str($plan->billing_period->value)->replace('_', ' ')->title() }}</span>
                                    </p>
                                    <p class="mt-3 flex items-center gap-2 text-xs font-semibold text-slate-500">
                                        <svg class="h-4 w-4 shrink-0 text-brand-indigo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m16 0v-2a4 4 0 0 0-3-3.87M14 3.13a4 4 0 0 1 0 7.75M10 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"/></svg>
                                        <span>{{ number_format($plan->included_customer_limit) }} {{ __('app.billing_ui.customers') }} {{ __('app.billing_ui.included') }}</span>
                                    </p>
                                </div>
                            </div>
                            @can('subscription.manage')
                                <form method="POST" action="{{ route('billing.subscribe', ['tenant' => $tenant->slug, 'plan' => $plan]) }}" class="mt-5">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-4 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2">{{ __('app.billing_ui.select_plan') }}</button>
                                </form>
                            @endcan
                        </article>
                    @empty
                        <div class="md:col-span-2 xl:col-span-3 rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-700">{{ $hasUsedTrial ? __('app.billing_ui.no_eligible_plans') : __('app.billing_ui.no_plans') }}</div>
                    @endforelse
                    </div>
                </section>
            @endif
        @endif
    </div>
@endsection
