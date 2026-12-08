@extends('layouts.admin')

@section('title', __('app.platform_entitlement_ledger_ui.title').' — BookResa')
@section('heading', __('app.platform_entitlement_ledger_ui.title'))

@section('content')
<div class="space-y-6">
    <section class="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-slate-950 via-slate-900 to-indigo-950 p-5 text-white shadow-sm sm:p-7">
        <div class="pointer-events-none absolute -end-16 -top-24 h-72 w-72 rounded-full bg-indigo-400/15 blur-3xl" aria-hidden="true"></div>
        <div class="relative flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-indigo-200/80">{{ __('app.platform_entitlement_ledger_ui.eyebrow') }}</p>
                <h2 class="mt-2 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('app.platform_entitlement_ledger_ui.title') }}</h2>
                <p class="mt-2 max-w-3xl text-sm leading-7 text-slate-300">{{ __('app.platform_entitlement_ledger_ui.description') }}</p>
            </div>
            <div class="shrink-0 rounded-2xl border border-white/15 bg-white/[0.08] px-5 py-4">
                <p class="text-xs font-semibold text-indigo-100/70">{{ __('app.platform_entitlement_ledger_ui.total') }}</p>
                <p class="mt-1 text-3xl font-extrabold tabular-nums">{{ number_format($stats['total']) }}</p>
                <p class="mt-1 text-xs text-indigo-100/70">{{ __('app.platform_entitlement_ledger_ui.all_records') }}</p>
            </div>
        </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" aria-label="{{ __('app.platform_entitlement_ledger_ui.status_overview') }}">
        @foreach (['active', 'scheduled', 'suspended', 'expired', 'revoked'] as $state)
            <article class="rounded-2xl border border-slate-200 bg-white px-4 py-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.platform_entitlement_ledger_ui.state.'.$state) }}</span>
                <p class="mt-2 text-2xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($stats[$state]) }}</p>
            </article>
        @endforeach
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5">
        <form method="GET" action="{{ route('admin.entitlements.index') }}" class="grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(16rem,1.5fr)_minmax(10rem,1fr)_minmax(10rem,1fr)_minmax(10rem,1fr)_auto]">
            <label class="block min-w-0">
                <span class="mb-1.5 block text-xs font-bold text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.search') }}</span>
                <input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="{{ __('app.platform_entitlement_ledger_ui.search_placeholder') }}" class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </label>
            <label class="block min-w-0">
                <span class="mb-1.5 block text-xs font-bold text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.source_filter') }}</span>
                <select name="source" class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <option value="">{{ __('app.platform_entitlement_ledger_ui.all_sources') }}</option>
                    @foreach (\App\Domain\Module\Enums\ModuleEntitlementSource::cases() as $source)
                        <option value="{{ $source->value }}" @selected($activeSource === $source->value)>{{ __('app.platform_entitlement_ledger_ui.source.'.$source->value) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block min-w-0">
                <span class="mb-1.5 block text-xs font-bold text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.state_filter') }}</span>
                <select name="status" class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <option value="">{{ __('app.platform_entitlement_ledger_ui.all_states') }}</option>
                    @foreach (['active', 'scheduled', 'suspended', 'expired', 'revoked'] as $state)
                        <option value="{{ $state }}" @selected($activeStatus === $state)>{{ __('app.platform_entitlement_ledger_ui.state.'.$state) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block min-w-0">
                <span class="mb-1.5 block text-xs font-bold text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.module_filter') }}</span>
                <select name="module" class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <option value="">{{ __('app.platform_entitlement_ledger_ui.all_modules') }}</option>
                    @foreach ($modules as $module)
                        <option value="{{ $module->id }}" @selected($activeModule === (string) $module->id)>{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</option>
                    @endforeach
                </select>
            </label>
            <div class="flex items-end gap-2">
                <button type="submit" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-950 dark:hover:bg-slate-200">{{ __('app.platform_entitlement_ledger_ui.apply_filters') }}</button>
                @if ($search !== '' || $activeSource !== '' || $activeStatus !== '' || $activeModule !== '')
                    <a href="{{ route('admin.entitlements.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">{{ __('app.platform_entitlement_ledger_ui.clear') }}</a>
                @endif
            </div>
        </form>
    </section>

    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h3 class="text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.platform_entitlement_ledger_ui.records_title') }}</h3>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('app.platform_entitlement_ledger_ui.records_help') }}</p>
        </div>
        <p class="text-xs font-semibold tabular-nums text-slate-500 dark:text-slate-400">{{ __('app.platform_entitlement_ledger_ui.record_count', ['count' => number_format($entitlements->total())]) }}</p>
    </div>

    @if ($entitlements->isNotEmpty())
        <section class="space-y-3" aria-label="{{ __('app.platform_entitlement_ledger_ui.records_title') }}">
            @foreach ($entitlements as $entitlement)
                @php
                    $state = $stateFor($entitlement);
                    $workspaceName = data_get($entitlement->tenant?->profile?->name, app()->getLocale())
                        ?? data_get($entitlement->tenant?->profile?->name, 'en')
                        ?? data_get($entitlement->tenant?->profile?->name, 'ar')
                        ?? $entitlement->tenant?->slug
                        ?? __('app.platform_entitlement_ledger_ui.workspace_unavailable');
                    $stateClasses = match ($state) {
                        'active' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200',
                        'scheduled' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200',
                        'suspended' => 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200',
                        'expired' => 'border-orange-200 bg-orange-50 text-orange-800 dark:border-orange-900/60 dark:bg-orange-950/30 dark:text-orange-200',
                        'revoked' => 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200',
                        default => 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200',
                    };
                @endphp
                <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5">
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h4 class="text-base font-extrabold text-slate-950 dark:text-white">{{ data_get($entitlement->module?->name, app()->getLocale()) ?? data_get($entitlement->module?->name, 'en') ?? $entitlement->module?->key ?? __('app.platform_entitlement_ledger_ui.unknown_module') }}</h4>
                                <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-bold {{ $stateClasses }}">{{ __('app.platform_entitlement_ledger_ui.state.'.$state) }}</span>
                                <span class="inline-flex items-center rounded-full bg-indigo-50 px-2.5 py-1 text-[10px] font-bold text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300">{{ __('app.platform_entitlement_ledger_ui.source.'.$entitlement->source->value) }}</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $entitlement->module?->key ?? '—' }} · {{ __('app.platform_entitlement_ledger_ui.reference') }}: <span class="break-all font-mono">{{ $entitlement->reference }}</span></p>

                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ __('app.platform_entitlement_ledger_ui.workspace') }}:</span>
                                @if ($entitlement->tenant && !$entitlement->tenant->trashed())
                                    <a href="{{ route('admin.businesses.modules.index', $entitlement->tenant) }}" class="font-bold text-brand-indigo hover:underline">{{ $workspaceName }}</a>
                                @else
                                    <span class="font-bold text-slate-700 dark:text-slate-300">{{ $workspaceName }}</span>
                                @endif
                                <span class="text-xs text-slate-500">{{ $entitlement->tenant?->slug }}</span>
                            </div>

                            @if (filled($entitlement->reason))
                                <p class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $entitlement->reason }}</p>
                            @endif

                            <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                                <span>{{ __('app.platform_entitlement_ledger_ui.created_by') }}: {{ $entitlement->createdBy?->name ?? '—' }}</span>
                                <span>{{ __('app.platform_entitlement_ledger_ui.starts_at') }}: {{ $entitlement->starts_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</span>
                                <span>{{ __('app.platform_entitlement_ledger_ui.ends_at') }}: {{ $entitlement->ends_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? __('app.platform_entitlement_ledger_ui.no_expiry') }}</span>
                                @if ($entitlement->revoked_at)
                                    <span>{{ __('app.platform_entitlement_ledger_ui.revoked_by') }}: {{ $entitlement->revokedBy?->name ?? '—' }}</span>
                                    <span>{{ __('app.platform_entitlement_ledger_ui.revoked_at') }}: {{ $entitlement->revoked_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</span>
                                @endif
                                <span>{{ __('app.platform_entitlement_ledger_ui.created_at') }}: {{ $entitlement->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</span>
                            </div>

                            @if ($entitlement->amount_minor !== null)
                                <p class="mt-3 inline-flex items-center rounded-lg bg-slate-50 px-3 py-2 text-xs font-bold text-slate-700 dark:bg-slate-950 dark:text-slate-200">
                                    {{ number_format($entitlement->amount_minor / 100, 2) }} {{ $entitlement->currency }}
                                    @if ($entitlement->billing_period)
                                        · {{ __('app.platform_entitlement_ledger_ui.billing_period.'.$entitlement->billing_period) }}
                                    @endif
                                </p>
                            @endif

                            @if ($canViewFinance)
                                @php($financial = $financialRecords->get($entitlement->getKey()))
                                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50/80 p-3 dark:border-slate-700 dark:bg-slate-950/50">
                                    <p class="text-[11px] font-extrabold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('app.platform_entitlement_ledger_ui.financial_trace') }}</p>
                                    @if ($financial && $financial['kind'] === 'feature_invoice')
                                        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
                                            <span class="font-semibold text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.invoice') }}:</span>
                                            <a href="{{ route('admin.feature-invoices.index', ['search' => $financial['invoice']->invoice_number]) }}" class="font-bold text-brand-indigo hover:underline">{{ $financial['invoice']->invoice_number }}</a>
                                            <span class="text-slate-500">{{ __('app.platform_entitlement_ledger_ui.invoice_status') }}: {{ __('platform.statuses.'.$financial['invoice']->status->value) }}</span>
                                            <span class="font-bold text-slate-700 dark:text-slate-200">{{ number_format($financial['invoice']->total_minor / 100, 2) }} {{ $financial['invoice']->currency }}</span>
                                            @if ($financial['invoice']->refunded_minor > 0)
                                                <span class="text-rose-700 dark:text-rose-300">{{ __('app.platform_entitlement_ledger_ui.refunded') }}: {{ number_format($financial['invoice']->refunded_minor / 100, 2) }} {{ $financial['invoice']->currency }}</span>
                                            @endif
                                        </div>
                                    @elseif ($financial && $financial['kind'] === 'module_purchase')
                                        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
                                            <span class="font-semibold text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.legacy_purchase') }}:</span>
                                            <span class="font-mono font-bold text-slate-700 dark:text-slate-200">{{ $financial['purchase']->reference }}</span>
                                            <span class="text-slate-500">{{ __('app.platform_entitlement_ledger_ui.purchase_status') }}: {{ __('platform.statuses.'.$financial['purchase']->status->value) }}</span>
                                            <span class="font-bold text-slate-700 dark:text-slate-200">{{ number_format($financial['purchase']->amount_minor / 100, 2) }} {{ $financial['purchase']->currency }}</span>
                                        </div>
                                    @elseif ($financial && $financial['kind'] === 'trial_selection')
                                        <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.trial_billing_pending') }}</p>
                                    @elseif ($entitlement->source->value === 'free_catalog')
                                        <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.no_charge_free') }}</p>
                                    @elseif ($entitlement->source->value === 'admin_grant')
                                        <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.no_charge_admin') }}</p>
                                    @elseif ($entitlement->source->value === 'trial_addon')
                                        <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">{{ __('app.platform_entitlement_ledger_ui.trial_billing_pending') }}</p>
                                    @else
                                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ __('app.platform_entitlement_ledger_ui.no_financial_link') }}</p>
                                    @endif

                                    @if ($financial && $financial['selection'])
                                        <div class="mt-3 rounded-lg border border-slate-200 bg-white/70 p-3 dark:border-slate-700 dark:bg-slate-900/60">
                                            <p class="text-[11px] font-extrabold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('app.platform_entitlement_ledger_ui.selection_history') }}</p>
                                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                                                <span>{{ __('app.platform_entitlement_ledger_ui.selection_reference') }}: <span class="font-mono font-semibold">{{ $financial['selection']->reference }}</span></span>
                                                <span>{{ __('app.platform_entitlement_ledger_ui.selection_status') }}: {{ __('platform.statuses.'.$financial['selection']->status->value) }}</span>
                                                <span>{{ __('app.platform_entitlement_ledger_ui.selected_by') }}: {{ $financial['selection']->selectedBy?->name ?? '—' }}</span>
                                                <span>{{ __('app.platform_entitlement_ledger_ui.selected_at') }}: {{ $financial['selection']->selected_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</span>
                                                @if ($financial['selection']->activated_at)
                                                    <span>{{ __('app.platform_entitlement_ledger_ui.activated_at') }}: {{ $financial['selection']->activated_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</span>
                                                @endif
                                                @if ($financial['selection']->current_period_start || $financial['selection']->current_period_end)
                                                    <span>{{ __('app.platform_entitlement_ledger_ui.service_period') }}: {{ $financial['selection']->current_period_start?->locale(app()->getLocale())->translatedFormat('d M Y') ?? '—' }} — {{ $financial['selection']->current_period_end?->locale(app()->getLocale())->translatedFormat('d M Y') ?? '—' }}</span>
                                                @endif
                                                @if ($financial['selection']->cancel_at_period_end)
                                                    <span class="font-semibold text-amber-700 dark:text-amber-300">{{ __('app.platform_entitlement_ledger_ui.cancel_at_period_end') }}</span>
                                                @endif
                                                @if ($financial['selection']->cancellation_requested_at)
                                                    <span>{{ __('app.platform_entitlement_ledger_ui.cancellation_requested_at') }}: {{ $financial['selection']->cancellation_requested_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</span>
                                                @endif
                                                @if ($financial['selection']->cancelled_at)
                                                    <span>{{ __('app.platform_entitlement_ledger_ui.cancelled_at') }}: {{ $financial['selection']->cancelled_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    @endif

                                    @if ($financial && $financial['payments']->isNotEmpty())
                                        <div class="mt-3 space-y-2 border-t border-slate-200 pt-3 dark:border-slate-700">
                                            <p class="text-[11px] font-extrabold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                                {{ __('app.platform_entitlement_ledger_ui.payment_attempts') }} ({{ number_format($financial['payments']->count()) }})
                                            </p>
                                            @foreach ($financial['payments'] as $attempt)
                                                <div class="flex flex-col gap-2 rounded-lg border border-slate-200 bg-white/70 p-3 dark:border-slate-700 dark:bg-slate-900/60 sm:flex-row sm:items-center sm:justify-between">
                                                    <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                                        <a href="{{ route('admin.payments.show', $attempt->getKey()) }}" class="break-all font-bold text-brand-indigo hover:underline">{{ $attempt->reference }}</a>
                                                        <span class="rounded-full bg-slate-100 px-2 py-1 font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ __('platform.statuses.'.$attempt->status->value) }}</span>
                                                        <span class="text-slate-500">{{ strtoupper($attempt->provider) }}</span>
                                                        @if ($financial['payment'] && (int) $financial['payment']->getKey() === (int) $attempt->getKey())
                                                            <span class="rounded-full bg-emerald-50 px-2 py-1 font-bold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">{{ __('app.platform_entitlement_ledger_ui.fulfillment_payment') }}</span>
                                                        @endif
                                                    </div>
                                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                                                        <span class="font-bold text-slate-700 dark:text-slate-200">{{ number_format($attempt->amount_minor / 100, 2) }} {{ $attempt->currency }}</span>
                                                        @if ($attempt->refunded_amount_minor > 0)
                                                            <span>{{ __('app.platform_entitlement_ledger_ui.refunded') }}: {{ number_format($attempt->refunded_amount_minor / 100, 2) }} {{ $attempt->currency }}</span>
                                                        @endif
                                                        <span>{{ $attempt->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</span>
                                                        @if ($attempt->paid_at)
                                                            <span>{{ __('app.platform_entitlement_ledger_ui.paid_at') }}: {{ $attempt->paid_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @elseif ($financial && in_array($financial['kind'], ['feature_invoice', 'module_purchase'], true))
                                        <p class="mt-3 border-t border-slate-200 pt-3 text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400">{{ __('app.platform_entitlement_ledger_ui.no_payment_attempts') }}</p>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </section>

        @if ($entitlements->hasPages())
            <nav class="flex justify-center" aria-label="{{ __('Pagination') }}">{{ $entitlements->links() }}</nav>
        @endif
    @else
        <section class="rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ __('app.platform_entitlement_ledger_ui.empty_title') }}</h3>
            <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ __('app.platform_entitlement_ledger_ui.empty_help') }}</p>
        </section>
    @endif
</div>
@endsection
