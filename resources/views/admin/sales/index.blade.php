@extends('layouts.admin')

@section('title', __('sales.title').' — BookResa')

@section('content')
@php
    $levelLabels = [
        'trainee' => __('sales.trainee'),
        'representative' => __('sales.representative'),
        'senior' => __('sales.senior'),
        'team_leader' => __('sales.team_leader'),
    ];
    $leadStatusLabels = [
        'new' => __('sales.new'),
        'contacted' => __('sales.contacted'),
        'qualified' => __('sales.qualified'),
        'trial' => __('sales.trial'),
        'trial_expired' => __('sales.trial_expired'),
        'converted' => __('sales.converted'),
        'lost' => __('sales.lost'),
    ];
    $sourceLabels = [
        'field_visit' => __('sales.field_visit'),
        'phone' => __('sales.phone_call'),
        'social' => __('sales.social'),
        'referral' => __('sales.referral'),
        'other' => __('sales.other'),
        'referral_link' => __('sales.referral_link_source'),
        'manual' => __('sales.manual_source'),
    ];
    $section = request('section', '');
    $commissionPolicyEnabled = ($commissionPolicy['subscriptions_enabled'] || $commissionPolicy['feature_invoices_enabled'])
        && ($commissionPolicy['first_payment_rate_basis_points'] > 0 || $commissionPolicy['renewal_rate_basis_points'] > 0);
@endphp

