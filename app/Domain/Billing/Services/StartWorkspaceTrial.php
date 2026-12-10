<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final class StartWorkspaceTrial
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CreateSubscription $createSubscription,
        private readonly WorkspaceConfigurationPricingService $pricing,
        private readonly ModuleEntitlementService $entitlements,
    ) {
    }

    public function handle(?CarbonImmutable $startAt = null, bool $allowIncompleteOnboarding = false): ?Subscription
    {
        $tenant = $this->currentTenant->get();

        if ($tenant === null || (!(bool) data_get($tenant->settings, 'onboarding.completed', false) && !$allowIncompleteOnboarding)) {
            return null;
        }

        $tenantId = $tenant->getKey();
        $startAt ??= CarbonImmutable::now('UTC');

        return DB::transaction(function () use ($tenant, $tenantId, $startAt): ?Subscription {
            DB::table('tenants')
                ->where('id', $tenantId)
                ->lockForUpdate()
                ->first();

            $currentSubscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', [
                    SubscriptionStatus::Trial->value,
                    SubscriptionStatus::Active->value,
                ])
                ->where('end_at', '>', $startAt)
                ->latest('start_at')
                ->first();

            if ($currentSubscription !== null) {
                return $currentSubscription;
            }

            $suspendedSubscriptionExists = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', SubscriptionStatus::Suspended->value)
                ->where('end_at', '>', $startAt)
                ->exists();

            if ($suspendedSubscriptionExists) {
                return null;
            }

            $trialAlreadyUsed = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->get(['pricing_snapshot'])
                ->contains(
                    fn (Subscription $subscription): bool => (int) data_get(
                        $subscription->pricing_snapshot,
                        'trial_days',
                        0,
                    ) > 0,
                );

            if ($trialAlreadyUsed) {
                return null;
            }

            $plan = Plan::query()
                ->where('metadata->system_key', Plan::SYSTEM_TRIAL_KEY)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($plan === null) {
                return null;
            }

            // Never mutate the shared system trial plan per workspace.
            // Industry entitlements are captured on the tenant subscription snapshot below.
            $subscription = $this->createSubscription->handle($plan, $startAt, true);
            $this->initializeIndustryBaseBilling($tenant, $plan, $startAt, $subscription);

            return $subscription;
        });
    }

    private function initializeIndustryBaseBilling(
        Tenant $tenant,
        Plan $plan,
        CarbonImmutable $startAt,
        Subscription $subscription,
    ): void {
        $businessType = $tenant->businessType()->first();

        $effectiveBasePrices = $businessType === null
            ? collect()
            : BusinessTypePrice::query()
                ->where('business_type_id', $businessType->getKey())
                ->where('currency', strtoupper((string) $plan->currency))
                ->where('billing_period', $plan->billing_period->value)
                ->where('is_active', true)
                ->where('starts_at', '<=', $startAt)
                ->where(static function ($query) use ($startAt): void {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>', $startAt);
                })
                ->get()
                ->filter(static fn (BusinessTypePrice $price): bool => $price->isEffectiveAt($startAt))
                ->values();

        if ($effectiveBasePrices->count() > 1) {
            throw new LogicException('Multiple effective industry base prices match the workspace trial currency and billing period.');
        }

        $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->lockForUpdate()
            ->first();

        $account ??= new WorkspaceFeatureBillingAccount([
            'tenant_id' => $tenant->getKey(),
            'currency' => strtoupper((string) $plan->currency),
            'status' => 'trialing',
        ]);

        $trialEndsAt = $subscription->end_at;
        $baseStatus = WorkspaceBaseSubscriptionStatus::Unconfigured;
        $basePriceId = null;
        $baseSnapshot = null;
        $nextInvoiceAt = $account->next_invoice_at;
        $billingPeriod = $plan->billing_period->value;
        $quote = null;

        if ($effectiveBasePrices->count() === 1) {
            $quote = $this->pricing->quote(
                $businessType,
                [],
                strtoupper((string) $plan->currency),
                $plan->billing_period->value,
                $startAt,
            );

            $basePriceId = (int) $quote['base_price']['id'];
            $baseSnapshot = $quote;
            $billingPeriod = (string) $quote['billing_period'];

            $capturedBasePrice = $effectiveBasePrices->first();
            $isComplimentaryForRenewals = $capturedBasePrice instanceof BusinessTypePrice
                && $capturedBasePrice->is_complimentary
                && $capturedBasePrice->application_scope === 'both'
                && $capturedBasePrice->ends_at === null;

            if ($isComplimentaryForRenewals) {
                $baseStatus = WorkspaceBaseSubscriptionStatus::Complimentary;
                $nextInvoiceAt = null;
            } else {
                $baseStatus = WorkspaceBaseSubscriptionStatus::Trialing;
                $nextInvoiceAt = $trialEndsAt;
            }
        }

        $account->forceFill([
            'tenant_id' => $tenant->getKey(),
            'currency' => strtoupper((string) $plan->currency),
            'status' => 'trialing',
            'trial_ends_at' => $trialEndsAt,
            'billing_anchor_at' => $trialEndsAt,
            'current_period_start' => $startAt,
            'current_period_end' => $trialEndsAt,
            'next_invoice_at' => $nextInvoiceAt,
            'business_type_price_id' => $basePriceId,
            'base_subscription_status' => $baseStatus,
            'billing_period' => $billingPeriod,
            'base_price_snapshot' => $baseSnapshot,
            'base_grace_ends_at' => null,
            'metadata' => array_merge($account->metadata ?? [], [
                'industry_base_initialized_at' => now()->toIso8601String(),
                'industry_base_configuration' => $basePriceId === null ? 'unconfigured' : 'captured_at_trial_start',
            ]),
        ])->save();

        $trialIncludedModules = collect($baseSnapshot['included_modules'] ?? [])
            ->filter(static fn ($module): bool => is_array($module) && (int) ($module['id'] ?? 0) > 0)
            ->values();

        if ($baseSnapshot === null) {
            $trialIncludedModules = Module::query()
                ->where('is_active', true)
                ->where('is_core', true)
                ->orderBy('id')
                ->get()
                ->map(static fn (Module $module): array => [
                    'id' => (int) $module->getKey(),
                    'key' => $module->key,
                    'name' => $module->name,
                    'availability' => 'included',
                    'included_in_base' => true,
                ]);
        }

        $includedModuleIds = $trialIncludedModules
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $subscriptionSnapshot = $subscription->pricing_snapshot ?? [];
        $subscriptionSnapshot['modules'] = $trialIncludedModules
            ->map(static fn (array $module): array => [
                'key' => (string) ($module['key'] ?? ''),
                'settings' => [],
            ])
            ->filter(static fn (array $module): bool => $module['key'] !== '')
            ->values()
            ->all();
        $subscriptionSnapshot['industry_based_access'] = [
            'business_type_id' => $businessType === null ? null : (int) $businessType->getKey(),
            'included_module_ids' => $includedModuleIds,
            'captured_at' => $startAt->toIso8601String(),
            'source' => $baseSnapshot === null ? 'core_fallback' : 'industry_base_price_snapshot',
        ];

        $subscription->forceFill([
            'pricing_snapshot' => $subscriptionSnapshot,
        ])->save();

        $tenant->modules()->syncWithoutDetaching(array_fill_keys($includedModuleIds, ['enabled' => true]));

        if (
            $baseStatus !== WorkspaceBaseSubscriptionStatus::Complimentary
            || !is_array($baseSnapshot)
            || !is_array($quote)
        ) {
            return;
        }

        foreach ($baseSnapshot['included_modules'] ?? [] as $includedModule) {
            $moduleId = (int) ($includedModule['id'] ?? 0);

            if ($moduleId < 1) {
                continue;
            }

            $module = Module::query()->whereKey($moduleId)->first();

            if (!$module instanceof Module || !$module->is_active) {
                continue;
            }

            $this->entitlements->grantBaseSubscriptionAccess(
                tenant: $tenant,
                module: $module,
                reference: sprintf(
                    'complimentary-industry-base:%d:%d:%d',
                    $tenant->getKey(),
                    $basePriceId,
                    $module->getKey(),
                ),
                currency: (string) $quote['currency'],
                billingPeriod: (string) $quote['billing_period'],
                priceSnapshot: $baseSnapshot,
                startsAt: $startAt,
                endsAt: null,
                invoiceId: 0,
                paymentId: 0,
                provider: 'complimentary',
                providerReference: null,
            );
        }
    }
}
