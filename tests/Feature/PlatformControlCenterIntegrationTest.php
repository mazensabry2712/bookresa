<?php

use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function controlCenterSuperAdmin(): User
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
        'role' => 'super_admin',
        'permissions' => [],
    ]);

    return $user;
}

test('platform command center integrates booking policy, monthly allocation and currency separated ledgers', function (): void {
    $admin = controlCenterSuperAdmin();

    app(PlatformSettings::class)->put([
        'booking_commission_enabled' => '1',
        'commission_free_booking_limit' => '1000',
        'monthly_booking_commission_rate_basis_points' => '1000',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee(__('Monthly booking commission control'))
        ->assertSee(__('Online commission reconciled'))
        ->assertSee(__('Cash commission receivables'))
        ->assertSee(__('Workspace payouts'))
        ->assertViewHas('commissionPolicy', function (array $policy): bool {
            return $policy['enabled'] === true
                && $policy['freeBookingAllowance'] === 1000
                && round((float) $policy['ratePercent'], 2) === 10.0;
        })
        ->assertViewHas('monthlyBookingAllocationsByCurrency', fn ($rows): bool => $rows->isEmpty())
        ->assertViewHas('onlineCommissionsByCurrency', fn ($rows): bool => $rows->isEmpty())
        ->assertViewHas('cashCommissionByCurrency', fn ($rows): bool => $rows->isEmpty())
        ->assertViewHas('payoutsByCurrency', fn ($rows): bool => $rows->isEmpty());
});

test('legacy public admin url redirects to the authenticated platform command center', function (): void {
    $admin = controlCenterSuperAdmin();

    $this->actingAs($admin)
        ->get('/public/admin')
        ->assertRedirect(route('admin.dashboard'));
});

test('system managed 14 day workspace trial is visible in the plan catalog without an edit action', function (): void {
    $admin = controlCenterSuperAdmin();

    $this->actingAs($admin)
        ->get(route('admin.plans.index'))
        ->assertOk()
        ->assertSee('14-Day Free Trial')
        ->assertSee('System managed')
        ->assertViewHas('systemTrialPlan', function ($plan): bool {
            return $plan !== null
                && $plan->isSystemTrial()
                && (int) $plan->trial_days === 14
                && (int) $plan->price_minor === 0;
        });
});
