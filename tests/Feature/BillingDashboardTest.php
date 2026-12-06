<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Billing\Services\PlanCatalog;
use App\Domain\Billing\Services\UpsertPlan;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

afterEach(function (): void {
    setPermissionsTeamId(null);
    app(CurrentTenant::class)->clear();
});

function billingDashboardTenant(string $slug): Tenant
{
    $tenant = Tenant::query()->create(['slug' => $slug, 'status' => TenantStatus::Active]);
    app(CurrentTenant::class)->set($tenant);
    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => ucfirst($slug), 'ar' => ucfirst($slug)],
        'timezone' => 'Africa/Cairo',
        'email' => $slug.'@example.com',
    ]);

    return $tenant;
}

function billingDashboardUser(Tenant $tenant, string $email): User
{
    $user = User::factory()->create(['email' => $email]);
    TenantMembership::query()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'status' => MembershipStatus::Active,
        'is_primary' => true,
    ]);
    setPermissionsTeamId($tenant->id);
    foreach (['billing.view', 'subscription.manage'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }
    $role = Role::firstOrCreate(['name' => 'billing-owner', 'guard_name' => 'web', 'tenant_id' => $tenant->id]);
    $role->syncPermissions(['billing.view', 'subscription.manage']);
    $user->assignRole($role);

    return $user;
}

function billingDashboardPlan(array $overrides = []): Plan
{
    return Plan::query()->create(array_merge([
        'name' => ['en' => 'Starter', 'ar' => 'المبتدئ'],
        'description' => ['en' => 'Starter'],
        'price_minor' => 19900,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 2,
        'additional_customer_price_minor' => 50000,
        'trial_days' => 0,
        'is_active' => true,
    ], $overrides));
}

test('owner can see live customer usage without an inactive surcharge', function (): void {
    $tenant = billingDashboardTenant('usage-dashboard');
    $user = billingDashboardUser($tenant, 'usage@example.com');
    $plan = billingDashboardPlan();
    $subscription = app(CreateSubscription::class)->handle($plan, CarbonImmutable::parse('2026-10-01', 'UTC'));
    Customer::factory()->count(4)->create();

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('4')
        ->assertSeeText('199.00 EGP')
        ->assertSee(__('app.billing_ui.usage_meter_note'))
        ->assertSee('role="progressbar"', false)
        ->assertSee('grid-cols-1 gap-3 sm:grid-cols-3')
        ->assertDontSee(__('app.billing_ui.usage_charge'))
        ->assertDontSee(__('app.billing_ui.estimated_total'));

    expect($subscription->fresh()->isUsable())->toBeFalse();
});

test('expired free trial shows eligible plans and excludes repeat trials', function (): void {
    $tenant = billingDashboardTenant('expired-trial-options');
    $user = billingDashboardUser($tenant, 'expired-trial@example.com');

    $trialPlan = billingDashboardPlan([
        'name' => ['en' => 'Free Trial', 'ar' => 'التجربة المجانية'],
        'price_minor' => 0,
        'trial_days' => 14,
    ]);

    $subscription = app(CreateSubscription::class)->handle(
        $trialPlan,
        CarbonImmutable::parse('2026-09-01 00:00:00', 'UTC'),
    );

    $subscription->forceFill([
        'status' => SubscriptionStatus::Expired,
        'end_at' => CarbonImmutable::parse('2026-09-15 00:00:00', 'UTC'),
    ])->save();

    $paidPlan = billingDashboardPlan([
        'name' => ['en' => 'Business', 'ar' => 'الأعمال'],
        'price_minor' => 29900,
        'trial_days' => 0,
    ]);

    app(PlanCatalog::class)->forget();

    $response = $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee(__('app.billing_ui.trial_expired_title'))
        ->assertSee('Business');

    expect($response->getContent())
        ->not->toContain('14 trial days')
        ->not->toContain('<form method="POST" action="'.route('billing.subscribe', ['tenant' => $tenant->slug, 'plan' => $trialPlan]).'"');
});

