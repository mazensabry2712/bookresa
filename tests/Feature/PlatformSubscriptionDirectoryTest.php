<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

function subscriptionDirectoryAdmin(string $role = 'super_admin'): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
        'role' => $role,
        'permissions' => [],
    ]);

    return $user;
}

function subscriptionDirectoryRecord(
    string $businessName,
    string $businessEmail,
    SubscriptionStatus $status = SubscriptionStatus::Active,
): Subscription {
    $owner = User::factory()->create([
        'email' => 'owner+'.str()->slug($businessName).'@example.test',
    ]);
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $businessName,
        'name_en' => $businessName,
        'name_ar' => $businessName.' عربي',
        'email' => $businessEmail,
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return app(CurrentTenant::class)->run($tenant, function () use ($businessName, $status): Subscription {
        $plan = Plan::query()->create([
            'name' => [
                'en' => $businessName.' Plan',
                'ar' => 'خطة '.$businessName,
            ],
            'price_minor' => 24900,
            'currency' => 'EGP',
            'billing_period' => PlanBillingPeriod::Monthly,
            'included_customer_limit' => 100,
            'additional_customer_price_minor' => 1000,
            'trial_days' => 0,
            'is_active' => true,
        ]);

        $subscription = app(CreateSubscription::class)->handle($plan);
        $subscription->forceFill([
            'status' => $status,
            'payment_status' => PaymentStatus::Paid,
        ])->save();

        return $subscription->fresh();
    });
}

test('public subscriptions alias redirects and preserves search filters and locale', function (): void {
    $admin = subscriptionDirectoryAdmin();

    $this->actingAs($admin)
        ->get(route('admin.public-subscriptions-alias', [
            'locale' => 'ar',
            'search' => 'Cedar',
            'status' => 'active',
            'page' => 2,
        ]))
        ->assertRedirect(route('admin.subscriptions.index', [
            'locale' => 'ar',
            'search' => 'Cedar',
            'status' => 'active',
            'page' => 2,
        ]));
});

test('subscription directory shows platform-wide metrics and responsive directory assets', function (): void {
    $admin = subscriptionDirectoryAdmin();

    subscriptionDirectoryRecord('Active Cedar Clinic', 'cedar@example.test', SubscriptionStatus::Active);
    subscriptionDirectoryRecord('Trial Nile Clinic', 'nile@example.test', SubscriptionStatus::Trial);
    subscriptionDirectoryRecord('Suspended Palm Clinic', 'palm@example.test', SubscriptionStatus::Suspended);
    subscriptionDirectoryRecord('Expired Delta Clinic', 'delta@example.test', SubscriptionStatus::Expired);
    subscriptionDirectoryRecord('Cancelled Lotus Clinic', 'lotus@example.test', SubscriptionStatus::Cancelled);

    $this->actingAs($admin)
        ->get(route('admin.subscriptions.index'))
        ->assertOk()
        ->assertSee('platform-subscriptions.css', false)
        ->assertSee('br-subscriptions-grid', false)
        ->assertSee('Active Cedar Clinic')
        ->assertSee('Trial Nile Clinic')
        ->assertViewHas('stats', function (array $stats): bool {
            return $stats['total'] === 5
                && $stats['active'] === 1
                && $stats['trial'] === 1
                && $stats['suspended'] === 1
                && $stats['ended'] === 2;
        });
});

test('subscription search matches workspace name, slug, email and selected status', function (): void {
    $admin = subscriptionDirectoryAdmin();

    subscriptionDirectoryRecord('Cedar Dental', 'billing@cedar.example', SubscriptionStatus::Active);
    subscriptionDirectoryRecord('Palm Salon', 'accounts@palm.example', SubscriptionStatus::Suspended);

    $this->actingAs($admin)
        ->get(route('admin.subscriptions.index', [
            'search' => 'billing@cedar.example',
            'status' => 'active',
        ]))
        ->assertOk()
        ->assertSee('Cedar Dental')
        ->assertDontSee('Palm Salon')
        ->assertViewHas('subscriptions', fn ($subscriptions): bool => $subscriptions->total() === 1);

    $this->actingAs($admin)
        ->get(route('admin.subscriptions.index', ['search' => 'palm-salon']))
        ->assertOk()
        ->assertSee('Palm Salon');
});

