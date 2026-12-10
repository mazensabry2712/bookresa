@extends('layouts.admin')

@section('title', __('Payments').' — BookResa')
@section('heading', __('Payments'))

@section('content')
<div class="br-payments-page">
    <section class="br-payments-hero" aria-labelledby="br-payments-title">
        <div class="br-payments-hero__main">
            <span class="br-payments-hero__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="5" width="17" height="14.5" rx="2.3"/><path stroke-linecap="round" d="M3.5 9.5h17M7 15h3m3 0h4"/></svg>
            </span>
            <div class="br-payments-hero__copy">
                <p class="br-payments-eyebrow">{{ __('Platform finance') }}</p>
                <h2 id="br-payments-title" class="br-payments-title">{{ __('Payments') }}</h2>
                <p class="br-payments-description">{{ __('Review payment activity, provider references and transaction outcomes across every workspace.') }}</p>
            </div>
        </div>
        <div class="br-payments-hero__total">
            <span>{{ __('Total payments') }}</span>
            <strong>{{ number_format($stats['total']) }}</strong>
            <small>{{ __('Across all workspaces') }}</small>
        </div>
    </section>

    <section class="br-payments-stats" aria-label="{{ __('Payment overview') }}">
        @foreach ([['total','Total payments','indigo'],['paid','Paid','green'],['pending','Awaiting payment','amber'],['failed','Failed','rose'],['refunded','Refunded','violet'],['cancelled','Cancelled','slate']] as [$key,$label,$tone])
            <article class="br-payments-stat br-payments-stat--{{ $tone }}">
                <span class="br-payments-stat__icon" aria-hidden="true">
                    @if ($key === 'paid')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.2 4.2L19 7"/></svg>
                    @elseif ($key === 'pending')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7v5l3.3 2"/></svg>
                    @elseif ($key === 'failed' || $key === 'cancelled')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="m8 8 8 8m0-8-8 8"/></svg>
                    @elseif ($key === 'refunded')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M5 8h12l-3-3m5 11H7l3 3"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/><path stroke-linecap="round" d="M7 9h10M7 13h6"/></svg>
                    @endif
                </span>
                <div><strong>{{ number_format($stats[$key]) }}</strong><span>{{ __($label) }}</span></div>
            </article>
        @endforeach
    </section>

    <section class="br-payments-toolbar" aria-label="{{ __('Search and filters') }}">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="br-payments-search" role="search">
            <label class="br-payments-search__field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 4.5 4.5"/></svg>
                <span class="sr-only">{{ __('Search payments') }}</span>
                <input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="{{ __('Search by payment reference, provider reference, workspace, email or phone') }}" autocomplete="off">
            </label>
            <label class="br-payments-select">
                <span class="sr-only">{{ __('Filter by status') }}</span>
                <select name="status" aria-label="{{ __('Filter by status') }}">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach (\App\Domain\Payment\Enums\PaymentStatus::cases() as $statusOption)
                        <option value="{{ $statusOption->value }}" @selected($activeStatus === $statusOption->value)>{{ __('platform.statuses.'.$statusOption->value) }}</option>
                    @endforeach
                </select>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 10 5 5 5-5"/></svg>
            </label>
            <label class="br-payments-select">
                <span class="sr-only">{{ __('Filter by provider') }}</span>
                <select name="provider" aria-label="{{ __('Filter by provider') }}">
                    <option value="">{{ __('All providers') }}</option>
                    @foreach ($providers as $providerOption)
                        <option value="{{ $providerOption }}" @selected($activeProvider === $providerOption)>{{ str($providerOption)->headline()->toString() }}</option>
                    @endforeach
                </select>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 10 5 5 5-5"/></svg>
            </label>
            <button type="submit" class="br-payments-search__submit">{{ __('Filter') }}</button>
            @if ($search !== '' || $activeStatus !== '' || $activeProvider !== '')
                <a href="{{ route('admin.payments.index', request()->query('locale') ? ['locale' => request()->query('locale')] : []) }}" class="br-payments-search__clear">{{ __('Clear filters') }}</a>
            @endif
        </form>
    </section>

    @unless ($canManagePayments)
        <div class="br-payments-readonly" role="note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="10" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
            <span>{{ __('Your role can review payment records but cannot verify or refund payments.') }}</span>
        </div>
    @endunless

    <div class="br-payments-results-heading">
        <div>
            <h3>{{ __('Payment activity') }}</h3>
            <p>{{ number_format($payments->total()) }} {{ __('payments in this view') }}
                @if ($search !== '') <span class="br-payments-results-query">· {{ __('Matching') }} “{{ $search }}”</span> @endif
            </p>
        </div>
        <span class="br-payments-page-count">{{ __('Page') }} {{ $payments->currentPage() }} / {{ max(1, $payments->lastPage()) }}</span>
    </div>

    @if ($payments->count() > 0)
        <section class="br-payments-grid" aria-label="{{ __('Payment activity') }}">
            @foreach ($payments as $payment)
                @php
                    $businessName = data_get($payment->tenant?->profile?->name, app()->getLocale())
                        ?? data_get($payment->tenant?->profile?->name, 'en')
                        ?? data_get($payment->tenant?->profile?->name, 'ar')
                        ?? $payment->tenant?->slug
                        ?? __('Workspace unavailable');
                    $statusValue = $payment->status->value;
                    $statusClass = match ($statusValue) {
                        'paid' => 'is-paid',
                        'pending', 'processing' => 'is-pending',
                        'failed' => 'is-failed',
                        'refunded' => 'is-refunded',
                        default => 'is-neutral',
                    };
                    $isSubscriptionPayment = $payment->payable_type === (new \App\Domain\Billing\Models\Subscription())->getMorphClass();
                    $isFeatureInvoicePayment = $payment->payable_type === (new \App\Domain\Billing\Models\WorkspaceFeatureInvoice())->getMorphClass();
                @endphp
                <article class="br-payments-card">
                    <div class="br-payments-card__top">
                        <div class="br-payments-business">
                            <span class="br-payments-business__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) $businessName), 0, 1)) }}</span>
                            <div class="br-payments-business__copy">
                                <h4>{{ $businessName }}</h4>
                                <span class="br-payments-business__slug">{{ $payment->tenant?->slug ?? __('Workspace unavailable') }}</span>
                                @if ($payment->tenant?->profile?->email)
                                    <span class="br-payments-business__email">{{ $payment->tenant->profile->email }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="br-payments-badges">
                            <span class="br-payments-badge {{ $statusClass }}">{{ __('platform.statuses.'.$statusValue) }}</span>
                            @if (data_get($payment->metadata, 'workspace_feature_invoice_settlement_review.status') === 'required')
                                <span class="rounded-full border border-amber-300 bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">{{ app()->isLocale('ar') ? 'مراجعة مالية' : 'Finance review' }}</span>
                            @endif
                            <span class="br-payments-flow {{ $isSubscriptionPayment ? 'is-subscription' : 'is-booking' }}">{{ $isFeatureInvoicePayment ? __('app.feature_invoice_admin_ui.single') : ($isSubscriptionPayment ? __('BookResa subscription') : __('Workspace booking')) }}</span>
                        </div>
                    </div>

                    <div class="br-payments-amount">
                        <div><span>{{ __('Amount') }}</span><strong>{{ number_format((int) $payment->amount_minor / 100, 2) }} <small>{{ $payment->currency }}</small></strong></div>
                        @if ((int) $payment->refunded_amount_minor > 0)
                            <div class="br-payments-refund"><span>{{ __('Refunded') }}</span><strong>{{ number_format((int) $payment->refunded_amount_minor / 100, 2) }} {{ $payment->currency }}</strong></div>
                        @endif
                    </div>

                    <dl class="br-payments-details">
                        <div><dt>{{ __('Payment reference') }}</dt><dd class="br-payments-mono">{{ $payment->reference }}</dd></div>
                        <div><dt>{{ __('Provider') }}</dt><dd>{{ str($payment->provider)->headline()->toString() }}</dd></div>
                        <div><dt>{{ __('Provider reference') }}</dt><dd class="br-payments-mono">{{ $payment->provider_reference ?: '—' }}</dd></div>
                        <div><dt>{{ __('Method') }}</dt><dd>{{ $payment->method ? __('platform.payment_methods.'.$payment->method) : __('Not available') }}</dd></div>
                        <div><dt>{{ __('Created at') }}</dt><dd>{{ $payment->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</dd></div>
                        <div><dt>{{ __('Paid at') }}</dt><dd>{{ $payment->paid_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</dd></div>
                    </dl>

                    <div class="br-payments-card__footer">
                        <span class="br-payments-record">{{ __('Payment') }} #{{ $payment->getKey() }}</span>
                        <a href="{{ route('admin.payments.show', $payment->id) }}" class="br-payments-action">{{ __('Manage payment') }}</a>
                    </div>
                </article>
            @endforeach
        </section>
        @if ($payments->hasPages())
            <nav class="br-payments-pagination" aria-label="{{ __('Pagination') }}">{{ $payments->links() }}</nav>
        @endif
    @else
        <section class="br-payments-empty">
            <span class="br-payments-empty__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/><path stroke-linecap="round" d="M7 9h10M7 13h6"/></svg></span>
            <h3>{{ __('No payments match your filters.') }}</h3>
            <p>{{ __('Try a different reference, workspace, provider or status, or clear filters.') }}</p>
            @if ($search !== '' || $activeStatus !== '' || $activeProvider !== '')
                <a href="{{ route('admin.payments.index', request()->query('locale') ? ['locale' => request()->query('locale')] : []) }}" class="br-payments-empty__clear">{{ __('Clear filters') }}</a>
            @endif
        </section>
    @endif
</div>
@endsection
