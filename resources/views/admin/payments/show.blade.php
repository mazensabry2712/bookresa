@extends('layouts.admin')

@section('title', __('Payment').' — BookResa')
@section('heading', __('Payment'))

@section('content')
@php
    $remainingRefundMinor = max((int) $payment->amount_minor - (int) $payment->refunded_amount_minor, 0);
    $isSubscriptionPayment = $payment->payable_type === (new \App\Domain\Billing\Models\Subscription())->getMorphClass();
    $isModulePurchase = $modulePurchase !== null;
    $isFeatureInvoicePayment = $featureInvoice !== null;
    $businessName = data_get($payment->tenant?->profile?->name, app()->getLocale())
        ?? data_get($payment->tenant?->profile?->name, 'en')
        ?? data_get($payment->tenant?->profile?->name, 'ar')
        ?? $payment->tenant?->slug
        ?? __('Workspace unavailable');
    $settlementReview = data_get($payment->metadata, 'workspace_feature_invoice_settlement_review');
    $financeReviewRequired = is_array($settlementReview) && ($settlementReview['status'] ?? null) === 'required';
    $statusValue = $payment->status->value;
    $statusClass = match ($statusValue) {
        'paid' => 'is-paid', 'pending', 'processing' => 'is-pending',
        'failed' => 'is-failed', 'refunded' => 'is-refunded', default => 'is-neutral',
    };
