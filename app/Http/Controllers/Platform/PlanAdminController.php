<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\PlanCatalog;
use App\Domain\Billing\Services\UpsertPlan;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Support\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PlanAdminController
{
    public function index(): View
    {
        $plans = Plan::query()
            ->selectable()
            ->with('modules')
            ->withCount([
                'subscriptions as active_subscriptions_count' => fn ($query) => $query
                    ->withoutGlobalScopes()
                    ->whereIn('status', [
                        SubscriptionStatus::Trial->value,
                        SubscriptionStatus::Active->value,
                    ]),
            ])
            ->orderByDesc('id')
            ->paginate(15);

        return view('admin.plans.index', [
            'plans' => $plans,
            'activePlanCount' => Plan::query()->selectable()->active()->count(),
            'systemTrialPlan' => Plan::query()
                ->where('metadata->system_key', Plan::SYSTEM_TRIAL_KEY)
                ->first(),
        ]);
    }

    public function create(): RedirectResponse
    {
        return to_route('admin.commercial-catalog.index')
            ->with('status', 'Legacy plan pricing is read-only. Use the versioned industry commercial catalog and global pricing governance.');
    }

    public function store(Request $request, UpsertPlan $upsertPlan): RedirectResponse
    {
        return to_route('admin.commercial-catalog.index')
            ->with('status', 'Legacy plan pricing is read-only. Use the versioned industry commercial catalog and global pricing governance.');
    }

    public function edit(Plan $plan): RedirectResponse
    {
        abort_if($plan->isSystemTrial(), 404);

        return to_route('admin.commercial-catalog.index')
            ->with('status', 'Legacy plan pricing is read-only. Use the versioned industry commercial catalog and global pricing governance.');
    }

    public function update(Request $request, Plan $plan, UpsertPlan $upsertPlan): RedirectResponse
    {
        abort_if($plan->isSystemTrial(), 404);

        return to_route('admin.commercial-catalog.index')
            ->with('status', 'Legacy plan pricing is read-only. Use the versioned industry commercial catalog and global pricing governance.');
    }

    public function toggle(Plan $plan, PlanCatalog $planCatalog): RedirectResponse
    {
        abort_if($plan->isSystemTrial(), 404);

        return to_route('admin.commercial-catalog.index')
            ->with('status', 'Legacy plan pricing is read-only. Use the versioned industry commercial catalog and global pricing governance.');
    }

    private function availablePlanModules(): Collection
    {
        return Module::query()
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->where('is_core', true)
                    ->orWhere('pricing_mode', ModulePricingMode::IncludedOnly->value);
            })
            ->orderBy('id')
            ->get();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name.en' => ['required', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'description.en' => ['nullable', 'string', 'max:1000'],
            'description.ar' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_period' => ['required', Rule::in(array_map(fn (PlanBillingPeriod $period): string => $period->value, PlanBillingPeriod::cases()))],
            'included_customer_limit' => ['required', 'integer', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'is_active' => ['nullable', 'boolean'],
            'module_ids' => ['nullable', 'array'],
            'module_ids.*' => [
                'integer',
                Rule::exists('modules', 'id')->where(
                    fn ($query) => $query->where(
                        fn ($moduleQuery) => $moduleQuery
                            ->where('is_core', true)
                            ->orWhere('pricing_mode', ModulePricingMode::IncludedOnly->value),
                    ),
                ),
            ],
        ]);
    }

    /** @param array<string, mixed> $validated */
    private function toPlanData(array $validated): array
    {
        return [
            'name' => [
                'en' => trim((string) data_get($validated, 'name.en')),
                'ar' => trim((string) data_get($validated, 'name.ar', '')),
            ],
            'description' => [
                'en' => trim((string) data_get($validated, 'description.en', '')),
                'ar' => trim((string) data_get($validated, 'description.ar', '')),
            ],
            'price_minor' => $this->moneyToMinor((string) $validated['price']),
            'currency' => strtoupper(trim((string) $validated['currency'])),
            'billing_period' => $validated['billing_period'],
            'included_customer_limit' => (int) $validated['included_customer_limit'],
            'additional_customer_price_minor' => 0,
            'trial_days' => (int) $validated['trial_days'],
            'is_active' => (bool) ($validated['is_active'] ?? false),
        ];
    }

    private function moneyToMinor(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
