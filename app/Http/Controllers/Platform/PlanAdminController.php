<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        return $this->redirectToGovernedCatalog();
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->redirectToGovernedCatalog();
    }

    public function edit(Plan $plan): RedirectResponse
    {
        abort_if($plan->isSystemTrial(), 404);

        return $this->redirectToGovernedCatalog();
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        abort_if($plan->isSystemTrial(), 404);

        return $this->redirectToGovernedCatalog();
    }

    public function toggle(Plan $plan): RedirectResponse
    {
        abort_if($plan->isSystemTrial(), 404);

        return $this->redirectToGovernedCatalog();
    }

    private function redirectToGovernedCatalog(): RedirectResponse
    {
        return to_route('admin.commercial-catalog.index')
            ->with('status', 'Legacy plan pricing is read-only. Use the versioned industry commercial catalog and global pricing governance.');
    }
}
