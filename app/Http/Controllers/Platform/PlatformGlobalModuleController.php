<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PlatformGlobalModuleController
{
    public function index(): View
    {
        return view('admin.global-modules.index', [
            'modules' => Module::query()
                ->with([
                    'businessTypes' => fn ($query) => $query->orderBy('business_types.id'),
                    'prices' => fn ($query) => $query->orderByDesc('starts_at')->orderByDesc('id'),
                ])
                ->withCount(['tenants as enabled_tenants_count' => fn ($query) => $query->where('tenant_modules.enabled', true)])
                ->orderByDesc('is_core')
                ->orderBy('id')
                ->get(),
            'businessTypes' => BusinessType::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->get(),
            'pricingModes' => ModulePricingMode::cases(),
            'billingPeriods' => PlanBillingPeriod::cases(),
        ]);
    }

    public function update(Request $request, Module $module, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => ['required', 'string', 'max:120'],
            'description_en' => ['nullable', 'string', 'max:1000'],
            'description_ar' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'pricing_mode' => ['sometimes', Rule::in(array_map(
                static fn (ModulePricingMode $mode): string => $mode->value,
                ModulePricingMode::cases(),
            ))],
            'business_type_restricted' => ['sometimes', 'boolean'],
            'business_type_ids' => ['sometimes', 'array'],
            'business_type_ids.*' => ['integer', 'distinct', Rule::exists('business_types', 'id')->where('is_active', true)],
            'business_type_ids_present' => ['sometimes', 'boolean'],
        ]);

        $nextActive = $request->boolean('is_active');
        $nextMode = isset($validated['pricing_mode'])
            ? ModulePricingMode::from($validated['pricing_mode'])
            : $module->pricing_mode;
        if ($nextMode !== $module->pricing_mode) {
            throw ValidationException::withMessages([
                'pricing_mode' => __('Global pricing-mode changes must be captured, validated and independently approved in Global Pricing Governance.'),
            ]);
        }

        $nextRestricted = array_key_exists('business_type_restricted', $validated)
            ? $request->boolean('business_type_restricted')
            : (bool) $module->business_type_restricted;
        $businessTypeIdsWereSubmitted = array_key_exists('business_type_ids_present', $validated)
            || array_key_exists('business_type_ids', $validated);
        $businessTypeIds = $businessTypeIdsWereSubmitted
            ? collect($validated['business_type_ids'] ?? [])
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
            : $module->businessTypes()->pluck('business_types.id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

        if ($module->is_core && !$nextActive) {
            throw ValidationException::withMessages([
                'is_active' => __('Core modules cannot be disabled globally.'),
            ]);
        }

        if ($module->is_core && ($nextMode !== ModulePricingMode::IncludedOnly || $nextRestricted)) {
            throw ValidationException::withMessages([
                'pricing_mode' => __('Core modules must remain globally active, included in the base platform, and available to all business types.'),
            ]);
        }

        if (
            $nextMode === ModulePricingMode::Paid
            && $module->pricing_mode !== ModulePricingMode::Paid
            && !ModulePrice::query()
                ->where('module_id', $module->getKey())
                ->where('is_active', true)
                ->where('starts_at', '<=', now())
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'pricing_mode' => __('app.platform_module_ui.paid_price_required'),
            ]);
        }

        $currentBusinessTypeIds = $module->businessTypes()->pluck('business_types.id')
            ->map(static fn ($id): int => (int) $id)->sort()->values()->all();
        $nextBusinessTypeIds = $businessTypeIds->sort()->values()->all();
        $commercialSettingsChanged = $nextActive !== (bool) $module->is_active
            || $nextMode !== $module->pricing_mode
            || $nextRestricted !== (bool) $module->business_type_restricted
            || $currentBusinessTypeIds !== $nextBusinessTypeIds;

        if ($commercialSettingsChanged && $this->hasPendingPurchases($module)) {
            throw ValidationException::withMessages([
                'pricing_mode' => __('app.platform_module_ui.pending_purchase_change'),
            ]);
        }

        if ($nextRestricted && $businessTypeIds->isEmpty()) {
            throw ValidationException::withMessages([
                'business_type_ids' => __('Select at least one supported business type when restrictions are enabled.'),
            ]);
        }

        if ($module->pricing_mode !== $nextMode) {
            $hasEnabledWorkspaces = TenantModule::withoutGlobalScopes()
                ->where('module_id', $module->getKey())
                ->where('enabled', true)
                ->exists();

            if (
                $hasEnabledWorkspaces
                || $this->hasCurrentSubscriptionInclusion($module)
                || $this->hasCurrentEntitlements($module)
            ) {
                throw ValidationException::withMessages([
                    'pricing_mode' => __('Pricing mode cannot change while existing workspaces, subscriptions, or entitlements rely on this module. Migrate existing access first.'),
                ]);
            }
        }

        if ($nextRestricted) {
            $hasIncompatibleEnabledWorkspace = TenantModule::withoutGlobalScopes()
                ->where('tenant_modules.module_id', $module->getKey())
                ->where('tenant_modules.enabled', true)
                ->join('tenants', 'tenants.id', '=', 'tenant_modules.tenant_id')
                ->where(function ($query) use ($businessTypeIds): void {
                    $query->whereNull('tenants.business_type_id')
                        ->orWhereNotIn('tenants.business_type_id', $businessTypeIds->all());
                })
                ->exists();

            if ($hasIncompatibleEnabledWorkspace) {
                throw ValidationException::withMessages([
                    'business_type_ids' => __('The selected business types would remove access from a workspace currently using this module.'),
                ]);
            }
        }

        $oldState = [
            'is_active' => (bool) $module->is_active,
            'pricing_mode' => $module->pricing_mode->value,
            'business_type_restricted' => (bool) $module->business_type_restricted,
            'business_type_ids' => $module->businessTypes()->pluck('business_types.id')->map(static fn ($id): int => (int) $id)->all(),
        ];

        DB::transaction(function () use (
            $module,
            $validated,
            $nextActive,
            $nextMode,
            $nextRestricted,
            $businessTypeIds,
            $commercialSettingsChanged,
        ): void {
            $lockedModule = Module::query()
                ->whereKey($module->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($commercialSettingsChanged && $this->hasPendingPurchases($lockedModule)) {
                throw ValidationException::withMessages([
                    'pricing_mode' => __('app.platform_module_ui.pending_purchase_change'),
                ]);
            }

            $lockedModule->forceFill([
                'name' => [
                    'en' => trim($validated['name_en']),
                    'ar' => trim($validated['name_ar']),
                ],
                'description' => [
                    'en' => trim((string) ($validated['description_en'] ?? '')),
                    'ar' => trim((string) ($validated['description_ar'] ?? '')),
                ],
                'is_active' => $nextActive,
                'pricing_mode' => $nextMode,
                'business_type_restricted' => $nextRestricted,
            ])->save();

            $lockedModule->businessTypes()->sync($businessTypeIds->all());
        });

        $module->refresh();

        $audit->log(
            $nextActive ? 'platform.module_catalog_updated' : 'platform.module_deactivated',
            $module,
            [
                'module_id' => (int) $module->getKey(),
                'module_key' => $module->key,
                'before' => $oldState,
                'after' => [
                    'is_active' => (bool) $module->is_active,
                    'pricing_mode' => $module->pricing_mode->value,
                    'business_type_restricted' => (bool) $module->business_type_restricted,
                    'business_type_ids' => $businessTypeIds->all(),
                ],
                'is_core' => (bool) $module->is_core,
            ],
        );

        return back()->with('status', __('Global module settings updated successfully.'));
    }

    public function storePrice(Request $request, Module $module, AuditLogger $audit): RedirectResponse
    {
        abort_if($module->is_core, 404);

        throw ValidationException::withMessages([
            'amount' => __('Direct global price writes are disabled. Create a detached proposal in Global Pricing Governance.'),
        ]);
    }

    public function destroyPrice(Module $module, ModulePrice $price, AuditLogger $audit): RedirectResponse
    {
        abort_unless((int) $price->module_id === (int) $module->getKey(), 404);
        abort_if($module->is_core, 404);

        throw ValidationException::withMessages([
            'amount' => __('Direct global price deactivation is disabled. Deactivate the row inside a detached Global Pricing Governance draft.'),
        ]);
    }

    private function hasCurrentSubscriptionInclusion(Module $module): bool
    {
        return Subscription::withoutGlobalScopes()
            ->whereIn('status', [
                SubscriptionStatus::Trial->value,
                SubscriptionStatus::Active->value,
            ])
            ->with('plan.modules')
            ->get()
            ->contains(function (Subscription $subscription) use ($module): bool {
                if (!$subscription->isUsable()) {
                    return false;
                }

                if ($subscription->pricing_snapshot !== null) {
                    return collect(data_get($subscription->pricing_snapshot, 'modules', []))
                        ->contains(
                            static fn ($item): bool => is_array($item)
                                && ($item['key'] ?? null) === $module->key,
                        );
                }

                return $subscription->plan?->modules
                    ->contains(static fn (Module $planModule): bool => $planModule->is($module)) ?? false;
            });
    }

    private function hasCurrentEntitlements(Module $module): bool
    {
        return TenantModuleEntitlement::withoutGlobalScopes()
            ->where('module_id', $module->getKey())
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->exists();
    }

    private function hasPendingPurchases(Module $module): bool
    {
        return ModulePurchase::withoutGlobalScopes()
            ->where('module_id', $module->getKey())
            ->where('status', 'pending')
            ->exists();
    }

}