test('owner can schedule a plan change and clear it', function (): void {
    $tenant = billingDashboardTenant('plan-change-dashboard');
    $user = billingDashboardUser($tenant, 'change@example.com');
    $current = billingDashboardPlan();
    $next = billingDashboardPlan(['name' => ['en' => 'Business', 'ar' => 'أعمال'], 'price_minor' => 39900]);
    $subscription = app(CreateSubscription::class)->handle($current, CarbonImmutable::parse('2026-10-01', 'UTC'));

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscription.plan', ['tenant' => $tenant->slug, 'subscription' => $subscription]), ['plan_id' => $next->id])
        ->assertSessionHas('status');

    expect($subscription->fresh()->next_plan_id)->toBe($next->id);

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscription.plan.clear', ['tenant' => $tenant->slug, 'subscription' => $subscription]))
        ->assertSessionHas('status');

    expect($subscription->fresh()->next_plan_id)->toBeNull();
});

test('owner can schedule cancellation and reactivate it', function (): void {
    $tenant = billingDashboardTenant('cancel-dashboard');
    $user = billingDashboardUser($tenant, 'cancel@example.com');
    $subscription = app(CreateSubscription::class)->handle(billingDashboardPlan(), CarbonImmutable::parse('2026-10-01', 'UTC'));

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('data-confirm="'.e(__('app.billing_ui.cancel_confirm')).'"', false)
        ->assertDontSee('onsubmit=', false);

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscription.cancel', ['tenant' => $tenant->slug, 'subscription' => $subscription]))->assertSessionHas('status');

    expect($subscription->fresh()->cancelled_at)->not->toBeNull();

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscription.reactivate', ['tenant' => $tenant->slug, 'subscription' => $subscription]))->assertSessionHas('status');

    expect($subscription->fresh()->cancelled_at)->toBeNull();
});

test('owner cannot mutate another tenant subscription through billing actions', function (): void {
    $tenantA = billingDashboardTenant('owner-a');
    $userA = billingDashboardUser($tenantA, 'owner-a@example.com');
    $subscriptionA = app(CreateSubscription::class)->handle(billingDashboardPlan(), CarbonImmutable::parse('2026-10-01', 'UTC'));

    $tenantB = billingDashboardTenant('owner-b');
    $subscriptionB = app(CreateSubscription::class)->handle(billingDashboardPlan(), CarbonImmutable::parse('2026-10-01', 'UTC'));

    $this->actingAs($userA)->withSession(['tenant_id' => $tenantA->id])
        ->post(route('billing.subscription.cancel', ['tenant' => $tenantA->slug, 'subscription' => $subscriptionB]))
        ->assertNotFound();

    expect($subscriptionA->fresh()->cancelled_at)->toBeNull();
});

test('billing payment history is bounded to the latest 20 records', function (): void {
    $tenant = billingDashboardTenant('payment-history-dashboard');
    $user = billingDashboardUser($tenant, 'payment-history@example.com');
    $subscription = app(CreateSubscription::class)->handle(
        billingDashboardPlan(),
        CarbonImmutable::parse('2026-10-01', 'UTC'),
    );

    for ($i = 1; $i <= 21; $i++) {
        Payment::query()->create([
            'tenant_id' => $tenant->id,
            'payable_type' => $subscription->getMorphClass(),
            'payable_id' => $subscription->id,
            'reference' => 'SUB-PAY-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'provider' => 'kashier',
            'amount_minor' => 19900,
            'currency' => 'EGP',
            'status' => PaymentStatus::Pending,
            'idempotency_key' => 'payment-history-'.$i,
        ]);
    }

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('SUB-PAY-21')
        ->assertDontSee('SUB-PAY-01');
});

test('active plan catalog is invalidated when a plan changes', function (): void {
    $tenant = billingDashboardTenant('plan-catalog-cache');
    $current = billingDashboardPlan();
    app(PlanCatalog::class)->active();

    $next = app(UpsertPlan::class)->handle(null, [
        'name' => ['en' => 'Business', 'ar' => 'أعمال'],
        'description' => ['en' => 'Business', 'ar' => 'أعمال'],
        'price_minor' => 39900,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'included_customer_limit' => 50,
        'additional_customer_price_minor' => 800,
        'trial_days' => 7,
        'is_active' => true,
    ]);

    expect(app(PlanCatalog::class)->active()->pluck('id')->all())
        ->toContain($current->id)
        ->toContain($next->id);
});

