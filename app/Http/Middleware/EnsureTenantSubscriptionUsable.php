<?php

namespace App\Http\Middleware;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Models\User;
use App\Domain\Tenant\Services\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTenantSubscriptionUsable
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User) {
            $platformAdmin = $user->relationLoaded('platformAdmin')
                ? $user->platformAdmin
                : $user->load('platformAdmin')->platformAdmin;

            if ($platformAdmin?->is_active === true) {
                return $next($request);
            }
        }

        $tenant = $this->currentTenant->get();

        abort_unless($tenant !== null, Response::HTTP_FORBIDDEN, 'An active workspace is required.');

        if ((bool) data_get($tenant->settings, 'onboarding.completed', false)) {
            $subscription = Subscription::query()
                ->whereIn('status', [
                    SubscriptionStatus::Trial->value,
                    SubscriptionStatus::Active->value,
                ])
                ->latest('start_at')
                ->get()
                ->first(fn (Subscription $subscription): bool => $subscription->isUsable());

            $baseAccount = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->first();

            $baseSubscriptionIsUsable = match ($baseAccount?->base_subscription_status) {
                WorkspaceBaseSubscriptionStatus::Trialing => $baseAccount->trial_ends_at?->isFuture() === true,
                WorkspaceBaseSubscriptionStatus::Active => $baseAccount->current_period_end?->isFuture() === true,
                WorkspaceBaseSubscriptionStatus::PastDue => $baseAccount->base_grace_ends_at?->isFuture() === true,
                WorkspaceBaseSubscriptionStatus::Complimentary => true,
                default => false,
            };

            abort_unless(
                $subscription !== null || $baseSubscriptionIsUsable,
                Response::HTTP_FORBIDDEN,
                'An active subscription is required to use this workspace.',
            );
        }

        return $next($request);
    }
}
