<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\CalculateSubscriptionUsage;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class SubscriptionBillingController
{
    public function index(CurrentTenant $currentTenant, CalculateSubscriptionUsage $calculator): View
    {
        $tenant = $currentTenant->get();

        abort_unless($tenant !== null, 404);

        $legacySubscriptions = Subscription::query()
            ->with('plan')
            ->latest('start_at')
            ->limit(12)
            ->get();

        $subscription = $legacySubscriptions->first();
        $usageSummary = $subscription ? $calculator->handle($subscription) : null;
        $usagePeriods = $subscription?->usagePeriods()
            ->latest('period_end')
            ->limit(12)
            ->get() ?? collect();

        $payments = Payment::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('payable_type', (new Subscription)->getMorphClass())
            ->latest('id')
            ->limit(20)
            ->get([
                'id',
                'reference',
                'provider',
                'method',
                'amount_minor',
                'currency',
                'status',
                'paid_at',
                'created_at',
            ]);

        return view('billing.subscription', [
            'tenant' => $tenant->loadMissing('profile'),
            'subscription' => $subscription,
            'legacySubscriptions' => $legacySubscriptions,
            'payments' => $payments,
            'usageSummary' => $usageSummary,
            'usagePeriods' => $usagePeriods,
        ]);
    }

    public function subscribe(
        Tenant $tenant,
        Plan $plan,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        return $this->redirectToFeatures($tenant, $currentTenant);
    }

    public function checkout(
        Tenant $tenant,
        Subscription $subscription,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        return $this->redirectSubscriptionToFeatures($tenant, $subscription, $currentTenant);
    }

    public function renew(
        Tenant $tenant,
        Subscription $subscription,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        return $this->redirectSubscriptionToFeatures($tenant, $subscription, $currentTenant);
    }

    public function changePlan(
        Tenant $tenant,
        Subscription $subscription,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        return $this->redirectSubscriptionToFeatures($tenant, $subscription, $currentTenant);
    }

    public function cancel(
        Tenant $tenant,
        Subscription $subscription,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        return $this->redirectSubscriptionToFeatures($tenant, $subscription, $currentTenant);
    }

    public function reactivate(
        Tenant $tenant,
        Subscription $subscription,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        return $this->redirectSubscriptionToFeatures($tenant, $subscription, $currentTenant);
    }

    public function clearPlanChange(
        Tenant $tenant,
        Subscription $subscription,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        return $this->redirectSubscriptionToFeatures($tenant, $subscription, $currentTenant);
    }

    private function redirectSubscriptionToFeatures(
        Tenant $tenant,
        Subscription $subscription,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        abort_unless((int) $subscription->tenant_id === (int) $tenant->getKey(), 404);

        return $this->redirectToFeatures($tenant, $currentTenant);
    }

    private function redirectToFeatures(
        Tenant $tenant,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);

        return to_route('business.modules.index', ['tenant' => $tenant->slug])
            ->with('status', __('app.module_ui.plans_replaced_by_features'));
    }
}