@endphp
<div class="br-payments-page br-payment-detail-page">
    <div class="br-payment-detail-heading">
        <div class="br-payment-detail-heading__main">
            <a href="{{ route('admin.payments.index') }}" class="br-payment-back">{{ __('Back to payments') }}</a>
            <p class="br-payments-eyebrow">{{ __('Payment details') }}</p>
            <h2 class="br-payments-title">{{ $payment->reference }}</h2>
            <p class="br-payments-description">{{ $businessName }} · {{ str($payment->provider)->headline()->toString() }}</p>
        </div>
        <div class="br-payment-detail-heading__badges">
            <span class="br-payments-badge {{ $statusClass }}">{{ __('platform.statuses.'.$statusValue) }}</span>
            <span class="br-payments-flow {{ $isModulePurchase ? 'is-module-addon' : (($isSubscriptionPayment || $isFeatureInvoicePayment) ? 'is-subscription' : 'is-booking') }}">{{ $isModulePurchase ? __('app.module_ui.module_addon_payment') : ($isFeatureInvoicePayment ? __('app.feature_invoice_admin_ui.single') : ($isSubscriptionPayment ? __('BookResa subscription') : __('Workspace booking'))) }}</span>
        </div>
    </div>

    @if ($financeReviewRequired)
        <section class="br-payment-panel mt-5 border border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30" role="alert">
            <div class="br-payment-panel__heading">
                <div>
                    <p class="br-payments-eyebrow">{{ app()->isLocale('ar') ? 'مراجعة مالية مطلوبة' : 'Finance review required' }}</p>
                    <h3 class="text-base font-bold text-amber-950 dark:text-amber-100">{{ app()->isLocale('ar') ? 'تم تأكيد تحصيل إضافي لنفس الفاتورة' : 'A second successful payment was reported for an already settled invoice' }}</h3>
                </div>
                <span class="rounded-full border border-amber-300 px-3 py-1 text-xs font-bold text-amber-900 dark:border-amber-700 dark:text-amber-100">{{ app()->isLocale('ar') ? 'مفتوح' : 'Open' }}</span>
            </div>
            <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-amber-800 dark:text-amber-300">{{ app()->isLocale('ar') ? 'سبب المراجعة' : 'Review reason' }}</dt><dd class="mt-1 font-semibold text-amber-950 dark:text-amber-100">{{ (string) ($settlementReview['reason'] ?? '—') }}</dd></div>
                <div><dt class="text-amber-800 dark:text-amber-300">{{ app()->isLocale('ar') ? 'رقم الفاتورة' : 'Invoice ID' }}</dt><dd class="mt-1 font-semibold text-amber-950 dark:text-amber-100">#{{ (int) ($settlementReview['invoice_id'] ?? 0) }}</dd></div>
                <div><dt class="text-amber-800 dark:text-amber-300">{{ app()->isLocale('ar') ? 'الدفعة الأصلية' : 'Original payment' }}</dt><dd class="mt-1 font-semibold text-amber-950 dark:text-amber-100">#{{ (int) ($settlementReview['original_payment_id'] ?? 0) ?: '—' }}</dd></div>
                <div><dt class="text-amber-800 dark:text-amber-300">{{ app()->isLocale('ar') ? 'تاريخ الرصد' : 'Flagged at' }}</dt><dd class="mt-1 font-semibold text-amber-950 dark:text-amber-100">{{ $settlementReview['flagged_at'] ?? '—' }}</dd></div>
            </dl>
            <p class="mt-3 text-xs leading-5 text-amber-900 dark:text-amber-200">{{ app()->isLocale('ar') ? 'لم يتم منح استحقاق إضافي ولم يتم تنفيذ رد تلقائي. راجع سجل مزود الدفع والفاتورة الأصلية قبل اتخاذ قرار مالي.' : 'No duplicate entitlement was granted and no automatic refund was attempted. Reconcile the provider record against the original invoice before taking a financial action.' }}</p>
        </section>
    @endif

    <section class="br-payment-summary">
        <div class="br-payment-summary__main">
            <span>{{ __('Payment amount') }}</span>
            <strong>{{ number_format((int) $payment->amount_minor / 100, 2) }} <small>{{ $payment->currency }}</small></strong>
            <p>{{ __('Payment reference') }} · <span class="br-payments-mono">{{ $payment->reference }}</span></p>
        </div>
        <div class="br-payment-summary__metrics">
            <div><span>{{ __('Refunded so far') }}</span><strong>{{ number_format((int) $payment->refunded_amount_minor / 100, 2) }} {{ $payment->currency }}</strong></div>
            <div><span>{{ __('Remaining refundable amount') }}</span><strong>{{ number_format($remainingRefundMinor / 100, 2) }} {{ $payment->currency }}</strong></div>
        </div>
    </section>

    <div class="br-payment-detail-grid">
        <section class="br-payment-panel">
            <div class="br-payment-panel__heading"><div><p class="br-payments-eyebrow">{{ __('Transaction record') }}</p><h3>{{ __('Payment information') }}</h3></div><span class="br-payment-record-id">#{{ $payment->getKey() }}</span></div>
            <dl class="br-payment-information">
                <div><dt>{{ __('Workspace') }}</dt><dd>{{ $businessName }}</dd></div>
                <div><dt>{{ __('Workspace slug') }}</dt><dd>{{ $payment->tenant?->slug ?? '—' }}</dd></div>
                <div><dt>{{ __('Workspace email') }}</dt><dd>{{ $payment->tenant?->profile?->email ?? '—' }}</dd></div>
                <div><dt>{{ __('Provider') }}</dt><dd>{{ str($payment->provider)->headline()->toString() }}</dd></div>
                <div><dt>{{ __('Provider reference') }}</dt><dd class="br-payments-mono">{{ $payment->provider_reference ?: __('Not available') }}</dd></div>
                <div><dt>{{ __('Method') }}</dt><dd>{{ $payment->method ? __('platform.payment_methods.'.$payment->method) : __('Not available') }}</dd></div>
                <div><dt>{{ __('Payment flow') }}</dt><dd>{{ $isModulePurchase ? __('app.module_ui.module_addon_payment') : ($isSubscriptionPayment ? __('BookResa subscription') : __('Workspace booking')) }}</dd></div>
                @if ($isModulePurchase)
                    <div><dt>{{ __('Module') }}</dt><dd>{{ data_get($modulePurchase->module?->name, app()->getLocale()) ?? $modulePurchase->module?->key ?? '—' }}</dd></div>
                    <div><dt>{{ __('Purchase reference') }}</dt><dd class="br-payments-mono">{{ $modulePurchase->reference }}</dd></div>
                    <div><dt>{{ __('Billing term') }}</dt><dd>{{ __('app.module_ui.billing_periods.'.$modulePurchase->billing_period) }}</dd></div>
                    <div><dt>{{ __('Fulfillment') }}</dt><dd>{{ __('platform.statuses.'.data_get($modulePurchase->metadata, 'fulfillment_status', 'pending')) }}</dd></div>
                @endif

                @if ($isFeatureInvoicePayment)
                    <div><dt>{{ __('app.feature_invoice_admin_ui.invoice_number') }}</dt><dd class="br-payments-mono">{{ $featureInvoice->invoice_number }}</dd></div>
                    <div><dt>{{ __('app.feature_invoice_admin_ui.invoice_status') }}</dt><dd>{{ __('app.feature_invoice_admin_ui.status.'.$featureInvoice->status->value) }}</dd></div>
                    <div><dt>{{ __('app.feature_invoice_admin_ui.period') }}</dt><dd>{{ $featureInvoice->period_start->locale(app()->getLocale())->translatedFormat('d M Y') }} — {{ $featureInvoice->period_end->locale(app()->getLocale())->translatedFormat('d M Y') }}</dd></div>
                    <div><dt>{{ __('app.feature_invoice_admin_ui.features') }}</dt><dd>
                        @forelse ($featureInvoice->lines as $line)
                            <span class="block">{{ data_get($line->module_name, app()->getLocale()) ?? data_get($line->module_name, 'en') ?? $line->module_key }}</span>
                        @empty
                            —
                        @endforelse
                    </dd></div>
                @endif
                <div><dt>{{ __('Related record') }}</dt><dd>#{{ $payment->payable_id }}</dd></div>
                <div><dt>{{ __('Created at') }}</dt><dd>{{ $payment->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</dd></div>
                <div><dt>{{ __('Paid at') }}</dt><dd>{{ $payment->paid_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</dd></div>
                <div><dt>{{ __('Expires at') }}</dt><dd>{{ $payment->expires_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</dd></div>
                <div><dt>{{ __('Status') }}</dt><dd><span class="br-payments-badge {{ $statusClass }}">{{ __('platform.statuses.'.$statusValue) }}</span></dd></div>
            </dl>
        </section>

        <aside class="br-payment-panel br-payment-actions-panel">
            <div class="br-payment-panel__heading"><div><p class="br-payments-eyebrow">{{ __('Provider controls') }}</p><h3>{{ __('Payment actions') }}</h3></div></div>
            @if (!$canManagePayments)
                <div class="br-payments-readonly" role="note">{{ __('Your role can review payment records but cannot verify or refund payments.') }}</div>
            @else
                @if ($payment->provider_reference)
                    <form method="POST" action="{{ route('admin.payments.verify', $payment->id) }}" class="br-payment-action-form">
                        @csrf
                        <div><strong>{{ __('Verify with provider') }}</strong><p>{{ __('Request the latest transaction state from the payment provider.') }}</p></div>
                        <button type="submit" class="br-payment-button br-payment-button--secondary">{{ __('Verify payment') }}</button>
                    </form>
                @else
                    <div class="br-payment-action-unavailable"><strong>{{ __('Verification unavailable') }}</strong><p>{{ __('Payment has no provider reference to verify.') }}</p></div>
                @endif

                @if ($payment->status === \App\Domain\Payment\Enums\PaymentStatus::Paid && $remainingRefundMinor > 0 && $payment->provider_reference)
                    <form method="POST" action="{{ route('admin.payments.refund', $payment->id) }}" class="br-payment-action-form br-payment-action-form--refund" data-confirm="{{ __('Refund the remaining balance?') }}">
                        @csrf
                        <div><strong>{{ __('Refund remaining balance') }}</strong><p>{{ number_format($remainingRefundMinor / 100, 2) }} {{ $payment->currency }} · {{ __('Refunds are processed by the payment provider and cannot be undone.') }}</p></div>
                        <button type="submit" class="br-payment-button br-payment-button--danger" onclick="return window.confirm(this.form.dataset.confirm)">{{ __('Refund remaining balance') }}</button>
                    </form>
                @else
                    <div class="br-payment-action-unavailable">
                        <strong>{{ __('Refund unavailable') }}</strong>
                        <p>
                            @if (!$payment->provider_reference)
                                {{ __('Payment has no provider reference and cannot be refunded.') }}
                            @elseif ($payment->status !== \App\Domain\Payment\Enums\PaymentStatus::Paid)
                                {{ __('Only paid payments can be refunded.') }}
                            @else
                                {{ __('This payment has no refundable balance left.') }}
                            @endif
                        </p>
                    </div>
                @endif
            @endif
        </aside>
    </div>

    <section class="br-payment-panel br-payment-metadata">
        <div class="br-payment-panel__heading"><div><p class="br-payments-eyebrow">{{ __('Provider response') }}</p><h3>{{ __('Payment metadata') }}</h3></div></div>
        @if (filled($payment->metadata))
            <pre>{{ json_encode($payment->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        @else
            <p class="br-payment-metadata__empty">{{ __('No payment metadata is available.') }}</p>
        @endif
    </section>
</div>
@endsection
