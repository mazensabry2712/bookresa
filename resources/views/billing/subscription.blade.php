@extends('layouts.dashboard')

@section('title', __('app.module_ui.legacy_history_title').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.module_ui.legacy_history_title'))

@section('content')
    @php
        $workspaceTimezone = (string) data_get($tenant->profile, 'timezone', config('app.timezone', 'UTC'));

        $localized = static fn (?array $values): string => (string) (
            data_get($values, app()->getLocale())
            ?? data_get($values, 'en')
            ?? data_get($values, 'ar')
            ?? '—'
        );

        $formatBillingDate = static fn ($date): string => $date?->setTimezone($workspaceTimezone)
            ->locale(app()->getLocale())
            ->translatedFormat('d M Y, H:i') ?? '—';

        $subscriptionStatusLabels = [
            'trial' => __('app.billing_ui.trial'),
            'active' => __('app.billing_ui.active'),
            'expired' => __('app.billing_ui.expired'),
            'suspended' => __('app.billing_ui.suspended'),
            'cancelled' => __('app.billing_ui.cancelled'),
        ];

        $subscriptionStatusClasses = [
            'trial' => 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900 dark:bg-indigo-950/30 dark:text-indigo-300',
            'active' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300',
            'expired' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200',
            'suspended' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300',
            'cancelled' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        ];

        $paymentStatusLabels = [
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
            'expired' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        ];

        $billingPeriodLabels = [
            'monthly' => __('app.billing_ui.period_monthly'),
            '3_months' => __('app.billing_ui.period_three_months'),
            '6_months' => __('app.billing_ui.period_six_months'),
            'yearly' => __('app.billing_ui.period_yearly'),
        ];
    @endphp

    <div class="space-y-6">
        <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-slate-950 via-slate-900 to-indigo-950 p-5 text-white shadow-xl shadow-slate-950/10 sm:p-7">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="max-w-2xl">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-indigo-200/80">{{ __('app.module_ui.feature_billing_overview') }}</p>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('app.module_ui.legacy_history_title') }}</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-300">{{ __('app.module_ui.legacy_history_help') }}</p>
                </div>
                <a href="{{ route('business.modules.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-12 shrink-0 items-center justify-center rounded-xl bg-white px-5 py-3 text-sm font-extrabold text-slate-950 shadow-sm transition hover:-translate-y-px hover:bg-indigo-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-slate-950">
                    {{ __('app.module_ui.legacy_manage_features') }}
                </a>
            </div>
        </section>

        <div class="rounded-2xl border border-indigo-200 bg-indigo-50/80 px-4 py-3 text-sm leading-6 text-indigo-950 dark:border-indigo-900/60 dark:bg-indigo-950/30 dark:text-indigo-100" role="status">
            {{ __('app.module_ui.legacy_history_notice') }}
        </div>

        @if ($subscription?->status?->value === 'trial' || ! (bool) data_get($tenant->settings, 'onboarding.completed', false))
            @php
                $trialName = data_get($subscription?->pricing_snapshot, 'name.'.app()->getLocale())
                    ?? data_get($subscription?->pricing_snapshot, 'name.en')
                    ?? '14-Day Free Trial';
                $trialDays = (int) data_get($subscription?->pricing_snapshot, 'trial_days', 14);
            @endphp
            <section class="br-panel border border-emerald-200 bg-emerald-50/70 p-5 dark:border-emerald-900/60 dark:bg-emerald-950/20 sm:p-6" aria-labelledby="workspace-trial-title">
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-emerald-700 dark:text-emerald-300">{{ __('app.module_ui.trial_banner_eyebrow') }}</p>
                <h3 id="workspace-trial-title" class="mt-2 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.trial_banner_title') }}</h3>
                <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('app.module_ui.trial_banner_help') }}</p>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <span class="rounded-full bg-white px-3 py-1.5 text-xs font-bold text-emerald-800 dark:bg-slate-900 dark:text-emerald-200">{{ $trialName }}</span>
                    <span class="rounded-full bg-white px-3 py-1.5 text-xs font-bold text-emerald-800 dark:bg-slate-900 dark:text-emerald-200">{{ $trialDays }} {{ __('app.module_ui.trial_days_label') }}</span>
                </div>
                <p class="mt-3 text-xs font-semibold text-emerald-800 dark:text-emerald-200">{{ __('app.module_ui.trial_banner_payment_help') }}</p>
                @if ($subscription?->end_at)
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ __('app.module_ui.trial_ends_on', ['date' => $formatBillingDate($subscription->end_at)]) }}</p>
                @endif
            </section>
        @endif

        @if ($usageSummary)
            <section class="br-panel p-5 sm:p-6">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.module_ui.legacy_usage_snapshot') }}</p>
                        <h3 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white">
                            {{ number_format($usageSummary->uniqueCustomerCount) }}
                            <span class="text-base font-semibold text-slate-400">/ {{ number_format($usageSummary->includedCustomerLimit) }} {{ __('app.billing_ui.customers') }}</span>
                        </h3>
                        <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.billing_ui.usage_meter_note') }}</p>
                    </div>
                    <span class="text-xs font-semibold text-slate-400">{{ $subscription?->end_at ? $formatBillingDate($subscription->end_at) : '—' }}</span>
                </div>
                @if ($usagePeriods->isNotEmpty())
                    <div class="mt-5 divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($usagePeriods as $period)
                            <div class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $formatBillingDate($period->period_start) }} — {{ $formatBillingDate($period->period_end) }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ number_format($period->unique_customer_count) }} {{ __('app.billing_ui.customers') }} · {{ number_format($period->additional_customer_count) }} {{ __('app.billing_ui.additional') }}</p>
                                </div>
                                <p class="text-sm font-bold tabular-nums">{{ number_format($period->total_charge_minor / 100, 2) }} {{ $period->currency }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        <section class="br-panel overflow-hidden">
            <div class="flex flex-col gap-1 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.module_ui.legacy_subscription_records') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('app.module_ui.legacy_history_help') }}</p>
                </div>
                <span class="text-xs font-semibold text-slate-400">{{ number_format($legacySubscriptions->count()) }}</span>
            </div>
            <div class="divide-y divide-slate-200 dark:divide-slate-800">
                @forelse ($legacySubscriptions as $history)
                    @php
                        $status = $history->status->value;
                        $snapshotName = data_get($history->pricing_snapshot, 'name.'.app()->getLocale())
                            ?? data_get($history->pricing_snapshot, 'name.en')
                            ?? $localized($history->plan?->name);
                        $periodLabel = $billingPeriodLabels[$history->billing_period->value] ?? str($history->billing_period->value)->replace('_', ' ')->title();
                    @endphp
                    <article class="grid gap-4 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h4 class="text-sm font-extrabold text-slate-950 dark:text-white">{{ $snapshotName }}</h4>
                                <span class="inline-flex rounded-full border px-2.5 py-1 text-[11px] font-bold {{ $subscriptionStatusClasses[$status] ?? $subscriptionStatusClasses['expired'] }}">
                                    {{ $subscriptionStatusLabels[$status] ?? str($status)->headline() }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs leading-5 text-slate-500">
                                {{ __('app.module_ui.legacy_subscription_period') }}:
                                {{ $formatBillingDate($history->start_at) }} — {{ $formatBillingDate($history->end_at) }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">{{ $periodLabel }}</p>
                        </div>
                        <div class="text-start sm:text-end">
                            <p class="text-[11px] font-semibold text-slate-400">{{ __('app.module_ui.legacy_subscription_amount') }}</p>
                            <p class="mt-0.5 whitespace-nowrap text-base font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($history->price_minor / 100, 2) }} {{ $history->currency }}</p>
                        </div>
                    </article>
                @empty
                    <div class="px-5 py-12 text-center text-sm text-slate-500">{{ __('app.module_ui.legacy_subscription_empty') }}</div>
                @endforelse
            </div>
        </section>

        <section class="br-panel overflow-hidden">
            <div class="flex flex-col gap-1 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.module_ui.legacy_payment_history') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('app.billing_ui.payment_history_help') }}</p>
                </div>
                <span class="text-xs font-semibold text-slate-400">{{ number_format($payments->count()) }}</span>
            </div>
            <div class="divide-y divide-slate-200 dark:divide-slate-800">
                @forelse ($payments as $payment)
                    @php
                        $paymentStatus = $payment->status->value;
                        $paymentDate = $payment->paid_at ?? $payment->created_at;
                        $method = $payment->method
                            ? str($payment->method)->headline()
                            : str($payment->provider)->headline();
                    @endphp
                    <article class="grid min-w-0 gap-3 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                        <div class="min-w-0">
                            <p class="break-all font-mono text-xs font-bold text-slate-700 dark:text-slate-200">{{ $payment->reference }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                                <span>{{ str($payment->provider)->headline() }}</span>
                                <span>{{ $method }}</span>
                                <span>{{ $formatBillingDate($paymentDate) }}</span>
                            </div>
                        </div>
                        <div class="flex min-w-0 flex-wrap items-center justify-between gap-3 sm:justify-end">
                            <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-bold {{ $paymentStatusClasses[$paymentStatus] ?? $paymentStatusClasses['pending'] }}">
                                {{ $paymentStatusLabels[$paymentStatus] ?? str($paymentStatus)->headline() }}
                            </span>
                            <p class="whitespace-nowrap text-sm font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($payment->amount_minor / 100, 2) }} {{ $payment->currency }}</p>
                        </div>
                    </article>
                @empty
                    <div class="px-5 py-12 text-center text-sm text-slate-500">{{ __('app.module_ui.legacy_payment_empty') }}</div>
                @endforelse
            </div>
        </section>
    </div>
@endsection