test('subscription overview shows payment amounts methods and all payment states', function (): void {
    $tenant = billingDashboardTenant('subscription-payment-details');
    $user = billingDashboardUser($tenant, 'subscription-details@example.com');
    $subscription = app(CreateSubscription::class)->handle(
        billingDashboardPlan(),
        CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
    );

    Payment::query()->create([
        'tenant_id' => $tenant->id,
        'payable_type' => $subscription->getMorphClass(),
        'payable_id' => $subscription->id,
        'reference' => 'SUB-PAY-PROCESSING',
        'provider' => 'kashier',
        'method' => 'card',
        'amount_minor' => 19900,
        'currency' => 'EGP',
        'status' => PaymentStatus::Processing,
        'paid_at' => null,
        'idempotency_key' => 'subscription-payment-processing',
    ]);

    Payment::query()->create([
        'tenant_id' => $tenant->id,
        'payable_type' => $subscription->getMorphClass(),
        'payable_id' => $subscription->id,
        'reference' => 'SUB-PAY-CANCELLED',
        'provider' => 'kashier',
        'method' => 'wallet',
        'amount_minor' => 19900,
        'currency' => 'EGP',
        'status' => PaymentStatus::Cancelled,
        'paid_at' => null,
        'idempotency_key' => 'subscription-payment-cancelled',
    ]);

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('SUB-PAY-PROCESSING')
        ->assertSee('SUB-PAY-CANCELLED')
        ->assertSee(__('app.billing_ui.payment_processing'))
        ->assertSee(__('app.billing_ui.payment_cancelled'))
        ->assertSee('Kashier')
        ->assertSee('Card')
        ->assertSee('Wallet')
        ->assertSee('199.00 EGP')
        ->assertSee('bg-gradient-to-br');
});

test('billing viewers without subscription management cannot see or submit mutation actions', function (): void {
    $tenant = billingDashboardTenant('billing-view-only');
    $user = billingDashboardUser($tenant, 'billing-view-only@example.com');
    $subscription = app(CreateSubscription::class)->handle(
        billingDashboardPlan(),
        CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
    );

    $role = $user->roles()->firstOrFail();
    $role->syncPermissions(['billing.view']);
    $user->unsetRelation('roles');

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee(__('app.billing_ui.read_only_notice'))
        ->assertSee(__('app.billing_ui.manage_permission_required'))
        ->assertDontSee(route('billing.subscription.cancel', ['tenant' => $tenant->slug, 'subscription' => $subscription]))
        ->assertDontSee(route('billing.subscription.plan', ['tenant' => $tenant->slug, 'subscription' => $subscription]));

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscription.cancel', ['tenant' => $tenant->slug, 'subscription' => $subscription]))
        ->assertForbidden();

    expect($subscription->fresh()->cancelled_at)->toBeNull();
});

test('new workspace plan cards show descriptions billing periods and included limits', function (): void {
    $tenant = billingDashboardTenant('plan-card-details');
    $tenant->forceFill([
        'settings' => ['onboarding' => ['completed' => true]],
    ])->save();

    $user = billingDashboardUser($tenant, 'plan-card-details@example.com');
    $plan = billingDashboardPlan([
        'name' => ['en' => 'Business Plus', 'ar' => 'الأعمال بلس'],
        'description' => [
            'en' => 'A complete plan for growing workspaces.',
            'ar' => 'خطة متكاملة لمساحات العمل النامية.',
        ],
        'included_customer_limit' => 25,
    ]);

    $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Business Plus')
        ->assertSee('A complete plan for growing workspaces.')
        ->assertSeeText('25 customers included')
        ->assertSee('per month')
        ->assertSee(route('billing.subscribe', ['tenant' => $tenant->slug, 'plan' => $plan]));
});
