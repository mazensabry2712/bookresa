<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Billing\Services\PlanCatalog;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);

    Route::middleware(['web', 'auth', 'tenant', 'module:payments'])
        ->get('/__test/optional-payments-module', fn () => 'ok');

    Route::middleware(['web', 'auth', 'tenant', 'subscription.usable'])
        ->get('/__test/{tenant:slug}/subscription-gated-route', fn () => 'ok');
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

function moduleWorkspace(string $name = 'Module Clinic'): array
{
    $owner = User::factory()->create([
        'name' => $name.' Owner',
    ]);

    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => $name,
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$owner, $tenant];
}

test('enabled modules allow authorized tenant routes', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('booking.management.index', ['tenant' => $tenant->slug]))
        ->assertOk();
});

test('core service route remains available when the module catalog is not seeded', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    Module::query()->where('key', 'services')->delete();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertOk();
});

test('platform admin can access disabled modules', function (): void {
    [$owner, $tenant] = moduleWorkspace('Platform Admin Module Access');

    $admin = User::factory()->create([
        'email' => 'module-platform-admin@example.com',
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $admin->id,
        'is_active' => true,
    ]);

    app(CurrentTenant::class)->set($tenant);

    $module = Module::query()->where('key', 'services')->firstOrFail();
    TenantModule::query()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $module->id)
        ->update(['enabled' => false]);

    app(CurrentTenant::class)->clear();

    $this->actingAs($admin)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertOk();
});

test('disabled service module blocks service routes even with the permission', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    app(CurrentTenant::class)->set($tenant);

    $module = Module::query()->where('key', 'services')->firstOrFail();
    TenantModule::query()
        ->where('module_id', $module->id)
        ->update(['enabled' => false]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('services.store', ['tenant' => $tenant->slug]), [
            'name_en' => 'Blocked',
            'name_ar' => 'محجوبة',
            'price' => '100.00',
            'currency' => 'EGP',
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
            'is_active' => 1,
        ])
        ->assertForbidden();
});

test('disabled staff module blocks staff routes even with the permission', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    app(CurrentTenant::class)->set($tenant);

    $module = Module::query()->where('key', 'staff')->firstOrFail();
    TenantModule::query()
        ->where('module_id', $module->id)
        ->update(['enabled' => false]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug]))
        ->assertForbidden();
});

test('disabled calendar module blocks calendar route even with the permission', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    app(CurrentTenant::class)->set($tenant);

    $module = Module::query()->where('key', 'calendar')->firstOrFail();
    TenantModule::query()
        ->where('module_id', $module->id)
        ->update(['enabled' => false]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', ['tenant' => $tenant->slug]))
        ->assertForbidden();
});

test('disabled appointments module blocks booking management and public booking', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    app(CurrentTenant::class)->set($tenant);

    $module = Module::query()->where('key', 'appointments')->firstOrFail();
    TenantModule::query()
        ->where('module_id', $module->id)
        ->update(['enabled' => false]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('booking.management.index', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    $this->get(route('public.booking.show', ['tenant' => $tenant->slug]))
        ->assertForbidden();
});

test('missing optional tenant module row does not grant access', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/optional-payments-module')
        ->assertForbidden();
});

test('enabled optional module requires subscription entitlement', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    $payments = Module::query()->where('key', 'payments')->firstOrFail();

    app(CurrentTenant::class)->set($tenant);

    TenantModule::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $payments->id,
        'enabled' => true,
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/optional-payments-module')
        ->assertForbidden();

    $plan = Plan::query()->create([
        'name' => ['en' => 'Payments Plan'],
        'description' => ['en' => 'Payments plan'],
        'price_minor' => 10000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 10,
        'additional_customer_price_minor' => 1000,
        'trial_days' => 0,
        'is_active' => true,
    ]);

    $plan->modules()->sync([$payments->id]);

    app(CurrentTenant::class)->set($tenant);

    $subscription = app(CreateSubscription::class)->handle(
        $plan,
        CarbonImmutable::now(),
    );

    $subscription->forceFill([
        'payment_status' => PaymentStatus::Paid,
        'end_at' => now()->addMonth(),
        'pricing_snapshot' => [
            'modules' => [
                ['key' => 'payments', 'settings' => null],
            ],
        ],
    ])->save();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/optional-payments-module')
        ->assertOk();
});