<div class="br-sales-page space-y-6">
    <header class="br-sales-hero">
        <div class="br-sales-hero__content">
            <span class="br-sales-eyebrow">{{ __('sales.navigation') }}</span>
            <h1>{{ __('sales.title') }}</h1>
            <p>{{ __('sales.subtitle') }}</p>
        </div>
        <div class="br-sales-hero__meta">
            <span class="br-sales-policy-icon" aria-hidden="true">↗</span>
            <span>{{ __('sales.renewal_window') }}</span>
        </div>
    </header>

    <div class="br-sales-policy" role="note">
        <span class="br-sales-policy__icon" aria-hidden="true">i</span>
        <p>{{ __('sales.policy_note', [
            'first_rate' => number_format($commissionPolicy['first_payment_rate_basis_points'] / 100, 2),
            'renewal_rate' => number_format($commissionPolicy['renewal_rate_basis_points'] / 100, 2),
            'renewal_limit' => $commissionPolicy['renewal_limit'],
            'window_months' => $commissionPolicy['renewal_window_months'],
        ]) }}</p>
    </div>

    @if ($canManageSales)
    <section class="br-sales-section" id="policy">
        <div class="br-sales-section__heading">
            <div>
                <span class="br-sales-section__eyebrow">00 / {{ __('sales.policy_settings') }}</span>
                <h2>{{ __('sales.policy_settings') }}</h2>
                <p>{{ __('sales.policy_settings_hint') }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.sales.policy.store') }}" class="br-sales-form">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <label class="br-sales-field">
                    <span>{{ __('sales.acquisition_rate_percent') }}</span>
                    <input name="acquisition_rate_percent" type="number" min="0" max="100" step="0.01" required value="{{ number_format($commissionPolicy['first_payment_rate_basis_points'] / 100, 2, '.', '') }}">
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.renewal_rate_percent') }}</span>
                    <input name="renewal_rate_percent" type="number" min="0" max="100" step="0.01" required value="{{ number_format($commissionPolicy['renewal_rate_basis_points'] / 100, 2, '.', '') }}">
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.renewal_limit') }}</span>
                    <input name="renewal_limit" type="number" min="0" max="24" required value="{{ $commissionPolicy['renewal_limit'] }}">
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.renewal_window_months') }}</span>
                    <input name="renewal_window_months" type="number" min="0" max="60" required value="{{ $commissionPolicy['renewal_window_months'] }}">
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.attribution_window_days') }}</span>
                    <input name="attribution_window_days" type="number" min="1" max="90" required value="{{ $commissionPolicy['attribution_window_days'] }}">
                </label>
                <label class="br-sales-field flex items-center gap-3">
                    <input type="checkbox" name="subscriptions_enabled" value="1" @checked($commissionPolicy['subscriptions_enabled'])>
                    <span>{{ __('sales.subscriptions_enabled') }}</span>
                </label>
                <label class="br-sales-field flex items-center gap-3">
                    <input type="checkbox" name="feature_invoices_enabled" value="1" @checked($commissionPolicy['feature_invoices_enabled'])>
                    <span>{{ __('sales.feature_invoices_enabled') }}</span>
                </label>
            </div>
            <label class="br-sales-field mt-4">
                <span>{{ __('sales.change_reason') }}</span>
                <textarea name="change_reason" rows="2" minlength="8" maxlength="1000" required>{{ old('change_reason') }}</textarea>
            </label>
            <p class="br-sales-muted">{{ __('sales.policy_versioning_note') }}</p>
            <button type="submit" class="br-sales-primary">{{ __('sales.save_policy') }}</button>
        </form>

        <div class="br-sales-table-wrap mt-5">
            <table class="br-sales-table">
                <thead>
                    <tr>
                        <th>{{ __('sales.effective_date') }}</th>
                        <th>{{ __('sales.acquisition_rate_percent') }}</th>
                        <th>{{ __('sales.renewal_rate_percent') }}</th>
                        <th>{{ __('sales.attribution_window_days') }}</th>
                        <th>{{ __('sales.change_reason') }}</th>
                        <th>{{ __('sales.created_by') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($policies as $policy)
                        <tr>
                            <td>
                                <strong>{{ $policy->effective_from?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '—' }}</strong>
                                <span>{{ $policy->effective_until?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? __('sales.current_policy') }}</span>
                            </td>
                            <td>{{ number_format($policy->acquisition_rate_basis_points / 100, 2) }}%</td>
                            <td>{{ number_format($policy->renewal_rate_basis_points / 100, 2) }}%</td>
                            <td>{{ $policy->attribution_window_days }}</td>
                            <td>{{ $policy->change_reason }}</td>
                            <td>{{ $policy->creator?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="br-sales-empty">{{ __('sales.no_policy_history') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif

    @if ($canManageSales)
    <section class="br-sales-stats" aria-label="{{ __('sales.title') }}">
        <article class="br-sales-stat">
            <span class="br-sales-stat__label">{{ __('sales.active_representatives') }}</span>
            <strong>{{ number_format($stats['active_representatives']) }}</strong>
            <span class="br-sales-stat__foot">{{ __('sales.representatives') }}</span>
        </article>
        <article class="br-sales-stat">
            <span class="br-sales-stat__label">{{ __('sales.total_leads') }}</span>
            <strong>{{ number_format($stats['total_leads']) }}</strong>
            <span class="br-sales-stat__foot">{{ __('sales.leads') }}</span>
        </article>
        <article class="br-sales-stat">
            <span class="br-sales-stat__label">{{ __('sales.trial_leads') }}</span>
            <strong>{{ number_format($stats['trial_leads']) }}</strong>
            <span class="br-sales-stat__foot">{{ __('sales.trial_not_paid') }}</span>
        </article>
        <article class="br-sales-stat br-sales-stat--accent">
            <span class="br-sales-stat__label">{{ __('sales.converted_leads') }}</span>
            <strong>{{ number_format($stats['converted_leads']) }}</strong>
            <span class="br-sales-stat__foot">{{ __('sales.converted_automatically') }}</span>
        </article>
    </section>

    @endif

    @if ($canManageSales)
    <section class="br-sales-section" id="representatives">
        <div class="br-sales-section__heading">
            <div>
                <span class="br-sales-section__eyebrow">01 / {{ __('sales.representatives') }}</span>
                <h2>{{ __('sales.representatives') }}</h2>
                <p>{{ __('sales.representatives_hint') }}</p>
            </div>
            <span class="br-sales-count">{{ $representatives->total() }}</span>
        </div>

        <div class="br-sales-create-grid">
            <form method="POST" action="{{ route('admin.sales.representatives.store') }}" class="br-sales-form">
                @csrf
                <div class="br-sales-form__title">
                    <span class="br-sales-form__icon" aria-hidden="true">＋</span>
                    <div>
                        <h3>{{ __('sales.add_representative') }}</h3>
                        <p>{{ __('sales.portal_access_instructions') }}</p>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="br-sales-field sm:col-span-2">
                        <span>{{ __('sales.full_name') }}</span>
                        <input name="name" type="text" maxlength="120" required value="{{ old('name') }}" autocomplete="name">
                        @error('name') <small>{{ $message }}</small> @enderror
                    </label>
                    <label class="br-sales-field">
                        <span>{{ __('sales.email') }}</span>
                        <input name="email" type="email" maxlength="190" value="{{ old('email') }}" autocomplete="email">
                        @error('email') <small>{{ $message }}</small> @enderror
                    </label>
                    <label class="br-sales-field">
                        <span>{{ __('sales.phone') }}</span>
                        <input name="phone" type="tel" maxlength="40" value="{{ old('phone') }}" autocomplete="tel">
                        @error('phone') <small>{{ $message }}</small> @enderror
                    </label>
                    <label class="br-sales-field">
                        <span>{{ __('sales.level') }}</span>
                        <select name="level" required>
                            @foreach ($levelLabels as $value => $label)
                                <option value="{{ $value }}" @selected(old('level', 'trainee') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('level') <small>{{ $message }}</small> @enderror
                    </label>
                    <label class="br-sales-field">
                        <span>{{ __('sales.manager') }}</span>
                        <select name="manager_id">
                            <option value="">{{ __('sales.no_manager') }}</option>
                            @foreach ($teamLeaders as $leader)
                                <option value="{{ $leader->id }}" @selected((string) old('manager_id') === (string) $leader->id)>{{ $leader->name }}</option>
                            @endforeach
                        </select>
                        @error('manager_id') <small>{{ $message }}</small> @enderror
                    </label>
                    <label class="br-sales-field sm:col-span-2 flex items-start gap-3">
                        <input class="mt-1" type="checkbox" name="portal_access_enabled" value="1" @checked(old('portal_access_enabled'))>
                        <span>{{ __('sales.enable_portal_access') }}</span>
                    </label>
                    <label class="br-sales-field sm:col-span-2">
                        <span>{{ __('sales.notes') }}</span>
                        <textarea name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea>
                    </label>
                </div>
                <button type="submit" class="br-sales-primary">{{ __('sales.create_representative') }}</button>
            </form>

            <div class="br-sales-form br-sales-form--guide">
                <div class="br-sales-form__title">
                    <span class="br-sales-form__icon br-sales-form__icon--blue" aria-hidden="true">↗</span>
                    <div>
                        <h3>{{ __('sales.referral_link') }}</h3>
                        <p>{{ __('sales.referral_link_source') }}</p>
                    </div>
                </div>
                <div class="br-sales-referral-note">
                    <strong>{{ __('sales.no_automatic_transfer') }}</strong>
                    <p>{{ __('sales.trial_not_paid') }}</p>
                    @unless ($commissionPolicyEnabled)
                        <p class="mt-2 font-bold">{{ __('sales.commission_policy_disabled') }}</p>
                    @endunless
                </div>
                <div class="br-sales-mini-list">
                    <div><span>{{ number_format($commissionPolicy['first_payment_rate_basis_points'] / 100, 2) }}%</span><p>{{ __('sales.acquisition') }}</p></div>
                    <div><span>{{ number_format($commissionPolicy['renewal_rate_basis_points'] / 100, 2) }}%</span><p>{{ __('sales.renewal') }}</p></div>
                    <div><span>{{ $commissionPolicy['renewal_limit'] }}</span><p>{{ __('sales.renewal_window') }}</p></div>
                </div>
                <p class="br-sales-muted">{{ __('sales.policy_note', [
                'first_rate' => number_format($commissionPolicy['first_payment_rate_basis_points'] / 100, 2),
                'renewal_rate' => number_format($commissionPolicy['renewal_rate_basis_points'] / 100, 2),
                'renewal_limit' => $commissionPolicy['renewal_limit'],
                'window_months' => $commissionPolicy['renewal_window_months'],
            ]) }}</p>
            </div>
        </div>

        <div class="br-sales-table-wrap">
            <table class="br-sales-table">
                <thead>
                    <tr>
                        <th>{{ __('sales.full_name') }}</th>
                        <th>{{ __('sales.level') }}</th>
                        <th>{{ __('sales.referral_link') }}</th>
                        <th>{{ __('sales.leads') }}</th>
                        <th>{{ __('sales.commissions') }}</th>
                        <th>{{ __('sales.portal_access') }}</th>
                        <th>{{ __('sales.active') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($representatives as $representative)
                        <tr>
                            <td>
                                <strong>{{ $representative->name }}</strong>
                                <span>{{ $representative->email ?: $representative->phone ?: '—' }}</span>
                                @php
                                    $representativePolicy = $representativeCommissionPolicies->get($representative->getKey());
                                    $representativeAcquisitionRate = $representativePolicy?->acquisition_rate_basis_points
                                        ?? $representative->acquisition_rate_basis_points_override
                                        ?? $commissionPolicy['first_payment_rate_basis_points'];
                                    $representativeRenewalRate = $representativePolicy?->renewal_rate_basis_points
                                        ?? $representative->renewal_rate_basis_points_override
                                        ?? $commissionPolicy['renewal_rate_basis_points'];
                                @endphp
                                <details class="mt-2">
                                    <summary class="cursor-pointer text-sm font-semibold">{{ __('sales.configure_rep_policy') }}</summary>
                                    <form method="POST" action="{{ route('admin.sales.representatives.commission-policy', $representative) }}" class="mt-3 grid gap-2 rounded-lg border border-slate-200 p-3">
                                        @csrf
                                        <div class="grid grid-cols-2 gap-2">
                                            <label class="br-sales-field">
                                                <span>{{ __('sales.acquisition_rate_percent') }}</span>
                                                <input name="acquisition_rate_percent" type="number" min="0" max="100" step="0.01" value="{{ number_format($representativeAcquisitionRate / 100, 2, '.', '') }}" required>
                                            </label>
                                            <label class="br-sales-field">
                                                <span>{{ __('sales.renewal_rate_percent') }}</span>
                                                <input name="renewal_rate_percent" type="number" min="0" max="100" step="0.01" value="{{ number_format($representativeRenewalRate / 100, 2, '.', '') }}" required>
                                            </label>
                                            <label class="br-sales-field">
                                                <span>{{ __('sales.renewal_limit') }}</span>
                                                <input name="renewal_limit" type="number" min="0" max="24" value="{{ $representativePolicy?->renewal_limit ?? $commissionPolicy['renewal_limit'] }}" required>
                                            </label>
                                            <label class="br-sales-field">
                                                <span>{{ __('sales.renewal_window_months') }}</span>
                                                <input name="renewal_window_months" type="number" min="0" max="60" value="{{ $representativePolicy?->renewal_window_months ?? $commissionPolicy['renewal_window_months'] }}" required>
                                            </label>
                                            <label class="br-sales-field">
                                                <span>{{ __('sales.attribution_window_days') }}</span>
                                                <input name="attribution_window_days" type="number" min="1" max="90" value="{{ $representativePolicy?->attribution_window_days ?? $commissionPolicy['attribution_window_days'] }}" required>
                                            </label>
                                            <label class="br-sales-field">
                                                <span>{{ __('sales.effective_date') }}</span>
                                                <input name="effective_from" type="datetime-local" min="{{ now(config('app.timezone'))->addMinutes(1)->format('Y-m-d\\TH:i') }}" value="{{ now(config('app.timezone'))->addMinutes(5)->format('Y-m-d\\TH:i') }}" required>
                                            </label>
                                        </div>
                                        <label class="br-sales-field flex items-center gap-2">
                                            <input type="checkbox" name="subscriptions_enabled" value="1" @checked($representativePolicy?->subscriptions_enabled ?? $commissionPolicy['subscriptions_enabled'])>
                                            <span>{{ __('sales.subscriptions_enabled') }}</span>
                                        </label>
                                        <label class="br-sales-field flex items-center gap-2">
                                            <input type="checkbox" name="feature_invoices_enabled" value="1" @checked($representativePolicy?->feature_invoices_enabled ?? $commissionPolicy['feature_invoices_enabled'])>
                                            <span>{{ __('sales.feature_invoices_enabled') }}</span>
                                        </label>
                                        <label class="br-sales-field">
                                            <span>{{ __('sales.change_reason') }}</span>
                                            <input name="change_reason" type="text" minlength="8" maxlength="1000" required>
                                        </label>
                                        <button type="submit" class="br-sales-copy">{{ __('sales.save_rep_policy') }}</button>
                                    </form>
                                    @if ($representativePolicy)
                                        <span class="mt-2 block text-xs text-slate-500">{{ __('sales.rep_policy_effective') }} {{ $representativePolicy->effective_from?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</span>
                                    @else
                                        <span class="mt-2 block text-xs text-slate-500">{{ __('sales.rep_policy_inherits_global') }}</span>
                                    @endif
                                </details>
                            </td>
                            <td>
                                <form method="POST" action="{{ route('admin.sales.representatives.level', $representative) }}" class="br-sales-level-form">
                                    @csrf
                                    @method('PATCH')
                                    <select name="level" aria-label="{{ __('sales.level') }}">
                                        @foreach ($levelLabels as $value => $label)
                                            <option value="{{ $value }}" @selected($representative->level === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="br-sales-copy">{{ __('sales.update_level') }}</button>
                                </form>
                            </td>
                            <td>
                                <div class="br-sales-referral">
                                    <code>{{ $representative->referral_code }}</code>
                                    <button type="button" class="br-sales-copy" data-copy="{{ url('/r/'.$representative->referral_code) }}" data-copy-success-text="{{ __('sales.copied') }}" data-copy-failure-text="{{ __('sales.copy_failed') }}" aria-live="polite">{{ __('sales.copy_link') }}</button>
                                </div>
                            </td>
                            <td>{{ number_format($representative->leads_count) }}</td>
                            <td>{{ number_format($representative->commissions_count) }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.sales.representatives.portal-access', $representative) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="enabled" value="{{ $representative->portal_access_enabled ? 0 : 1 }}">
                                    <button type="submit" class="br-sales-status {{ $representative->portal_access_enabled ? 'is-active' : 'is-inactive' }}" @disabled(blank($representative->email) && ! $representative->portal_access_enabled)>
                                        {{ $representative->portal_access_enabled ? __('sales.disable_portal_access') : __('sales.enable_portal_access') }}
                                    </button>
                                </form>
                                <span class="mt-1 block text-xs text-slate-500">{{ $representative->user_id ? __('sales.portal_linked') : __('sales.portal_not_linked') }}</span>
                            </td>
                            <td>
                                <form method="POST" action="{{ route('admin.sales.representatives.status', $representative) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $representative->status === 'active' ? 'inactive' : 'active' }}">
                                    <button type="submit" class="br-sales-status {{ $representative->status === 'active' ? 'is-active' : 'is-inactive' }}">
                                        {{ $representative->status === 'active' ? __('sales.deactivate') : __('sales.activate') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="br-sales-empty">{{ __('sales.no_representatives') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="br-sales-pagination">{{ $representatives->links() }}</div>
    </section>

    @endif

    @if ($canManageSales)
    <section class="br-sales-section" id="leads">
        <div class="br-sales-section__heading">
            <div>
                <span class="br-sales-section__eyebrow">02 / {{ __('sales.leads') }}</span>
                <h2>{{ __('sales.leads') }}</h2>
                <p>{{ __('sales.leads_hint') }}</p>
            </div>
            <span class="br-sales-count">{{ $leads->total() }}</span>
        </div>

        <form method="POST" action="{{ route('admin.sales.leads.store') }}" class="br-sales-form br-sales-lead-form">
            @csrf
            <div class="br-sales-form__title">
                <span class="br-sales-form__icon" aria-hidden="true">＋</span>
                <div>
                    <h3>{{ __('sales.add_lead') }}</h3>
                    <p>{{ __('sales.trial_not_paid') }}</p>
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <label class="br-sales-field">
                    <span>{{ __('sales.business_name') }}</span>
                    <input name="business_name" required maxlength="160" value="{{ old('business_name') }}">
                    @error('business_name') <small>{{ $message }}</small> @enderror
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.contact_name') }}</span>
                    <input name="contact_name" maxlength="120" value="{{ old('contact_name') }}">
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.email') }}</span>
                    <input name="email" type="email" maxlength="190" value="{{ old('email') }}">
                    @error('email') <small>{{ $message }}</small> @enderror
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.phone') }}</span>
                    <input name="phone" type="tel" maxlength="40" value="{{ old('phone') }}">
                    @error('phone') <small>{{ $message }}</small> @enderror
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.business_type') }}</span>
                    <input name="business_type" maxlength="80" value="{{ old('business_type') }}">
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.assigned_representative') }}</span>
                    <select name="representative_id" required>
                        <option value="">{{ __('sales.choose_representative') }}</option>
                        @foreach ($activeRepresentatives as $representative)
                            <option value="{{ $representative->id }}" @selected((string) old('representative_id') === (string) $representative->id)>{{ $representative->name }}</option>
                        @endforeach
                    </select>
                    @error('representative_id') <small>{{ $message }}</small> @enderror
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.source') }}</span>
                    <select name="source" required>
                        @foreach (['field_visit', 'phone', 'social', 'referral', 'other'] as $source)
                            <option value="{{ $source }}" @selected(old('source', 'field_visit') === $source)>{{ $sourceLabels[$source] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.next_follow_up') }}</span>
                    <input name="next_follow_up_at" type="date" min="{{ now()->toDateString() }}" value="{{ old('next_follow_up_at') }}">
                </label>
            </div>
            <label class="br-sales-field mt-4">
                <span>{{ __('sales.notes') }}</span>
                <textarea name="notes" rows="2" maxlength="3000">{{ old('notes') }}</textarea>
            </label>
            <button type="submit" class="br-sales-primary">{{ __('sales.create_lead') }}</button>
        </form>

        <form method="GET" action="{{ route('admin.sales.index') }}" class="br-sales-filter">
            <input type="hidden" name="section" value="leads">
            <label class="br-sales-filter__search">
                <span class="sr-only">{{ __('sales.search_leads') }}</span>
                <input type="search" name="lead_search" value="{{ $leadSearch }}" placeholder="{{ __('sales.search_leads') }}">
            </label>
            <select name="lead_status" aria-label="{{ __('sales.filter_status') }}">
                <option value="">{{ __('sales.all_statuses') }}</option>
                @foreach ($leadStatusLabels as $value => $label)
                    <option value="{{ $value }}" @selected($leadStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="br-sales-secondary">{{ __('sales.filter') }}</button>
            @if ($leadSearch !== '' || $leadStatus !== '')
                <a href="{{ route('admin.sales.index', ['section' => 'leads']) }}" class="br-sales-clear">{{ __('sales.clear') }}</a>
            @endif
        </form>

        <div class="br-sales-lead-list">
            @forelse ($leads as $lead)
                <article class="br-sales-lead-card">
                    <div class="br-sales-lead-card__main">
                        <div class="br-sales-lead-card__top">
                            <div>
                                <h3>{{ $lead->business_name }}</h3>
                                <p>{{ $lead->contact_name ?: '—' }} · {{ $lead->email ?: $lead->phone ?: '—' }}</p>
                            </div>
                            <span class="br-sales-badge br-sales-badge--{{ $lead->status }}">{{ $leadStatusLabels[$lead->status] ?? $lead->status }}</span>
                        </div>
                        <div class="br-sales-meta">
                            <span>{{ __('sales.assigned_representative') }}: <strong>{{ $lead->representative?->name ?? '—' }}</strong></span>
                            <span>{{ __('sales.source') }}: <strong>{{ $sourceLabels[$lead->source] ?? $lead->source }}</strong></span>
                            <span>{{ __('sales.linked_workspace') }}: <strong>{{ $lead->tenant?->slug ?? __('sales.unlinked') }}</strong></span>
                        </div>
                        @if ($lead->notes)
                            <p class="br-sales-lead-notes">{{ $lead->notes }}</p>
                        @endif
                    </div>
                    <div class="br-sales-lead-card__actions">
                        @if ($lead->tenant_id === null && $lead->status !== 'lost')
                            <form method="POST" action="{{ route('admin.sales.leads.workspace', $lead) }}" class="br-sales-inline-form">
                                @csrf
                                @method('PATCH')
                                <label class="br-sales-field">
                                    <span>{{ __('sales.choose_workspace') }}</span>
                                    <select name="tenant_id" required>
                                        <option value="">{{ __('sales.choose_workspace') }}</option>
                                        @foreach ($availableWorkspaces as $workspace)
                                            <option value="{{ $workspace->id }}">
                                                {{ data_get($workspaceProfiles->get($workspace->getKey()), 'name.en') ?: data_get($workspaceProfiles->get($workspace->getKey()), 'name.ar') ?: $workspace->slug }}
                                                ({{ $workspace->slug }})
                                            </option>
                                        @endforeach
                                    </select>
                                </label>
                                <button type="submit" class="br-sales-secondary" @disabled($availableWorkspaces->isEmpty())>{{ __('sales.attach_workspace') }}</button>
                            </form>
                        @endif
                        @if (in_array($lead->status, ['new', 'contacted', 'qualified', 'trial_expired'], true))
                            <form method="POST" action="{{ route('admin.sales.leads.status', $lead) }}" class="br-sales-inline-form">
                                @csrf
                                @method('PATCH')
                                <label class="br-sales-field">
                                    <span>{{ __('sales.filter_status') }}</span>
                                    <select name="status">
                                        @foreach (['new', 'contacted', 'qualified', 'lost'] as $status)
                                            <option value="{{ $status }}" @selected($lead->status === $status)>{{ $leadStatusLabels[$status] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button type="submit" class="br-sales-secondary">{{ __('sales.update') }}</button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="br-sales-empty-panel">{{ __('sales.no_leads') }}</div>
            @endforelse
        </div>
        <div class="br-sales-pagination">{{ $leads->links() }}</div>
    </section>

    @endif

    @if ($canManagePayouts)
    <section class="br-sales-section" id="payables">
        <div class="br-sales-section__heading">
            <div>
                <span class="br-sales-section__eyebrow">Finance / {{ __('sales.payables') }}</span>
                <h2>{{ __('sales.payables') }}</h2>
                <p>{{ __('sales.payables_hint') }}</p>
            </div>
            <span class="br-sales-count">{{ $payables->total() }}</span>
        </div>
        <form method="POST" action="{{ route('admin.sales.payables.store') }}" class="br-sales-form mb-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <label class="br-sales-field">
                    <span>{{ __('sales.assigned_representative') }}</span>
                    <select name="representative_id" required>
                        <option value="">{{ __('sales.choose_representative') }}</option>
                        @foreach ($payableRepresentatives as $representative)
                            <option value="{{ $representative->id }}" @selected((string) old('representative_id') === (string) $representative->id)>{{ $representative->name }} · {{ $representative->status === 'active' ? __('sales.active') : __('sales.inactive') }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.payable_type') }}</span>
                    <select name="type" required>
                        @foreach (['bonus', 'reimbursement', 'performance_reward', 'other'] as $type)
                            <option value="{{ $type }}" @selected(old('type', 'bonus') === $type)>{{ __('sales.payable_'.$type) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="br-sales-field sm:col-span-2">
                    <span>{{ __('sales.payable_description') }}</span>
                    <input name="description" type="text" minlength="3" maxlength="160" value="{{ old('description') }}" required>
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.payable_amount') }}</span>
                    <input name="amount" type="number" min="0.01" step="0.01" value="{{ old('amount') }}" required>
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.payable_currency') }}</span>
                    <input name="currency" type="text" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" value="{{ old('currency', 'EGP') }}" required>
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.payable_due_at') }}</span>
                    <input name="due_at" type="date" value="{{ old('due_at') }}">
                </label>
                <label class="br-sales-field sm:col-span-2 xl:col-span-4">
                    <span>{{ __('sales.payable_notes') }}</span>
                    <input name="notes" type="text" maxlength="1000" value="{{ old('notes') }}">
                </label>
            </div>
            <div class="mt-4"><button type="submit" class="br-sales-primary">{{ __('sales.create_payable') }}</button></div>
        </form>
        @if ($canManagePayouts)
        <form id="sales-payout-form" method="POST" action="{{ route('admin.sales.payouts.store') }}" enctype="multipart/form-data" class="br-sales-form mb-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <label class="br-sales-field">
                    <span>{{ __('sales.payout_reference') }}</span>
                    <input name="payout_reference" type="text" minlength="4" maxlength="128" value="{{ old('payout_reference') }}" required>
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.payout_method') }}</span>
                    <select name="payout_method" required>
                        @foreach (['bank_transfer', 'mobile_wallet', 'cash', 'other'] as $method)
                            <option value="{{ $method }}" @selected(old('payout_method', 'bank_transfer') === $method)>{{ __('sales.'.$method) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="br-sales-field sm:col-span-2">
                    <span>{{ __('sales.payout_notes') }}</span>
                    <input name="notes" type="text" maxlength="1000" value="{{ old('notes') }}">
                </label>
                <label class="br-sales-field">
                    <span>{{ __('sales.transferred_at') }}</span>
                    <input name="transferred_at" type="datetime-local" max="{{ now(config('app.timezone'))->format('Y-m-d\\TH:i') }}" value="{{ old('transferred_at', now(config('app.timezone'))->format('Y-m-d\\TH:i')) }}">
                </label>
                <label class="br-sales-field sm:col-span-2 xl:col-span-4">
                    <span>{{ __('sales.transfer_proof') }}</span>
                    <input name="proof" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
                    <small>{{ __('sales.transfer_proof_hint') }}</small>
                </label>
            </div>
            <p class="br-sales-muted mt-3">{{ __('sales.payout_review_hint') }}</p>
        </form>
        @endif
        <div class="br-sales-table-wrap">
            <table class="br-sales-table">
                <thead><tr>
                    @if ($canManagePayouts)<th>{{ __('sales.select_for_payout') }}</th>@endif
                    <th>{{ __('sales.assigned_representative') }}</th><th>{{ __('sales.payable_description') }}</th>
                    <th>{{ __('sales.payable_amount') }}</th><th>{{ __('sales.paid_amount') }}</th>
                    <th>{{ __('sales.remaining_balance') }}</th><th>{{ __('sales.payout_status') }}</th>
                    @if ($canManagePayouts)<th>{{ __('sales.selected_payout_amount') }}</th>@endif
                </tr></thead>
                <tbody>
                    @forelse ($payables as $payable)
                        @php
                            $reservedPayableMinor = (int) ($reservedPayableAmounts[$payable->getKey()] ?? 0);
                            $remainingPayableMinor = max(
                                (int) $payable->amount_minor - (int) $payable->paid_amount_minor - $reservedPayableMinor,
                                0,
                            );
                        @endphp
                        <tr>
                            @if ($canManagePayouts)
                                <td>
                                    @if (in_array($payable->status, ['pending', 'partially_paid'], true) && $remainingPayableMinor > 0)
                                        <input form="sales-payout-form" type="checkbox" name="payable_ids[]" value="{{ $payable->id }}" aria-label="{{ __('sales.select_for_payout') }} {{ $payable->id }}">
                                        <input form="sales-payout-form" name="payable_amounts[{{ $payable->id }}]" type="number" min="0.01" max="{{ number_format($remainingPayableMinor / 100, 2, '.', '') }}" step="0.01" value="{{ number_format($remainingPayableMinor / 100, 2, '.', '') }}" class="mt-1 w-28">
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                            <td><strong>{{ $payable->representative?->name ?? '—' }}</strong></td>
                            <td><strong>{{ __('sales.payable_'.$payable->type) }}</strong><span>{{ $payable->description }}</span>@if ($payable->notes)<small>{{ $payable->notes }}</small>@endif</td>
                            <td>{{ number_format($payable->amount_minor / 100, 2) }} {{ $payable->currency }}</td>
                            <td>{{ number_format($payable->paid_amount_minor / 100, 2) }} {{ $payable->currency }}</td>
                            <td><strong>{{ number_format($remainingPayableMinor / 100, 2) }} {{ $payable->currency }}</strong></td>
                            <td><span class="br-sales-badge">{{ __('sales.'.$payable->status) }}</span></td>
                            <td>
                                @if ($reservedPayableMinor > 0)
                                    <span class="br-sales-muted">{{ __('sales.reserved_for_review') }}: {{ number_format($reservedPayableMinor / 100, 2) }} {{ $payable->currency }}</span>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canManagePayouts ? 8 : 7 }}" class="br-sales-empty">{{ __('sales.no_payables') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="br-sales-pagination">{{ $payables->links() }}</div>
    </section>
    @endif

    <section class="br-sales-section" id="commissions">
        <div class="br-sales-section__heading">
            <div>
                <span class="br-sales-section__eyebrow">03 / {{ __('sales.commissions') }}</span>
                <h2>{{ __('sales.commissions') }}</h2>
                <p>{{ __('sales.commissions_hint') }}</p>
            </div>
            <span class="br-sales-count">{{ $commissions->total() }}</span>
        </div>

        <div class="br-sales-currency-grid">
            @forelse ($currencySummaries as $summary)
                <article class="br-sales-currency-card">
                    <span>{{ $summary->currency }}</span>
                    <div>
                        <small>{{ __('sales.pending') }}</small>
                        <strong>{{ number_format(((int) $summary->pending_minor) / 100, 2) }}</strong>
                    </div>
                    <div>
                        <small>{{ __('sales.paid') }}</small>
                        <strong>{{ number_format(((int) $summary->paid_minor) / 100, 2) }}</strong>
                    </div>
                </article>
            @empty
                <div class="br-sales-empty-panel">{{ __('sales.no_currency_balances') }}</div>
            @endforelse
        </div>

        <form method="GET" action="{{ route('admin.sales.index') }}" class="br-sales-filter">
            <input type="hidden" name="section" value="commissions">
            <label class="br-sales-filter__search">
                <span class="sr-only">{{ $canManageSales ? __('sales.search_commissions') : __('sales.search_commissions_finance') }}</span>
                <input type="search" name="commission_search" value="{{ $commissionSearch }}" placeholder="{{ $canManageSales ? __('sales.search_commissions') : __('sales.search_commissions_finance') }}">
            </label>
            <select name="commission_status" aria-label="{{ __('sales.all_commission_statuses') }}">
                <option value="">{{ __('sales.all_commission_statuses') }}</option>
                @foreach (['pending', 'paid', 'void'] as $status)
                    <option value="{{ $status }}" @selected($commissionStatus === $status)>{{ __('sales.'.$status) }}</option>
                @endforeach
            </select>
            <button type="submit" class="br-sales-secondary">{{ __('sales.filter') }}</button>
            @if ($commissionSearch !== '' || $commissionStatus !== '')
                <a href="{{ route('admin.sales.index', ['section' => 'commissions']) }}" class="br-sales-clear">{{ __('sales.clear') }}</a>
            @endif
        </form>

        @if ($canManagePayouts)
            <p class="br-sales-muted mt-3">{{ __('sales.partial_payout_hint') }}</p>
        @endif

        <div class="br-sales-table-wrap">
            <table class="br-sales-table br-sales-commission-table">
                <thead>
                    <tr>
                        @if ($canManagePayouts)<th>{{ __('sales.select_for_payout') }}</th>@endif
                        <th>{{ __('sales.assigned_representative') }}</th>
                        <th>{{ $canManageSales ? __('sales.business_name') : __('sales.workspace_reference') }}</th>
                        <th>{{ __('sales.commission_records') }}</th>
                        <th>{{ __('sales.base_amount') }}</th>
                        <th>{{ __('sales.rate') }}</th>
                        <th>{{ __('sales.commission') }}</th>
                        <th>{{ __('sales.paid_amount') }}</th>
                        <th>{{ __('sales.remaining_balance') }}</th>
                        <th>{{ __('sales.earned_at') }}</th>
                        <th>{{ __('sales.payout_status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($commissions as $commission)
                        @php
                            $reservedCommissionMinor = (int) ($reservedCommissionAmounts[$commission->getKey()] ?? 0);
                            $remainingMinor = max(
                                (int) $commission->amount_minor - (int) $commission->paid_amount_minor - $reservedCommissionMinor,
                                0,
                            );
                        @endphp
                        <tr>
                            @if ($canManagePayouts)
                                <td>
                                    @if (in_array($commission->status, ['pending', 'partially_paid'], true) && $remainingMinor > 0)
                                        <input form="sales-payout-form" type="checkbox" name="commission_ids[]" value="{{ $commission->id }}" aria-label="{{ __('sales.select_for_payout') }} {{ $commission->id }}">
                                        <input form="sales-payout-form" name="amounts[{{ $commission->id }}]" type="number" min="0.01" max="{{ number_format($remainingMinor / 100, 2, '.', '') }}" step="0.01" value="{{ number_format($remainingMinor / 100, 2, '.', '') }}" class="mt-1 w-28">
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                            <td><strong>{{ $commission->representative?->name ?? '—' }}</strong></td>
                            <td>
                                @if ($canManageSales)
                                    <strong>{{ $commission->lead?->business_name ?? '—' }}</strong>
                                @else
                                    <strong>{{ __('sales.workspace_reference', ['id' => $commission->tenant_id]) }}</strong>
                                @endif
                                <span>{{ $commission->payment?->reference ?? '—' }}</span>
                            </td>
                            <td>{{ $commission->commission_type === 'acquisition' ? __('sales.acquisition') : __('sales.renewal') }}</td>
                            <td>{{ number_format($commission->base_amount_minor / 100, 2) }} {{ $commission->currency }}</td>
                            <td>{{ number_format($commission->rate_basis_points / 100, 2) }}%</td>
                            <td><strong>{{ number_format($commission->amount_minor / 100, 2) }} {{ $commission->currency }}</strong></td>
                            <td>{{ number_format($commission->paid_amount_minor / 100, 2) }} {{ $commission->currency }}</td>
                            <td>{{ number_format($remainingMinor / 100, 2) }} {{ $commission->currency }}</td>
                            <td>{{ $commission->earned_at?->timezone(config('app.timezone'))->format('Y-m-d') ?? '—' }}</td>
                            <td>
                                @if (! empty($commission->metadata['post_payout_refund_reviews'] ?? []))
                                    <span class="br-sales-badge br-sales-badge--review">{{ __('sales.refund_review') }}</span>
                                @elseif ($commission->status === 'paid')
                                    <span class="br-sales-badge br-sales-badge--paid">{{ __('sales.paid') }}</span>
                                    <span class="br-sales-reference">{{ $commission->payout_reference }}</span>
                                @elseif ($commission->status === 'partially_paid')
                                    <span class="br-sales-badge">{{ __('sales.partially_paid') }}</span>
                                @elseif ($commission->status === 'void')
                                    <span class="br-sales-badge br-sales-badge--lost">{{ __('sales.void') }}</span>
                                @else
                                    <span class="br-sales-badge">{{ __('sales.pending') }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canManagePayouts ? 11 : 10 }}" class="br-sales-empty">{{ __('sales.no_commissions') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($canManagePayouts)
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <button type="submit" form="sales-payout-form" class="br-sales-primary">{{ __('sales.record_selected_payout') }}</button>
                <span class="br-sales-muted">{{ __('sales.unified_payout_selection_hint') }}</span>
            </div>
        @endif

        <div class="br-sales-pagination">{{ $commissions->links() }}</div>

        @if ($canManagePayouts)
        <section class="br-sales-section mt-6" id="payout-history">
            <div class="br-sales-section__heading">
                <div>
                    <span class="br-sales-section__eyebrow">04 / {{ __('sales.payout_history') }}</span>
                    <h2>{{ __('sales.payout_history') }}</h2>
                    <p>{{ __('sales.payout_history_hint') }}</p>
                </div>
            </div>
            <div class="br-sales-table-wrap">
                <table class="br-sales-table">
                    <thead>
                        <tr>
                            <th>{{ __('sales.assigned_representative') }}</th>
                            <th>{{ __('sales.payout_reference') }}</th>
                            <th>{{ __('sales.payout_method') }}</th>
                            <th>{{ __('sales.payout_items') }}</th>
                            <th>{{ __('sales.commission') }}</th>
                            <th>{{ __('sales.payout_status') }}</th>
                            <th>{{ __('sales.paid_at') }}</th>
                            <th>{{ __('sales.finance_review') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($payouts as $payout)
                            @php
                                $canReviewPayout = auth()->user()?->platformAdmin?->hasPlatformPermission('sales.payouts.review') === true;
                                $canReviewThisPayout = $canReviewPayout && $payout->status === 'pending_review'
                                    && (int) $payout->created_by !== (int) auth()->id();
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $payout->representative?->name ?? '—' }}</strong>
                                    <span>{{ __('sales.created_by') }}: {{ $payout->creator?->name ?? '—' }}</span>
                                    @if ($payout->reviewer)
                                        <span>{{ __('sales.reviewed_by') }}: {{ $payout->reviewer->name }}</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $payout->payout_reference }}
                                    @if ($payout->proof_path)
                                        <a href="{{ route('admin.sales.payouts.proof', $payout) }}" class="br-sales-reference">{{ __('sales.view_transfer_proof') }}</a>
                                    @endif
                                </td>
                                <td>{{ __('sales.'.$payout->payout_method) }}</td>
                                <td>
                                    {{ $payout->items->count() }} {{ __('sales.commission_records') }}
                                    <span>{{ $payout->payableItems->count() }} {{ __('sales.manual_payables') }}</span>
                                </td>
                                <td><strong>{{ number_format($payout->total_amount_minor / 100, 2) }} {{ $payout->currency }}</strong></td>
                                <td><span class="br-sales-badge">{{ __('sales.payout_status_'.$payout->status) }}</span></td>
                                <td>{{ $payout->paid_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '—' }}</td>
                                <td>
                                    @if ($canReviewThisPayout)
                                        <form method="POST" action="{{ route('admin.sales.payouts.review', $payout) }}" class="grid min-w-64 gap-2">
                                            @csrf
                                            @method('PATCH')
                                            <input name="review_notes" type="text" minlength="8" maxlength="1000" placeholder="{{ __('sales.review_notes') }}">
                                            <div class="flex flex-wrap gap-2">
                                                <button name="decision" value="approve" type="submit" class="br-sales-secondary">{{ __('sales.approve_payout') }}</button>
                                                <button name="decision" value="reject" type="submit" class="br-sales-copy">{{ __('sales.reject_payout') }}</button>
                                            </div>
                                        </form>
                                    @elseif ($payout->status === 'requires_correction' && (int) $payout->created_by === (int) auth()->id())
                                        <form method="POST" action="{{ route('admin.sales.payouts.proof.update', $payout) }}" enctype="multipart/form-data" class="grid min-w-64 gap-2">
                                            @csrf
                                            @method('PATCH')
                                            <small>{{ $payout->review_notes }}</small>
                                            <input name="proof" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
                                            <input name="notes" type="text" maxlength="1000" placeholder="{{ __('sales.payout_notes') }}">
                                            <button type="submit" class="br-sales-secondary">{{ __('sales.resubmit_payout_proof') }}</button>
                                        </form>
                                    @elseif ($payout->status === 'requires_correction')
                                        <span class="br-sales-muted">{{ __('sales.awaiting_payout_correction') }}</span>
                                    @elseif ($payout->status === 'pending_review')
                                        <span class="br-sales-muted">{{ __('sales.pending_review') }}</span>
                                    @elseif ($payout->review_notes)
                                        <small>{{ $payout->review_notes }}</small>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="br-sales-empty">{{ __('sales.no_payouts') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="br-sales-pagination">{{ $payouts->links() }}</div>
        </section>
        @endif

        <p class="br-sales-footer-note">{{ __('sales.no_automatic_transfer') }}</p>
    </section>
</div>

<script>
    const salesCopyButtons = document.querySelectorAll('[data-copy]');

    if (salesCopyButtons.length > 0) {
        const copySalesReferralLink = async (value) => {
            if (navigator.clipboard?.writeText && window.isSecureContext) {
                try {
                    await navigator.clipboard.writeText(value);

                    return true;
                } catch {}
            }

            const fallback = document.createElement('textarea');
            fallback.value = value;
            fallback.setAttribute('readonly', '');
            fallback.setAttribute('aria-hidden', 'true');
            fallback.style.position = 'fixed';
            fallback.style.insetInlineStart = '-9999px';
            fallback.style.top = '0';
            document.body.append(fallback);
            fallback.select();
            fallback.setSelectionRange(0, fallback.value.length);

            try {
                return document.execCommand('copy');
            } catch {
                return false;
            } finally {
                fallback.remove();
            }
        };

        document.addEventListener('click', async (event) => {
            const target = event.target;
            const button = target instanceof Element ? target.closest('[data-copy]') : null;

            if (!(button instanceof HTMLButtonElement) || button.getAttribute('aria-busy') === 'true') {
                return;
            }

            const value = button.dataset.copy;

            if (!value) {
                return;
            }

            const previous = button.textContent ?? '';
            button.setAttribute('aria-busy', 'true');

            const copied = await copySalesReferralLink(value);

            button.removeAttribute('aria-busy');
            button.textContent = copied
                ? button.dataset.copySuccessText ?? previous
                : button.dataset.copyFailureText ?? previous;

            window.setTimeout(() => {
                button.textContent = previous;
            }, 1600);
        });
    }
</script>
@endsection
