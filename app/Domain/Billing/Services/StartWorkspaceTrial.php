<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Module\Models\Module;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class StartWorkspaceTrial
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CreateSubscription $createSubscription,
    ) {}

    public function handle(?CarbonImmutable $startAt = null): ?Subscription
    {
        $tenant = $this->currentTenant->get();

        if ($tenant === null || !(bool) data_get($tenant->settings, 'onboarding.completed', false)) {
            return null;
        }

        $tenantId = $tenant->getKey();
        $startAt ??= CarbonImmutable::now('UTC');

        return DB::transaction(function () use ($tenant, $tenantId, $startAt): ?Subscription {
            DB::table('tenants')
                ->where('id', $tenantId)
                ->lockForUpdate()
                ->first();

            $currentSubscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', [
                    SubscriptionStatus::Trial->value,
                    SubscriptionStatus::Active->value,
                ])
                ->where('end_at', '>', $startAt)
                ->latest('start_at')
                ->first();

            if ($currentSubscription !== null) {
                return $currentSubscription;
            }

            $suspendedSubscriptionExists = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', SubscriptionStatus::Suspended->value)
                ->where('end_at', '>', $startAt)
                ->exists();

            if ($suspendedSubscriptionExists) {
                return null;
            }

            $trialAlreadyUsed = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->get(['pricing_snapshot'])
                ->contains(
                    fn (Subscription $subscription): bool => (int) data_get(
                        $subscription->pricing_snapshot,
                        'trial_days',
                        0,
                    ) > 0,
                );

            if ($trialAlreadyUsed) {
                return null;
            }

            $plan = Plan::query()
                ->where('metadata->system_key', Plan::SYSTEM_TRIAL_KEY)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($plan === null) {
                return null;
            }

            $moduleIds = Module::query()
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            $plan->modules()->sync(array_fill_keys($moduleIds, []));
            $tenant->modules()->syncWithoutDetaching(array_fill_keys($moduleIds, ['enabled' => true]));

            return $this->createSubscription->handle($plan, $startAt, true);
        });
    }
}
