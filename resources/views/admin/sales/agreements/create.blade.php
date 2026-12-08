@extends('layouts.admin')

@section('title', __('sales.add_agreement').' — BookResa')
@section('heading', __('sales.add_agreement'))

@section('content')
@php
    $agreementRepresentativeId = (int) old('agreement_representative_id', request()->query('representative_id', $activeRepresentatives->first()?->getKey() ?? 0));
    $selectedAgreementRepresentative = $activeRepresentatives->firstWhere('id', $agreementRepresentativeId)
        ?? $activeRepresentatives->first();
    $selectedAgreementPolicy = $selectedAgreementRepresentative
        ? $representativeCommissionPolicies->get($selectedAgreementRepresentative->getKey())
        : null;
    $selectedAgreementHasLegacyRates = $selectedAgreementRepresentative !== null && (
        $selectedAgreementRepresentative->acquisition_rate_basis_points_override !== null
        || $selectedAgreementRepresentative->renewal_rate_basis_points_override !== null
    );
    $selectedAgreementAcquisitionRate = $selectedAgreementPolicy?->acquisition_rate_basis_points
        ?? $selectedAgreementRepresentative?->acquisition_rate_basis_points_override
        ?? $commissionPolicy['first_payment_rate_basis_points'];
    $selectedAgreementRenewalRate = $selectedAgreementPolicy?->renewal_rate_basis_points
        ?? $selectedAgreementRepresentative?->renewal_rate_basis_points_override
        ?? $commissionPolicy['renewal_rate_basis_points'];
    $selectedAgreementSource = $selectedAgreementPolicy !== null
        ? 'individual'
        : ($selectedAgreementHasLegacyRates ? 'legacy' : 'global');
    $selectedAgreementSourceLabel = $selectedAgreementPolicy !== null
        ? __('sales.individual_policy_active')
        : ($selectedAgreementHasLegacyRates ? __('sales.legacy_individual_rates') : __('sales.uses_global_default'));
@endphp

