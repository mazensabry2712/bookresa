<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\UsagePeriodStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\UsagePeriod;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function platformUsageDirectoryAdmin(string $role = 'super_admin', bool $active = true): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => $active,
        'role' => $role,
        'permissions' => [],
    ]);

    return $user;
}

function platformUsageDirectoryTenant(string $slug, string $name, string $email): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($name, $email, $tenant): void {
        BusinessProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => ['en' => $name, 'ar' => $name.' عربي'],
            'email' => $email,
            'phone' => '01012345678',
            'timezone' => 'Africa/Cairo',
        ]);
    });

    return $tenant;
}

function platformUsageDirectorySubscription(
    Tenant $tenant,
    string $planName,
    string $currency = 'EGP',
    int $priceMinor = 29900,
): Subscription {
    return app(CurrentTenant::class)->run($tenant, function () use ($planName, $currency, $priceMinor): Subscription {
        $plan = Plan::query()->create([
            'name' => ['en' => $planName, 'ar' => $planName.' عربي'],
            'price_minor' => $priceMinor,
            'currency' => $currency,
            'billing_period' => PlanBillingPeriod::Monthly,
            'included_customer_limit' => 10,
            'additional_customer_price_minor' => 0,
            'trial_days' => 0,
            'is_active' => true,
        ]);

        return app(CreateSubscription::class)->handle($plan);
    });
}

function platformUsageDirectoryPeriod(
    Tenant $tenant,
    Subscription $subscription,
    string $periodStart,
    UsagePeriodStatus $status = UsagePeriodStatus::Open,
    int $customers = 12,
    int $included = 10,
    int $usageChargeMinor = 0,
): UsagePeriod {
    return app(CurrentTenant::class)->run($tenant, function () use (
        $subscription,
        $periodStart,
        $status,
        $customers,
        $included,
        $usageChargeMinor,
    ): UsagePeriod {
        $basePrice = (int) $subscription->price_minor;
        $additional = max($customers - $included, 0);

        return UsagePeriod::query()->create([
            'tenant_id' => $subscription->tenant_id,
            'subscription_id' => $subscription->getKey(),
            'period_start' => CarbonImmutable::parse($periodStart.' 00:00:00', 'UTC'),
            'period_end' => CarbonImmutable::parse($periodStart.' 00:00:00', 'UTC')->addMonth()->subSecond(),
            'unique_customer_count' => $customers,
            'included_customer_limit' => $included,
            'additional_customer_count' => $additional,
            'additional_customer_price_minor' => 0,
            'base_price_minor' => $basePrice,
            'usage_charge_minor' => $usageChargeMinor,
            'total_charge_minor' => $basePrice + $usageChargeMinor,
            'currency' => $subscription->currency,
            'status' => $status,
            'pricing_snapshot' => [
                'subscription_id' => $subscription->getKey(),
                'plan_id' => $subscription->plan_id,
                'price_minor' => $basePrice,
                'currency' => $subscription->currency,
                'included_customer_limit' => $included,
                'additional_customer_price_minor' => 0,
            ],
        ]);
    });
}

test('platform usage directory shows cross-workspace snapshots and status metrics', function (): void {
    $admin = platformUsageDirectoryAdmin();
    $clinic = platformUsageDirectoryTenant('cedar-usage', 'Cedar Medical', 'finance@cedar.example');
    $salon = platformUsageDirectoryTenant('palm-usage', 'Palm Salon', 'billing@palm.example');
    $clinicSubscription = platformUsageDirectorySubscription($clinic, 'Professional Clinic Plan', 'EGP', 29900);
    $salonSubscription = platformUsageDirectorySubscription($salon, 'Studio Plan', 'USD', 4900);

    platformUsageDirectoryPeriod($clinic, $clinicSubscription, '2026-09-01', UsagePeriodStatus::Open, 12, 10, 2500);
    platformUsageDirectoryPeriod($clinic, $clinicSubscription, '2026-10-01', UsagePeriodStatus::Paid, 9, 10);
    platformUsageDirectoryPeriod($salon, $salonSubscription, '2026-11-01', UsagePeriodStatus::Invoiced, 18, 15);

    $this->actingAs($admin)
        ->get(route('admin.usage.index'))
        ->assertOk()
        ->assertSee('platform-usage.css', false)
        ->assertSee('br-usage-grid', false)
        ->assertSee('Cedar Medical')
        ->assertSee('Palm Salon')
        ->assertSee('Professional Clinic Plan')
        ->assertSee('25.00')
        ->assertSee('4,900.00')
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === 3
            && $stats['open'] === 1
            && $stats['invoiced'] === 1
            && $stats['paid'] === 1
            && $stats['void'] === 0
            && $stats['aboveLimit'] === 2);
});

