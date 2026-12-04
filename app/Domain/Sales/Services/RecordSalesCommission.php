<?php

namespace App\Domain\Sales\Services;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Models\SalesCommission;
use App\Domain\Sales\Models\SalesLead;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RecordSalesCommission
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {
    }

    public function sync(Payment $payment): void
    {
        if ($payment->payable_type !== (new Subscription)->getMorphClass()) {
            return;
        }

        DB::transaction(function () use ($payment): void {
            $lockedPayment = Payment::withoutGlobalScopes()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null) {
                return;
            }

            $lockedTenant = DB::table('tenants')
                ->where('id', $lockedPayment->tenant_id)
                ->lockForUpdate()
                ->first();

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

            $netCollectedMinor = max(
                (int) $lockedPayment->amount_minor - (int) $lockedPayment->refunded_amount_minor,
                0,
            );

            if (
                $lockedPayment->status === PaymentStatus::Refunded
                || $netCollectedMinor === 0
            ) {
                $this->reconcileUncommissionedRefund($lockedPayment);

                return;
            }

            if (
                $lockedPayment->status !== PaymentStatus::Paid
                || $lockedPayment->paid_at === null
            ) {
                return;
            }

            $lead = SalesLead::query()
                ->where('tenant_id', $lockedPayment->tenant_id)
                ->lockForUpdate()
                ->first();

            if ($lead === null || $lead->status === 'lost') {
                return;
            }

            $priorPayments = Payment::withoutGlobalScopes()
                ->where('tenant_id', $lockedPayment->tenant_id)
                ->where('payable_type', (new Subscription)->getMorphClass())
                ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                ->whereNotNull('paid_at')
                ->whereRaw('amount_minor > refunded_amount_minor')
                ->where('id', '<>', $lockedPayment->getKey())
                ->orderByRaw('COALESCE(paid_at, created_at) ASC')
                ->orderBy('id')
                ->get(['id', 'paid_at', 'created_at']);

            $successfulPriorChargeCount = $priorPayments->count();
            $earnedAt = CarbonImmutable::parse($lockedPayment->paid_at);

            if ($successfulPriorChargeCount === 0) {
                $type = 'acquisition';
                $rate = (int) config('sales.first_payment_rate_basis_points', 2500);
            } else {
                $firstCharge = $priorPayments->first();
                $firstPaidAt = CarbonImmutable::parse($firstCharge->paid_at);
                $renewalDeadline = $firstPaidAt->addMonthsNoOverflow(
                    (int) config('sales.renewal_window_months', 6),
                );

                if (
                    $successfulPriorChargeCount > (int) config('sales.renewal_limit', 6)
                    || $earnedAt->greaterThanOrEqualTo($renewalDeadline)
                ) {
                    return;
                }

                $type = 'renewal';
                $rate = (int) config('sales.renewal_rate_basis_points', 1000);
            }

            $baseAmount = $netCollectedMinor;
            $commissionAmount = intdiv(($baseAmount * $rate) + 5000, 10000);

            if ($type === 'acquisition') {
                $lead->forceFill([
                    'status' => 'converted',
                    'converted_at' => $earnedAt,
                ])->save();
            }

            if ($rate <= 0 || $rate > 10000 || $commissionAmount <= 0) {
                return;
            }

            $recordedCommission = SalesCommission::query()->create([
                'representative_id' => $lead->representative_id,
                'lead_id' => $lead->getKey(),
                'tenant_id' => $lockedPayment->tenant_id,
                'subscription_id' => $lockedPayment->payable_id,
                'payment_id' => $lockedPayment->getKey(),
                'commission_type' => $type,
                'base_amount_minor' => $baseAmount,
                'rate_basis_points' => $rate,
                'amount_minor' => $commissionAmount,
                'currency' => strtoupper($lockedPayment->currency),
                'status' => 'pending',
                'earned_at' => $earnedAt,
                'metadata' => [
                    'policy_version' => 'sales-commission-v1',
                    'renewal_window_months' => (int) config('sales.renewal_window_months', 6),
                    'renewal_limit' => (int) config('sales.renewal_limit', 6),
                ],
            ]);

            $this->audit->log('sales.commission_earned', $recordedCommission, [
                'tenant_id' => (int) $recordedCommission->tenant_id,
                'commission_id' => (int) $recordedCommission->getKey(),
                'representative_id' => (int) $recordedCommission->representative_id,
                'payment_id' => (int) $recordedCommission->payment_id,
                'commission_type' => $recordedCommission->commission_type,
                'base_amount_minor' => (int) $recordedCommission->base_amount_minor,
                'amount_minor' => (int) $recordedCommission->amount_minor,
                'rate_basis_points' => (int) $recordedCommission->rate_basis_points,
                'currency' => $recordedCommission->currency,
            ]);

        }, 3);
    }

    private function reconcileUncommissionedRefund(Payment $payment): void
    {
        $netCollectedMinor = max(
            (int) $payment->amount_minor - (int) $payment->refunded_amount_minor,
            0,
        );

        if ($netCollectedMinor > 0) {
            return;
        }

        $hasOtherCollectedPayment = Payment::withoutGlobalScopes()
            ->where('tenant_id', $payment->tenant_id)
            ->where('payable_type', (new Subscription)->getMorphClass())
            ->where('id', '<>', $payment->getKey())
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
            ->whereNotNull('paid_at')
            ->whereRaw('amount_minor > refunded_amount_minor')
            ->exists();

        if ($hasOtherCollectedPayment) {
            return;
        }

        $lead = SalesLead::query()
            ->where('tenant_id', $payment->tenant_id)
            ->lockForUpdate()
            ->first();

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
        $revisedAmount = intdiv(($netBase * (int) $commission->rate_basis_points) + 5000, 10000);

        if ($commission->status === 'paid') {
            $metadata = $commission->metadata ?? [];
            $reviews = (array) ($metadata['post_payout_refund_reviews'] ?? []);
            $reviews[] = [
                'refunded_amount_minor' => (int) $payment->refunded_amount_minor,
                'revised_commission_minor' => $revisedAmount,
                'reviewed_at' => now()->toIso8601String(),
            ];
            $metadata['post_payout_refund_reviews'] = $reviews;
            $commission->forceFill(['metadata' => $metadata])->save();

            $this->audit->log('sales.commission_refund_review_required', $commission, [
                'tenant_id' => (int) $commission->tenant_id,
                'commission_id' => (int) $commission->getKey(),
                'payment_id' => (int) $payment->getKey(),
                'refunded_amount_minor' => (int) $payment->refunded_amount_minor,
                'revised_commission_minor' => $revisedAmount,
                'currency' => $commission->currency,
            ]);

            return;
        }

        $previousAmount = (int) $commission->amount_minor;
        $previousStatus = (string) $commission->status;

        $commission->forceFill([
            'base_amount_minor' => $netBase,
            'amount_minor' => $revisedAmount,
            'status' => $revisedAmount > 0 ? 'pending' : 'void',
            'metadata' => array_merge($commission->metadata ?? [], [
                'refund_reconciled_at' => now()->toIso8601String(),
            ]),
        ])->save();

        if (
            $previousAmount !== $revisedAmount
            || $previousStatus !== (string) $commission->status
        ) {
            $this->audit->log('sales.commission_refund_reconciled', $commission, [
                'tenant_id' => (int) $commission->tenant_id,
                'commission_id' => (int) $commission->getKey(),
                'payment_id' => (int) $payment->getKey(),
                'previous_amount_minor' => $previousAmount,
                'revised_amount_minor' => $revisedAmount,
                'currency' => $commission->currency,
                'status' => $commission->status,
            ]);
        }

        if ($commission->commission_type === 'acquisition' && $revisedAmount === 0) {
            $lead = SalesLead::query()->whereKey($commission->lead_id)->first();

            if ($lead !== null && $lead->status === 'converted') {
                $hasOtherCollectedPayment = Payment::withoutGlobalScopes()
                    ->where('tenant_id', $lead->tenant_id)
                    ->where('payable_type', (new Subscription)->getMorphClass())
                    ->where('id', '<>', $payment->getKey())
                    ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                    ->whereNotNull('paid_at')
                    ->whereRaw('amount_minor > refunded_amount_minor')
                    ->exists();

                if (! $hasOtherCollectedPayment) {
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
