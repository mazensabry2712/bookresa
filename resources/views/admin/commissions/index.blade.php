@extends('layouts.admin')

@section('title', __('Booking commissions & settlements').' — BookResa')
@section('heading', __('Booking commissions & settlements'))

@section('content')
<div class="br-commissions-page">
    <section class="br-commissions-hero" aria-labelledby="br-commissions-title">
        <div class="br-commissions-hero__main">
            <span class="br-commissions-hero__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 7.5h16M6.5 4h11A2.5 2.5 0 0 1 20 6.5v11a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 17.5v-11A2.5 2.5 0 0 1 6.5 4Z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h3m-3 3.5h8m-2-7 1.5 1.5L17 8.5"/>
                </svg>
            </span>
            <div class="br-commissions-hero__copy">
                <p class="br-commissions-eyebrow">{{ __('Finance operations') }}</p>
                <h2 id="br-commissions-title" class="br-commissions-title">{{ __('Booking commissions & settlements') }}</h2>
                <p class="br-commissions-description">{{ __('Review online booking commissions, cash receivables, workspace balances and manually confirmed payouts from one finance workspace.') }}</p>
            </div>
        </div>
        <div class="br-commissions-hero__aside">
            <span class="br-commissions-live">
                <span aria-hidden="true"></span>
                {{ __('Finance management') }}
            </span>
            <p>{{ __('Currency-aware ledger') }}</p>
            <small>{{ __('Online and cash records stay separate') }}</small>
        </div>
    </section>

    <section class="br-commissions-stats" aria-label="{{ __('Commission overview') }}">
        <article class="br-commission-stat br-commission-stat--indigo">
            <span class="br-commission-stat__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6.5h16v13H4zM7 3.5h10M8 10h8m-8 4h5"/></svg>
            </span>
            <div><strong>{{ number_format($stats['commission_records']) }}</strong><span>{{ __('Online commission entries') }}</span></div>
        </article>
        <article class="br-commission-stat br-commission-stat--green">
            <span class="br-commission-stat__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.2 4.2L19 7"/></svg>
            </span>
            <div><strong>{{ number_format($stats['paid_payouts']) }}</strong><span>{{ __('Paid payouts') }}</span></div>
        </article>
        <article class="br-commission-stat br-commission-stat--amber">
            <span class="br-commission-stat__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7v5l3.3 2"/></svg>
            </span>
            <div><strong>{{ number_format($stats['pending_payouts']) }}</strong><span>{{ __('Pending payouts') }}</span></div>
        </article>
        <article class="br-commission-stat br-commission-stat--rose">
            <span class="br-commission-stat__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16v12H4zM8 4v6m8-6v6M8 14h8"/></svg>
            </span>
            <div><strong>{{ number_format($stats['cash_receivables']) }}</strong><span>{{ __('Cash commission receivables') }}</span></div>
        </article>
    </section>

    <section class="br-commission-currency-section" aria-labelledby="br-commission-currency-title">
        <div class="br-commission-section-heading">
            <div>
                <p class="br-commission-section-eyebrow">{{ __('Financial summary') }}</p>
                <h2 id="br-commission-currency-title">{{ __('Currency breakdown') }}</h2>
                <p>{{ __('Amounts are never added across different currencies.') }}</p>
            </div>
        </div>
        <div class="br-commission-currency-grid">
            @forelse ($currencySummaries as $summary)
                <article class="br-commission-currency-card">
                    <div class="br-commission-currency-card__head">
                        <span>{{ __('Currency') }}</span>
                        <strong>{{ $summary['currency'] }}</strong>
                    </div>
                    <div class="br-commission-currency-card__values">
                        <div>
                            <span>{{ __('Online commission total') }}</span>
                            <strong>{{ number_format($summary['commission_minor'] / 100, 2) }} <small>{{ $summary['currency'] }}</small></strong>
                            <em>{{ number_format($summary['commission_count']) }} {{ __('records') }}</em>
                        </div>
                        <div>
                            <span>{{ __('Workspace payouts paid') }}</span>
                            <strong>{{ number_format($summary['paid_out_minor'] / 100, 2) }} <small>{{ $summary['currency'] }}</small></strong>
                            <em>{{ number_format($summary['paid_out_count']) }} {{ __('transfers') }}</em>
                        </div>
                    </div>
                </article>
            @empty
                <div class="br-commission-empty br-commission-empty--compact">
                    <span class="br-commission-empty__icon" aria-hidden="true">—</span>
                    <p>{{ __('No currency totals yet.') }}</p>
                </div>
            @endforelse
        </div>
    </section>

    <section class="br-commission-section" aria-labelledby="br-commission-balances-title">
        <div class="br-commission-section-heading">
            <div>
                <p class="br-commission-section-eyebrow">{{ __('Workspace settlement') }}</p>
                <h2 id="br-commission-balances-title">{{ __('Workspace balances') }}</h2>
                <p>{{ __('Workspace net and available balances are calculated after BookResa commission and refunds, but before provider processing and payout fees.') }}</p>
            </div>
            <span class="br-commission-count">{{ number_format($balances->count()) }} {{ __('balances') }}</span>
        </div>

        <div class="br-commission-balance-grid">
            @forelse ($balances as $balance)
                <article class="br-commission-balance-card">
                    <div class="br-commission-balance-card__head">
                        <div class="br-commission-workspace">
                            <span class="br-commission-workspace__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($balance['tenant_name'], 0, 1)) }}</span>
                            <div>
                                <h3>{{ $balance['tenant_name'] }}</h3>
                                <p>{{ $balance['slug'] !== '' ? $balance['slug'] : __('Workspace ID').' #'.$balance['tenant_id'] }}</p>
                            </div>
                        </div>
                        <span class="br-commission-currency-pill">{{ $balance['currency'] }}</span>
                    </div>

                    <div class="br-commission-available {{ $balance['available_minor'] < 0 ? 'is-negative' : '' }}">
                        <span>{{ $balance['available_minor'] < 0 ? __('Recovery due') : __('Available to pay out') }}</span>
                        <strong>{{ number_format($balance['available_minor'] / 100, 2) }} <small>{{ $balance['currency'] }}</small></strong>
                    </div>

                    <div class="br-commission-balance-metrics">
                        <div><span>{{ __('Commission earned') }}</span><strong>{{ number_format($balance['commission_minor'] / 100, 2) }}</strong></div>
                        <div><span>{{ __('Workspace net') }}</span><strong>{{ number_format($balance['workspace_net_minor'] / 100, 2) }}</strong></div>
                        <div><span>{{ __('Reserved') }}</span><strong>{{ number_format($balance['reserved_minor'] / 100, 2) }}</strong></div>
                    </div>

                    @if ($balance['available_minor'] > 0)
                        <details class="br-commission-details">
                            <summary>{{ __('Reserve workspace payout') }}</summary>
                            <form method="POST" action="{{ route('admin.commissions.payouts.store') }}" class="br-commission-form">
                                @csrf
                                <input type="hidden" name="tenant_id" value="{{ $balance['tenant_id'] }}">
                                <input type="hidden" name="currency" value="{{ $balance['currency'] }}">
                                <label>
                                    <span>{{ __('Amount to reserve') }} ({{ $balance['currency'] }})</span>
                                    <input name="amount" type="number" min="0.01" max="{{ number_format($balance['available_minor'] / 100, 2, '.', '') }}" step="0.01" required inputmode="decimal">
                                </label>
                                <label>
                                    <span>{{ __('Payout method / destination') }}</span>
                                    <input name="payout_method" maxlength="80" placeholder="{{ __('Bank transfer, wallet or other destination') }}">
                                </label>
                                <label>
                                    <span>{{ __('Notes') }}</span>
                                    <input name="notes" maxlength="2000" placeholder="{{ __('Optional internal note') }}">
                                </label>
                                <p class="br-commission-form__hint">{{ __('Reserving an amount reduces the available balance. It does not initiate a transfer.') }}</p>
                                <button type="submit" class="br-commission-button br-commission-button--primary">{{ __('Reserve payout') }}</button>
                            </form>
                        </details>
                    @else
                        <p class="br-commission-balance-card__locked">{{ __('No amount is currently available to reserve.') }}</p>
                    @endif
                </article>
            @empty
                <div class="br-commission-empty">
                    <span class="br-commission-empty__icon" aria-hidden="true">∅</span>
                    <h3>{{ __('No workspace balances yet.') }}</h3>
                    <p>{{ __('Balances appear after eligible online booking payments have been reconciled.') }}</p>
                </div>
            @endforelse
        </div>
    </section>

    <section class="br-commission-section" aria-labelledby="br-commission-payouts-title">
        <div class="br-commission-section-heading">
            <div>
                <p class="br-commission-section-eyebrow">{{ __('Manual settlement records') }}</p>
                <h2 id="br-commission-payouts-title">{{ __('Workspace payouts') }}</h2>
                <p>{{ __('This page records payouts; it does not transfer money. Execute the transfer through your approved provider or bank, then record its reference here.') }}</p>
            </div>
            <span class="br-commission-count">{{ number_format($payouts->total()) }} {{ __('records') }}</span>
        </div>

        <form method="GET" action="{{ route('admin.commissions.index') }}" class="br-commission-filters" role="search">
            <input type="hidden" name="commission_search" value="{{ $commissionSearch }}">
            <input type="hidden" name="cash_search" value="{{ $cashSearch }}">
            <label class="br-commission-search">
                <span class="sr-only">{{ __('Search payouts') }}</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 4.5 4.5"/></svg>
                <input type="search" name="payout_search" value="{{ $payoutSearch }}" maxlength="100" placeholder="{{ __('Search payouts, workspace or transfer reference') }}">
            </label>
            <label class="br-commission-filter-select">
                <span class="sr-only">{{ __('Filter payout status') }}</span>
                <select name="payout_status" aria-label="{{ __('Filter payout status') }}">
                    <option value="">{{ __('All payout statuses') }}</option>
                    <option value="pending" @selected($payoutStatus === 'pending')>{{ __('Pending') }}</option>
                    <option value="paid" @selected($payoutStatus === 'paid')>{{ __('Paid') }}</option>
                    <option value="cancelled" @selected($payoutStatus === 'cancelled')>{{ __('Cancelled') }}</option>
                </select>
            </label>
            <button type="submit" class="br-commission-button br-commission-button--filter">{{ __('Apply filters') }}</button>
            @if ($payoutSearch !== '' || $payoutStatus !== '')
                <a class="br-commission-reset" href="{{ route('admin.commissions.index') }}">{{ __('Clear') }}</a>
            @endif
        </form>

        <div class="br-commission-record-list">
            @forelse ($payouts as $payout)
                <article class="br-commission-record-card">
                    <div class="br-commission-record-card__top">
                        <div class="br-commission-record-identity">
                            <h3>{{ data_get($payout->tenant?->profile?->name, app()->getLocale()) ?? data_get($payout->tenant?->profile?->name, 'en') ?? $payout->tenant?->slug ?? __('Deleted workspace') }}</h3>
                            <span>{{ $payout->tenant?->slug ?? __('Workspace ID').' #'.$payout->tenant_id }}</span>
                        </div>
                        <span class="br-commission-status br-commission-status--{{ $payout->status }}">
                            {{ __($payout->status === 'pending' ? 'Pending' : ($payout->status === 'paid' ? 'Paid' : 'Cancelled')) }}
                        </span>
                    </div>
                    <div class="br-commission-record-grid br-commission-record-grid--payout">
                        <div><span>{{ __('Amount') }}</span><strong>{{ number_format($payout->amount_minor / 100, 2) }} {{ $payout->currency }}</strong></div>
                        <div><span>{{ __('Payout reference') }}</span><strong class="br-commission-mono">{{ $payout->reference }}</strong></div>
                        <div><span>{{ __('Payout method / destination') }}</span><strong>{{ $payout->payout_method ?: '—' }}</strong></div>
                        <div><span>{{ __('External transfer reference') }}</span><strong class="br-commission-mono">{{ $payout->payout_reference ?: '—' }}</strong></div>
                    </div>
                    <div class="br-commission-record-meta">
                        <span>{{ __('Created') }}: {{ $payout->created_at?->format('Y-m-d H:i') ?? '—' }}</span>
                        @if ($payout->paid_at)
                            <span>{{ __('Paid on') }}: {{ $payout->paid_at->format('Y-m-d H:i') }}</span>
                        @endif
                        @if ($payout->createdBy)
                            <span>{{ __('Recorded by') }}: {{ $payout->createdBy->name }}</span>
                        @endif
                    </div>

                    @if ($payout->status === 'pending')
                        <div class="br-commission-record-actions">
                            <form method="POST" action="{{ route('admin.commissions.payouts.paid', $payout) }}" class="br-commission-inline-form">
                                @csrf
                                @method('PATCH')
                                <label>
                                    <span>{{ __('External transfer reference') }}</span>
                                    <input name="payout_reference" required maxlength="128" placeholder="{{ __('Enter the completed transfer reference') }}">
                                </label>
                                <button type="submit" class="br-commission-button br-commission-button--success">{{ __('Mark as paid') }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.commissions.payouts.cancel', $payout) }}" class="br-commission-cancel-form">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="br-commission-button br-commission-button--quiet">{{ __('Cancel reservation') }}</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <div class="br-commission-empty">
                    <span class="br-commission-empty__icon" aria-hidden="true">⌁</span>
                    <h3>{{ __('No matching payouts.') }}</h3>
                    <p>{{ __('Try another workspace name, reference or status.') }}</p>
                </div>
            @endforelse
        </div>
        <div class="br-commission-pagination">{{ $payouts->links() }}</div>
    </section>

    <section class="br-commission-section" aria-labelledby="br-commission-cash-title">
        <div class="br-commission-section-heading">
            <div>
                <p class="br-commission-section-eyebrow">{{ __('Cash settlement ledger') }}</p>
                <h2 id="br-commission-cash-title">{{ __('Cash commission receivables') }}</h2>
                <p>{{ __('Cash customer collections are recorded by the workspace. This ledger calculates the commission due from net cash actually collected; transfers are recorded only after an external bank/provider reference is confirmed.') }}</p>
            </div>
            <span class="br-commission-count">{{ number_format($cashReceivables->total()) }} {{ __('records') }}</span>
        </div>

        <form method="GET" action="{{ route('admin.commissions.index') }}" class="br-commission-filters" role="search">
            <input type="hidden" name="payout_search" value="{{ $payoutSearch }}">
            <input type="hidden" name="payout_status" value="{{ $payoutStatus }}">
            <input type="hidden" name="commission_search" value="{{ $commissionSearch }}">
            <label class="br-commission-search">
                <span class="sr-only">{{ __('Search cash commission entries') }}</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 4.5 4.5"/></svg>
                <input type="search" name="cash_search" value="{{ $cashSearch }}" maxlength="100" placeholder="{{ __('Search by workspace, booking, customer or currency') }}">
            </label>
            <button type="submit" class="br-commission-button br-commission-button--filter">{{ __('Search') }}</button>
            @if ($cashSearch !== '')
                <a class="br-commission-reset" href="{{ route('admin.commissions.index') }}">{{ __('Clear') }}</a>
            @endif
        </form>

        <div class="br-commission-record-list">
            @forelse ($cashReceivables as $receivable)
                <article class="br-commission-record-card">
                    <div class="br-commission-record-card__top">
                        <div class="br-commission-record-identity">
                            <h3>{{ $receivable['tenant_name'] }}</h3>
                            <span>{{ $receivable['tenant_slug'] !== '' ? $receivable['tenant_slug'] : __('Workspace ID').' #'.$receivable['tenant_id'] }}</span>
                        </div>
                        <span class="br-commission-status {{ $receivable['outstanding_minor'] > 0 ? 'br-commission-status--pending' : ($receivable['outstanding_minor'] < 0 ? 'br-commission-status--credit' : 'br-commission-status--paid') }}">
                            {{ $receivable['outstanding_minor'] > 0 ? __('Outstanding') : ($receivable['outstanding_minor'] < 0 ? __('Workspace credit') : __('Settled')) }}
                        </span>
                    </div>
                    <div class="br-commission-cash-reference">
                        <strong class="br-commission-mono">{{ $receivable['booking_reference'] }}</strong>
                        <span>{{ $receivable['customer_name'] }}</span>
                        <span>{{ __('Period') }}: {{ $receivable['period_start'] }}</span>
                        <span>{{ __('Month ordinal') }}: #{{ number_format($receivable['booking_ordinal']) }}</span>
                    </div>
                    <div class="br-commission-record-grid br-commission-record-grid--cash">
                        <div><span>{{ __('Cash collected') }}</span><strong>{{ number_format($receivable['collected_minor'] / 100, 2) }} {{ $receivable['currency'] }}</strong></div>
                        <div><span>{{ __('Commission due') }}</span><strong>{{ number_format($receivable['commission_due_minor'] / 100, 2) }} {{ $receivable['currency'] }}</strong></div>
                        <div><span>{{ __('Net remitted') }}</span><strong>{{ number_format($receivable['remitted_minor'] / 100, 2) }} {{ $receivable['currency'] }}</strong></div>
                        <div><span>{{ __('Outstanding / credit') }}</span>
                            <strong>
                                @if ($receivable['outstanding_minor'] >= 0)
                                    {{ number_format($receivable['outstanding_minor'] / 100, 2) }} {{ $receivable['currency'] }}
                                @else
                                    {{ __('Credit to workspace') }}: {{ number_format(abs($receivable['outstanding_minor']) / 100, 2) }} {{ $receivable['currency'] }}
                                @endif
                            </strong>
                        </div>
                    </div>

                    @if ($receivable['outstanding_minor'] > 0 || $receivable['remitted_minor'] > 0)
                        <details class="br-commission-details">
                            <summary>{{ __('Record cash settlement') }}</summary>
                            <div class="br-commission-remittance-grid">
                                @if ($receivable['outstanding_minor'] > 0)
                                    <form method="POST" action="{{ route('admin.commissions.cash-remittances.store', $receivable['allocation_id']) }}" class="br-commission-form br-commission-form--panel">
                                        @csrf
                                        <input type="hidden" name="type" value="received">
                                        <h4>{{ __('Record cash commission remittance received') }}</h4>
                                        <label>
                                            <span>{{ __('Amount received') }} ({{ $receivable['currency'] }})</span>
                                            <input name="amount" type="number" min="0.01" max="{{ number_format($receivable['outstanding_minor'] / 100, 2, '.', '') }}" step="0.01" required inputmode="decimal">
                                        </label>
                                        <label>
                                            <span>{{ __('External transfer reference') }}</span>
                                            <input name="external_reference" required maxlength="128" placeholder="{{ __('Bank or provider reference') }}">
                                        </label>
                                        <label>
                                            <span>{{ __('Notes') }}</span>
                                            <input name="notes" maxlength="2000" placeholder="{{ __('Optional internal note') }}">
                                        </label>
                                        <button type="submit" class="br-commission-button br-commission-button--primary">{{ __('Record received') }}</button>
                                    </form>
                                @endif
                                @if ($receivable['remitted_minor'] > 0)
                                    <form method="POST" action="{{ route('admin.commissions.cash-remittances.store', $receivable['allocation_id']) }}" class="br-commission-form br-commission-form--panel">
                                        @csrf
                                        <input type="hidden" name="type" value="refunded">
                                        <h4>{{ __('Record commission returned to workspace') }}</h4>
                                        <label>
                                            <span>{{ __('Amount returned') }} ({{ $receivable['currency'] }})</span>
                                            <input name="amount" type="number" min="0.01" max="{{ number_format($receivable['remitted_minor'] / 100, 2, '.', '') }}" step="0.01" required inputmode="decimal">
                                        </label>
                                        <label>
                                            <span>{{ __('External transfer reference') }}</span>
                                            <input name="external_reference" required maxlength="128" placeholder="{{ __('Bank or provider reference') }}">
                                        </label>
                                        <label>
                                            <span>{{ __('Notes') }}</span>
                                            <input name="notes" maxlength="2000" placeholder="{{ __('Optional internal note') }}">
                                        </label>
                                        <button type="submit" class="br-commission-button br-commission-button--quiet">{{ __('Record refund') }}</button>
                                    </form>
                                @endif
                            </div>
                        </details>
                    @endif
                </article>
            @empty
                <div class="br-commission-empty">
                    <span class="br-commission-empty__icon" aria-hidden="true">⌁</span>
                    <h3>{{ __('No matching cash receivables.') }}</h3>
                    <p>{{ __('Cash commission receivables appear after the workspace records eligible cash collections.') }}</p>
                </div>
            @endforelse
        </div>
        <div class="br-commission-pagination">{{ $cashReceivables->links() }}</div>
    </section>

    <section class="br-commission-section" aria-labelledby="br-commission-ledger-title">
        <div class="br-commission-section-heading">
            <div>
                <p class="br-commission-section-eyebrow">{{ __('Online reconciliation') }}</p>
                <h2 id="br-commission-ledger-title">{{ __('Centralized commission ledger') }}</h2>
                <p>{{ __('Online payment entries are reconciled to the confirmed booking’s monthly allocation. Cash commission receivables are tracked separately above.') }}</p>
            </div>
            <span class="br-commission-count">{{ number_format($commissions->total()) }} {{ __('records') }}</span>
        </div>

        <form method="GET" action="{{ route('admin.commissions.index') }}" class="br-commission-filters" role="search">
            <input type="hidden" name="payout_search" value="{{ $payoutSearch }}">
            <input type="hidden" name="payout_status" value="{{ $payoutStatus }}">
            <input type="hidden" name="cash_search" value="{{ $cashSearch }}">
            <label class="br-commission-search">
                <span class="sr-only">{{ __('Search online commission entries') }}</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 4.5 4.5"/></svg>
                <input type="search" name="commission_search" value="{{ $commissionSearch }}" maxlength="100" placeholder="{{ __('Search by workspace, payment reference, booking number or currency') }}">
            </label>
            <button type="submit" class="br-commission-button br-commission-button--filter">{{ __('Search') }}</button>
            @if ($commissionSearch !== '')
                <a class="br-commission-reset" href="{{ route('admin.commissions.index') }}">{{ __('Clear') }}</a>
            @endif
        </form>

        <div class="br-commission-record-list">
            @forelse ($commissions as $commission)
                <article class="br-commission-record-card">
                    <div class="br-commission-record-card__top">
                        <div class="br-commission-record-identity">
                            <h3>{{ data_get($commission->tenant?->profile?->name, app()->getLocale()) ?? data_get($commission->tenant?->profile?->name, 'en') ?? $commission->tenant?->slug ?? __('Deleted workspace') }}</h3>
                            <span>{{ $commission->tenant?->slug ?? __('Workspace ID').' #'.$commission->tenant_id }}</span>
                        </div>
                        <span class="br-commission-status {{ $commission->eligible ? 'br-commission-status--eligible' : 'br-commission-status--neutral' }}">
                            {{ $commission->eligible ? __('Commission eligible') : __('No commission') }}
                        </span>
                    </div>
                    <div class="br-commission-cash-reference">
                        <strong class="br-commission-mono">{{ $commission->payment?->reference ?? '—' }}</strong>
                        <span>{{ __('Booking ordinal') }}: #{{ number_format($commission->booking_ordinal ?? $commission->customer_ordinal) }}</span>
                        <span>{{ __('Free booking allowance') }}: {{ number_format($commission->free_booking_allowance ?? $commission->included_customer_limit) }}</span>
                        <span>{{ __('Status') }}: {{ __($commission->status) }}</span>
                    </div>
                    <div class="br-commission-record-grid br-commission-record-grid--ledger">
                        <div><span>{{ __('Gross paid') }}</span><strong>{{ number_format($commission->gross_amount_minor / 100, 2) }} {{ $commission->currency }}</strong></div>
                        <div><span>{{ __('Refunded') }}</span><strong>{{ number_format($commission->refunded_amount_minor / 100, 2) }} {{ $commission->currency }}</strong></div>
                        <div><span>{{ __('Commission') }}</span><strong>{{ number_format($commission->commission_amount_minor / 100, 2) }} {{ $commission->currency }}</strong></div>
                        <div><span>{{ __('Workspace net') }}</span><strong>{{ number_format($commission->workspace_net_minor / 100, 2) }} {{ $commission->currency }}</strong></div>
                    </div>
                </article>
            @empty
                <div class="br-commission-empty">
                    <span class="br-commission-empty__icon" aria-hidden="true">⌁</span>
                    <h3>{{ __('No matching commission entries.') }}</h3>
                    <p>{{ __('Try another workspace, payment reference or booking number.') }}</p>
                </div>
            @endforelse
        </div>
        <div class="br-commission-pagination">{{ $commissions->links() }}</div>
    </section>

    <aside class="br-commission-safety-note">
        <span aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 21 7v5c0 4.5-3.1 7.5-9 9-5.9-1.5-9-4.5-9-9V7l9-4Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 3h.01"/></svg>
        </span>
        <div>
            <strong>{{ __('Financial operations note') }}</strong>
            <p>{{ __('BookResa records balances and externally confirmed transfers only. It does not initiate bank transfers, perform automatic split settlement or replace a full accounting system.') }}</p>
        </div>
    </aside>
</div>
@endsection
