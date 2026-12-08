<?php

namespace App\Http\Controllers\Business;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Services\ScheduleWorkspaceFeatureSelectionCancellation;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Billing\Services\WorkspaceFeatureSelectionService;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use LogicException;
use RuntimeException;

final class BusinessModuleController
{
    public function index(CurrentTenant $currentTenant, ModuleEntitlementService $entitlements): View
    {
        $tenant = $currentTenant->get();
        abort_unless($tenant !== null, 404);

        $tenant->loadMissing('businessType:id,default_modules');

        $subscription = $this->usableSubscription($tenant);
        $entitledModuleKeys = $this->subscriptionModuleKeys($subscription);
        $adminGrantedModuleIds = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('source', ModuleEntitlementSource::AdminGrant->value)
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->pluck('module_id')
            ->map(static fn ($id): int => (int) $id);

        $modules = Module::query()
            ->where('is_active', true)
            ->with(['businessTypes:id', 'businessTypeRules'])
            ->orderByDesc('is_core')
            ->orderBy('id')
            ->get()
            ->filter(fn (Module $module): bool => $entitlements->isCustomerCatalogAvailableForTenant($tenant, $module)
                || $entitledModuleKeys->contains($module->key)
                || $adminGrantedModuleIds->contains((int) $module->getKey()))
            ->values();

        $catalogState = $this->catalogState($tenant, $modules, $entitledModuleKeys, $entitlements);

        $configurationModules = $modules
            ->filter(fn (Module $module): bool => in_array($entitlements->availabilityForTenant($tenant, $module), [
                BusinessTypeModuleAvailability::OptionalFree,
                BusinessTypeModuleAvailability::OptionalPaid,
            ], true))
            ->values();

        $configurationModuleAvailability = $configurationModules
            ->mapWithKeys(fn (Module $module): array => [
                (int) $module->getKey() => $entitlements->availabilityForTenant($tenant, $module)->value,
            ]);

        $paidModules = $modules
            ->where('is_core', false)
            ->filter(fn (Module $module): bool => $entitlements->availabilityForTenant($tenant, $module)
                === BusinessTypeModuleAvailability::OptionalPaid)
            ->values();
        $paidModuleIds = $paidModules->pluck('id')->map(static fn ($id): int => (int) $id);
        $now = now();

        $pricesByModule = ModulePrice::query()
            ->whereIn('module_id', $paidModuleIds)
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderBy('currency')
            ->orderBy('billing_period')
            ->get()
            ->groupBy('module_id');

        $industryPricesByModule = BusinessTypeModulePrice::query()
            ->where('business_type_id', $tenant->business_type_id)
            ->whereIn('module_id', $paidModuleIds)
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where(static function (Builder $query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->orderBy('currency')
            ->orderBy('billing_period')
            ->get()
            ->filter(static fn (BusinessTypeModulePrice $price): bool => $price->isEffectiveAt($now))
            ->groupBy('module_id');

        $activePaidEntitlements = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('module_id', $paidModuleIds)
            ->whereIn('source', [
                ModuleEntitlementSource::PaidAddon->value,
                ModuleEntitlementSource::TrialAddon->value,
            ])
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', $now)
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderByDesc('ends_at')
            ->get()
            ->groupBy('module_id')
            ->map(static fn (Collection $items): ?TenantModuleEntitlement => $items->first());

        $paidCatalogModules = $paidModules
            ->map(function (Module $module) use ($pricesByModule, $industryPricesByModule, $activePaidEntitlements): array {
                $industryPrices = $industryPricesByModule->get((int) $module->getKey(), collect());
                $industryPriceKeys = $industryPrices
                    ->map(static fn (BusinessTypeModulePrice $price): string => strtoupper($price->currency).'|'.$price->billing_period)
                    ->all();

                $globalFallbackPrices = $pricesByModule
                    ->get((int) $module->getKey(), collect())
                    ->reject(static fn (ModulePrice $price): bool => in_array(
                        strtoupper($price->currency).'|'.$price->billing_period,
                        $industryPriceKeys,
                        true,
                    ));

                $prices = $industryPrices
                    ->concat($globalFallbackPrices)
                    ->map(static function (BusinessTypeModulePrice|ModulePrice $price): BusinessTypeModulePrice|ModulePrice {
                        $price->setAttribute(
                            'checkout_price_source',
                            $price instanceof BusinessTypeModulePrice ? 'industry_override' : 'global_default',
                        );

                        return $price;
                    })
                    ->sortBy(static fn (BusinessTypeModulePrice|ModulePrice $price): string => strtoupper($price->currency).'|'.$price->billing_period)
                    ->values();

                return [
                    'module' => $module,
                    'prices' => $prices,
                    'active_entitlement' => $activePaidEntitlements->get((int) $module->getKey()),
                ];
            })
            ->filter(static fn (array $item): bool => $item['prices']->isNotEmpty()
                || $item['active_entitlement'] !== null)
            ->values();

        $billingAccount = $tenant->featureBillingAccount()->first();

        $featureSelections = $tenant->featureSelections()
            ->with('module')
            ->latest('selected_at')
            ->get();

        $liveFeatureSelections = $featureSelections
            ->filter(static fn ($selection): bool => $selection->status !== WorkspaceFeatureSelectionStatus::Cancelled)
            ->values();

        $featureBillingPeriod = $liveFeatureSelections->first()?->billing_period;
        $featureBillingCurrency = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->value('currency')
            ?? $liveFeatureSelections->first()?->currency;

        $paidCatalogModules = $paidCatalogModules
            ->map(function (array $item) use ($featureBillingPeriod, $featureBillingCurrency): array {
                $item['prices'] = $item['prices']
                    ->filter(static fn (BusinessTypeModulePrice|ModulePrice $price): bool => (
                        $featureBillingCurrency === null
                        || strtoupper($price->currency) === strtoupper((string) $featureBillingCurrency)
                    ) && (
                        $featureBillingPeriod === null
                        || $price->billing_period === $featureBillingPeriod
                    ))
                    ->values();

                return $item;
            })
            ->values();

        $featureInvoices = $tenant->featureInvoices()
            ->with('lines')
            ->latest('issued_at')
            ->limit(12)
            ->get();

        $openFeatureInvoice = $featureInvoices->first(
            static fn ($invoice): bool => $invoice->status === WorkspaceFeatureInvoiceStatus::Open,
        );

        return view('business.modules.index', [
            'tenant' => $tenant->loadMissing(['profile', 'modules']),
            'modules' => $modules,
            'configurationModules' => $configurationModules,
            'configurationModuleAvailability' => $configurationModuleAvailability,
            'billingPeriods' => PlanBillingPeriod::cases(),
            'entitledModuleKeys' => $entitledModuleKeys,
            'manageableModuleKeys' => $catalogState['manageable_module_keys'],
            'freeCatalogModules' => $catalogState['free_catalog_modules'],
            'paidCatalogModules' => $paidCatalogModules,
            'moduleAccessSources' => $catalogState['module_access_sources'],
            'subscription' => $subscription,
            'hasSubscription' => $subscription !== null,
            'featureBillingAccount' => $billingAccount,
            'featureSelections' => $featureSelections,
            'featureSelectionsByModule' => $liveFeatureSelections->keyBy('module_id'),
            'featureInvoices' => $featureInvoices,
            'openFeatureInvoice' => $openFeatureInvoice,
            'featureBillingPeriod' => $featureBillingPeriod,
            'featureBillingCurrency' => $featureBillingCurrency,
        ]);
    }

    public function previewConfiguration(
        Request $request,
        Tenant $tenant,
        CurrentTenant $currentTenant,
        WorkspaceConfigurationPricingService $pricing,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);

        $validated = $request->validate([
            'module_ids' => ['nullable', 'array', 'max:50'],
            'module_ids.*' => ['integer', 'distinct'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in(array_map(
                static fn (PlanBillingPeriod $period): string => $period->value,
                PlanBillingPeriod::cases(),
            ))],
            'for_renewal' => ['nullable', 'boolean'],
        ]);

        $businessType = $tenant->businessType()->first();

        abort_unless($businessType !== null, 422, 'The workspace has no active business industry.');

        $moduleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $quote = $pricing->quote(
            $businessType,
            $moduleIds,
            strtoupper($validated['currency']),
            $validated['billing_period'],
            now()->toImmutable(),
            (bool) ($validated['for_renewal'] ?? false),
        );

        return back()->with('workspace_configuration_preview', [
            'business_type_id' => (int) $businessType->getKey(),
            'module_ids' => $moduleIds,
            'quote' => $quote,
        ]);
    }

    public function activateFree(
        Request $request,
        Tenant $tenant,
        Module $module,
        CurrentTenant $currentTenant,
        ModuleEntitlementService $entitlements,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);

        $entitlement = $entitlements->activateFreeCatalog($tenant, $module);

        $audit->log(
            'workspace.module_free_catalog_activated',
            $entitlement,
            [
                'tenant_id' => (int) $tenant->getKey(),
                'module_id' => (int) $module->getKey(),
                'module_key' => $module->key,
                'entitlement_id' => (int) $entitlement->getKey(),
                'source' => ModuleEntitlementSource::FreeCatalog->value,
            ],
            $request->user(),
        );

        return back()->with('status', __('app.module_ui.free_activated'));
    }

