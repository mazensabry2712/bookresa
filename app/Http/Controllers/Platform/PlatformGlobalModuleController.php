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
        if (
            $request->exists('is_active')
            || $request->exists('pricing_mode')
            || $request->exists('business_type_restricted')
            || $request->exists('business_type_ids')
            || $request->exists('business_type_ids_present')
        ) {
            throw ValidationException::withMessages([
                'commercial_settings' => 'Global activation, pricing mode and industry eligibility are read-only here. Submit a detached proposal through Global Pricing Governance.',
            ]);
        }

        $validated = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => ['required', 'string', 'max:120'],
            'description_en' => ['nullable', 'string', 'max:1000'],
            'description_ar' => ['nullable', 'string', 'max:1000'],
        ]);

        $before = [
            'name' => $module->name,
            'description' => $module->description,
        ];

        $module->forceFill([
            'name' => [
                'en' => trim($validated['name_en']),
                'ar' => trim($validated['name_ar']),
            ],
            'description' => [
                'en' => trim((string) ($validated['description_en'] ?? '')),
                'ar' => trim((string) ($validated['description_ar'] ?? '')),
            ],
        ])->save();

        $audit->log('platform.module_metadata_updated', $module, [
            'module_id' => (int) $module->getKey(),
            'module_key' => $module->key,
            'before' => $before,
            'after' => [
                'name' => $module->name,
                'description' => $module->description,
            ],
            'commercial_state_changed' => false,
        ]);

        return back()->with('status', __('Module descriptions updated. Commercial availability and pricing remain governed by versioned proposals.'));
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