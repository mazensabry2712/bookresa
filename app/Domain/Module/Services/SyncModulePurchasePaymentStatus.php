<?php

namespace App\Domain\Module\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Module\Enums\ModulePurchaseStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final class SyncModulePurchasePaymentStatus
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly ModuleEntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {
    }

    public function handle(Payment $payment, PaymentStatus $status): void
    {
        if ($payment->payable_type !== (new ModulePurchase)->getMorphClass()) {
            return;
        }

        if ($this->currentTenant->idOrFail() !== (int) $payment->tenant_id) {
            throw new LogicException('Module purchase payment does not belong to the current workspace.');
        }

        DB::transaction(function () use ($payment, $status): void {
            Tenant::query()
                ->whereKey($payment->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();

            $purchase = ModulePurchase::withoutGlobalScopes()
                ->where('tenant_id', $payment->tenant_id)
                ->whereKey($payment->payable_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                (int) $purchase->amount_minor !== (int) $payment->amount_minor
                || strtoupper((string) $purchase->currency) !== strtoupper((string) $payment->currency)
            ) {
                throw new LogicException('Module purchase and provider payment amounts do not match.');
            }

            if ($status === PaymentStatus::Paid) {
                $this->fulfillPaidPurchase($purchase, $payment);

                return;
            }

            if ($status === PaymentStatus::Refunded) {
                $this->revokeRefundedPurchase($purchase, $payment);

                return;
            }

            if (
                in_array($status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)
                && $purchase->status === ModulePurchaseStatus::Pending
            ) {
                $purchase->forceFill([
                    'status' => $status === PaymentStatus::Failed
                        ? ModulePurchaseStatus::Failed
                        : ModulePurchaseStatus::Cancelled,
                    'metadata' => array_merge($purchase->metadata ?? [], [
                        'last_payment_status' => $status->value,
                        'payment_status_changed_at' => now()->toIso8601String(),
                    ]),
                ])->save();

                $this->audit->log(
                    'module.purchase_payment_ended',
                    $purchase,
                    [
                        'tenant_id' => (int) $purchase->tenant_id,
                        'module_id' => (int) $purchase->module_id,
                        'module_purchase_id' => (int) $purchase->getKey(),
                        'payment_id' => (int) $payment->getKey(),
                        'payment_status' => $status->value,
                    ],
                );
            }
        }, 3);
    }

    private function fulfillPaidPurchase(ModulePurchase $purchase, Payment $payment): void
    {
        if ($purchase->status === ModulePurchaseStatus::Refunded) {
            return;
        }

        $now = CarbonImmutable::now();
        $metadata = array_merge($purchase->metadata ?? [], [
            'last_payment_status' => PaymentStatus::Paid->value,
            'paid_confirmed_at' => $payment->paid_at?->toIso8601String() ?? $now->toIso8601String(),
            'refunded_amount_minor' => (int) ($payment->refunded_amount_minor ?? 0),
        ]);

        $purchase->forceFill([
            'status' => ModulePurchaseStatus::Paid,
            'paid_at' => $purchase->paid_at ?? $payment->paid_at ?? $now,
            'metadata' => $metadata,
        ])->save();

        $existingEntitlement = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $purchase->tenant_id)
            ->where('module_id', $purchase->module_id)
            ->where('source', ModuleEntitlementSource::PaidAddon->value)
            ->where('reference', $purchase->reference)
            ->lockForUpdate()
            ->first();

        if ($existingEntitlement !== null) {
            $purchase->forceFill([
                'starts_at' => $existingEntitlement->starts_at,
                'ends_at' => $existingEntitlement->ends_at,
                'metadata' => array_merge($purchase->metadata ?? [], [
                    'fulfillment_status' => 'fulfilled',
                    'entitlement_id' => (int) $existingEntitlement->getKey(),
                ]),
            ])->save();

            return;
        }

        $module = Module::query()->find($purchase->module_id);
        $period = PlanBillingPeriod::tryFrom((string) $purchase->billing_period);

        $tenant = Tenant::query()->findOrFail($purchase->tenant_id);

        if (
            !$module instanceof Module
            || !$module->is_active
            || $this->entitlements->availabilityForTenant($tenant, $module)
                !== BusinessTypeModuleAvailability::OptionalPaid
            || $period === null
        ) {
            $purchase->forceFill([
                'metadata' => array_merge($purchase->metadata ?? [], [
                    'fulfillment_status' => 'manual_review',
                    'fulfillment_blocked_at' => $now->toIso8601String(),
                    'fulfillment_block_reason' => 'The module is no longer available as a paid add-on for this workspace industry.',
                ]),
            ])->save();

            $this->audit->log(
                'module.purchase_fulfillment_blocked',
                $purchase,
                [
                    'tenant_id' => (int) $purchase->tenant_id,
                    'module_id' => (int) $purchase->module_id,
                    'module_purchase_id' => (int) $purchase->getKey(),
                    'payment_id' => (int) $payment->getKey(),
                    'reason' => 'The module is no longer active, paid or eligible for this workspace.',
                ],
            );

            return;
        }

        $activeEntitlement = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $purchase->tenant_id)
            ->where('module_id', $purchase->module_id)
            ->where('source', ModuleEntitlementSource::PaidAddon->value)
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', $now)
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderByDesc('ends_at')
            ->lockForUpdate()
            ->first();

        if ($activeEntitlement !== null && $activeEntitlement->ends_at === null) {
            $reason = 'An existing permanent paid entitlement prevents automatic term extension.';

            $purchase->forceFill([
                'metadata' => array_merge($purchase->metadata ?? [], [
                    'fulfillment_status' => 'manual_review',
                    'fulfillment_blocked_at' => $now->toIso8601String(),
                    'fulfillment_block_reason' => $reason,
                ]),
            ])->save();

            $this->audit->log(
                'module.purchase_fulfillment_blocked',
                $purchase,
                [
                    'tenant_id' => (int) $purchase->tenant_id,
                    'module_id' => (int) $purchase->module_id,
                    'module_purchase_id' => (int) $purchase->getKey(),
                    'payment_id' => (int) $payment->getKey(),
                    'reason' => $reason,
                ],
            );

            return;
        }

        $startsAt = $activeEntitlement?->ends_at !== null
            && $activeEntitlement->ends_at->greaterThan($now)
                ? $activeEntitlement->ends_at
                : $now;
        $endsAt = $startsAt->addMonths($period->months());

        $entitlement = TenantModuleEntitlement::withoutGlobalScopes()->create([
            'tenant_id' => $purchase->tenant_id,
            'module_id' => $purchase->module_id,
            'source' => ModuleEntitlementSource::PaidAddon,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'amount_minor' => $purchase->amount_minor,
            'currency' => $purchase->currency,
            'billing_period' => $purchase->billing_period,
            'price_snapshot' => $purchase->price_snapshot,
            'reference' => $purchase->reference,
            'reason' => 'Purchased through the BookResa module catalog.',
            'metadata' => [
                'module_purchase_id' => (int) $purchase->getKey(),
                'payment_id' => (int) $payment->getKey(),
                'provider' => $payment->provider,
                'provider_reference' => $payment->provider_reference,
                'auto_renew' => false,
            ],
        ]);

        TenantModule::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $purchase->tenant_id,
                'module_id' => $purchase->module_id,
            ],
            ['enabled' => true],
        );

        $purchase->forceFill([
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'metadata' => array_merge($purchase->metadata ?? [], [
                'fulfillment_status' => 'fulfilled',
                'fulfilled_at' => $now->toIso8601String(),
                'entitlement_id' => (int) $entitlement->getKey(),
            ]),
        ])->save();

        $this->audit->log(
            'module.purchase_fulfilled',
            $purchase,
            [
                'tenant_id' => (int) $purchase->tenant_id,
                'module_id' => (int) $purchase->module_id,
                'module_key' => $module->key,
                'module_purchase_id' => (int) $purchase->getKey(),
                'payment_id' => (int) $payment->getKey(),
                'entitlement_id' => (int) $entitlement->getKey(),
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
            ],
        );
    }

    private function revokeRefundedPurchase(ModulePurchase $purchase, Payment $payment): void
    {
        if ($purchase->status === ModulePurchaseStatus::Refunded) {
            return;
        }

        $now = CarbonImmutable::now();
        $purchase->forceFill([
            'status' => ModulePurchaseStatus::Refunded,
            'refunded_at' => $now,
            'metadata' => array_merge($purchase->metadata ?? [], [
                'last_payment_status' => PaymentStatus::Refunded->value,
                'refunded_at' => $now->toIso8601String(),
                'fulfillment_status' => 'refunded',
            ]),
        ])->save();

        $entitlement = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $purchase->tenant_id)
            ->where('module_id', $purchase->module_id)
            ->where('source', ModuleEntitlementSource::PaidAddon->value)
            ->where('reference', $purchase->reference)
            ->lockForUpdate()
            ->first();

        if ($entitlement !== null && $entitlement->status !== ModuleEntitlementStatus::Revoked) {
            $entitlement->forceFill([
                'status' => ModuleEntitlementStatus::Revoked,
                'revoked_at' => $now,
                'reason' => 'The module add-on payment was fully refunded.',
                'metadata' => array_merge($entitlement->metadata ?? [], [
                    'revocation_reason' => 'The module add-on payment was fully refunded.',
                    'refunded_at' => $now->toIso8601String(),
                    'payment_id' => (int) $payment->getKey(),
                ]),
            ])->save();
        }

        $this->audit->log(
            'module.purchase_refunded',
            $purchase,
            [
                'tenant_id' => (int) $purchase->tenant_id,
                'module_id' => (int) $purchase->module_id,
                'module_purchase_id' => (int) $purchase->getKey(),
                'payment_id' => (int) $payment->getKey(),
                'entitlement_id' => $entitlement?->getKey(),
                'refunded_amount_minor' => (int) $payment->refunded_amount_minor,
                'currency' => $payment->currency,
            ],
        );
    }
}