test('platform usage search matches workspace details, slug, plan and period id', function (): void {
    $admin = platformUsageDirectoryAdmin();
    $clinic = platformUsageDirectoryTenant('cedar-usage-search', 'Cedar Search Clinic', 'billing@cedar-search.example');
    $salon = platformUsageDirectoryTenant('palm-usage-search', 'Palm Search Salon', 'billing@palm-search.example');
    $clinicSubscription = platformUsageDirectorySubscription($clinic, 'Advanced Clinic Plan');
    $salonSubscription = platformUsageDirectorySubscription($salon, 'Essential Salon Plan');
    $clinicPeriod = platformUsageDirectoryPeriod($clinic, $clinicSubscription, '2026-10-01');
    platformUsageDirectoryPeriod($salon, $salonSubscription, '2026-11-01');

    $this->actingAs($admin)
        ->get(route('admin.usage.index', ['search' => 'billing@cedar-search.example']))
        ->assertOk()
        ->assertSee('Cedar Search Clinic')
        ->assertDontSee('Palm Search Salon');

    $this->actingAs($admin)
        ->get(route('admin.usage.index', ['search' => 'cedar-usage-search']))
        ->assertOk()
        ->assertSee('Cedar Search Clinic')
        ->assertDontSee('Palm Search Salon');

    $this->actingAs($admin)
        ->get(route('admin.usage.index', ['search' => 'Advanced Clinic Plan']))
        ->assertOk()
        ->assertSee('Cedar Search Clinic')
        ->assertDontSee('Palm Search Salon');

    $this->actingAs($admin)
        ->get(route('admin.usage.index', ['search' => (string) $clinicPeriod->getKey()]))
        ->assertOk()
        ->assertSee('Cedar Search Clinic')
        ->assertDontSee('Palm Search Salon');
});

test('platform usage filters validate status and retain search and pagination query strings', function (): void {
    $admin = platformUsageDirectoryAdmin();
    $tenant = platformUsageDirectoryTenant('filter-usage', 'Filter Usage Clinic', 'usage-filter@example.test');
    $subscription = platformUsageDirectorySubscription($tenant, 'Filter Plan');
    platformUsageDirectoryPeriod($tenant, $subscription, '2026-09-01', UsagePeriodStatus::Open);
    platformUsageDirectoryPeriod($tenant, $subscription, '2026-10-01', UsagePeriodStatus::Paid, 8, 10);

    $this->actingAs($admin)
        ->get(route('admin.usage.index', ['status' => 'open', 'search' => 'filter-usage']))
        ->assertOk()
        ->assertViewHas('activeStatus', 'open')
        ->assertViewHas('search', 'filter-usage')
        ->assertViewHas('usagePeriods', fn ($periods): bool => $periods->total() === 1)
        ->assertSee('Filter Usage Clinic');

    $this->actingAs($admin)
        ->get(route('admin.usage.index', ['status' => 'unknown']))
        ->assertOk()
        ->assertViewHas('activeStatus', '')
        ->assertViewHas('usagePeriods', fn ($periods): bool => $periods->total() === 2);
});

test('finance viewers can review usage snapshots while regular and inactive users are blocked', function (): void {
    $tenant = platformUsageDirectoryTenant('read-only-usage', 'Read Only Usage Clinic', 'readonly-usage@example.test');
    $subscription = platformUsageDirectorySubscription($tenant, 'Read Only Plan');
    platformUsageDirectoryPeriod($tenant, $subscription, '2026-11-01');

    $viewer = platformUsageDirectoryAdmin('viewer');

    $this->actingAs($viewer)
        ->get(route('admin.usage.index'))
        ->assertOk()
        ->assertSee('Read Only Usage Clinic')
        ->assertSee(__('Immutable usage snapshots'));

    $regularUser = User::factory()->create();

    $this->actingAs($regularUser)
        ->get(route('admin.usage.index'))
        ->assertForbidden();

    $inactiveAdmin = platformUsageDirectoryAdmin('super_admin', false);

    $this->actingAs($inactiveAdmin)
        ->get(route('admin.usage.index'))
        ->assertForbidden();
});