<div class="br-sales-page br-sales-agreement-create-page">
    <header class="br-sales-hero">
        <div class="br-sales-hero__content">
            <span class="br-sales-eyebrow">{{ __('sales.individual_agreements') }}</span>
            <h1>{{ __('sales.add_agreement') }}</h1>
            <p>{{ __('sales.agreement_form_description') }}</p>
        </div>
        <div class="br-sales-hero__meta">
            <a href="{{ route('admin.sales.index', ['section' => 'agreements']) }}">
                {{ __('sales.back_to_agreements') }}
            </a>
        </div>
    </header>

    <div class="br-sales-agreement-inheritance">
        <div class="br-sales-agreement-inheritance__copy">
            <span class="br-sales-agreement-inheritance__eyebrow">{{ __('sales.global_default') }}</span>
            <strong>{{ __('sales.global_default_title') }}</strong>
            <p>{{ __('sales.global_default_description') }}</p>
        </div>
        <div class="br-sales-agreement-inheritance__rates">
            <div>
                <span>{{ __('sales.acquisition') }}</span>
                <strong>{{ number_format($commissionPolicy['first_payment_rate_basis_points'] / 100, 2) }}%</strong>
            </div>
            <div>
                <span>{{ __('sales.renewal') }}</span>
                <strong>{{ number_format($commissionPolicy['renewal_rate_basis_points'] / 100, 2) }}%</strong>
            </div>
            <a href="{{ route('admin.sales.index', ['section' => 'policy']) }}">{{ __('sales.policy_settings') }}</a>
        </div>
    </div>

    <div class="br-sales-agreement-version-note">
        <span aria-hidden="true">i</span>
        <p>{{ __('sales.agreement_versioning_notice') }}</p>
    </div>

    <section class="br-sales-section">
        <div class="br-sales-section__heading">
            <div>
                <span class="br-sales-section__eyebrow">01 / {{ __('sales.individual_agreements') }}</span>
                <h2>{{ __('sales.agreement_form_title') }}</h2>
                <p>{{ __('sales.agreement_form_description') }}</p>
            </div>
        </div>

        <div class="br-sales-agreement-workspace">
            <div class="br-sales-agreement-builder">
                <div class="br-sales-agreement-builder__heading">
                    <span class="br-sales-form__icon" aria-hidden="true">%</span>
                    <div>
                        <h3>{{ __('sales.agreement_form_title') }}</h3>
                        <p>{{ __('sales.agreement_form_description') }}</p>
                    </div>
                </div>

                @if ($activeRepresentatives->isNotEmpty())
                    <form
                        id="sales-agreement-form"
                        method="POST"
                        action="{{ $selectedAgreementRepresentative ? route('admin.sales.representatives.commission-policy', $selectedAgreementRepresentative) : '#' }}"
                        class="br-sales-form br-sales-agreement-form"
                        data-sales-agreement-form
                        data-preserve-values="{{ session()->has('_old_input') ? 'true' : 'false' }}"
                    >
                        @csrf
                        <label class="br-sales-field">
                            <span>{{ __('sales.choose_representative') }}</span>
                            <select id="sales-agreement-representative" name="agreement_representative_id" data-sales-agreement-select required>
                                @foreach ($activeRepresentatives as $representative)
                                    @php
                                        $optionPolicy = $representativeCommissionPolicies->get($representative->getKey());
                                        $optionLatestPolicy = $latestRepresentativeCommissionPolicies->get($representative->getKey());
                                        $optionLatestEffectiveAt = $optionLatestPolicy?->effective_from?->timezone(config('app.timezone'));
                                        $optionMinimumEffectiveAt = $optionLatestEffectiveAt && $optionLatestEffectiveAt->greaterThan(now(config('app.timezone')))
                                            ? $optionLatestEffectiveAt
                                            : now(config('app.timezone'));
                                        $optionNextEffectiveMinimum = $optionMinimumEffectiveAt->startOfMinute()->addMinute()->format('Y-m-d\\\\TH:i');
                                        $optionHasLegacyRates = $representative->acquisition_rate_basis_points_override !== null
                                            || $representative->renewal_rate_basis_points_override !== null;
                                        $optionAcquisitionRate = $optionPolicy?->acquisition_rate_basis_points
                                            ?? $representative->acquisition_rate_basis_points_override
                                            ?? $commissionPolicy['first_payment_rate_basis_points'];
                                        $optionRenewalRate = $optionPolicy?->renewal_rate_basis_points
                                            ?? $representative->renewal_rate_basis_points_override
                                            ?? $commissionPolicy['renewal_rate_basis_points'];
                                        $optionSource = $optionPolicy !== null
                                            ? 'individual'
                                            : ($optionHasLegacyRates ? 'legacy' : 'global');
                                        $optionSourceLabel = $optionPolicy !== null
                                            ? __('sales.individual_policy_active')
                                            : ($optionHasLegacyRates ? __('sales.legacy_individual_rates') : __('sales.uses_global_default'));
                                    @endphp
                                    <option
                                        value="{{ $representative->getKey() }}"
                                        data-action="{{ route('admin.sales.representatives.commission-policy', $representative) }}"
                                        data-acquisition-rate="{{ number_format($optionAcquisitionRate / 100, 2, '.', '') }}"
                                        data-renewal-rate="{{ number_format($optionRenewalRate / 100, 2, '.', '') }}"
                                        data-renewal-limit="{{ $optionPolicy?->renewal_limit ?? $commissionPolicy['renewal_limit'] }}"
                                        data-renewal-window="{{ $optionPolicy?->renewal_window_months ?? $commissionPolicy['renewal_window_months'] }}"
                                        data-attribution-days="{{ $optionPolicy?->attribution_window_days ?? $commissionPolicy['attribution_window_days'] }}"
                                        data-subscriptions-enabled="{{ (int) ($optionPolicy?->subscriptions_enabled ?? $commissionPolicy['subscriptions_enabled']) }}"
                                        data-feature-invoices-enabled="{{ (int) ($optionPolicy?->feature_invoices_enabled ?? $commissionPolicy['feature_invoices_enabled']) }}"
                                        data-current-source="{{ $optionSource }}"
                                        data-current-source-label="{{ $optionSourceLabel }}"
                                        data-current-effective="{{ $optionPolicy?->effective_from?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '' }}"
                                        data-current-reason="{{ $optionPolicy?->change_reason ?? '' }}"
                                        data-next-effective-min="{{ $optionNextEffectiveMinimum }}"
                                        @selected((int) $representative->getKey() === (int) ($selectedAgreementRepresentative?->getKey() ?? 0))
                                    >
                                        {{ $representative->name }} — {{ $representative->email ?: $representative->phone ?: '—' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('agreement_representative_id') <small>{{ $message }}</small> @enderror
                        </label>

                        <div class="br-sales-agreement-live">
                            <div class="br-sales-agreement-live__top">
                                <span>{{ __('sales.agreement_current_terms') }}</span>
                                <span class="br-sales-badge" data-agreement-source data-source="{{ $selectedAgreementSource }}">{{ $selectedAgreementSourceLabel }}</span>
                            </div>
                            <div class="br-sales-agreement-live__rates">
                                <div>
                                    <span>{{ __('sales.acquisition') }}</span>
                                    <strong data-agreement-acquisition>{{ number_format($selectedAgreementAcquisitionRate / 100, 2) }}%</strong>
                                </div>
                                <div>
                                    <span>{{ __('sales.renewal') }}</span>
                                    <strong data-agreement-renewal>{{ number_format($selectedAgreementRenewalRate / 100, 2) }}%</strong>
                                </div>
                            </div>
                            <p data-agreement-effective
                               data-prefix="{{ __('sales.rep_policy_effective') }}"
                               data-legacy-label="{{ __('sales.legacy_individual_rates') }}"
                               data-default-label="{{ __('sales.rep_policy_inherits_global') }}">
                                @if ($selectedAgreementPolicy)
                                    {{ __('sales.rep_policy_effective') }} {{ $selectedAgreementPolicy->effective_from?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '—' }}
                                @elseif ($selectedAgreementHasLegacyRates)
                                    {{ __('sales.legacy_individual_rates') }}
                                @else
                                    {{ __('sales.rep_policy_inherits_global') }}
                                @endif
                            </p>
                            <p class="br-sales-agreement-live__reason" data-agreement-reason @if (! $selectedAgreementPolicy?->change_reason) hidden @endif>{{ $selectedAgreementPolicy?->change_reason }}</p>
                        </div>

                        <div class="br-sales-agreement-form__fields">
                            <label class="br-sales-field">
                                <span>{{ __('sales.acquisition_rate_percent') }}</span>
                                <input name="acquisition_rate_percent" type="number" min="0" max="100" step="0.01" value="{{ old('acquisition_rate_percent', number_format($selectedAgreementAcquisitionRate / 100, 2, '.', '')) }}" required>
                                @error('acquisition_rate_percent') <small>{{ $message }}</small> @enderror
                            </label>
                            <label class="br-sales-field">
                                <span>{{ __('sales.renewal_rate_percent') }}</span>
                                <input name="renewal_rate_percent" type="number" min="0" max="100" step="0.01" value="{{ old('renewal_rate_percent', number_format($selectedAgreementRenewalRate / 100, 2, '.', '')) }}" required>
                                @error('renewal_rate_percent') <small>{{ $message }}</small> @enderror
                            </label>
                            <label class="br-sales-field">
                                <span>{{ __('sales.renewal_limit') }}</span>
                                <input name="renewal_limit" type="number" min="0" max="24" value="{{ old('renewal_limit', $selectedAgreementPolicy?->renewal_limit ?? $commissionPolicy['renewal_limit']) }}" required>
                            </label>
                            <label class="br-sales-field">
                                <span>{{ __('sales.renewal_window_months') }}</span>
                                <input name="renewal_window_months" type="number" min="0" max="60" value="{{ old('renewal_window_months', $selectedAgreementPolicy?->renewal_window_months ?? $commissionPolicy['renewal_window_months']) }}" required>
                            </label>
                            <label class="br-sales-field">
                                <span>{{ __('sales.attribution_window_days') }}</span>
                                <input name="attribution_window_days" type="number" min="1" max="90" value="{{ old('attribution_window_days', $selectedAgreementPolicy?->attribution_window_days ?? $commissionPolicy['attribution_window_days']) }}" required>
                            </label>
                            <label class="br-sales-field">
                                <span>{{ __('sales.effective_date') }}</span>
                                <input name="effective_from" type="datetime-local" min="{{ now(config('app.timezone'))->addMinutes(1)->format('Y-m-d\\TH:i') }}" value="{{ old('effective_from', now(config('app.timezone'))->addMinutes(5)->format('Y-m-d\\TH:i')) }}" required>
                            </label>
                        </div>

                        <div class="br-sales-agreement-switches">
                            <label class="br-sales-field">
                                <input type="checkbox" name="subscriptions_enabled" value="1" @checked(session()->has('_old_input') ? old('subscriptions_enabled') : ($selectedAgreementPolicy?->subscriptions_enabled ?? $commissionPolicy['subscriptions_enabled']))>
                                <span>{{ __('sales.subscriptions_enabled') }}</span>
                            </label>
                            <label class="br-sales-field">
                                <input type="checkbox" name="feature_invoices_enabled" value="1" @checked(session()->has('_old_input') ? old('feature_invoices_enabled') : ($selectedAgreementPolicy?->feature_invoices_enabled ?? $commissionPolicy['feature_invoices_enabled']))>
                                <span>{{ __('sales.feature_invoices_enabled') }}</span>
                            </label>
                        </div>

                        <label class="br-sales-field">
                            <span>{{ __('sales.change_reason') }}</span>
                            <textarea name="change_reason" rows="2" minlength="8" maxlength="1000" required>{{ old('change_reason') }}</textarea>
                            @error('change_reason') <small>{{ $message }}</small> @enderror
                        </label>

                        <p class="br-sales-agreement-footnote">{{ __('sales.agreement_new_terms_note') }}</p>
                        <button type="submit" class="br-sales-primary">{{ __('sales.save_rep_policy') }}</button>
                    </form>
                @else
                    <div class="br-sales-agreement-empty">
                        <strong>{{ __('sales.agreement_no_active_representatives') }}</strong>
                        <p>{{ __('sales.no_representatives') }}</p>
                        <a href="{{ route('admin.sales.index', ['section' => 'representatives']) }}" class="br-sales-secondary">{{ __('sales.add_representative') }}</a>
                    </div>
                @endif
            </div>
        </div>


    </section>
</div>

<script>
    (() => {
        const form = document.querySelector('[data-sales-agreement-form]');
        const selector = form?.querySelector('[data-sales-agreement-select]');
        if (!form || !selector) return;

        const source = form.querySelector('[data-agreement-source]');
        const acquisition = form.querySelector('[data-agreement-acquisition]');
        const renewal = form.querySelector('[data-agreement-renewal]');
        const effective = form.querySelector('[data-agreement-effective]');
        const reason = form.querySelector('[data-agreement-reason]');
        const effectiveFrom = form.elements.namedItem('effective_from');

        const updateAgreement = (refreshFields = true) => {
            const option = selector.selectedOptions[0];
            if (!option) return;

            if (option.dataset.action) form.action = option.dataset.action;

            const values = {
                acquisition_rate_percent: option.dataset.acquisitionRate,
                renewal_rate_percent: option.dataset.renewalRate,
                renewal_limit: option.dataset.renewalLimit,
                renewal_window_months: option.dataset.renewalWindow,
                attribution_window_days: option.dataset.attributionDays,
            };

            if (effectiveFrom) {
                const minimum = option.dataset.nextEffectiveMin ?? '';
                if (minimum) {
                    effectiveFrom.min = minimum;
                    if (refreshFields && (!effectiveFrom.value || effectiveFrom.value < minimum)) {
                        effectiveFrom.value = minimum;
                    }
                }
            }

            if (refreshFields) {
                Object.entries(values).forEach(([name, value]) => {
                    const field = form.elements.namedItem(name);
                    if (field && value !== undefined) field.value = value;
                });

                const subscriptions = form.elements.namedItem('subscriptions_enabled');
                const featureInvoices = form.elements.namedItem('feature_invoices_enabled');
                if (subscriptions) subscriptions.checked = option.dataset.subscriptionsEnabled === '1';
                if (featureInvoices) featureInvoices.checked = option.dataset.featureInvoicesEnabled === '1';
            }

            const sourceKey = option.dataset.currentSource ?? 'global';
            if (source) {
                source.textContent = option.dataset.currentSourceLabel ?? '';
                source.dataset.source = sourceKey;
                source.classList.toggle('br-sales-badge--paid', sourceKey === 'individual');
            }

            if (acquisition) acquisition.textContent = (option.dataset.acquisitionRate ?? '0.00') + '%';
            if (renewal) renewal.textContent = (option.dataset.renewalRate ?? '0.00') + '%';

            if (effective) {
                const effectiveAt = option.dataset.currentEffective ?? '';
                effective.textContent = effectiveAt
                    ? (effective.dataset.prefix ?? '') + ' ' + effectiveAt
                    : sourceKey === 'legacy'
                        ? (effective.dataset.legacyLabel ?? '')
                        : (effective.dataset.defaultLabel ?? '');
            }

            if (reason) {
                const value = option.dataset.currentReason ?? '';
                reason.textContent = value;
                reason.hidden = value === '';
            }
        };

        updateAgreement(form.dataset.preserveValues !== 'true');
        selector.addEventListener('change', () => updateAgreement(true));
    })();
</script>
@endsection
