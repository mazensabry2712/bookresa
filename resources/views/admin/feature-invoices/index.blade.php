@extends('layouts.admin')

@section('title', __('app.feature_invoice_admin_ui.title').' — BookResa')
@section('heading', __('app.feature_invoice_admin_ui.title'))

@section('content')
<div class="br-payments-page">
    <section class="br-payments-hero" aria-labelledby="br-feature-invoices-title">
        <div class="br-payments-hero__main">
            <span class="br-payments-hero__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M6 3.5h8l4 4V20a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4.5a1 1 0 0 1 1-1Z"/><path stroke-linecap="round" d="M14 3.5v4h4M8 12h8M8 16h8"/></svg>
            </span>
            <div class="br-payments-hero__copy">
                <p class="br-payments-eyebrow">{{ __('app.feature_invoice_admin_ui.eyebrow') }}</p>
                <h2 id="br-feature-invoices-title" class="br-payments-title">{{ __('app.feature_invoice_admin_ui.title') }}</h2>
                <p class="br-payments-description">{{ __('app.feature_invoice_admin_ui.description') }}</p>
            </div>
        </div>
        <div class="br-payments-hero__total">
            <span>{{ __('app.feature_invoice_admin_ui.total') }}</span>
            <strong>{{ number_format($stats['total']) }}</strong>
            <small>{{ __('app.feature_invoice_admin_ui.results') }}</small>
        </div>
    </section>

    <section class="br-payments-stats" aria-label="{{ __('app.feature_invoice_admin_ui.title') }}">
        @foreach ([['total','total','indigo'],['open','open','amber'],['paid','paid','green'],['overdue','overdue','rose']] as [$key,$label,$tone])
            <article class="br-payments-stat br-payments-stat--{{ $tone }}">
                <span class="br-payments-stat__icon" aria-hidden="true">
                    @if ($key === 'paid')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.2 4.2L19 7"/></svg>
                    @elseif ($key === 'open' || $key === 'overdue')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7v5l3.3 2"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/><path stroke-linecap="round" d="M7 9h10M7 13h6"/></svg>
                    @endif
                </span>
                <div><strong>{{ number_format($stats[$key]) }}</strong><span>{{ __('app.feature_invoice_admin_ui.'.$label) }}</span></div>
            </article>
        @endforeach
    </section>

    <section class="br-payments-toolbar" aria-label="{{ __('Search and filters') }}">
        <form method="GET" action="{{ route('admin.feature-invoices.index') }}" class="br-payments-search" role="search">
            <label class="br-payments-search__field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 4.5 4.5"/></svg>
                <span class="sr-only">{{ __('app.feature_invoice_admin_ui.search_placeholder') }}</span>
                <input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="{{ __('app.feature_invoice_admin_ui.search_placeholder') }}" autocomplete="off">
            </label>
            <label class="br-payments-select">
                <span class="sr-only">{{ __('app.feature_invoice_admin_ui.all_statuses') }}</span>
                <select name="status" aria-label="{{ __('app.feature_invoice_admin_ui.all_statuses') }}">
                    <option value="">{{ __('app.feature_invoice_admin_ui.all_statuses') }}</option>
                    @foreach (\App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus::cases() as $statusOption)
                        <option value="{{ $statusOption->value }}" @selected($activeStatus === $statusOption->value)>{{ __('app.feature_invoice_admin_ui.status.'.$statusOption->value) }}</option>
                    @endforeach
                </select>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 10 5 5 5-5"/></svg>
            </label>
            <button type="submit" class="br-payments-search__submit">{{ __('app.feature_invoice_admin_ui.filter') }}</button>
            @if ($search !== '' || $activeStatus !== '')
                <a href="{{ route('admin.feature-invoices.index', request()->query('locale') ? ['locale' => request()->query('locale')] : []) }}" class="br-payments-search__clear">{{ __('app.feature_invoice_admin_ui.clear_filters') }}</a>
            @endif
        </form>
    </section>

    <div class="br-payments-results-heading">
        <div>
            <h3>{{ __('app.feature_invoice_admin_ui.results') }}</h3>
            <p>{{ number_format($invoices->total()) }} · {{ __('app.feature_invoice_admin_ui.total') }}</p>
        </div>
        <span>{{ __('Showing :first–:last of :total', ['first' => $invoices->firstItem() ?? 0, 'last' => $invoices->lastItem() ?? 0, 'total' => $invoices->total()]) }}</span>
    </div>

    @if ($invoices->isNotEmpty())
        <section class="br-payments-grid" aria-label="{{ __('app.feature_invoice_admin_ui.results') }}">
            @foreach ($invoices as $invoice)
                @php
                    $businessName = data_get($invoice->tenant?->profile?->name, app()->getLocale())
                        ?? data_get($invoice->tenant?->profile?->name, 'en')
                        ?? data_get($invoice->tenant?->profile?->name, 'ar')
                        ?? $invoice->tenant?->slug
                        ?? __('Workspace unavailable');
                    $statusValue = $invoice->status->value;
                    $statusClass = match ($statusValue) {
                        'paid' => 'is-paid',
                        'open' => 'is-pending',
                        'refunded' => 'is-refunded',
                        'void', 'uncollectible' => 'is-neutral',
                        default => 'is-neutral',
                    };
                    $isOverdue = $invoice->status === \App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus::Open
                        && $invoice->due_at !== null
                        && $invoice->due_at->isPast();
                @endphp
                <article class="br-payments-card">
                    <div class="br-payments-card__top">
                        <div class="br-payments-business">
                            <span class="br-payments-business__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) $businessName), 0, 1)) }}</span>
                            <div class="br-payments-business__copy">
                                <h4>{{ $businessName }}</h4>
                                <span class="br-payments-business__slug">{{ $invoice->tenant?->slug ?? __('Workspace unavailable') }}</span>
                                @if ($invoice->tenant?->profile?->email)
                                    <span class="br-payments-business__email">{{ $invoice->tenant->profile->email }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="br-payments-badges">
                            <span class="br-payments-badge {{ $statusClass }}">{{ __('app.feature_invoice_admin_ui.status.'.$statusValue) }}</span>
                            @if ($isOverdue)
                                <span class="br-payments-flow is-failed">{{ __('app.feature_invoice_admin_ui.overdue_notice') }}</span>
                            @endif
                        </div>
                    </div>

                    <div class="br-payments-amount">
                        <div>
                            <span>{{ __('app.feature_invoice_admin_ui.invoice_number') }}</span>
                            <strong class="br-payments-mono">{{ $invoice->invoice_number }}</strong>
                            <small class="br-payments-mono">{{ $invoice->reference }}</small>
                        </div>
                        <div>
                            <span>{{ __('app.feature_invoice_admin_ui.amount') }}</span>
                            <strong>{{ number_format((int) $invoice->total_minor / 100, 2) }} <small>{{ $invoice->currency }}</small></strong>
                            @if ((int) $invoice->refunded_minor > 0)
                                <small>{{ __('app.feature_invoice_admin_ui.refunded_amount') }}: {{ number_format((int) $invoice->refunded_minor / 100, 2) }} {{ $invoice->currency }}</small>
                            @endif
                        </div>
                    </div>

                    <dl class="br-payments-details">
                        <div>
                            <dt>{{ __('app.feature_invoice_admin_ui.period') }}</dt>
                            <dd>{{ $invoice->period_start?->locale(app()->getLocale())->translatedFormat('d M Y') ?? '—' }} — {{ $invoice->period_end?->locale(app()->getLocale())->translatedFormat('d M Y') ?? '—' }}</dd>
                        </div>
                        <div><dt>{{ __('app.feature_invoice_admin_ui.issued') }}</dt><dd>{{ $invoice->issued_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</dd></div>
                        <div><dt>{{ __('app.feature_invoice_admin_ui.due') }}</dt><dd>{{ $invoice->due_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</dd></div>
                        <div><dt>{{ __('app.feature_invoice_admin_ui.paid_at') }}</dt><dd>{{ $invoice->paid_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</dd></div>
                    </dl>

                    <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <p class="text-xs font-bold text-slate-500 dark:text-slate-400">{{ __('app.feature_invoice_admin_ui.features') }}</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @forelse ($invoice->lines as $line)
                                <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                    {{ data_get($line->module_name, app()->getLocale()) ?? data_get($line->module_name, 'en') ?? $line->module_key }}
                                </span>
                            @empty
                                <span class="text-xs text-slate-400">—</span>
                            @endforelse
                        </div>
                    </div>

                    <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <p class="text-xs font-bold text-slate-500 dark:text-slate-400">{{ __('app.feature_invoice_admin_ui.payment_attempts') }}</p>
                        @if ($invoice->payments->isNotEmpty())
                            <div class="mt-2 space-y-2">
                                @foreach ($invoice->payments as $payment)
                                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 px-3 py-2 dark:bg-slate-900/60">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.payments.show', $payment->getKey()) }}" class="break-all text-xs font-bold text-brand-indigo hover:underline">
                                                {{ $payment->reference }}
                                            </a>
                                            <p class="mt-0.5 text-[11px] text-slate-500">
                                                {{ str($payment->provider)->headline()->toString() }}
                                                @if ($payment->paid_at)
                                                    · {{ $payment->paid_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                                                @endif
                                            </p>
                                        </div>
                                        <span class="br-payments-badge {{ $payment->status->value === 'paid' ? 'is-paid' : ($payment->status->value === 'refunded' ? 'is-refunded' : 'is-pending') }}">
                                            {{ __('app.billing_ui.payment_'.$payment->status->value) }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="mt-2 text-xs text-slate-400">{{ __('app.feature_invoice_admin_ui.no_payment_attempts') }}</p>
                        @endif
                    </div>
                </article>
            @endforeach
        </section>
        @if ($invoices->hasPages())
            <nav class="br-payments-pagination" aria-label="{{ __('Pagination') }}">{{ $invoices->links() }}</nav>
        @endif
    @else
        <section class="br-payments-empty">
            <span class="br-payments-empty__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/><path stroke-linecap="round" d="M7 9h10M7 13h6"/></svg></span>
            <h3>{{ __('app.feature_invoice_admin_ui.no_results_title') }}</h3>
            <p>{{ __('app.feature_invoice_admin_ui.no_results_help') }}</p>
            @if ($search !== '' || $activeStatus !== '')
                <a href="{{ route('admin.feature-invoices.index', request()->query('locale') ? ['locale' => request()->query('locale')] : []) }}" class="br-payments-empty__clear">{{ __('app.feature_invoice_admin_ui.clear_filters') }}</a>
            @endif
        </section>
    @endif
</div>
@endsection
