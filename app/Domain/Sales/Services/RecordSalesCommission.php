<?php

namespace App\Domain\Sales\Services;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Models\SalesCommission;
use App\Domain\Sales\Models\SalesCommissionPolicy;
use App\Domain\Sales\Models\SalesLead;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Sales\Models\SalesRepresentativeCommissionPolicy;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RecordSalesCommission
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function sync(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $lockedPayment = Payment::withoutGlobalScopes()->whereKey($payment->getKey())->lockForUpdate()->first();
            if ($lockedPayment === null) {
                return;
            }

            $lockedTenant = DB::table('tenants')->where('id', $lockedPayment->tenant_id)->lockForUpdate()->first();
            if ($lockedTenant === null) {
                return;
            }

            $commission = SalesCommission::query()
                ->where('payment_id', $lockedPayment->getKey())
                ->lockForUpdate()
                ->first();

            if ($commission !== null) {
                if (
                    $lockedPayment->status === PaymentStatus::Refunded
                    || (int) $lockedPayment->refunded_amount_minor > 0
                ) {
                    $this->reconcileRefund($commission, $lockedPayment);
                }

                return;
            }

            $netCollectedMinor = max((int) $lockedPayment->amount_minor - (int) $lockedPayment->refunded_amount_minor, 0);
            if ($lockedPayment->status === PaymentStatus::Refunded || $netCollectedMinor === 0) {
                $this->reconcileUncommissionedRefund($lockedPayment);

                return;
            }

            if ($lockedPayment->status !== PaymentStatus::Paid || $lockedPayment->paid_at === null) {
                return;
            }

            $earnedAt = CarbonImmutable::parse($lockedPayment->paid_at);
            $lead = SalesLead::query()->where('tenant_id', $lockedPayment->tenant_id)->lockForUpdate()->first();
            if ($lead === null || $lead->status === 'lost') {
                return;
            }

            $representative = SalesRepresentative::query()
                ->whereKey($lead->representative_id)
                ->lockForUpdate()
                ->first();

            if ($representative === null || $representative->status !== 'active') {
                return;
            }

            if (!$this->isValidCommercialCollection($lockedPayment)) {
                return;
            }

            // A real collected commercial payment converts the attributed lead,
            // even when no commission agreement exists or its source is disabled.
            // Commission accrual is a separate, policy-gated financial decision.
            if ($lead->status !== 'converted') {
                $lead->forceFill([
                    'status' => 'converted',
                    'converted_at' => $earnedAt,
                ])->save();
            }

            $policy = SalesCommissionPolicy::effectiveAt($earnedAt);

            // Configuration defaults are not a financial agreement. A dated,
            // explicitly saved global policy must be effective at collection time
            // before any new commission can accrue.
            if (!$policy instanceof SalesCommissionPolicy) {
                return;
            }

            $representativePolicy = SalesRepresentativeCommissionPolicy::effectiveAt(
                (int) $representative->getKey(),
                $earnedAt,
            );

            if (!$this->isEligiblePayment($lockedPayment, $earnedAt, (int) $representative->getKey())) {
                return;
            }

            // All prior paid commercial charges count for acquisition/renewal
            // history, even if a past policy did not authorize commission on them.
            // A later policy must never reclassify a renewal as a first acquisition.
            $priorPayments = Payment::withoutGlobalScopes()
                ->where('tenant_id', $lockedPayment->tenant_id)
                ->whereIn('payable_type', [
                    (new Subscription)->getMorphClass(),
                    (new WorkspaceFeatureInvoice)->getMorphClass(),
                ])
                ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                ->whereNotNull('paid_at')
                ->whereRaw('amount_minor > refunded_amount_minor')
                ->where('id', '<>', $lockedPayment->getKey())
                ->orderByRaw('COALESCE(paid_at, created_at) ASC')
                ->orderBy('id')
                ->get()
                ->filter(fn (Payment $prior): bool => $this->countsForRenewalHistory(
                    $prior,
                    CarbonImmutable::parse($prior->paid_at),
                    (int) $representative->getKey(),
                ))
                ->values();

            $renewalLimit = max((int) (
                $representativePolicy->renewal_limit
                    ?? $policy->renewal_limit
                    ?? config('sales.renewal_limit', 6)
            ), 0);
            $renewalWindowMonths = max((int) (
                $representativePolicy->renewal_window_months
                    ?? $policy->renewal_window_months
                    ?? config('sales.renewal_window_months', 6)
            ), 0);

            if ($priorPayments->isEmpty()) {
                $type = 'acquisition';
                $rate = $representativePolicy->acquisition_rate_basis_points
                    ?? $representative->acquisition_rate_basis_points_override
                    ?? $policy->acquisition_rate_basis_points
                    ?? (int) config('sales.first_payment_rate_basis_points', 2500);
            } else {
                $firstCharge = $priorPayments->first();
                $firstPaidAt = CarbonImmutable::parse($firstCharge->paid_at);
                $renewalDeadline = $firstPaidAt->addMonthsNoOverflow($renewalWindowMonths);

                if (
                    $priorPayments->count() > $renewalLimit
                    || $renewalWindowMonths === 0
                    || $earnedAt->greaterThanOrEqualTo($renewalDeadline)
                ) {
                    return;
                }

                $type = 'renewal';
                $rate = $representativePolicy->renewal_rate_basis_points
                    ?? $representative->renewal_rate_basis_points_override
                    ?? $policy->renewal_rate_basis_points
                    ?? (int) config('sales.renewal_rate_basis_points', 1000);
            }

            $commissionAmount = intdiv(($netCollectedMinor * (int) $rate) + 5000, 10000);

            if ((int) $rate <= 0 || (int) $rate > 10000 || $commissionAmount <= 0) {
                return;
            }

            $commission = SalesCommission::query()->create([
                'representative_id' => $lead->representative_id,
                'lead_id' => $lead->getKey(),
                'tenant_id' => $lockedPayment->tenant_id,
                'subscription_id' => $lockedPayment->payable_type === (new Subscription)->getMorphClass()
                    ? $lockedPayment->payable_id
                    : null,
                'payable_type' => $lockedPayment->payable_type,
                'payable_id' => $lockedPayment->payable_id,
                'payment_id' => $lockedPayment->getKey(),
                'commission_type' => $type,
                'base_amount_minor' => $netCollectedMinor,
                'rate_basis_points' => (int) $rate,
                'amount_minor' => $commissionAmount,
                'paid_amount_minor' => 0,
                'currency' => strtoupper($lockedPayment->currency),
                'status' => 'pending',
                'earned_at' => $earnedAt,
                'metadata' => [
                    'policy_version' => 'sales-commission-v2',
                    'policy_snapshot' => [
                        'policy_id' => $policy?->getKey(),
                        'effective_from' => $policy?->effective_from ? CarbonImmutable::parse($policy->effective_from)->toIso8601String() : null,
                        'acquisition_rate_basis_points' => (int) ($policy->acquisition_rate_basis_points ?? config('sales.first_payment_rate_basis_points', 2500)),
                        'renewal_rate_basis_points' => (int) ($policy->renewal_rate_basis_points ?? config('sales.renewal_rate_basis_points', 1000)),
                        'renewal_limit' => $renewalLimit,
                        'renewal_window_months' => $renewalWindowMonths,
                        'subscriptions_enabled' => (bool) ($policy->subscriptions_enabled ?? true),
                        'feature_invoices_enabled' => (bool) ($policy->feature_invoices_enabled ?? false),
                        'representative_policy_id' => $representativePolicy?->getKey(),
                        'representative_policy_effective_from' => $representativePolicy?->effective_from
                            ? CarbonImmutable::parse($representativePolicy->effective_from)->toIso8601String()
                            : null,
                        'representative_acquisition_rate_basis_points' => (int) (
                            $representativePolicy->acquisition_rate_basis_points
                                ?? $representative->acquisition_rate_basis_points_override
                                ?? $policy->acquisition_rate_basis_points
                                ?? config('sales.first_payment_rate_basis_points', 2500)
                        ),
                        'representative_renewal_rate_basis_points' => (int) (
                            $representativePolicy->renewal_rate_basis_points
                                ?? $representative->renewal_rate_basis_points_override
                                ?? $policy->renewal_rate_basis_points
                                ?? config('sales.renewal_rate_basis_points', 1000)
                        ),
                        'representative_renewal_limit' => $renewalLimit,
                        'representative_renewal_window_months' => $renewalWindowMonths,
                        'representative_attribution_window_days' => (int) (
                            $representativePolicy->attribution_window_days
                                ?? $policy->attribution_window_days
                                ?? config('sales.attribution_window_days', 14)
                        ),
                        'representative_subscriptions_enabled' => (bool) (
                            $representativePolicy->subscriptions_enabled
                                ?? $policy->subscriptions_enabled
                                ?? true
                        ),
                        'representative_feature_invoices_enabled' => (bool) (
                            $representativePolicy->feature_invoices_enabled
                                ?? $policy->feature_invoices_enabled
                                ?? false
                        ),
                        'representative_acquisition_override' => $representative->acquisition_rate_basis_points_override,
                        'representative_renewal_override' => $representative->renewal_rate_basis_points_override,
                        'source_payable_type' => $lockedPayment->payable_type,
                        'source_payable_id' => (int) $lockedPayment->payable_id,
                    ],
                ],
            ]);

            $this->audit->log('sales.commission_earned', $commission, [
                'tenant_id' => (int) $commission->tenant_id,
                'commission_id' => (int) $commission->getKey(),
                'representative_id' => (int) $commission->representative_id,
                'payment_id' => (int) $commission->payment_id,
                'payable_type' => $commission->payable_type,
                'payable_id' => (int) $commission->payable_id,
                'commission_type' => $commission->commission_type,
                'base_amount_minor' => (int) $commission->base_amount_minor,
                'amount_minor' => (int) $commission->amount_minor,
                'rate_basis_points' => (int) $commission->rate_basis_points,
                'currency' => $commission->currency,
            ]);
        }, 3);
    }

    private function countsForRenewalHistory(
        Payment $payment,
        CarbonImmutable $paidAt,
        int $representativeId,
    ): bool {
        if (!$this->isValidCommercialCollection($payment)) {
            return false;
        }

        // Before a global commission agreement exists, count prior customer
        // collections as commercial history without accruing commission. Once a
        // policy exists, respect its source toggles so disabled feature invoices
        // do not turn a first subscription payment into a renewal.
        $policy = SalesCommissionPolicy::effectiveAt($paidAt);

        if (!$policy instanceof SalesCommissionPolicy) {
            return true;
        }

        return $this->isEligiblePayment($payment, $paidAt, $representativeId);
    }

    private function isValidCommercialCollection(Payment $payment): bool
    {
        if ($payment->payable_type === (new Subscription)->getMorphClass()) {
            return true;
        }

        if ($payment->payable_type !== (new WorkspaceFeatureInvoice)->getMorphClass()) {
            return false;
        }

        $invoice = WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('tenant_id', $payment->tenant_id)
            ->whereKey($payment->payable_id)
            ->first();

        return $invoice instanceof WorkspaceFeatureInvoice
            && $invoice->status === \App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus::Paid
            && (int) data_get($invoice->metadata, 'paid_payment_id', 0) === (int) $payment->getKey();
    }

    private function isEligiblePayment(
        Payment $payment,
        CarbonImmutable $paidAt,
        ?int $representativeId = null,
    ): bool {
        $policy = SalesCommissionPolicy::effectiveAt($paidAt);

        if (!$policy instanceof SalesCommissionPolicy) {
            return false;
        }

        $representativePolicy = $representativeId !== null
            ? SalesRepresentativeCommissionPolicy::effectiveAt($representativeId, $paidAt)
            : null;

        if ($payment->payable_type === (new Subscription)->getMorphClass()) {
            return (bool) ($representativePolicy->subscriptions_enabled ?? $policy->subscriptions_enabled ?? true);
        }

        if ($payment->payable_type === (new WorkspaceFeatureInvoice)->getMorphClass()) {
            return (bool) ($representativePolicy->feature_invoices_enabled ?? $policy->feature_invoices_enabled ?? false);
        }

        return false;
    }

    private function reconcileUncommissionedRefund(Payment $payment): void
    {
        $lead = SalesLead::query()->where('tenant_id', $payment->tenant_id)->lockForUpdate()->first();

        $hasOtherCollectedPayment = Payment::withoutGlobalScopes()
            ->where('tenant_id', $payment->tenant_id)
            ->whereIn('payable_type', [
                (new Subscription)->getMorphClass(),
                (new WorkspaceFeatureInvoice)->getMorphClass(),
            ])
            ->where('id', '<>', $payment->getKey())
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
            ->whereNotNull('paid_at')
            ->whereRaw('amount_minor > refunded_amount_minor')
            ->exists();

        if ($hasOtherCollectedPayment) {
            return;
        }

        if ($lead === null || $lead->status !== 'converted') {
            return;
        }

        $hasTrial = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $lead->tenant_id)
            ->where('status', SubscriptionStatus::Trial->value)
            ->exists();

        $lead->forceFill([
            'status' => $hasTrial ? 'trial' : 'qualified',
            'converted_at' => null,
        ])->save();
    }

    private function reconcileRefund(SalesCommission $commission, Payment $payment): void
    {
        if ((int) $payment->refunded_amount_minor <= 0) {
            return;
        }

        $netBase = max((int) $payment->amount_minor - (int) $payment->refunded_amount_minor, 0);
        $revisedEarnedAmount = intdiv(($netBase * (int) $commission->rate_basis_points) + 5000, 10000);
        $paidAmount = max((int) $commission->paid_amount_minor, 0);

        if ($commission->status === 'paid' && $paidAmount === 0) {
            $paidAmount = (int) $commission->amount_minor;
        }

        $nextStatus = $paidAmount >= $revisedEarnedAmount && $paidAmount > 0
            ? 'paid'
            : ($paidAmount > 0 ? 'partially_paid' : ($revisedEarnedAmount > 0 ? 'pending' : 'void'));

        $previousAmount = (int) $commission->amount_minor;
        $previousStatus = (string) $commission->status;
        $metadata = $commission->metadata ?? [];

        if ($paidAmount > $revisedEarnedAmount) {
            $reviews = (array) ($metadata['post_payout_refund_reviews'] ?? []);
            $reviews[] = [
                'refunded_amount_minor' => (int) $payment->refunded_amount_minor,
                'revised_commission_minor' => $revisedEarnedAmount,
                'already_paid_minor' => $paidAmount,
                'unrecoverable_difference_minor' => $paidAmount - $revisedEarnedAmount,
                'reviewed_at' => now()->toIso8601String(),
            ];
            $metadata['post_payout_refund_reviews'] = $reviews;
        }

        $metadata['refund_reconciled_at'] = now()->toIso8601String();

        $commission->forceFill([
            'base_amount_minor' => $netBase,
            'amount_minor' => $revisedEarnedAmount,
            'paid_amount_minor' => $paidAmount,
            'status' => $nextStatus,
            'metadata' => $metadata,
        ])->save();

        if ($previousAmount !== $revisedEarnedAmount || $previousStatus !== (string) $commission->status) {
            $this->audit->log(
                $paidAmount > $revisedEarnedAmount
                    ? 'sales.commission_refund_review_required'
                    : 'sales.commission_refund_reconciled',
                $commission,
                [
                    'tenant_id' => (int) $commission->tenant_id,
                    'commission_id' => (int) $commission->getKey(),
                    'payment_id' => (int) $payment->getKey(),
                    'refunded_amount_minor' => (int) $payment->refunded_amount_minor,
                    'previous_amount_minor' => $previousAmount,
                    'revised_earned_commission_minor' => $revisedEarnedAmount,
                    'already_paid_minor' => $paidAmount,
                    'outstanding_minor' => max($revisedEarnedAmount - $paidAmount, 0),
                    'currency' => $commission->currency,
                    'status' => $commission->status,
                ],
            );
        }

        if ($commission->commission_type === 'acquisition' && $revisedEarnedAmount === 0) {
            $lead = SalesLead::query()->whereKey($commission->lead_id)->first();
            if ($lead !== null && $lead->status === 'converted') {
                $otherPayments = Payment::withoutGlobalScopes()
                    ->where('tenant_id', $lead->tenant_id)
                    ->whereIn('payable_type', [
                        (new Subscription)->getMorphClass(),
                        (new WorkspaceFeatureInvoice)->getMorphClass(),
                    ])
                    ->where('id', '<>', $payment->getKey())
                    ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                    ->whereNotNull('paid_at')
                    ->whereRaw('amount_minor > refunded_amount_minor')
                    ->get();

                $hasOtherCollectedPayment = $otherPayments->contains(
                    fn (Payment $other): bool => $this->isEligiblePayment(
                    $other,
                    CarbonImmutable::parse($other->paid_at),
                    (int) $commission->representative_id,
                ),
                );

                if (!$hasOtherCollectedPayment) {
                    $hasTrial = Subscription::withoutGlobalScopes()
                        ->where('tenant_id', $lead->tenant_id)
                        ->where('status', SubscriptionStatus::Trial->value)
                        ->exists();

                    $lead->forceFill([
                        'status' => $hasTrial ? 'trial' : 'qualified',
                        'converted_at' => null,
                    ])->save();
                }
            }
        }
    }
}
