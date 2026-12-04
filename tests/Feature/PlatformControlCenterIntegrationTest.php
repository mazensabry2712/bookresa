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

test('legacy public admin url redirects to the authenticated platform command center and preserves locale', function (): void {
    $admin = controlCenterSuperAdmin();

    $this->actingAs($admin)
        ->get('/public/admin?locale=ar')
        ->assertRedirect(route('admin.dashboard', ['locale' => 'ar']))
        ->assertSessionHas('locale', 'ar');
});

test('legacy public admin url rejects guests, regular accounts and inactive platform admins', function (): void {
    $this->get('/public/admin')->assertRedirect(route('login'));

    $regularUser = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($regularUser)
        ->get('/public/admin')
        ->assertForbidden();

    $inactiveAdmin = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $inactiveAdmin->getKey(),
        'is_active' => false,
        'role' => 'super_admin',
        'permissions' => [],
    ]);

    $this->actingAs($inactiveAdmin)
        ->get('/public/admin')
        ->assertForbidden();
});

test('legacy public admin two-factor url redirects to protected account security and preserves locale', function (): void {
    $admin = controlCenterSuperAdmin();

    $this->actingAs($admin)
        ->get('/public/admin/two-factor?locale=ar')
        ->assertRedirect(route('admin.two-factor.index', ['locale' => 'ar']))
        ->assertSessionHas('locale', 'ar');
});

test('legacy public admin two-factor url rejects guests, regular users, inactive admins and roles without dashboard access', function (): void {
    $this->get('/public/admin/two-factor')
        ->assertRedirect(route('login'));

    $regularUser = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($regularUser)
        ->get('/public/admin/two-factor')
        ->assertForbidden();

    $inactiveAdmin = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $inactiveAdmin->getKey(),
        'is_active' => false,
        'role' => 'super_admin',
        'permissions' => [],
    ]);

    $this->actingAs($inactiveAdmin)
        ->get('/public/admin/two-factor')
        ->assertForbidden();

    $restrictedAdmin = controlCenterSuperAdmin();
    $restrictedAdmin->platformAdmin()->update([
        'role' => 'restricted_viewer',
        'permissions' => [],
    ]);

    $this->actingAs($restrictedAdmin)
        ->get('/public/admin/two-factor')
        ->assertForbidden();
});

test('legacy public businesses url redirects to the workspace directory and preserves filters', function (): void {
    $admin = controlCenterSuperAdmin();

    $this->actingAs($admin)
        ->get('/public/admin/businesses?locale=ar&search=Clinic&archived=1')
        ->assertRedirect(route('admin.businesses.index', [
            'locale' => 'ar',
            'search' => 'Clinic',
            'archived' => '1',
        ]))
        ->assertSessionHas('locale', 'ar');
});

test('legacy public businesses url rejects guests, regular users, inactive admins and roles without workspace access', function (): void {
    $this->get('/public/admin/businesses')
        ->assertRedirect(route('login'));

    $regularUser = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($regularUser)
        ->get('/public/admin/businesses')
        ->assertForbidden();

    $inactiveAdmin = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $inactiveAdmin->getKey(),
        'is_active' => false,
        'role' => 'super_admin',
        'permissions' => [],
    ]);

    $this->actingAs($inactiveAdmin)
        ->get('/public/admin/businesses')
        ->assertForbidden();

    $restrictedAdmin = controlCenterSuperAdmin();
    $restrictedAdmin->platformAdmin()->update([
        'role' => 'restricted_viewer',
        'permissions' => ['dashboard.view'],
    ]);

    $this->actingAs($restrictedAdmin)
        ->get('/public/admin/businesses')
        ->assertForbidden();
});

test('dashboard navigation hides destinations not granted by each platform role', function (): void {
    $operationsAdmin = controlCenterSuperAdmin();
    $operationsAdmin->platformAdmin()->update(['role' => 'operations_admin']);

    $this->actingAs($operationsAdmin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee('href="'.route('admin.subscriptions.index').'"', false)
        ->assertDontSee('href="'.route('admin.settings.index').'"', false);

    $viewer = controlCenterSuperAdmin();
    $viewer->platformAdmin()->update(['role' => 'viewer']);

    $this->actingAs($viewer)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('admin.subscriptions.index').'"', false)
        ->assertDontSee('href="'.route('admin.settings.index').'"', false);
});

test('restricted dashboard viewers do not receive workspace or audit detail links and sections', function (): void {
    $admin = controlCenterSuperAdmin();
    $admin->platformAdmin()->update([
        'role' => 'restricted_viewer',
        'permissions' => ['dashboard.view'],
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee('href="'.route('admin.businesses.index').'"', false)
        ->assertDontSee('href="'.route('admin.audit.index').'"', false)
        ->assertDontSee('Workspace 360')
        ->assertDontSee('Recent security and platform activity')
        ->assertDontSee('href="'.route('admin.reports.index').'"', false)
        ->assertDontSee('href="'.route('admin.health.index').'"', false);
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
