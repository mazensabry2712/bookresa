@extends('layouts.admin')

@section('title', __('Subscriptions').' — BookResa')
@section('heading', __('Subscriptions'))

@section('content')
    <div class="br-subscriptions-page">
        <section class="br-subscriptions-hero" aria-labelledby="br-subscriptions-title">
            <div class="br-subscriptions-hero__main">
                <span class="br-subscriptions-hero__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <rect x="3.5" y="5" width="17" height="15.5" rx="2.4"/>
                        <path stroke-linecap="round" d="M7.5 3.5v3M16.5 3.5v3M3.5 9.5h17M8 13h3m-3 3h8"/>
                    </svg>
                </span>
                <div class="br-subscriptions-hero__copy">
                    <p class="br-subscriptions-eyebrow">{{ __('Platform billing') }}</p>
                    <h2 id="br-subscriptions-title" class="br-subscriptions-title">{{ __('Subscriptions') }}</h2>
                    <p class="br-subscriptions-description">{{ __('Manage subscription records, billing terms and access states across every workspace.') }}</p>
                </div>
            </div>
            <div class="br-subscriptions-hero__total">
                <span>{{ __('All subscriptions') }}</span>
                <strong>{{ number_format($stats['total']) }}</strong>
                <small>{{ __('Across all workspaces') }}</small>
            </div>
        </section>

        <section class="br-subscriptions-stats" aria-label="{{ __('Subscription overview') }}">
            <article class="br-subscriptions-stat br-subscriptions-stat--indigo">
                <span class="br-subscriptions-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/><path stroke-linecap="round" d="M7 9h10M7 13h6"/></svg>
                </span>
                <div><strong>{{ number_format($stats['total']) }}</strong><span>{{ __('All subscriptions') }}</span></div>
            </article>
            <article class="br-subscriptions-stat br-subscriptions-stat--green">
                <span class="br-subscriptions-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.2 4.2L19 7"/></svg>
                </span>
                <div><strong>{{ number_format($stats['active']) }}</strong><span>{{ __('Active') }}</span></div>
            </article>
            <article class="br-subscriptions-stat br-subscriptions-stat--violet">
                <span class="br-subscriptions-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7v5l3.3 2"/></svg>
                </span>
                <div><strong>{{ number_format($stats['trial']) }}</strong><span>{{ __('Trial') }}</span></div>
            </article>
            <article class="br-subscriptions-stat br-subscriptions-stat--amber">
                <span class="br-subscriptions-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M12 3.5v17M5 7.5h14M6.5 7.5l-3 6h6l-3-6Zm11 0-3 6h6l-3-6ZM8 20.5h8"/></svg>
                </span>
                <div><strong>{{ number_format($stats['suspended']) }}</strong><span>{{ __('Suspended') }}</span></div>
            </article>
            <article class="br-subscriptions-stat br-subscriptions-stat--slate">
                <span class="br-subscriptions-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="m9 9 6 6m0-6-6 6"/></svg>
                </span>
                <div><strong>{{ number_format($stats['ended']) }}</strong><span>{{ __('Ended') }}</span></div>
            </article>
        </section>

        <section class="br-subscriptions-toolbar" aria-label="{{ __('Search and filters') }}">
            <form method="GET" action="{{ route('admin.subscriptions.index') }}" class="br-subscriptions-search" role="search">
                <label class="br-subscriptions-search__field">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 4.5 4.5"/></svg>
                    <span class="sr-only">{{ __('Search subscriptions') }}</span>
                    <input type="search"
                           name="search"
                           value="{{ $search }}"
                           maxlength="100"
                           placeholder="{{ __('Search by business name, workspace slug, email or phone') }}"
                           autocomplete="off">
                </label>

                <label class="br-subscriptions-select">
                    <span class="sr-only">{{ __('Filter by status') }}</span>
                    <select name="status" aria-label="{{ __('Filter by status') }}">
                        <option value="">{{ __('All statuses') }}</option>
                        @foreach (\App\Domain\Billing\Enums\SubscriptionStatus::cases() as $statusOption)
                            <option value="{{ $statusOption->value }}" @selected($activeStatus === $statusOption->value)>
                                {{ __(str($statusOption->value)->headline()->toString()) }}
                            </option>
                        @endforeach
                    </select>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 10 5 5 5-5"/></svg>
                </label>

                <button type="submit" class="br-subscriptions-search__submit">{{ __('Filter') }}</button>

                @if ($search !== '' || $activeStatus !== '')
                    <a href="{{ route('admin.subscriptions.index') }}" class="br-subscriptions-search__clear">{{ __('Clear filters') }}</a>
                @endif
            </form>
        </section>

        @unless ($canManageSubscriptions)
            <div class="br-subscriptions-readonly" role="note">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="10" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                <span>{{ __('You can review subscription records, but your role cannot change their status.') }}</span>
            </div>
        @endunless

        <div class="br-subscriptions-results-heading">
            <div>
                <h3>{{ __('Subscription results') }}</h3>
                <p>
                    {{ number_format($subscriptions->total()) }} {{ __('subscriptions in this view') }}
                    @if ($search !== '')
                        <span class="br-subscriptions-results-query">· {{ __('Matching') }} “{{ $search }}”</span>
                    @endif
                </p>
            </div>
            <span class="br-subscriptions-page-count">{{ __('Page') }} {{ $subscriptions->currentPage() }} / {{ max(1, $subscriptions->lastPage()) }}</span>
        </div>

        @if ($subscriptions->count() > 0)
            <section class="br-subscriptions-grid" aria-label="{{ __('Subscription results') }}">
                @foreach ($subscriptions as $subscription)
                    @php
                        $businessName = data_get($subscription->tenant?->profile?->name, app()->getLocale())
                            ?? data_get($subscription->tenant?->profile?->name, 'en')
                            ?? data_get($subscription->tenant?->profile?->name, 'ar')
                            ?? $subscription->tenant?->slug
                            ?? __('Workspace unavailable');
                        $businessEmail = $subscription->tenant?->profile?->email;
                        $planName = data_get($subscription->plan?->name, app()->getLocale())
                            ?? data_get($subscription->plan?->name, 'en')
                            ?? $subscription->plan?->slug
                            ?? '—';
                        $statusValue = $subscription->status->value;
                        $statusClass = match ($statusValue) {
                            'active' => 'is-active',
                            'trial' => 'is-trial',
                            'suspended' => 'is-suspended',
                            'expired' => 'is-expired',
                            'cancelled' => 'is-cancelled',
                            default => 'is-neutral',
                        };
                        $paymentValue = $subscription->payment_status?->value ?? 'pending';
                        $paymentClass = match ($paymentValue) {
                            'paid' => 'is-paid',
                            'pending', 'processing' => 'is-pending',
                            'failed' => 'is-failed',
                            'refunded', 'cancelled' => 'is-neutral',
                            default => 'is-neutral',
                        };
                        $paymentLabel = $paymentValue === 'paid'
                            ? __('Payment completed')
                            : __(str($paymentValue)->headline()->toString());
                        $periodLabel = match ($subscription->billing_period?->value) {
                            'monthly' => __('Monthly'),
                            '3_months' => __('Every 3 months'),
                            '6_months' => __('Every 6 months'),
                            'yearly' => __('Yearly'),
                            default => str($subscription->billing_period?->value ?? '—')->replace('_', ' ')->title(),
                        };
                        $canToggleStatus = in_array($subscription->status, [
                            \App\Domain\Billing\Enums\SubscriptionStatus::Trial,
                            \App\Domain\Billing\Enums\SubscriptionStatus::Active,
                            \App\Domain\Billing\Enums\SubscriptionStatus::Suspended,
                        ], true);
                        $actionLabel = $statusValue === 'suspended' ? __('Activate') : __('Suspend');
                        $confirmMessage = $statusValue === 'suspended'
                            ? __('Confirm activating this subscription?')
                            : __('Confirm suspending this subscription?');
                    @endphp

                    <article class="br-subscriptions-card">
                        <div class="br-subscriptions-card__top">
                            <div class="br-subscriptions-business">
                                <span class="br-subscriptions-business__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) $businessName), 0, 1)) }}</span>
                                <div class="br-subscriptions-business__copy">
                                    <h4>{{ $businessName }}</h4>
                                    <span class="br-subscriptions-business__slug">{{ $subscription->tenant?->slug ?? __('Workspace unavailable') }}</span>
                                    @if ($businessEmail)
                                        <span class="br-subscriptions-business__email">{{ $businessEmail }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="br-subscriptions-badges">
                                <span class="br-subscriptions-badge {{ $statusClass }}">{{ __(str($statusValue)->headline()->toString()) }}</span>
                                <span class="br-subscriptions-badge {{ $paymentClass }}">{{ $paymentLabel }}</span>
                            </div>
                        </div>

                        <div class="br-subscriptions-plan">
                            <div class="br-subscriptions-plan__copy">
                                <span>{{ __('Plan') }}</span>
                                <strong>{{ $planName }}</strong>
                                <small>{{ $periodLabel }}</small>
                            </div>
                            <div class="br-subscriptions-price">
                                <strong>{{ number_format(((int) $subscription->price_minor) / 100, 2) }}</strong>
                                <span>{{ $subscription->currency }}</span>
                            </div>
                        </div>

                        <dl class="br-subscriptions-details">
                            <div>
                                <dt>{{ __('Subscription started') }}</dt>
                                <dd>{{ $subscription->start_at?->locale(app()->getLocale())->translatedFormat('d M Y') ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Subscription ends') }}</dt>
                                <dd>{{ $subscription->end_at?->locale(app()->getLocale())->translatedFormat('d M Y') ?? __('Never expires') }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Included customers') }}</dt>
                                <dd>{{ number_format((int) $subscription->included_customer_limit) }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Subscription ID') }}</dt>
                                <dd>#{{ $subscription->getKey() }}</dd>
                            </div>
                        </dl>

                        <div class="br-subscriptions-card__footer">
                            <span class="br-subscriptions-record">{{ __('Subscription') }} #{{ $subscription->getKey() }}</span>
                            @if ($canManageSubscriptions && $canToggleStatus)
                                <form method="POST"
                                      action="{{ route('admin.subscriptions.toggle-status', $subscription) }}"
                                      class="br-subscriptions-action"
                                      data-confirm="{{ $confirmMessage }}"
                                      onsubmit="return window.confirm(this.dataset.confirm)">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="br-subscriptions-action__button {{ $statusValue === 'suspended' ? 'is-activate' : 'is-suspend' }}">
                                        @if ($statusValue === 'suspended')
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 12 3.5 3.5L17.5 8.5"/></svg>
                                        @else
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M8 8v8m8-8v8"/></svg>
                                        @endif
                                        {{ $actionLabel }}
                                    </button>
                                </form>
                            @elseif (! $canManageSubscriptions && $canToggleStatus)
                                <span class="br-subscriptions-action-hint">{{ __('Read only') }}</span>
                            @else
                                <span class="br-subscriptions-action-hint">{{ __(str($statusValue)->headline()->toString()) }}</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </section>

            @if ($subscriptions->hasPages())
                <nav class="br-subscriptions-pagination" aria-label="{{ __('Pagination') }}">
                    {{ $subscriptions->links() }}
                </nav>
            @endif
        @else
            <section class="br-subscriptions-empty">
                <span class="br-subscriptions-empty__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/><path stroke-linecap="round" d="M7 9h10M7 13h6"/></svg>
                </span>
                <h3>{{ __('No subscriptions match your filters.') }}</h3>
                <p>{{ __('Try another business name or status, or clear the filters.') }}</p>
                @if ($search !== '' || $activeStatus !== '')
                    <a href="{{ route('admin.subscriptions.index') }}" class="br-subscriptions-empty__clear">{{ __('Clear filters') }}</a>
                @endif
            </section>
        @endif
    </div>
@endsection