    public function selectFeature(
        Request $request,
        Tenant $tenant,
        Module $module,
        CurrentTenant $currentTenant,
        WorkspaceFeatureSelectionService $selections,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);

        $validated = $request->validate([
            'price_selection' => ['nullable', 'string', 'regex:/^(global_default|industry_override):[1-9][0-9]*$/', 'required_without:module_price_id'],
            'module_price_id' => ['nullable', 'integer', 'min:1', 'required_without:price_selection'],
        ]);

        if (filled($validated['price_selection'] ?? null)) {
            [$priceSource, $priceId] = explode(':', $validated['price_selection'], 2);

            $price = $priceSource === 'industry_override'
                ? BusinessTypeModulePrice::query()
                    ->where('business_type_id', $tenant->business_type_id)
                    ->where('module_id', $module->getKey())
                    ->whereKey((int) $priceId)
                    ->firstOrFail()
                : ModulePrice::query()
                    ->where('module_id', $module->getKey())
                    ->whereKey((int) $priceId)
                    ->firstOrFail();
        } else {
            $price = ModulePrice::query()
                ->where('module_id', $module->getKey())
                ->whereKey((int) $validated['module_price_id'])
                ->firstOrFail();
        }

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $selections->select($tenant, $module, $price, $actor);
        } catch (LogicException|RuntimeException $exception) {
            report($exception);

            return back()->withErrors([
                'feature_selection' => __('app.module_ui.feature_selection_unavailable'),
            ]);
        }

        return back()->with('status', __('app.module_ui.feature_selected'));
    }

    public function cancelFeature(
        Request $request,
        Tenant $tenant,
        Module $module,
        CurrentTenant $currentTenant,
        ScheduleWorkspaceFeatureSelectionCancellation $cancellations,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $selection = $cancellations->handle($tenant, $module, $actor);
        } catch (LogicException|RuntimeException $exception) {
            report($exception);

            return back()->withErrors([
                'feature_cancellation' => __('app.module_ui.feature_cancellation_unavailable'),
            ]);
        }

        $message = $selection->status === WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd
            ? __('app.module_ui.feature_cancellation_scheduled')
            : __('app.module_ui.feature_cancelled');

        return back()->with('status', $message);
    }

    public function update(CurrentTenant $currentTenant): RedirectResponse
    {
        $tenant = $currentTenant->get();
        abort_unless($tenant !== null, 404);

        return to_route('business.modules.index', ['tenant' => $tenant->slug])
            ->with('status', __('app.module_ui.plans_replaced_by_features'));
    }

    private function usableSubscription(Tenant $tenant): ?Subscription
    {
        return Subscription::query()
            ->where('tenant_id', $tenant->getKey())
            ->with('plan.modules')
            ->whereIn('status', [
                SubscriptionStatus::Trial->value,
                SubscriptionStatus::Active->value,
            ])
            ->latest('start_at')
            ->get()
            ->first(fn (Subscription $subscription): bool => $subscription->isUsable());
    }

    /** @return Collection<int, string> */
    private function subscriptionModuleKeys(?Subscription $subscription): Collection
    {
        $keys = collect(data_get($subscription?->pricing_snapshot, 'modules', []))
            ->pluck('key')
            ->filter()
            ->values();

        if ($subscription?->pricing_snapshot === null && $subscription?->isUsable()) {
            return $subscription->plan?->modules->pluck('key') ?? collect();
        }

        return $keys;
    }

    /**
     * @param  Collection<int, Module>  $modules
     * @param  Collection<int, string>  $subscriptionModuleKeys
     * @return array{
     *   manageable_module_keys: Collection<int, string>,
     *   free_catalog_modules: Collection<int, Module>,
     *   module_access_sources: array<string, string>
     * }
     */
    private function catalogState(
        Tenant $tenant,
        Collection $modules,
        Collection $subscriptionModuleKeys,
        ModuleEntitlementService $entitlements,
    ): array {
        $activeSourcesByModule = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(function (Builder $query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->get(['module_id', 'source'])
            ->groupBy('module_id')
            ->map(
                static fn (Collection $items): Collection => $items
                    ->map(static fn (TenantModuleEntitlement $item): string => (string) $item->getRawOriginal('source'))
                    ->values(),
            );

        $manageableModuleKeys = collect();
        $freeCatalogModules = collect();
        $moduleAccessSources = [];

        foreach ($modules as $module) {
            if ($module->is_core) {
                continue;
            }

            $sources = $activeSourcesByModule->get((int) $module->getKey(), collect());

            if ($sources->contains(ModuleEntitlementSource::AdminGrant->value)) {
                $manageableModuleKeys->push($module->key);
                $moduleAccessSources[$module->key] = ModuleEntitlementSource::AdminGrant->value;

                continue;
            }

            if ($sources->contains(ModuleEntitlementSource::BaseSubscription->value)) {
                $manageableModuleKeys->push($module->key);
                $moduleAccessSources[$module->key] = ModuleEntitlementSource::BaseSubscription->value;

                continue;
            }

            // Existing plan snapshots keep their included access until that subscription ends.
            if ($subscriptionModuleKeys->contains($module->key)) {
                $manageableModuleKeys->push($module->key);
                $moduleAccessSources[$module->key] = 'included';

                continue;
            }

            $availability = $entitlements->availabilityForTenant($tenant, $module);

            if ($availability === BusinessTypeModuleAvailability::Unavailable) {
                continue;
            }

            if ($availability === BusinessTypeModuleAvailability::OptionalFree) {
                $freeCatalogModules->push($module);
            }

            $sourceForMode = match ($availability) {
                BusinessTypeModuleAvailability::Included => null,
                BusinessTypeModuleAvailability::OptionalFree => $sources->contains(ModuleEntitlementSource::FreeCatalog->value)
                    ? ModuleEntitlementSource::FreeCatalog->value
                    : null,
                BusinessTypeModuleAvailability::OptionalPaid => $sources->contains(ModuleEntitlementSource::PaidAddon->value)
                    ? ModuleEntitlementSource::PaidAddon->value
                    : ($sources->contains(ModuleEntitlementSource::TrialAddon->value)
                        ? ModuleEntitlementSource::TrialAddon->value
                        : null),
                BusinessTypeModuleAvailability::AdminOnly => null,
            };

            if ($sourceForMode !== null) {
                $manageableModuleKeys->push($module->key);
                $moduleAccessSources[$module->key] = $sourceForMode;

                continue;
            }

        }

        return [
            'manageable_module_keys' => $manageableModuleKeys->unique()->values(),
            'free_catalog_modules' => $freeCatalogModules->values(),
            'module_access_sources' => $moduleAccessSources,
        ];
    }
}
