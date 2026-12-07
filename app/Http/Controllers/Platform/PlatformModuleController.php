<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PlatformModuleController
{
    public function index(Tenant $tenant, ModuleEntitlementService $entitlements): View
    {
        $modules = Module::query()
            ->with('businessTypes:id')
            ->orderByDesc('is_core')
            ->orderBy('id')
            ->get();

        $tenantModules = TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->pluck('enabled', 'module_id');

        $subscription = $this->usableSubscription($tenant);
        $planKeys = $this->subscriptionModuleKeys($subscription);
        $activeEntitlements = $this->activeEntitlements($tenant);
        $sourcesByModule = $this->sourcesByModule($activeEntitlements);

        $moduleAccessSources = [];
        $manageableModuleIds = collect();

        foreach ($modules as $module) {
            if ($module->is_core) {
                $moduleAccessSources[$module->id] = 'core';
                $manageableModuleIds->push((int) $module->id);

                continue;
            }

            $entitlementSources = $sourcesByModule->get($module->id, collect());
            $hasAdminGrant = $entitlementSources->contains(ModuleEntitlementSource::AdminGrant->value);

            if (!$module->is_active || (!$hasAdminGrant && !$entitlements->isEligibleForTenant($tenant, $module))) {
                continue;
            }

            $source = $this->accessSource(
                $module,
                $planKeys,
                $entitlementSources,
            );

            if ($source !== null) {
                $moduleAccessSources[$module->id] = $source;
                $manageableModuleIds->push((int) $module->id);
            }
        }

        $currentGrantModuleIds = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('source', ModuleEntitlementSource::AdminGrant->value)
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->pluck('module_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $grantableModules = $modules
            ->filter(fn (Module $module): bool => !$module->is_core
                && $module->is_active
                && !in_array((int) $module->getKey(), $currentGrantModuleIds, true))
            ->values();

        $adminGrantHistory = TenantModuleEntitlement::withoutGlobalScopes()
            ->with(['module', 'createdBy', 'revokedBy'])
            ->where('tenant_id', $tenant->getKey())
            ->where('source', ModuleEntitlementSource::AdminGrant->value)
            ->latest('created_at')
            ->latest('id')
            ->limit(100)
            ->get();

        return view('admin.modules.index', [
            'tenant' => $tenant->load([
                'businessType',
                'profile' => fn ($query) => $query->withoutGlobalScopes(),
            ]),
            'modules' => $modules,
            'tenantModules' => $tenantModules,
            'entitledModuleKeys' => $planKeys,
            'manageableModuleIds' => $manageableModuleIds->unique()->values(),
            'moduleAccessSources' => $moduleAccessSources,
            'grantableModules' => $grantableModules,
            'adminGrantHistory' => $adminGrantHistory,
            'subscription' => $subscription,
        ]);
    }

    public function update(Request $request, Tenant $tenant, ModuleEntitlementService $entitlements): RedirectResponse
    {
        $validated = $request->validate([
            'module_ids' => ['nullable', 'array'],
            'module_ids.*' => ['integer', 'distinct', 'exists:modules,id'],
        ]);

        $selectedModuleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->flip();

        $modules = Module::query()
            ->where('is_active', true)
            ->with('businessTypes:id')
            ->orderBy('id')
            ->get(['id', 'key', 'is_core', 'is_active', 'business_type_restricted', 'pricing_mode']);

        $planKeys = $this->subscriptionModuleKeys($this->usableSubscription($tenant));
        $sourcesByModule = $this->sourcesByModule($this->activeEntitlements($tenant));

        $invalidOptionalModules = $modules
            ->filter(function (Module $module) use ($selectedModuleIds, $planKeys, $sourcesByModule, $tenant, $entitlements): bool {
                if (!$selectedModuleIds->has((int) $module->getKey()) || $module->is_core) {
                    return false;
                }

                $entitlementSources = $sourcesByModule->get($module->getKey(), collect());

                if (
                    !$entitlements->isEligibleForTenant($tenant, $module)
                    && !$entitlementSources->contains(ModuleEntitlementSource::AdminGrant->value)
                ) {
                    return true;
                }

                return $this->accessSource(
                    $module,
                    $planKeys,
                    $entitlementSources,
                ) === null;
            })
            ->pluck('key')
            ->values();

        if ($invalidOptionalModules->isNotEmpty()) {
            throw ValidationException::withMessages([
                'module_ids' => __('Selected modules are not available through the workspace subscription or an active entitlement.'),
            ]);
        }

        $timestamp = now();

        DB::transaction(function () use ($tenant, $modules, $selectedModuleIds, $timestamp): void {
            $rows = $modules->map(fn (Module $module): array => [
                'tenant_id' => $tenant->getKey(),
                'module_id' => $module->getKey(),
                'enabled' => $selectedModuleIds->has((int) $module->getKey()),
                'updated_at' => $timestamp,
                'created_at' => $timestamp,
            ])->all();

            TenantModule::withoutGlobalScopes()->upsert(
                $rows,
                ['tenant_id', 'module_id'],
                ['enabled', 'updated_at'],
            );
        });

        app(AuditLogger::class)->log(
            'platform.tenant_modules_updated',
            $tenant,
            [
                'tenant_id' => (int) $tenant->getKey(),
                'enabled_module_ids' => $selectedModuleIds->keys()->map(static fn ($id): int => (int) $id)->values()->all(),
            ],
        );

        return back()->with('status', __('Workspace modules updated successfully.'));
    }

    public function storeGrant(
        Request $request,
        Tenant $tenant,
        ModuleEntitlementService $entitlements,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'module_id' => [
                'required',
                'integer',
                Rule::exists('modules', 'id')->where(
                    fn ($query) => $query->where('is_active', true)->where('is_core', false),
                ),
            ],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $module = Module::query()->findOrFail((int) $validated['module_id']);

        $existingGrant = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $module->getKey())
            ->where('source', ModuleEntitlementSource::AdminGrant->value)
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->exists();

        if ($existingGrant) {
            throw ValidationException::withMessages([
                'module_id' => __('app.platform_module_ui.already_granted'),
            ]);
        }

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $entitlement = $entitlements->grantAdminAccess(
            $tenant,
            $module,
            $actor,
            $validated['reason'],
            isset($validated['starts_at']) ? CarbonImmutable::parse($validated['starts_at']) : null,
            isset($validated['ends_at']) ? CarbonImmutable::parse($validated['ends_at']) : null,
        );

        $audit->log(
            'platform.module_entitlement_granted',
            $entitlement,
            [
                'tenant_id' => (int) $tenant->getKey(),
                'module_id' => (int) $module->getKey(),
                'module_key' => $module->key,
                'entitlement_id' => (int) $entitlement->getKey(),
                'reason' => $validated['reason'],
                'starts_at' => $entitlement->starts_at?->toIso8601String(),
                'ends_at' => $entitlement->ends_at?->toIso8601String(),
            ],
            $actor,
        );

        return back()->with('status', __('app.platform_module_ui.grant_created'));
    }

    public function destroyGrant(
        Request $request,
        Tenant $tenant,
        int $entitlement,
        ModuleEntitlementService $entitlements,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $record = TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('source', ModuleEntitlementSource::AdminGrant->value)
            ->whereKey($entitlement)
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $wasRevoked = $record->status === ModuleEntitlementStatus::Revoked || $record->revoked_at !== null;
        $revoked = $entitlements->revoke($record, $actor, $validated['reason']);

        if (!$wasRevoked) {
            $audit->log(
                'platform.module_entitlement_revoked',
                $revoked,
                [
                    'tenant_id' => (int) $tenant->getKey(),
                    'module_id' => (int) $revoked->module_id,
                    'module_key' => $revoked->module?->key,
                    'entitlement_id' => (int) $revoked->getKey(),
                    'reason' => $validated['reason'],
                ],
                $actor,
            );
        }

        return back()->with('status', __('app.platform_module_ui.grant_revoked'));
    }

    private function usableSubscription(Tenant $tenant): ?Subscription
    {
        return Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->with('plan.modules')
            ->whereIn('status', [SubscriptionStatus::Trial->value, SubscriptionStatus::Active->value])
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

    /** @return Collection<int, TenantModuleEntitlement> */
    private function activeEntitlements(Tenant $tenant): Collection
    {
        return TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->get(['id', 'module_id', 'source', 'status', 'starts_at', 'ends_at', 'revoked_at']);
    }

    /**
     * @param  Collection<int, TenantModuleEntitlement>  $entitlements
     * @return Collection<int|string, Collection<int, string>>
     */
    private function sourcesByModule(Collection $entitlements): Collection
    {
        return $entitlements->groupBy('module_id')->map(
            static fn (Collection $items): Collection => $items
                ->map(static fn (TenantModuleEntitlement $item): string => (string) $item->getRawOriginal('source'))
                ->unique()
                ->values(),
        );
    }

    /**
     * @param  Collection<int, string>  $subscriptionModuleKeys
     * @param  Collection<int, string>  $entitlementSources
     */
    private function accessSource(
        Module $module,
        Collection $subscriptionModuleKeys,
        Collection $entitlementSources,
    ): ?string {
        if ($entitlementSources->contains(ModuleEntitlementSource::AdminGrant->value)) {
            return ModuleEntitlementSource::AdminGrant->value;
        }

        return match ($module->pricing_mode) {
            ModulePricingMode::IncludedOnly => $subscriptionModuleKeys->contains($module->key) ? 'included' : null,
            ModulePricingMode::Free => $entitlementSources->contains(ModuleEntitlementSource::FreeCatalog->value)
                ? ModuleEntitlementSource::FreeCatalog->value
                : null,
            ModulePricingMode::Paid => $entitlementSources->contains(ModuleEntitlementSource::PaidAddon->value)
                ? ModuleEntitlementSource::PaidAddon->value
                : ($entitlementSources->contains(ModuleEntitlementSource::TrialAddon->value)
                    ? ModuleEntitlementSource::TrialAddon->value
                    : null),
            ModulePricingMode::AdminOnly => null,
        };
    }
}
