<?php

namespace App\Observers;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Sales\Models\SalesLead;

final class SalesSubscriptionObserver
{
    public function created(Subscription $subscription): void
    {
        if ($subscription->status !== SubscriptionStatus::Trial) {
            return;
        }

        SalesLead::query()
            ->where('tenant_id', $subscription->tenant_id)
            ->whereNotIn('status', ['converted', 'lost'])
            ->update([
                'status' => 'trial',
                'trial_started_at' => $subscription->start_at,
                'updated_at' => now(),
            ]);
    }

    public function updated(Subscription $subscription): void
    {
        if (
            ! $subscription->wasChanged('status')
            || ! in_array($subscription->status, [SubscriptionStatus::Expired, SubscriptionStatus::Cancelled], true)
        ) {
            return;
        }

        $hasAnotherActiveTrial = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $subscription->tenant_id)
            ->where('status', SubscriptionStatus::Trial->value)
            ->exists();

        if ($hasAnotherActiveTrial) {
            return;
        }

        SalesLead::query()
            ->where('tenant_id', $subscription->tenant_id)
            ->where('status', 'trial')
            ->update([
                'status' => 'trial_expired',
                'updated_at' => now(),
            ]);
    }
}
