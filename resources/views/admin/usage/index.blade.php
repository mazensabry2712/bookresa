@extends('layouts.admin')

@section('title', __('Usage periods').' — BookResa')
@section('heading', __('Usage periods'))

@section('content')
<div class="br-usage-page">
    <section class="br-usage-hero" aria-labelledby="br-usage-title">
        <div class="br-usage-hero__main">
            <span class="br-usage-hero__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                    <rect x="4" y="3.5" width="16" height="17" rx="2.2"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 8h8M8 12h3m-3 4h8m2-4v4"/>
                </svg>
            </span>
            <div class="br-usage-hero__copy">
                <p class="br-usage-eyebrow">{{ __('Platform billing') }}</p>
                <h2 id="br-usage-title" class="br-usage-title">{{ __('Usage periods') }}</h2>
                <p class="br-usage-description">{{ __('Review immutable customer-usage snapshots, plan limits and period calculations across every workspace.') }}</p>
            </div>
        </div>
        <div class="br-usage-hero__total">
            <span>{{ __('Total usage periods') }}</span>
            <strong>{{ number_format($stats['total']) }}</strong>
            <small>{{ __('Across all workspaces') }}</small>
        </div>
    </section>

    <section class="br-usage-stats" aria-label="{{ __('Usage overview') }}">
        @foreach ([
            ['total', 'Total usage periods', 'indigo'],
            ['open', 'Open', 'amber'],
            ['invoiced', 'Invoiced', 'violet'],
            ['paid', 'Paid', 'green'],
            ['aboveLimit', 'Above customer limit', 'rose'],
            ['void', 'Void', 'slate'],
        ] as [$key, $label, $tone])
            <article class="br-usage-stat br-usage-stat--{{ $tone }}">
                <span class="br-usage-stat__icon" aria-hidden="true">
                    @if ($key === 'paid')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.2 4.2L19 7"/></svg>
                    @elseif ($key === 'open')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7v5l3.3 2"/></svg>
                    @elseif ($key === 'invoiced')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 3.5h9l3 3V20H6zM9 10h6M9 13.5h6M9 17h3"/></svg>
                    @elseif ($key === 'aboveLimit')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 21 20H3zM12 9v4m0 3.5h.01"/></svg>
                    @elseif ($key === 'void')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="m9 9 6 6m0-6-6 6"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/><path stroke-linecap="round" d="M7 9h10M7 13h6"/></svg>
                    @endif
                </span>
                <div><strong>{{ number_format($stats[$key]) }}</strong><span>{{ __($label) }}</span></div>
            </article>
        @endforeach
    </section>

    <section class="br-usage-toolbar" aria-label="{{ __('Search and filters') }}">
        <form method="GET" action="{{ route('admin.usage.index') }}" class="br-usage-search" role="search">
            <label class="br-usage-search__field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 4.5 4.5"/></svg>
                <span class="sr-only">{{ __('Search usage periods') }}</span>
                <input type="search"
                       name="search"
                       value="{{ $search }}"
                       maxlength="100"
                       placeholder="{{ __('Search by workspace, email, phone, slug, plan or period ID') }}"
                       autocomplete="off">
            </label>
            <label class="br-usage-select">
                <span class="sr-only">{{ __('Filter by status') }}</span>
                <select name="status" aria-label="{{ __('Filter by status') }}">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach (\App\Domain\Billing\Enums\UsagePeriodStatus::cases() as $statusOption)
                        <option value="{{ $statusOption->value }}" @selected($activeStatus === $statusOption->value)>
                            {{ __('platform.statuses.'.$statusOption->value) }}
                        </option>
                    @endforeach
                </select>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 10 5 5 5-5"/></svg>
            </label>
            <button type="submit" class="br-usage-search__submit">{{ __('Filter') }}</button>
            @if ($search !== '' || $activeStatus !== '')
                <a href="{{ route('admin.usage.index', request()->query('locale') ? ['locale' => request()->query('locale')] : []) }}" class="br-usage-search__clear">{{ __('Clear filters') }}</a>
            @endif
        </form>
    </section>

    <aside class="br-usage-note" role="note">
        <span class="br-usage-note__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 10V7a4 4 0 0 1 8 0v3M12 13v3"/></svg>
        </span>
        <div>
            <strong>{{ __('Immutable usage snapshots') }}</strong>
            <p>{{ __('Each record preserves the customer count, included limit and pricing values captured for its subscription period.') }}</p>
            <p>{{ __('A separate per-customer usage surcharge is currently disabled. Booking commissions are tracked separately.') }}</p>
        </div>
    </aside>

    <div class="br-usage-results-heading">
        <div>
            <h3>{{ __('Usage activity') }}</h3>
            <p>{{ number_format($usagePeriods->total()) }} {{ __('usage periods in this view') }}
                @if ($search !== '')
                    <span class="br-usage-results-query">· {{ __('Matching') }} “{{ $search }}”</span>
                @endif
            </p>
        </div>
        <span class="br-usage-page-count">{{ __('Page') }} {{ $usagePeriods->currentPage() }} / {{ max(1, $usagePeriods->lastPage()) }}</span>
    </div>

    @if ($usagePeriods->count() > 0)
        <section class="br-usage-grid" aria-label="{{ __('Usage activity') }}">
            @foreach ($usagePeriods as $usage)
                @php
                    $businessName = data_get($usage->tenant?->profile?->name, app()->getLocale())
                        ?? data_get($usage->tenant?->profile?->name, 'en')
                        ?? data_get($usage->tenant?->profile?->name, 'ar')
                        ?? $usage->tenant?->slug
                        ?? __('Workspace unavailable');
                    $planName = data_get($usage->subscription?->plan?->name, app()->getLocale())
                        ?? data_get($usage->subscription?->plan?->name, 'en')
                        ?? data_get($usage->subscription?->plan?->name, 'ar')
                        ?? __('Plan unavailable');
                    $statusValue = $usage->status->value;
                    $statusClass = match ($statusValue) {
                        'open' => 'is-open',
                        'invoiced' => 'is-invoiced',
                        'paid' => 'is-paid',
                        default => 'is-void',
                    };
                    $customers = (int) $usage->unique_customer_count;
                    $included = (int) $usage->included_customer_limit;
                    $additional = (int) $usage->additional_customer_count;
                    $usagePercent = $included > 0
                        ? min(100, ($customers / $included) * 100)
                        : ($customers > 0 ? 100 : 0);
                @endphp
                <article class="br-usage-card">
                    <div class="br-usage-card__top">
                        <div class="br-usage-business">
                            <span class="br-usage-business__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) $businessName), 0, 1)) }}</span>
                            <div class="br-usage-business__copy">
                                <h4>{{ $businessName }}</h4>
                                <span class="br-usage-business__slug">{{ $usage->tenant?->slug ?? __('Workspace unavailable') }}</span>
                                @if ($usage->tenant?->profile?->email)
                                    <span class="br-usage-business__email">{{ $usage->tenant->profile->email }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="br-usage-badges">
                            <span class="br-usage-badge {{ $statusClass }}">{{ __('platform.statuses.'.$usage->status->value) }}</span>
                            <span class="br-usage-flow {{ $additional > 0 ? 'is-over-limit' : 'is-within-limit' }}">
                                {{ $additional > 0 ? __('Over limit') : __('Within limit') }}
                            </span>
                        </div>
                    </div>

                    <div class="br-usage-amount">
                        <div>
                            <span>{{ __('Usage charge') }}</span>
                            <strong>{{ number_format((int) $usage->usage_charge_minor / 100, 2) }} <small>{{ $usage->currency }}</small></strong>
                        </div>
                        <div class="br-usage-total">
                            <span>{{ __('Period total') }}</span>
                            <strong>{{ number_format((int) $usage->total_charge_minor / 100, 2) }} <small>{{ $usage->currency }}</small></strong>
                        </div>
                    </div>

                    <div class="br-usage-progress" aria-label="{{ __('Customer limit usage') }}">
                        <div class="br-usage-progress__top">
                            <span>{{ __('Customer limit usage') }}</span>
                            <strong>{{ number_format($customers) }} / {{ number_format($included) }}</strong>
                        </div>
                        <div class="br-usage-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="{{ max(1, $included) }}" aria-valuenow="{{ min($customers, max(1, $included)) }}">
                            <span style="width: {{ number_format($usagePercent, 1, '.', '') }}%"></span>
                        </div>
                    </div>

                    <dl class="br-usage-details">
                        <div><dt>{{ __('Billing window') }}</dt><dd>{{ $usage->period_start?->locale(app()->getLocale())->translatedFormat('d M Y') ?? '—' }} — {{ $usage->period_end?->locale(app()->getLocale())->translatedFormat('d M Y') ?? '—' }}</dd></div>
                        <div><dt>{{ __('Plan') }}</dt><dd>{{ $planName }}</dd></div>
                        <div><dt>{{ __('Included customers') }}</dt><dd>{{ number_format($included) }}</dd></div>
                        <div><dt>{{ __('Additional customers') }}</dt><dd>{{ number_format($additional) }}</dd></div>
                        <div><dt>{{ __('Additional customer price') }}</dt><dd>{{ number_format((int) $usage->additional_customer_price_minor / 100, 2) }} {{ $usage->currency }}</dd></div>
                        <div><dt>{{ __('Subscription base') }}</dt><dd>{{ number_format((int) $usage->base_price_minor / 100, 2) }} {{ $usage->currency }}</dd></div>
                    </dl>

                    <div class="br-usage-card__footer">
                        <span class="br-usage-record">{{ __('Usage period') }} #{{ $usage->getKey() }} · {{ __('Subscription') }} #{{ $usage->subscription_id }}</span>
                        <span class="br-usage-snapshot">{{ __('Immutable snapshot') }}</span>
                    </div>
                </article>
            @endforeach
        </section>
        @if ($usagePeriods->hasPages())
            <nav class="br-usage-pagination" aria-label="{{ __('Pagination') }}">{{ $usagePeriods->links() }}</nav>
        @endif
    @else
        <section class="br-usage-empty">
            <span class="br-usage-empty__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="4" y="3.5" width="16" height="17" rx="2.2"/><path stroke-linecap="round" d="M8 8h8M8 12h5"/></svg>
            </span>
            <h3>{{ __('No usage periods match your filters.') }}</h3>
            <p>{{ __('Try a different workspace, contact, plan or status, or clear filters.') }}</p>
            @if ($search !== '' || $activeStatus !== '')
                <a href="{{ route('admin.usage.index', request()->query('locale') ? ['locale' => request()->query('locale')] : []) }}" class="br-usage-empty__clear">{{ __('Clear filters') }}</a>
            @endif
        </section>
    @endif
</div>
@endsection
