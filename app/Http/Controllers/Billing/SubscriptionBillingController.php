<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\CalculateSubscriptionUsage;
use App\Domain\Billing\Services\CancelSubscription;
use App\Domain\Billing\Services\ClearPlanChange;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Billing\Services\PlanCatalog;
use App\Domain\Billing\Services\ReactivateSubscription;
use App\Domain\Billing\Services\RenewSubscription;
use App\Domain\Billing\Services\SchedulePlanChange;
use App\Domain\Payment\Services\StartSubscriptionPayment;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use LogicException;
use RuntimeException;

final class SubscriptionBillingController
{
    public function index(CurrentTenant $currentTenant, CalculateSubscriptionUsage $calculator, PlanCatalog $planCatalog): View
    {
        $tenant = $currentTenant->get();

        abort_unless($tenant !== null, 404);

        $subscription = Subscription::query()
            ->with(['plan', 'nextPlan'])
            ->latest('start_at')
            ->first();

        $usageSummary = $subscription ? $calculator->handle($subscription) : null;
        $usagePeriods = $subscription?->usagePeriods()
            ->latest('period_end')
            ->limit(12)
            ->get() ?? collect();
        $payments = $subscription?->payments()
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
            ]) ?? collect();
        $hasUsedTrial = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->get(['pricing_snapshot'])
            ->contains(
                fn (Subscription $history): bool => (int) data_get(
                    $history->pricing_snapshot,
                    'trial_days',
                    0,
                ) > 0,
            );

        $plans = $planCatalog->active();

        if ($hasUsedTrial) {
            $plans = $plans
                ->reject(fn ($plan): bool => (int) $plan->trial_days > 0)
                ->values();
        }

        return view('billing.subscription', [
            'tenant' => $tenant->loadMissing('profile'),
            'subscription' => $subscription,
            'payments' => $payments,
            'usageSummary' => $usageSummary,
            'usagePeriods' => $usagePeriods,
            'plans' => $plans,
            'hasUsedTrial' => $hasUsedTrial,
            'onboardingCompleted' => (bool) data_get($tenant->settings, 'onboarding.completed', false),
        ]);
    }

    public function subscribe(
        Tenant $tenant,
        Plan $plan,
        CreateSubscription $createSubscription,
        StartSubscriptionPayment $startPayment,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $activeTenant = $currentTenant->get();

        abort_unless(
            $activeTenant !== null && (int) $activeTenant->getKey() === (int) $tenant->getKey(),
            404,
        );

        if (
            $plan->isSystemTrial()
            && !(bool) data_get($activeTenant->settings, 'onboarding.completed', false)
        ) {
            return back()->withErrors(['billing' => __('app.billing_ui.trial_after_setup_help')]);
        }

        try {
            $subscription = $createSubscription->handle($plan);

            if ($subscription->status->value === 'trial') {
                return to_route('billing.subscription', ['tenant' => $tenant->slug])
                    ->with('status', __('app.billing_ui.trial_active'));
            }

            if ((int) $subscription->price_minor === 0) {
                return to_route('billing.subscription', ['tenant' => $tenant->slug])
                    ->with('status', __('app.billing_ui.free_plan_active'));
            }

            $payment = $startPayment->handle($subscription);

            if (blank($payment->checkout_url)) {
                throw new RuntimeException('Payment checkout could not be started.');
            }

            return redirect()->away($payment->checkout_url);
        } catch (RuntimeException|LogicException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }

    public function checkout(
        Tenant $tenant,
        Subscription $subscription,
        StartSubscriptionPayment $startPayment,
    ): RedirectResponse {
        try {
            $payment = $startPayment->handle($subscription);

            if ($payment->status->value === 'paid') {
                return to_route('billing.subscription', ['tenant' => $tenant->slug])
                    ->with('status', __('app.billing_ui.payment_already_completed'));
            }

            if (blank($payment->checkout_url)) {
                throw new RuntimeException('Payment checkout could not be started.');
            }

            return redirect()->away($payment->checkout_url);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }

    public function renew(
        Tenant $tenant,
        Subscription $subscription,
        RenewSubscription $renewSubscription,
        StartSubscriptionPayment $startPayment,
    ): RedirectResponse {
        try {
            $renewed = $renewSubscription->handle($subscription);

            if ((int) $renewed->price_minor <= 0) {
                return to_route('billing.subscription', ['tenant' => $tenant->slug])
                    ->with('status', __('app.billing_ui.free_plan_renewed'));
            }

            $payment = $startPayment->handle($renewed);

            if (blank($payment->checkout_url)) {
                throw new RuntimeException('Payment checkout could not be started.');
            }

            return redirect()->away($payment->checkout_url);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }

    public function changePlan(
        Request $request,
        Tenant $tenant,
        Subscription $subscription,
        SchedulePlanChange $schedulePlanChange,
    ): RedirectResponse {
        try {
            $validated = $request->validate([
                'plan_id' => ['required', 'integer', 'exists:plans,id'],
            ]);

            $plan = Plan::query()->findOrFail((int) $validated['plan_id']);
            $schedulePlanChange->handle($subscription, $plan);

            return back()->with('status', __('app.billing_ui.plan_change_scheduled'));
        } catch (RuntimeException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }

    public function cancel(
        Tenant $tenant,
        Subscription $subscription,
        CancelSubscription $cancelSubscription,
    ): RedirectResponse {
        try {
            $cancelSubscription->handle($subscription);

            return back()->with('status', __('app.billing_ui.cancellation_scheduled_flash'));
        } catch (RuntimeException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }

    public function reactivate(
        Tenant $tenant,
        Subscription $subscription,
        ReactivateSubscription $reactivateSubscription,
    ): RedirectResponse {
        try {
            $reactivateSubscription->handle($subscription);

            return back()->with('status', __('app.billing_ui.reactivated'));
        } catch (RuntimeException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }

    public function clearPlanChange(
        Tenant $tenant,
        Subscription $subscription,
        ClearPlanChange $clearPlanChange,
    ): RedirectResponse {
        try {
            $clearPlanChange->handle($subscription);

            return back()->with('status', __('app.billing_ui.change_cleared'));
        } catch (RuntimeException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }
}