test('unknown subscription status is ignored without breaking the directory', function (): void {
    $admin = subscriptionDirectoryAdmin();

    subscriptionDirectoryRecord('Cedar Dental', 'billing@cedar.example');

    $this->actingAs($admin)
        ->get(route('admin.subscriptions.index', ['status' => 'not-a-real-status']))
        ->assertOk()
        ->assertSee('Cedar Dental')
        ->assertViewHas('activeStatus', '');
});

test('finance managers can suspend and restore an active subscription', function (): void {
    $admin = subscriptionDirectoryAdmin();
    $subscription = subscriptionDirectoryRecord('Active Cedar Clinic', 'cedar@example.test');
    $toggleUrl = route('admin.subscriptions.toggle-status', $subscription);

    $this->actingAs($admin)
        ->patch($toggleUrl)
        ->assertRedirect()
        ->assertSessionHas('status', __('Subscription suspended successfully.'));

    $subscription = Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey());

    expect($subscription->status)->toBe(SubscriptionStatus::Suspended)
        ->and(data_get($subscription->metadata, 'platform_suspended_from_status'))->toBe('active');

    $this->actingAs($admin)
        ->patch($toggleUrl)
        ->assertRedirect()
        ->assertSessionHas('status', __('Subscription activated successfully.'));

    $subscription = Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey());

    expect($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and(data_get($subscription->metadata, 'platform_suspended_from_status'))->toBeNull();
});

test('platform reactivation restores the original trial state', function (): void {
    $admin = subscriptionDirectoryAdmin();
    $subscription = subscriptionDirectoryRecord(
        'Trial Nile Clinic',
        'trial@example.test',
        SubscriptionStatus::Trial,
    );
    $toggleUrl = route('admin.subscriptions.toggle-status', $subscription);

    $this->actingAs($admin)->patch($toggleUrl)->assertRedirect();
    $this->actingAs($admin)->patch($toggleUrl)->assertRedirect();

    $subscription = Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey());

    expect($subscription->status)->toBe(SubscriptionStatus::Trial)
        ->and(data_get($subscription->metadata, 'platform_suspended_from_status'))->toBeNull();
});

test('ended subscriptions cannot be reactivated through the platform toggle', function (): void {
    $admin = subscriptionDirectoryAdmin();
    $subscription = subscriptionDirectoryRecord(
        'Expired Delta Clinic',
        'expired@example.test',
        SubscriptionStatus::Expired,
    );

    $this->actingAs($admin)
        ->from(route('admin.subscriptions.index'))
        ->patch(route('admin.subscriptions.toggle-status', $subscription))
        ->assertRedirect(route('admin.subscriptions.index'))
        ->assertSessionHasErrors('subscription');

    expect(Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey())->status)
        ->toBe(SubscriptionStatus::Expired);
});

test('finance viewers can review subscriptions but cannot change subscription status', function (): void {
    $viewer = subscriptionDirectoryAdmin('viewer');
    $subscription = subscriptionDirectoryRecord('Read Only Dental', 'readonly@example.test');

    $this->actingAs($viewer)
        ->get(route('admin.public-subscriptions-alias'))
        ->assertRedirect(route('admin.subscriptions.index'));

    $this->actingAs($viewer)
        ->get(route('admin.subscriptions.index'))
        ->assertOk()
        ->assertSee('Read Only Dental')
        ->assertSee(__('You can review subscription records, but your role cannot change their status.'))
        ->assertDontSee(route('admin.subscriptions.toggle-status', $subscription), false);

    $this->actingAs($viewer)
        ->patch(route('admin.subscriptions.toggle-status', $subscription))
        ->assertForbidden();
});
