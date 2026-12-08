<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

final class WorkspaceFeatureSelectionService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly ModuleEntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {
    }

    public function select(
        Tenant $tenant,
        Module $module,
        ModulePrice|BusinessTypeModulePrice $price,
        User $actor,
    ): WorkspaceFeatureSelection {
        if ($this->currentTenant->idOrFail() !== (int) $tenant->getKey()) {
            throw new LogicException('Feature selection must run inside its owning workspace.');
        }

        return $this->currentTenant->run(
            $tenant,
            function () use ($tenant, $module, $price, $actor): WorkspaceFeatureSelection {
                return DB::transaction(function () use ($tenant, $module, $price, $actor): WorkspaceFeatureSelection {
                    Tenant::query()
                        ->whereKey($tenant->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $lockedModule = Module::query()
                        ->whereKey($module->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (
                        !$lockedModule->is_active
                        || $lockedModule->is_core
                        || $this->entitlements->availabilityForTenant($tenant, $lockedModule)
                            !== BusinessTypeModuleAvailability::OptionalPaid
                    ) {
                        throw ValidationException::withMessages([
                            'module' => 'This feature is not available for paid workspace selection in this industry.',
                        ]);
                    }

                    if ($this->entitlements->isIncludedInSubscription($tenant, $lockedModule)) {
                        throw ValidationException::withMessages([
                            'module' => 'This feature is already included in the current subscription snapshot and cannot be charged again.',
                        ]);
                    }

                    $now = CarbonImmutable::now('UTC');
                    $priceSource = $price instanceof BusinessTypeModulePrice
                        ? 'industry_override'
                        : 'global_default';

                    if ($price instanceof BusinessTypeModulePrice) {
                        $lockedPrice = BusinessTypeModulePrice::query()
                            ->whereKey($price->getKey())
                            ->where('business_type_id', $tenant->business_type_id)
                            ->where('module_id', $lockedModule->getKey())
                            ->lockForUpdate()
                            ->first();
                    } else {
                        $lockedPrice = ModulePrice::query()
                            ->whereKey($price->getKey())
                            ->where('module_id', $lockedModule->getKey())
                            ->lockForUpdate()
                            ->first();

                        if ($lockedPrice instanceof ModulePrice && $tenant->business_type_id !== null) {
                            $industryOverrideExists = BusinessTypeModulePrice::query()
                                ->where('business_type_id', $tenant->business_type_id)
                                ->where('module_id', $lockedModule->getKey())
                                ->where('currency', strtoupper((string) $lockedPrice->currency))
                                ->where('billing_period', $lockedPrice->billing_period)
                                ->where('is_active', true)
                                ->where('starts_at', '<=', $now)
                                ->where(static function ($query) use ($now): void {
                                    $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                                })
                                ->get()
                                ->contains(static fn (BusinessTypeModulePrice $industryPrice): bool => $industryPrice->isEffectiveAt($now));

                            if ($industryOverrideExists) {
                                throw ValidationException::withMessages([
                                    'module_price_id' => 'An industry-specific price applies to this module, currency and billing period. Select that catalog price instead of the global default.',
                                ]);
                            }
                        }
                    }

                    if (
                        ! ($lockedPrice instanceof ModulePrice || $lockedPrice instanceof BusinessTypeModulePrice)
                        || ! $lockedPrice->isEffectiveAt($now)
                        || (int) $lockedPrice->amount_minor < 1
                    ) {
                        throw ValidationException::withMessages([
                            'module_price_id' => 'The selected feature price is no longer available.',
                        ]);
                    }

                    $period = PlanBillingPeriod::tryFrom((string) $lockedPrice->billing_period);

                    if ($period === null) {
                        throw ValidationException::withMessages([
                            'module_price_id' => 'The selected billing period is not supported.',
                        ]);
                    }

                    $openStatuses = [
                        WorkspaceFeatureSelectionStatus::PendingInvoice->value,
                        WorkspaceFeatureSelectionStatus::Active->value,
                        WorkspaceFeatureSelectionStatus::PastDue->value,
                        WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd->value,
                    ];

                    $existing = WorkspaceFeatureSelection::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('module_id', $lockedModule->getKey())
                        ->whereIn('status', $openStatuses)
                        ->lockForUpdate()
                        ->latest('id')
                        ->first();

                    if ($existing !== null) {
                        $samePrice = $priceSource === 'industry_override'
                            ? (int) $existing->business_type_module_price_id === (int) $lockedPrice->getKey()
                                && $existing->module_price_id === null
                            : (int) $existing->module_price_id === (int) $lockedPrice->getKey()
                                && $existing->business_type_module_price_id === null;

                        if ($samePrice) {
                            if ($existing->status === WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd) {
                                $existing->forceFill([
                                    'status' => WorkspaceFeatureSelectionStatus::Active,
                                    'cancel_at_period_end' => false,
                                    'cancellation_requested_at' => null,
                                    'cancelled_at' => null,
                                ])->save();
                            }

                            if ($existing->status === WorkspaceFeatureSelectionStatus::PastDue) {
                                throw ValidationException::withMessages([
                                    'module' => 'This feature has an outstanding invoice and cannot be selected again until billing is resolved.',
                                ]);
                            }

                            return $existing;
                        }

                        throw ValidationException::withMessages([
                            'module' => 'This feature is already selected. Cancel the current selection before changing its price.',
                        ]);
                    }

                    foreach ([
                        ModuleEntitlementSource::AdminGrant,
                        ModuleEntitlementSource::BaseSubscription,
                        ModuleEntitlementSource::FreeCatalog,
                        ModuleEntitlementSource::PaidAddon,
                        ModuleEntitlementSource::TrialAddon,
                    ] as $source) {
                        if ($this->entitlements->hasActiveEntitlement($tenant, $lockedModule, $source, $now)) {
                            throw ValidationException::withMessages([
                                'module' => 'This feature already has complimentary or paid access and cannot be charged again.',
                            ]);
                        }
                    }

                    $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($account === null) {
                        $subscription = Subscription::withoutGlobalScopes()
                            ->where('tenant_id', $tenant->getKey())
                            ->whereIn('status', ['trial', 'active'])
                            ->latest('start_at')
                            ->get()
                            ->first(static fn (Subscription $item): bool => $item->isUsable());

                        $trialing = $subscription?->status?->value === 'trial'
                            && $subscription->end_at?->isFuture() === true;

                        $periodStart = $subscription instanceof Subscription
                            ? ($subscription->start_at ?? $now)
                            : $now;
                        $periodEnd = $subscription?->end_at?->isFuture() === true
                            ? $subscription->end_at
                            : $now;
                        $invoiceAt = $trialing || $subscription !== null
                            ? $periodEnd
                            : $now;

                        $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
                            'tenant_id' => $tenant->getKey(),
                            'currency' => strtoupper((string) $lockedPrice->currency),
                            'status' => $trialing
                                ? WorkspaceFeatureBillingAccountStatus::Trialing
                                : WorkspaceFeatureBillingAccountStatus::Active,
                            'trial_ends_at' => $trialing ? $subscription->end_at : null,
                            'billing_anchor_at' => $invoiceAt,
                            'current_period_start' => $periodStart,
                            'current_period_end' => $periodEnd,
                            'next_invoice_at' => $invoiceAt,
                            'metadata' => [
                                'origin' => 'workspace_feature_selection',
                                'legacy_subscription_id' => $subscription?->getKey(),
                            ],
                        ]);
                    }

                    if (strtoupper((string) $account->currency) !== strtoupper((string) $lockedPrice->currency)) {
                        throw ValidationException::withMessages([
                            'module_price_id' => 'All selected features in one workspace billing account must use the same currency.',
                        ]);
                    }

                    if (in_array($account->status, [
                        WorkspaceFeatureBillingAccountStatus::Suspended,
                        WorkspaceFeatureBillingAccountStatus::Closed,
                        WorkspaceFeatureBillingAccountStatus::PastDue,
                    ], true)) {
                        throw ValidationException::withMessages([
                            'module' => 'Workspace feature billing is not currently accepting new selections.',
                        ]);
                    }

                    $existingPeriod = WorkspaceFeatureSelection::withoutGlobalScopes()
                        ->where('billing_account_id', $account->getKey())
                        ->whereIn('status', $openStatuses)
                        ->value('billing_period');

                    $baseBillingPeriod = $account->base_subscription_status?->value !== 'unconfigured'
                        ? $account->billing_period
                        : null;

                    if (
                        ($baseBillingPeriod !== null && $baseBillingPeriod !== $period->value)
                        || ($existingPeriod !== null && $existingPeriod !== $period->value)
                    ) {
                        throw ValidationException::withMessages([
                            'module_price_id' => 'All selected features must use the same billing period so they can appear on one consolidated invoice.',
                        ]);
                    }

                    $invoiceAt = $account->next_invoice_at ?? $account->current_period_end ?? $now;

                    if ($account->status === WorkspaceFeatureBillingAccountStatus::Trialing) {
                        $trialEndsAt = $account->trial_ends_at;

                        if ($trialEndsAt !== null && $trialEndsAt->isFuture()) {
                            $invoiceAt = $trialEndsAt;
                        } else {
                            $account->forceFill([
                                'status' => WorkspaceFeatureBillingAccountStatus::Active,
                                'next_invoice_at' => $now,
                            ])->save();

                            $invoiceAt = $now;
                        }
                    }

                    if ($invoiceAt->lessThanOrEqualTo($now)) {
                        $invoiceAt = $now;
                    }

                    $isTrialing = $account->status === WorkspaceFeatureBillingAccountStatus::Trialing;
                    $trialAccessAllowed = ! $isTrialing
                        || (
                            $account->trial_ends_at?->greaterThan($now) === true
                            && $this->entitlements->trialAccessEnabledForTenant($tenant, $lockedModule)
                        );
                    $hasPreInvoiceAccess = $invoiceAt->greaterThan($now) && $trialAccessAllowed;

                    $selection = WorkspaceFeatureSelection::withoutGlobalScopes()->create([
                        'tenant_id' => $tenant->getKey(),
                        'billing_account_id' => $account->getKey(),
                        'module_id' => $lockedModule->getKey(),
                        'module_price_id' => $priceSource === 'global_default' ? $lockedPrice->getKey() : null,
                        'business_type_module_price_id' => $priceSource === 'industry_override' ? $lockedPrice->getKey() : null,
                        'selected_by_user_id' => $actor->getKey(),
                        'reference' => 'WFS-'.Str::upper((string) Str::uuid()),
                        'status' => $hasPreInvoiceAccess
                            ? WorkspaceFeatureSelectionStatus::Active
                            : WorkspaceFeatureSelectionStatus::PendingInvoice,
                        'amount_minor' => (int) $lockedPrice->amount_minor,
                        'currency' => strtoupper((string) $lockedPrice->currency),
                        'billing_period' => $period->value,
                        'price_snapshot' => [
                            'module' => [
                                'id' => (int) $lockedModule->getKey(),
                                'key' => $lockedModule->key,
                                'name' => $lockedModule->name,
                            ],
                            'price' => [
                                'id' => (int) $lockedPrice->getKey(),
                                'source' => $priceSource,
                                'amount_minor' => (int) $lockedPrice->amount_minor,
                                'currency' => strtoupper((string) $lockedPrice->currency),
                                'billing_period' => $period->value,
                                'starts_at' => $lockedPrice->starts_at?->toIso8601String(),
                                'ends_at' => $lockedPrice->ends_at?->toIso8601String(),
                            ],
                            'billing_model' => 'consolidated_workspace_invoice',
                            'auto_renew' => true,
                            'captured_at' => $now->toIso8601String(),
                        ],
                        'selected_at' => $now,
                        'activated_at' => $hasPreInvoiceAccess ? $now : null,
                        'current_period_start' => $now,
                        'current_period_end' => $hasPreInvoiceAccess ? $invoiceAt : null,
                        'next_invoice_at' => $invoiceAt,
                        'metadata' => [
                            'access_before_first_invoice' => $hasPreInvoiceAccess,
                            'access_until' => $hasPreInvoiceAccess ? $invoiceAt->toIso8601String() : null,
                        ],
                    ]);

                    $accountNextInvoiceAt = $account->next_invoice_at;

                    if ($accountNextInvoiceAt === null || $invoiceAt->lessThan($accountNextInvoiceAt)) {
                        $account->forceFill([
                            'next_invoice_at' => $invoiceAt,
                        ])->save();
                    }

                    if ($hasPreInvoiceAccess) {
                        $this->entitlements->grantTrialAddonAccess(
                            $tenant,
                            $lockedModule,
                            'feature-trial:'.$selection->reference,
                            (int) $lockedPrice->amount_minor,
                            strtoupper((string) $lockedPrice->currency),
                            $period->value,
                            $selection->price_snapshot,
                            $now,
                            $invoiceAt,
                        );
                    }

                    $this->audit->log(
                        'workspace.feature_selected',
                        $selection,
                        [
                            'tenant_id' => (int) $tenant->getKey(),
                            'module_id' => (int) $lockedModule->getKey(),
                            'module_key' => $lockedModule->key,
                            'selection_id' => (int) $selection->getKey(),
                            'selection_reference' => $selection->reference,
                            'amount_minor' => (int) $selection->amount_minor,
                            'price_source' => $priceSource,
                            'price_record_id' => (int) $lockedPrice->getKey(),
                            'currency' => $selection->currency,
                            'billing_period' => $selection->billing_period,
                            'first_invoice_at' => $invoiceAt->toIso8601String(),
                            'pre_invoice_access' => $hasPreInvoiceAccess,
                        ],
                        $actor,
                    );

                    return $selection;
                }, 3);
            },
        );
    }
}
