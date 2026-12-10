<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $commercialErrors = collect([
            'is_active',
            'pricing_mode',
            'business_type_restricted',
            'business_type_ids',
            'business_type_ids_present',
        ])->filter(fn (string $field): bool => $request->exists($field))
            ->mapWithKeys(fn (string $field): array => [
                $field === 'business_type_ids_present' ? 'business_type_ids' : $field
                    => ['Global activation, pricing mode and industry eligibility are read-only here. Submit a detached proposal through Global Pricing Governance.'],
            ]);

        if ($commercialErrors->isNotEmpty()) {
            throw ValidationException::withMessages($commercialErrors->all());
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
}
