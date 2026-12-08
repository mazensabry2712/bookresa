<?php

namespace App\Domain\Module\Services;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\StopWorkspaceFeatureRenewalForAdminGrant;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ModuleEntitlementService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly StopWorkspaceFeatureRenewalForAdminGrant $stopWorkspaceFeatureRenewal,
    ) {
    }

    public function allows(
        Tenant $tenant,
        Module $module,
        ?CarbonInterface $at = null,
    ): bool {
        $at ??= now();

        if (!$module->is_active || !$this->tenantModuleIsEnabled($tenant, $module)) {
            return false;
        }

        if ($this->hasActiveEntitlement(
            $tenant,
            $module,
            ModuleEntitlementSource::AdminGrant,
            $at,
        )) {
            return true;
        }

        if ($this->hasActiveEntitlement(
            $tenant,
            $module,
            ModuleEntitlementSource::BaseSubscription,
            $at,
        )) {
            return true;
        }

        // An existing usable subscription snapshot is a historical entitlement.
        // Catalog changes must not revoke access that was already included and paid/trialed.
        if ($this->isIncludedInSubscription($tenant, $module)) {
            return true;
        }

        return match ($this->availabilityForTenant($tenant, $module)) {
            BusinessTypeModuleAvailability::Included => $this->isIncludedInSubscription($tenant, $module),
            BusinessTypeModuleAvailability::OptionalFree => $this->hasActiveEntitlement(
                $tenant,
                $module,
                ModuleEntitlementSource::FreeCatalog,
                $at,
            ),
            BusinessTypeModuleAvailability::OptionalPaid => $this->hasActiveEntitlement(
                $tenant,
                $module,
                ModuleEntitlementSource::PaidAddon,
                $at,
            ) || $this->hasActiveEntitlement(
                $tenant,
                $module,
                ModuleEntitlementSource::TrialAddon,
                $at,
            ),
            BusinessTypeModuleAvailability::AdminOnly,
            BusinessTypeModuleAvailability::Unavailable => false,
        };
    }

    public function availabilityForTenant(Tenant $tenant, Module $module): BusinessTypeModuleAvailability
    {
        if (!$module->is_active) {
            return BusinessTypeModuleAvailability::Unavailable;
        }

        if ($module->is_core) {
            return BusinessTypeModuleAvailability::Included;
        }

        if ($tenant->business_type_id !== null) {
            $industryRule = $module->relationLoaded('businessTypeRules')
                ? $module->businessTypeRules->firstWhere('business_type_id', $tenant->business_type_id)
                : BusinessTypeModuleRule::query()
                    ->where('business_type_id', $tenant->business_type_id)
                    ->where('module_id', $module->getKey())
                    ->first();

            if ($industryRule instanceof BusinessTypeModuleRule) {
                return $industryRule->availability;
            }

            $businessType = $tenant->relationLoaded('businessType')
                ? $tenant->businessType
                : $tenant->businessType()->first();

            if (in_array($module->key, $businessType->default_modules ?? [], true)) {
                return BusinessTypeModuleAvailability::Included;
            }

            $isLegacyEligible = $module->relationLoaded('businessTypes')
                ? $module->businessTypes->contains('id', (int) $tenant->business_type_id)
                : $module->businessTypes()
                    ->whereKey($tenant->business_type_id)
                    ->exists();

            if ($module->business_type_restricted && ! $isLegacyEligible) {
                return BusinessTypeModuleAvailability::Unavailable;
            }
        } elseif ($module->business_type_restricted) {
            return BusinessTypeModuleAvailability::Unavailable;
        }

        return match ($module->pricing_mode) {
            ModulePricingMode::IncludedOnly => $this->isIncludedInSubscription($tenant, $module)
                ? BusinessTypeModuleAvailability::Included
                : BusinessTypeModuleAvailability::Unavailable,
            ModulePricingMode::Free => BusinessTypeModuleAvailability::OptionalFree,
            ModulePricingMode::Paid => BusinessTypeModuleAvailability::OptionalPaid,
            ModulePricingMode::AdminOnly => BusinessTypeModuleAvailability::AdminOnly,
        };
    }

    public function isEligibleForTenant(Tenant $tenant, Module $module): bool
    {
        return $this->availabilityForTenant($tenant, $module)
            !== BusinessTypeModuleAvailability::Unavailable;
    }

    public function isCustomerCatalogAvailableForTenant(Tenant $tenant, Module $module): bool
    {
        return in_array($this->availabilityForTenant($tenant, $module), [
            BusinessTypeModuleAvailability::Included,
            BusinessTypeModuleAvailability::OptionalFree,
            BusinessTypeModuleAvailability::OptionalPaid,
        ], true);
    }

    public function trialAccessEnabledForTenant(Tenant $tenant, Module $module): bool
    {
        if (
            $tenant->business_type_id === null
            || $this->availabilityForTenant($tenant, $module) !== BusinessTypeModuleAvailability::OptionalPaid
        ) {
            return false;
        }

        return BusinessTypeModuleRule::query()
            ->where('business_type_id', $tenant->business_type_id)
            ->where('module_id', $module->getKey())
            ->where('availability', BusinessTypeModuleAvailability::OptionalPaid->value)
            ->where('trial_access_enabled', true)
            ->exists();
    }

    public function isIncludedInSubscription(Tenant $tenant, Module $module): bool
    {
        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('status', [
                SubscriptionStatus::Trial->value,
                SubscriptionStatus::Active->value,
            ])
            ->latest('start_at')
            ->get()
            ->first(
                static fn (Subscription $subscription): bool => $subscription->isUsable(),
            );

        if ($subscription === null) {
            return false;
        }

        if ($subscription->pricing_snapshot === null) {
            return $subscription->plan?->modules()
                ->whereKey($module->getKey())
                ->exists() ?? false;
        }

        return collect(data_get($subscription->pricing_snapshot, 'modules', []))
            ->contains(
                static fn ($item): bool => is_array($item)
                    && ($item['key'] ?? null) === $module->key,
            );
    }

    public function hasActiveEntitlement(
        Tenant $tenant,
        Module $module,
        ?ModuleEntitlementSource $source = null,
        ?CarbonInterface $at = null,
    ): bool {
        return $this->activeEntitlementQuery($tenant, $module, $source, $at ?? now())
            ->exists();
    }

    public function activateFreeCatalog(
        Tenant $tenant,
        Module $module,
    ): TenantModuleEntitlement {
        return $this->currentTenant->run(
            $tenant,
            function () use ($tenant, $module): TenantModuleEntitlement {
                if ($this->availabilityForTenant($tenant, $module) !== BusinessTypeModuleAvailability::OptionalFree) {
                    throw ValidationException::withMessages([
                        'module' => 'This module is not available as a free catalog module for this industry.',
                    ]);
                }

                $this->assertGrantable($tenant, $module);

                return DB::transaction(function () use ($tenant, $module): TenantModuleEntitlement {
                    $now = now();

                    $entitlement = $this->activeEntitlementQuery(
                        $tenant,
                        $module,
                        ModuleEntitlementSource::FreeCatalog,
                        $now,
                    )->latest('id')->first();

                    if ($entitlement === null) {
                        $entitlement = TenantModuleEntitlement::withoutGlobalScopes()->create([
                            'tenant_id' => $tenant->getKey(),
                            'module_id' => $module->getKey(),
                            'source' => ModuleEntitlementSource::FreeCatalog,
                            'status' => ModuleEntitlementStatus::Active,
                            'starts_at' => $now,
                            'reference' => 'free-catalog:'.Str::uuid(),
                            'reason' => 'Activated from the free module catalog.',
                        ]);
                    }

                    $this->enableTenantModule($tenant, $module);

                    return $entitlement;
                });
            },
        );
    }

    public function grantTrialAddonAccess(
        Tenant $tenant,
        Module $module,
        string $reference,
        int $amountMinor,
        string $currency,
        string $billingPeriod,
        array $priceSnapshot,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
    ): TenantModuleEntitlement {
        return $this->currentTenant->run(
            $tenant,
            function () use (
                $tenant,
                $module,
                $reference,
                $amountMinor,
                $currency,
                $billingPeriod,
                $priceSnapshot,
                $startsAt,
                $endsAt,
            ): TenantModuleEntitlement {
                if ($this->availabilityForTenant($tenant, $module) !== BusinessTypeModuleAvailability::OptionalPaid) {
                    throw ValidationException::withMessages([
                        'module' => 'Temporary paid-feature access requires an optional paid module for this industry.',
                    ]);
                }

                if ($amountMinor < 1 || trim($reference) === '' || $endsAt->lessThanOrEqualTo($startsAt)) {
                    throw ValidationException::withMessages([
                        'module' => 'The temporary feature entitlement details are invalid.',
                    ]);
                }

                $this->assertGrantable($tenant, $module);

                return DB::transaction(function () use (
                    $tenant,
                    $module,
                    $reference,
                    $amountMinor,
                    $currency,
                    $billingPeriod,
                    $priceSnapshot,
                    $startsAt,
                    $endsAt,
                ): TenantModuleEntitlement {
                    $entitlement = TenantModuleEntitlement::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('module_id', $module->getKey())
                        ->where('source', ModuleEntitlementSource::TrialAddon->value)
                        ->where('reference', $reference)
                        ->lockForUpdate()
                        ->first();

                    if ($entitlement === null) {
                        $entitlement = TenantModuleEntitlement::withoutGlobalScopes()->create([
                            'tenant_id' => $tenant->getKey(),
                            'module_id' => $module->getKey(),
                            'source' => ModuleEntitlementSource::TrialAddon,
                            'status' => ModuleEntitlementStatus::Active,
                            'starts_at' => $startsAt,
                            'ends_at' => $endsAt,
                            'amount_minor' => $amountMinor,
                            'currency' => strtoupper(trim($currency)),
                            'billing_period' => $billingPeriod,
                            'price_snapshot' => $priceSnapshot,
                            'reference' => $reference,
                            'reason' => 'Temporary selected-feature access before the first consolidated invoice.',
                            'metadata' => [
                                'access_context' => 'workspace_feature_billing_trial',
                            ],
                        ]);
                    }

                    $this->enableTenantModule($tenant, $module);

                    return $entitlement;
                });
            },
        );
    }

    public function grantBaseSubscriptionAccess(
        Tenant $tenant,
        Module $module,
        string $reference,
        string $currency,
        string $billingPeriod,
        array $priceSnapshot,
        CarbonInterface $startsAt,
        ?CarbonInterface $endsAt,
        int $invoiceId,
        int $paymentId,
        string $provider,
        ?string $providerReference,
    ): TenantModuleEntitlement {
        return $this->currentTenant->run(
            $tenant,
            function () use (
                $tenant,
                $module,
                $reference,
                $currency,
                $billingPeriod,
                $priceSnapshot,
                $startsAt,
                $endsAt,
                $invoiceId,
                $paymentId,
                $provider,
                $providerReference,
            ): TenantModuleEntitlement {
                if (
                    trim($reference) === ''
                    || trim($currency) === ''
                    || ($endsAt !== null && $startsAt->greaterThanOrEqualTo($endsAt))
                    || blank(data_get($priceSnapshot, 'business_type.slug', data_get($priceSnapshot, 'industry.slug')))
                ) {
                    throw new \LogicException('Base subscription entitlement details are invalid.');
                }

                if (!$module->is_active) {
                    throw new \LogicException('An inactive module cannot be granted by a base subscription.');
                }

                return DB::transaction(function () use (
                    $tenant,
                    $module,
                    $reference,
                    $currency,
                    $billingPeriod,
                    $priceSnapshot,
                    $startsAt,
                    $endsAt,
                    $invoiceId,
                    $paymentId,
                    $provider,
                    $providerReference,
                ): TenantModuleEntitlement {
                    Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

                    $lockedModule = Module::query()
                        ->whereKey($module->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (!$lockedModule->is_active) {
                        throw new \LogicException('The base subscription includes a module that is no longer active.');
                    }

                    $existing = TenantModuleEntitlement::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('module_id', $lockedModule->getKey())
                        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
                        ->where('reference', $reference)
                        ->lockForUpdate()
                        ->first();

                    if ($existing instanceof TenantModuleEntitlement) {
                        $existing->forceFill([
                            'status' => ModuleEntitlementStatus::Active,
                            'starts_at' => $startsAt,
                            'ends_at' => $endsAt,
                            'currency' => strtoupper(trim($currency)),
                            'billing_period' => $billingPeriod,
                            'price_snapshot' => $priceSnapshot,
                            'revoked_at' => null,
                            'reason' => 'Included in the paid industry base subscription.',
                            'metadata' => array_merge($existing->metadata ?? [], [
                                'access_context' => 'industry_base_subscription',
                                'industry_base_invoice_id' => $invoiceId,
                                'payment_id' => $paymentId,
                                'provider' => $provider,
                                'provider_reference' => $providerReference,
                                'auto_renew' => true,
                                'paid_at' => now()->toIso8601String(),
                            ]),
                        ])->save();

                        $this->enableTenantModule($tenant, $lockedModule);

                        return $existing;
                    }

                    $entitlement = TenantModuleEntitlement::withoutGlobalScopes()->create([
                        'tenant_id' => $tenant->getKey(),
                        'module_id' => $lockedModule->getKey(),
                        'source' => ModuleEntitlementSource::BaseSubscription,
                        'status' => ModuleEntitlementStatus::Active,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'currency' => strtoupper(trim($currency)),
                        'billing_period' => $billingPeriod,
                        'price_snapshot' => $priceSnapshot,
                        'reference' => $reference,
                        'reason' => 'Included in the paid industry base subscription.',
                        'metadata' => [
                            'access_context' => 'industry_base_subscription',
                            'industry_base_invoice_id' => $invoiceId,
                            'payment_id' => $paymentId,
                            'provider' => $provider,
                            'provider_reference' => $providerReference,
                            'auto_renew' => true,
                        ],
                    ]);

                    $this->enableTenantModule($tenant, $lockedModule);

                    return $entitlement;
                }, 3);
            },
        );
    }

    public function grantPaidWorkspaceFeatureAccess(
        Tenant $tenant,
        Module $module,
        string $reference,
        int $amountMinor,
        string $currency,
        string $billingPeriod,
        array $priceSnapshot,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        int $invoiceId,
        int $paymentId,
        string $provider,
        ?string $providerReference,
    ): TenantModuleEntitlement {
        return $this->currentTenant->run(
            $tenant,
            function () use (
                $tenant,
                $module,
                $reference,
                $amountMinor,
                $currency,
                $billingPeriod,
                $priceSnapshot,
                $startsAt,
                $endsAt,
                $invoiceId,
                $paymentId,
                $provider,
                $providerReference,
            ): TenantModuleEntitlement {
                if (
                    $reference === ''
                    || $amountMinor < 1
                    || trim($currency) === ''
                    || $startsAt->greaterThanOrEqualTo($endsAt)
                ) {
                    throw new \LogicException('Paid workspace feature entitlement details are invalid.');
                }

                if ($this->availabilityForTenant($tenant, $module) !== BusinessTypeModuleAvailability::OptionalPaid) {
                    throw new \LogicException('A consolidated invoice can only fulfill an optional paid feature for this industry.');
                }

                $this->assertGrantable($tenant, $module);

                return DB::transaction(function () use (
                    $tenant,
                    $module,
                    $reference,
                    $amountMinor,
                    $currency,
                    $billingPeriod,
                    $priceSnapshot,
                    $startsAt,
                    $endsAt,
                    $invoiceId,
                    $paymentId,
                    $provider,
                    $providerReference,
                ): TenantModuleEntitlement {
                    $lockedModule = Module::query()
                        ->whereKey($module->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (
                        $this->availabilityForTenant($tenant, $lockedModule)
                        !== BusinessTypeModuleAvailability::OptionalPaid
                    ) {
                        throw new \LogicException('The paid feature is no longer available for this workspace.');
                    }

                    $existing = TenantModuleEntitlement::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('module_id', $lockedModule->getKey())
                        ->where('source', ModuleEntitlementSource::PaidAddon->value)
                        ->where('reference', $reference)
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        return $existing;
                    }

                    $entitlement = TenantModuleEntitlement::withoutGlobalScopes()->create([
                        'tenant_id' => $tenant->getKey(),
                        'module_id' => $lockedModule->getKey(),
                        'source' => ModuleEntitlementSource::PaidAddon,
                        'status' => ModuleEntitlementStatus::Active,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'amount_minor' => $amountMinor,
                        'currency' => strtoupper(trim($currency)),
                        'billing_period' => $billingPeriod,
                        'price_snapshot' => $priceSnapshot,
                        'reference' => $reference,
                        'reason' => 'Paid through a consolidated workspace feature invoice.',
                        'metadata' => [
                            'access_context' => 'workspace_feature_billing',
                            'workspace_feature_invoice_id' => $invoiceId,
                            'payment_id' => $paymentId,
                            'provider' => $provider,
                            'provider_reference' => $providerReference,
                            'auto_renew' => true,
                        ],
                    ]);

                    $this->enableTenantModule($tenant, $lockedModule);

                    return $entitlement;
                }, 3);
            },
        );
    }

    public function grantAdminAccess(
        Tenant $tenant,
        Module $module,
        User $actor,
        string $reason,
        ?CarbonInterface $startsAt = null,
        ?CarbonInterface $endsAt = null,
    ): TenantModuleEntitlement {
        return $this->currentTenant->run(
            $tenant,
            function () use (
                $tenant,
                $module,
                $actor,
                $reason,
                $startsAt,
                $endsAt,
            ): TenantModuleEntitlement {
                $reason = trim($reason);

                if ($reason === '') {
                    throw ValidationException::withMessages([
                        'reason' => 'An administrative grant reason is required.',
                    ]);
                }

                $startsAt ??= now();

                if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
                    throw ValidationException::withMessages([
                        'ends_at' => 'The entitlement end date must be after its start date.',
                    ]);
                }

                return DB::transaction(function () use (
                    $tenant,
                    $module,
                    $actor,
                    $reason,
                    $startsAt,
                    $endsAt,
                ): TenantModuleEntitlement {
                    $lockedModule = Module::query()
                        ->whereKey($module->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (!$lockedModule->is_active) {
                        throw ValidationException::withMessages([
                            'module' => 'This module is currently unavailable.',
                        ]);
                    }

                    $existingGrant = TenantModuleEntitlement::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('module_id', $lockedModule->getKey())
                        ->where('source', ModuleEntitlementSource::AdminGrant->value)
                        ->where('status', ModuleEntitlementStatus::Active->value)
                        ->whereNull('revoked_at')
                        ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                        ->lockForUpdate()
                        ->first();

                    if ($existingGrant !== null) {
                        throw ValidationException::withMessages([
                            'module' => 'This workspace already has a current administrative grant for the module.',
                        ]);
                    }

                    $entitlement = TenantModuleEntitlement::withoutGlobalScopes()->create([
                        'tenant_id' => $tenant->getKey(),
                        'module_id' => $lockedModule->getKey(),
                        'source' => ModuleEntitlementSource::AdminGrant,
                        'status' => ModuleEntitlementStatus::Active,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'reference' => 'admin-grant:'.Str::uuid(),
                        'created_by_user_id' => $actor->getKey(),
                        'reason' => $reason,
                    ]);

                    $this->stopWorkspaceFeatureRenewal->handle(
                        $tenant,
                        $lockedModule,
                        $entitlement,
                        $actor,
                    );

                    $this->enableTenantModule($tenant, $lockedModule);

                    return $entitlement;
                });
            },
        );
    }

    public function revoke(
        TenantModuleEntitlement $entitlement,
        User $actor,
        string $reason,
    ): TenantModuleEntitlement {
        $tenant = Tenant::query()->findOrFail($entitlement->tenant_id);

        return $this->currentTenant->run(
            $tenant,
            function () use ($entitlement, $actor, $reason): TenantModuleEntitlement {
                $reason = trim($reason);

                if ($reason === '') {
                    throw ValidationException::withMessages([
                        'reason' => 'A revocation reason is required.',
                    ]);
                }

                return DB::transaction(function () use (
                    $entitlement,
                    $actor,
                    $reason,
                ): TenantModuleEntitlement {
                    $lockedEntitlement = TenantModuleEntitlement::withoutGlobalScopes()
                        ->whereKey($entitlement->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($lockedEntitlement->status === ModuleEntitlementStatus::Revoked) {
                        return $lockedEntitlement;
                    }

                    $metadata = array_merge($lockedEntitlement->metadata ?? [], [
                        'revocation_reason' => $reason,
                        'revoked_at' => now()->toIso8601String(),
                    ]);

                    $lockedEntitlement->forceFill([
                        'status' => ModuleEntitlementStatus::Revoked,
                        'revoked_by_user_id' => $actor->getKey(),
                        'revoked_at' => now(),
                        'metadata' => $metadata,
                    ])->save();

                    $lockedEntitlement->refresh();

                    return $lockedEntitlement;
                });
            },
        );
    }

    private function assertGrantable(Tenant $tenant, Module $module): void
    {
        if (!$module->is_active) {
            throw ValidationException::withMessages([
                'module' => 'This module is currently unavailable.',
            ]);
        }

        if (
            $this->availabilityForTenant($tenant, $module)
            === BusinessTypeModuleAvailability::Unavailable
        ) {
            throw ValidationException::withMessages([
                'module' => 'This module is not eligible for this business type. Configure an explicit industry rule or review its business-type eligibility.',
            ]);
        }
    }

    private function tenantModuleIsEnabled(Tenant $tenant, Module $module): bool
    {
        return TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $module->getKey())
            ->where('enabled', true)
            ->exists();
    }

    private function enableTenantModule(Tenant $tenant, Module $module): void
    {
        TenantModule::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->getKey(),
                'module_id' => $module->getKey(),
            ],
            [
                'enabled' => true,
            ],
        );
    }

    /** @return Builder<TenantModuleEntitlement> */
    private function activeEntitlementQuery(
        Tenant $tenant,
        Module $module,
        ?ModuleEntitlementSource $source,
        CarbonInterface $at,
    ): Builder {
        $query = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $module->getKey())
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', $at)
            ->where(function (Builder $query) use ($at): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', $at);
            });

        if ($source !== null) {
            $query->where('source', $source->value);
        }

        return $query;
    }
}