test('platform admin bypasses subscription usability gate', function (): void {
    [$owner, $tenant] = moduleWorkspace('Platform Admin Subscription Access');

    $settings = $tenant->settings ?? [];
    data_set($settings, 'onboarding.completed', true);
    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $settings): void {
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $admin = User::factory()->create([
        'email' => 'subscription-platform-admin@example.com',
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $admin->id,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/'.$tenant->slug.'/subscription-gated-route')
        ->assertOk();
});

test('owner can activate the free trial after onboarding and regain core module access', function (): void {
    [$owner, $tenant] = moduleWorkspace('End-to-End Trial Activation');

    $settings = $tenant->settings ?? [];
    data_set($settings, 'onboarding.completed', true);
    data_set($settings, 'onboarding.step', 'ready');
    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $settings): void {
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $plan = Plan::query()->create([
        'name' => ['en' => 'Free Trial', 'ar' => 'التجربة المجانية'],
        'description' => ['en' => '14-day trial', 'ar' => 'تجربة لمدة 14 يومًا'],
        'price_minor' => 0,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 100,
        'additional_customer_price_minor' => 0,
        'trial_days' => 14,
        'is_active' => true,
    ]);

    app(PlanCatalog::class)->forget();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', ['tenant' => $tenant->slug]))
        ->assertRedirect(route('billing.subscription', ['tenant' => $tenant->slug]));

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Free Trial')
        ->assertSee(__('app.billing_ui.period_monthly'))
        ->assertSee('14');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscribe', ['tenant' => $tenant->slug, 'plan' => $plan]))
        ->assertRedirect(route('billing.subscription', ['tenant' => $tenant->slug]));

    $subscription = Subscription::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($subscription->status)->toBe(SubscriptionStatus::Trial)
        ->and($subscription->isUsable())->toBeTrue()
        ->and($subscription->end_at->greaterThan(CarbonImmutable::now()->addDays(13)))->toBeTrue();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('booking.management.index', ['tenant' => $tenant->slug]))
        ->assertOk();
});

test('completed workspace sends an authorized owner to billing when subscription is missing', function (): void {
    [$owner, $tenant] = moduleWorkspace('Subscription Gate');

    $settings = $tenant->settings ?? [];
    data_set($settings, 'onboarding.completed', true);
    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $settings): void {
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertRedirect(route('billing.subscription', ['tenant' => $tenant->slug]));

    $plan = Plan::query()->create([
        'name' => ['en' => 'Core Plan'],
        'description' => ['en' => 'Core plan'],
        'price_minor' => 10000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 10,
        'additional_customer_price_minor' => 1000,
        'trial_days' => 0,
        'is_active' => true,
    ]);

    app(CurrentTenant::class)->set($tenant);

    $subscription = app(CreateSubscription::class)->handle(
        $plan,
        CarbonImmutable::now(),
    );

    $subscription->forceFill([
        'payment_status' => PaymentStatus::Paid,
        'end_at' => CarbonImmutable::now()->addMonth(),
        'pricing_snapshot' => ['modules' => []],
    ])->save();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertOk();
});

test('expired subscription blocks core operations after onboarding completion', function (): void {
    [$owner, $tenant] = moduleWorkspace('Expired Subscription');

    $settings = $tenant->settings ?? [];
    data_set($settings, 'onboarding.completed', true);
    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $settings): void {
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $plan = Plan::query()->create([
        'name' => ['en' => 'Expired Plan'],
        'description' => ['en' => 'Expired plan'],
        'price_minor' => 10000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 10,
        'additional_customer_price_minor' => 1000,
        'trial_days' => 0,
        'is_active' => true,
    ]);

    app(CurrentTenant::class)->set($tenant);

    $subscription = app(CreateSubscription::class)->handle(
        $plan,
        CarbonImmutable::now()->subMonth(),
    );

    $subscription->forceFill([
        'payment_status' => PaymentStatus::Paid,
        'end_at' => now()->subDay(),
        'status' => SubscriptionStatus::Expired,
        'pricing_snapshot' => ['modules' => []],
    ])->save();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertRedirect(route('billing.subscription', ['tenant' => $tenant->slug]));
});

test('inactive global module blocks tenant access even when tenant module is enabled', function (): void {
    [$owner, $tenant] = moduleWorkspace();

    app(CurrentTenant::class)->set($tenant);

    $module = Module::query()->where('key', 'services')->firstOrFail();
    $module->update(['is_active' => false]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertForbidden();
});

test('free catalog entitlement grants access to an optional module route', function (): void {
    [$owner, $tenant] = moduleWorkspace('Free Catalog Route Access');

    $module = Module::query()->where('key', 'payments')->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Free,
    ])->save();

    $entitlement = app(ModuleEntitlementService::class)
        ->activateFreeCatalog($tenant, $module);

    expect($entitlement->source)->toBe(ModuleEntitlementSource::FreeCatalog);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/optional-payments-module')
        ->assertOk();
});

test('paid optional module route requires a paid entitlement', function (): void {
    [$owner, $tenant] = moduleWorkspace('Paid Add-on Route Access');

    $module = Module::query()->where('key', 'payments')->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
    ])->save();

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $module): void {
        TenantModule::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'module_id' => $module->id,
            ],
            ['enabled' => true],
        );
    });

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/optional-payments-module')
        ->assertForbidden();

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $module): void {
        TenantModuleEntitlement::query()->create([
            'tenant_id' => $tenant->id,
            'module_id' => $module->id,
            'source' => ModuleEntitlementSource::PaidAddon,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => now()->subMinute(),
            'reference' => 'paid-addon:module-access-test',
            'price_snapshot' => [
                'amount_minor' => 15000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
        ]);
    });

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/optional-payments-module')
        ->assertOk();
});

test('admin-only module route requires an administrative grant', function (): void {
    [$owner, $tenant] = moduleWorkspace('Admin Only Route Access');

    $module = Module::query()->where('key', 'payments')->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::AdminOnly,
    ])->save();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/optional-payments-module')
        ->assertForbidden();

    $entitlement = app(ModuleEntitlementService::class)->grantAdminAccess(
        $tenant,
        $module,
        $owner,
        'Admin-only module route integration test',
    );

    expect($entitlement->source)->toBe(ModuleEntitlementSource::AdminGrant);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/__test/optional-payments-module')
        ->assertOk();
});
