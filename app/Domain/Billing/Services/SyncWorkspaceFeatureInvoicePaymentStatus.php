<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceLineType;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Services\RecordSalesCommission;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final class SyncWorkspaceFeatureInvoicePaymentStatus
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly ModuleEntitlementService $entitlements,
        private readonly AuditLogger $audit,
        private readonly RecordSalesCommission $salesCommissions,
    ) {
    }

    public function handle(Payment $payment, PaymentStatus $status): void
    {
        if ($payment->payable_type !== (new WorkspaceFeatureInvoice)->getMorphClass()) {
            return;
        }

        $tenant = $this->currentTenant->get();

        if (! $tenant instanceof Tenant || (int) $tenant->getKey() !== (int) $payment->tenant_id) {
            throw new LogicException('Workspace feature invoice payment does not belong to the current workspace.');
        }

        DB::transaction(function () use ($payment, $status, $tenant): void {
            Tenant::query()
                ->whereKey($payment->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();

            $invoice = WorkspaceFeatureInvoice::withoutGlobalScopes()
                ->where('tenant_id', $payment->tenant_id)
                ->whereKey($payment->payable_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                (int) $invoice->total_minor !== (int) $payment->amount_minor
                || strtoupper((string) $invoice->currency) !== strtoupper((string) $payment->currency)
            ) {
                throw new LogicException('Workspace feature invoice and provider payment amounts do not match.');
            }

            $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                ->where('tenant_id', $invoice->tenant_id)
                ->whereKey($invoice->billing_account_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($status === PaymentStatus::Paid) {
                $this->fulfillPaidInvoice($invoice, $account, $payment, $tenant);

                return;
            }

            if ($status === PaymentStatus::Refunded) {
                $this->reverseRefundedInvoice($invoice, $account, $payment);

                return;
            }

            if (in_array($status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
                $this->recordFailedAttempt($invoice, $account, $payment, $status);
            }
        }, 3);

        // Register feature-invoice commissions only after the invoice confirms
        // that this exact provider payment owns the settlement. A duplicate
        // successful charge is then flagged for finance review, never rewarded.
        if (in_array($status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
            $freshPayment = $payment->fresh();

            if ($freshPayment instanceof Payment) {
                $this->salesCommissions->sync($freshPayment);
            }
        }
    }

    private function flagSettlementForFinanceReview(
        WorkspaceFeatureInvoice $invoice,
        Payment $payment,
        string $reason,
        ?int $originalPaymentId,
    ): void {
        $review = [
            'status' => 'required',
            'reason' => $reason,
            'invoice_id' => (int) $invoice->getKey(),
            'invoice_reference' => $invoice->reference,
            'original_payment_id' => $originalPaymentId,
            'flagged_at' => now('UTC')->toIso8601String(),
        ];

        $existingReview = (array) data_get(
            $payment->metadata,
            'workspace_feature_invoice_settlement_review',
            [],
        );

        $isAlreadyFlagged = ($existingReview['status'] ?? null) === 'required'
            && ($existingReview['reason'] ?? null) === $reason
            && (int) ($existingReview['invoice_id'] ?? 0) === (int) $invoice->getKey()
            && (int) ($existingReview['original_payment_id'] ?? 0) === (int) ($originalPaymentId ?? 0);

        if ($isAlreadyFlagged) {
            return;
        }

        $paymentMetadata = $payment->metadata ?? [];
        $paymentMetadata['workspace_feature_invoice_settlement_review'] = $review;

        $payment->forceFill(['metadata' => $paymentMetadata])->save();

        $invoiceMetadata = $invoice->metadata ?? [];
        $reviewEntries = (array) ($invoiceMetadata['settlement_review_payments'] ?? []);
        $reviewEntries = array_values(array_filter(
            $reviewEntries,
            static fn ($entry): bool => (int) data_get($entry, 'payment_id', 0) !== (int) $payment->getKey(),
        ));
        $reviewEntries[] = [
            'payment_id' => (int) $payment->getKey(),
            'reason' => $reason,
            'original_payment_id' => $originalPaymentId,
            'flagged_at' => $review['flagged_at'],
        ];
        $invoiceMetadata['settlement_review_payments'] = array_slice($reviewEntries, -50);
        $invoice->forceFill(['metadata' => $invoiceMetadata])->save();

        $this->audit->log('workspace.feature_invoice.settlement_review_required', $payment, [
            'tenant_id' => (int) $invoice->tenant_id,
            'invoice_id' => (int) $invoice->getKey(),
            'invoice_reference' => $invoice->reference,
            'payment_id' => (int) $payment->getKey(),
            'original_payment_id' => $originalPaymentId,
            'reason' => $reason,
            'amount_minor' => (int) $payment->amount_minor,
            'currency' => strtoupper((string) $payment->currency),
            'provider' => $payment->provider,
            'provider_reference' => $payment->provider_reference,
            'automatic_refund_attempted' => false,
        ]);
    }

    private function fulfillPaidInvoice(
        WorkspaceFeatureInvoice $invoice,
        WorkspaceFeatureBillingAccount $account,
        Payment $payment,
        Tenant $tenant,
    ): void {
        $paidPaymentId = (int) data_get($invoice->metadata, 'paid_payment_id', 0);

        if ($invoice->status === WorkspaceFeatureInvoiceStatus::Paid) {
            if ($paidPaymentId !== (int) $payment->getKey()) {
                $this->flagSettlementForFinanceReview(
                    $invoice,
                    $payment,
                    'invoice_already_paid_by_another_payment',
                    $paidPaymentId > 0 ? $paidPaymentId : null,
                );

                return;
            }

            $refundedMinor = (int) $payment->refunded_amount_minor;

            if ($refundedMinor !== (int) $invoice->refunded_minor) {
                $invoice->forceFill(['refunded_minor' => $refundedMinor])->save();
            }

            return;
        }

        if ($invoice->status !== WorkspaceFeatureInvoiceStatus::Open) {
            $this->flagSettlementForFinanceReview(
                $invoice,
                $payment,
                'invoice_not_open_at_settlement',
                $paidPaymentId > 0 ? $paidPaymentId : null,
            );

            return;
        }

        $lines = $invoice->lines()->orderBy('id')->get();

        if (
            $lines->isEmpty()
            || (int) $lines->sum('amount_minor') !== (int) $invoice->subtotal_minor
            || (int) $invoice->total_minor !== (
                (int) $invoice->subtotal_minor
                - (int) $invoice->discount_minor
                + (int) $invoice->adjustment_minor
                + (int) $invoice->tax_minor
            )
            || $lines->pluck('billing_period')->unique()->count() !== 1
            || $lines->map(static fn ($line): string => strtoupper((string) $line->currency))->unique()->count() !== 1
        ) {
            throw new LogicException('Workspace feature invoice lines do not reconcile with the invoice total.');
        }

        $period = PlanBillingPeriod::tryFrom((string) $lines->first()->billing_period);

        if (
            $period === null
            || strtoupper((string) $lines->first()->currency) !== strtoupper((string) $invoice->currency)
        ) {
            throw new LogicException('Workspace feature invoice billing period or currency is invalid.');
        }

        $paidAt = CarbonImmutable::instance($payment->paid_at ?? now())->utc();
        $serviceStartsAt = $invoice->period_start->greaterThan($paidAt)
            ? $invoice->period_start
            : $paidAt;
        $serviceEndsAt = $serviceStartsAt->addMonths($period->months());
        $blockedSelections = [];
        $blockedBaseModules = [];
        $containsBaseLine = $lines->contains(
            static fn ($line): bool => $line->line_type === WorkspaceFeatureInvoiceLineType::IndustryBase,
        );

        foreach ($lines as $line) {
            if ($line->line_type === WorkspaceFeatureInvoiceLineType::IndustryBase) {
                $industryPriceId = (int) ($account->business_type_price_id ?? 0);

                if (
                    $line->selection_id !== null
                    || $line->module_id !== null
                    || $line->module_key !== 'industry-base'
                    || $industryPriceId < 1
                    || (int) $line->business_type_price_id !== $industryPriceId
                    || (int) data_get($line->price_snapshot, 'price.id', 0) !== $industryPriceId
                    || (int) data_get($line->price_snapshot, 'price.amount_minor', -1) !== (int) $line->amount_minor
                    || strtoupper((string) data_get($line->price_snapshot, 'price.currency')) !== strtoupper((string) $line->currency)
                    || (string) data_get($line->price_snapshot, 'price.billing_period') !== (string) $line->billing_period
                    || (int) $line->amount_minor < 1
                ) {
                    throw new LogicException('The mandatory industry base invoice line does not match its locked price snapshot.');
                }

                $includedModules = data_get($line->price_snapshot, 'included_modules', []);

                if (! is_array($includedModules)) {
                    throw new LogicException('The industry base invoice line is missing its included-module snapshot.');
                }

                foreach ($includedModules as $includedModule) {
                    $moduleId = (int) ($includedModule['id'] ?? 0);
                    $module = $moduleId > 0 ? Module::query()->find($moduleId) : null;

                    if (! $module instanceof Module || ! $module->is_active) {
                        $blockedBaseModules[] = $moduleId > 0 ? $moduleId : 0;

                        continue;
                    }

                    $this->entitlements->grantBaseSubscriptionAccess(
                        tenant: $tenant,
                        module: $module,
                        reference: sprintf(
                            'industry-base-invoice:%d:module:%d',
                            $invoice->getKey(),
                            $module->getKey(),
                        ),
                        currency: (string) $line->currency,
                        billingPeriod: (string) $line->billing_period,
                        priceSnapshot: (array) $line->price_snapshot,
                        startsAt: $serviceStartsAt,
                        endsAt: $serviceEndsAt,
                        invoiceId: (int) $invoice->getKey(),
                        paymentId: (int) $payment->getKey(),
                        provider: (string) $payment->provider,
                        providerReference: $payment->provider_reference,
                    );
                }

                continue;
            }

            if ($line->line_type !== WorkspaceFeatureInvoiceLineType::ModuleAddon || $line->selection_id === null) {
                throw new LogicException('A consolidated invoice contains an unsupported line type or a module line without a selection.');
            }

            $selection = WorkspaceFeatureSelection::withoutGlobalScopes()
                ->where('tenant_id', $invoice->tenant_id)
                ->whereKey($line->selection_id)
                ->lockForUpdate()
                ->first();

            $module = $line->module_id === null
                ? null
                : Module::query()->find((int) $line->module_id);

            if (
                ! ($selection instanceof WorkspaceFeatureSelection)
                || (int) $selection->module_id !== (int) $line->module_id
                || (int) $selection->amount_minor !== (int) $line->amount_minor
                || strtoupper((string) $selection->currency) !== strtoupper((string) $line->currency)
                || (int) ($selection->business_type_module_price_id ?? 0) !== (int) ($line->business_type_module_price_id ?? 0)
                || $line->business_type_price_id !== null
                || ! ($module instanceof Module)
                || $module->key !== $line->module_key
                || (int) data_get($line->price_snapshot, 'price.amount_minor', -1) !== (int) $line->unit_amount_minor
                || strtoupper((string) data_get($line->price_snapshot, 'price.currency')) !== strtoupper((string) $line->currency)
                || (string) data_get($line->price_snapshot, 'price.billing_period') !== (string) $line->billing_period
                || (string) data_get($line->price_snapshot, 'module.key') !== $line->module_key
                || ! $module->is_active
                || $this->entitlements->availabilityForTenant($tenant, $module) !== BusinessTypeModuleAvailability::OptionalPaid
                || in_array($account->status, [
                    WorkspaceFeatureBillingAccountStatus::Suspended,
                    WorkspaceFeatureBillingAccountStatus::Closed,
                ], true)
                || ! $this->entitlements->isEligibleForTenant($tenant, $module)
                || in_array($selection->status, [
                    WorkspaceFeatureSelectionStatus::Cancelled,
                ], true)
            ) {
                $blockedSelections[] = (int) $line->selection_id;

                if ($selection instanceof WorkspaceFeatureSelection) {
                    $selection->forceFill([
                        'status' => WorkspaceFeatureSelectionStatus::PastDue,
                        'metadata' => array_merge($selection->metadata ?? [], [
                            'fulfillment_blocked_at' => now()->toIso8601String(),
                            'fulfillment_block_reason' => 'The selected feature is no longer eligible for automatic activation.',
                            'invoice_id' => (int) $invoice->getKey(),
                        ]),
                    ])->save();
                }

                continue;
            }

            $entitlementReference = sprintf(
                'workspace-feature-invoice:%d:selection:%d',
                $invoice->getKey(),
                $selection->getKey(),
            );

            $this->entitlements->grantPaidWorkspaceFeatureAccess(
                tenant: $tenant,
                module: $module,
                reference: $entitlementReference,
                amountMinor: (int) $line->amount_minor,
                currency: (string) $line->currency,
                billingPeriod: (string) $line->billing_period,
                priceSnapshot: $line->price_snapshot,
                startsAt: $serviceStartsAt,
                endsAt: $serviceEndsAt,
                invoiceId: (int) $invoice->getKey(),
                paymentId: (int) $payment->getKey(),
                provider: (string) $payment->provider,
                providerReference: $payment->provider_reference,
            );

            $selection->forceFill([
                'status' => $selection->cancel_at_period_end
                    ? WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd
                    : WorkspaceFeatureSelectionStatus::Active,
                'activated_at' => $selection->activated_at ?? $paidAt,
                'current_period_start' => $serviceStartsAt,
                'current_period_end' => $serviceEndsAt,
                'next_invoice_at' => $serviceEndsAt,
                'metadata' => array_merge($selection->metadata ?? [], [
                    'last_paid_invoice_id' => (int) $invoice->getKey(),
                    'last_paid_payment_id' => (int) $payment->getKey(),
                    'service_period_start' => $serviceStartsAt->toIso8601String(),
                    'service_period_end' => $serviceEndsAt->toIso8601String(),
                ]),
            ])->save();
        }

        $billedSelectionIds = $lines
            ->where('line_type', WorkspaceFeatureInvoiceLineType::ModuleAddon)
            ->pluck('selection_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->all();



        WorkspaceFeatureSelection::withoutGlobalScopes()
            ->where('tenant_id', $invoice->tenant_id)
            ->where('billing_account_id', $account->getKey())
            ->whereNotIn('id', $billedSelectionIds)
            ->whereIn('status', [
                WorkspaceFeatureSelectionStatus::PendingInvoice->value,
                WorkspaceFeatureSelectionStatus::Active->value,
                WorkspaceFeatureSelectionStatus::PastDue->value,
            ])
            ->where('cancel_at_period_end', false)
            ->lockForUpdate()
            ->get()
            ->each(function (WorkspaceFeatureSelection $selection) use ($serviceEndsAt): void {
                $selection->forceFill([
                    'next_invoice_at' => $serviceEndsAt,
                    'metadata' => array_merge($selection->metadata ?? [], [
                        'deferred_after_open_invoice_at' => $serviceEndsAt->toIso8601String(),
                    ]),
                ])->save();
            });

        $blocked = $blockedSelections !== [] || $blockedBaseModules !== [];

        $nextInvoiceAt = $containsBaseLine
            ? $serviceEndsAt
            : WorkspaceFeatureSelection::withoutGlobalScopes()
                ->where('tenant_id', $invoice->tenant_id)
                ->where('billing_account_id', $account->getKey())
                ->whereIn('status', [
                    WorkspaceFeatureSelectionStatus::PendingInvoice->value,
                    WorkspaceFeatureSelectionStatus::Active->value,
                    WorkspaceFeatureSelectionStatus::PastDue->value,
                ])
                ->where('cancel_at_period_end', false)
                ->whereNotNull('next_invoice_at')
                ->min('next_invoice_at');

        $invoice->forceFill([
            'status' => WorkspaceFeatureInvoiceStatus::Paid,
            'paid_at' => $payment->paid_at ?? now(),
            'refunded_minor' => (int) $payment->refunded_amount_minor,
            'metadata' => array_merge($invoice->metadata ?? [], [
                'paid_payment_id' => (int) $payment->getKey(),
                'paid_provider' => $payment->provider,
                'paid_provider_reference' => $payment->provider_reference,
                'fulfillment_status' => $blocked ? 'manual_review' : 'fulfilled',
                'fulfillment_blocked_selection_ids' => $blockedSelections,
                'service_period_start' => $serviceStartsAt->toIso8601String(),
                'service_period_end' => $serviceEndsAt->toIso8601String(),
            ]),
        ])->save();

        $accountChanges = [
            'status' => $blocked
                ? WorkspaceFeatureBillingAccountStatus::PastDue
                : WorkspaceFeatureBillingAccountStatus::Active,
            'current_period_start' => $serviceStartsAt,
            'current_period_end' => $serviceEndsAt,
            'next_invoice_at' => $nextInvoiceAt,
            'last_invoice_at' => $payment->paid_at ?? now(),
        ];

        if ($containsBaseLine) {
            $accountChanges['base_subscription_status'] = $blockedBaseModules === []
                ? \App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus::Active
                : \App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus::Suspended;
            $accountChanges['base_grace_ends_at'] = null;
        }

        $account->forceFill($accountChanges)->save();

        $this->audit->log(
            $blocked ? 'workspace.feature_invoice_paid_manual_review' : 'workspace.feature_invoice_paid',
            $invoice,
            [
                'tenant_id' => (int) $invoice->tenant_id,
                'invoice_id' => (int) $invoice->getKey(),
                'payment_id' => (int) $payment->getKey(),
                'total_minor' => (int) $invoice->total_minor,
                'currency' => $invoice->currency,
                'fulfilled_selection_count' => $lines
                    ->where('line_type', WorkspaceFeatureInvoiceLineType::ModuleAddon)
                    ->count() - count($blockedSelections),
                'blocked_selection_ids' => $blockedSelections,
                'blocked_base_module_ids' => $blockedBaseModules,
                'contains_industry_base' => $containsBaseLine,
            ],
        );
    }

    private function recordFailedAttempt(
        WorkspaceFeatureInvoice $invoice,
        WorkspaceFeatureBillingAccount $account,
        Payment $payment,
        PaymentStatus $status,
    ): void {
        if ($invoice->status !== WorkspaceFeatureInvoiceStatus::Open) {
            return;
        }

        $metadata = array_merge($invoice->metadata ?? [], [
            'last_payment_status' => $status->value,
            'last_payment_id' => (int) $payment->getKey(),
            'last_payment_attempt_at' => now()->toIso8601String(),
        ]);

        $invoice->forceFill(['metadata' => $metadata])->save();

        if ($invoice->due_at !== null && $invoice->due_at->lessThanOrEqualTo(now())) {
            $accountChanges = [
                'status' => WorkspaceFeatureBillingAccountStatus::PastDue,
            ];

            if ($invoice->lines()->where('line_type', WorkspaceFeatureInvoiceLineType::IndustryBase->value)->exists()) {
                $accountChanges['base_subscription_status'] = \App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus::Suspended;
                $accountChanges['base_grace_ends_at'] = $invoice->due_at;
            }

            $account->forceFill($accountChanges)->save();

            WorkspaceFeatureSelection::withoutGlobalScopes()
                ->where('tenant_id', $invoice->tenant_id)
                ->whereIn('id', $invoice->lines()->pluck('selection_id'))
                ->whereNotIn('status', [
                    WorkspaceFeatureSelectionStatus::Cancelled->value,
                    WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd->value,
                ])
                ->update(['status' => WorkspaceFeatureSelectionStatus::PastDue->value]);
        }
    }

    private function reverseRefundedInvoice(
        WorkspaceFeatureInvoice $invoice,
        WorkspaceFeatureBillingAccount $account,
        Payment $payment,
    ): void {
        if ($invoice->status === WorkspaceFeatureInvoiceStatus::Refunded) {
            return;
        }

        if ($invoice->status === WorkspaceFeatureInvoiceStatus::Open) {
            if ((int) $payment->refunded_amount_minor !== (int) $invoice->total_minor) {
                throw new LogicException('An unsettled workspace feature invoice can only record a fully reversed payment attempt.');
            }

            $invoice->forceFill([
                'metadata' => array_merge($invoice->metadata ?? [], [
                    'last_refunded_payment_id' => (int) $payment->getKey(),
                    'last_refunded_at' => now()->toIso8601String(),
                    'last_refunded_amount_minor' => (int) $payment->refunded_amount_minor,
                ]),
            ])->save();

            $this->audit->log(
                'workspace.feature_invoice_payment_refunded_before_settlement',
                $invoice,
                [
                    'tenant_id' => (int) $invoice->tenant_id,
                    'invoice_id' => (int) $invoice->getKey(),
                    'payment_id' => (int) $payment->getKey(),
                    'amount_minor' => (int) $payment->refunded_amount_minor,
                    'currency' => $invoice->currency,
                ],
            );

            return;
        }

        if (
            $invoice->status !== WorkspaceFeatureInvoiceStatus::Paid
            || (int) data_get($invoice->metadata, 'paid_payment_id', 0) !== (int) $payment->getKey()
            || (int) $payment->refunded_amount_minor !== (int) $invoice->total_minor
        ) {
            throw new LogicException('A full refund can only reverse the payment that settled this workspace feature invoice.');
        }

        $now = CarbonImmutable::now('UTC');
        $lines = $invoice->lines()->get();
        $containsBaseLine = $lines->contains(
            static fn ($line): bool => $line->line_type === WorkspaceFeatureInvoiceLineType::IndustryBase,
        );
        $selectionIds = $lines
            ->where('line_type', WorkspaceFeatureInvoiceLineType::ModuleAddon)
            ->pluck('selection_id')
            ->filter()
            ->values();

        foreach ($lines as $line) {
            if ($line->line_type === WorkspaceFeatureInvoiceLineType::IndustryBase) {
                foreach (data_get($line->price_snapshot, 'included_modules', []) as $includedModule) {
                    $moduleId = (int) ($includedModule['id'] ?? 0);

                    if ($moduleId < 1) {
                        continue;
                    }

                    TenantModuleEntitlement::withoutGlobalScopes()
                        ->where('tenant_id', $invoice->tenant_id)
                        ->where('module_id', $moduleId)
                        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
                        ->where('reference', 'like', 'industry-base-invoice:'.$invoice->getKey().':%')
                        ->where('status', ModuleEntitlementStatus::Active->value)
                        ->lockForUpdate()
                        ->get()
                        ->each(function (TenantModuleEntitlement $entitlement) use ($now, $payment): void {
                            $entitlement->forceFill([
                                'status' => ModuleEntitlementStatus::Revoked,
                                'revoked_at' => $now,
                                'reason' => 'The industry base subscription invoice was fully refunded.',
                                'metadata' => array_merge($entitlement->metadata ?? [], [
                                    'revocation_reason' => 'The industry base subscription invoice was fully refunded.',
                                    'refunded_at' => $now->toIso8601String(),
                                    'refund_payment_id' => (int) $payment->getKey(),
                                ]),
                            ])->save();
                        });
                
                }

                continue;
            }

            $reference = sprintf(
                'workspace-feature-invoice:%d:selection:%d',
                $invoice->getKey(),
                $line->selection_id,
            );

            TenantModuleEntitlement::withoutGlobalScopes()
                ->where('tenant_id', $invoice->tenant_id)
                ->where('module_id', $line->module_id)
                ->where('source', ModuleEntitlementSource::PaidAddon->value)
                ->where('reference', $reference)
                ->where('status', ModuleEntitlementStatus::Active->value)
                ->lockForUpdate()
                ->get()
                ->each(function (TenantModuleEntitlement $entitlement) use ($now, $payment): void {
                    $entitlement->forceFill([
                        'status' => ModuleEntitlementStatus::Revoked,
                        'revoked_at' => $now,
                        'reason' => 'The consolidated workspace feature invoice was fully refunded.',
                        'metadata' => array_merge($entitlement->metadata ?? [], [
                            'revocation_reason' => 'The consolidated workspace feature invoice was fully refunded.',
                            'refunded_at' => $now->toIso8601String(),
                            'refund_payment_id' => (int) $payment->getKey(),
                        ]),
                    ])->save();
                });
        }

        WorkspaceFeatureSelection::withoutGlobalScopes()
            ->where('tenant_id', $invoice->tenant_id)
            ->whereIn('id', $selectionIds)
            ->whereNotIn('status', [WorkspaceFeatureSelectionStatus::Cancelled->value])
            ->lockForUpdate()
            ->get()
            ->each(function (WorkspaceFeatureSelection $selection) use ($now): void {
                $selection->forceFill([
                    'status' => WorkspaceFeatureSelectionStatus::Cancelled,
                    'cancel_at_period_end' => false,
                    'cancelled_at' => $now,
                    'metadata' => array_merge($selection->metadata ?? [], [
                        'cancelled_by_invoice_refund_at' => $now->toIso8601String(),
                    ]),
                ])->save();
            });

        $nextInvoiceAt = WorkspaceFeatureSelection::withoutGlobalScopes()
            ->where('tenant_id', $invoice->tenant_id)
            ->where('billing_account_id', $account->getKey())
            ->whereIn('status', [
                WorkspaceFeatureSelectionStatus::PendingInvoice->value,
                WorkspaceFeatureSelectionStatus::Active->value,
                WorkspaceFeatureSelectionStatus::PastDue->value,
            ])
            ->where('cancel_at_period_end', false)
            ->whereNotNull('next_invoice_at')
            ->min('next_invoice_at');

        $invoice->forceFill([
            'status' => WorkspaceFeatureInvoiceStatus::Refunded,
            'refunded_minor' => (int) $payment->refunded_amount_minor,
            'metadata' => array_merge($invoice->metadata ?? [], [
                'refund_payment_id' => (int) $payment->getKey(),
                'refunded_at' => $now->toIso8601String(),
                'fulfillment_status' => 'refunded',
            ]),
        ])->save();

        $accountChanges = [
            'status' => $containsBaseLine
                ? WorkspaceFeatureBillingAccountStatus::Suspended
                : WorkspaceFeatureBillingAccountStatus::Active,
            'next_invoice_at' => $containsBaseLine ? null : $nextInvoiceAt,
        ];

        if ($containsBaseLine) {
            $accountChanges['base_subscription_status'] = \App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus::Suspended;
            $accountChanges['base_grace_ends_at'] = null;
        }

        $account->forceFill($accountChanges)->save();

        $this->audit->log(
            'workspace.feature_invoice_refunded',
            $invoice,
            [
                'tenant_id' => (int) $invoice->tenant_id,
                'invoice_id' => (int) $invoice->getKey(),
                'payment_id' => (int) $payment->getKey(),
                'refunded_minor' => (int) $payment->refunded_amount_minor,
                'currency' => $invoice->currency,
            ],
        );
    }
}
