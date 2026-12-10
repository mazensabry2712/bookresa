<?php

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Services\SchedulePlanChange;
use App\Domain\Billing\Services\StartWorkspaceTrial;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Actions\UpdateBusinessProfile;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\TenantModuleAccess;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

afterEach(function (): void {
    setPermissionsTeamId(null);
    app(CurrentTenant::class)->clear();
});

test('business onboarding page renders active business types from cached arrays', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('onboarding.business.create'));

    $response->assertOk()
        ->assertSee('Clinic')
        ->assertSee('Dental Clinic')
        ->assertSee('id="timezone"', false)
        ->assertSee('value="Africa/Cairo"', false);

    $cached = Cache::get('bookresa:business-types:active:v2');

    expect($cached)->toBeArray()
        ->not->toBeEmpty()
        ->and($cached[0])->toBeArray()
        ->toHaveKeys(['id', 'slug', 'name']);
});

test('the industry trial snapshot includes industry essentials but excludes unselected optional modules', function (): void {
    $owner = User::factory()->create();
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $payments = Module::query()->where('key', 'payments')->firstOrFail();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $inventory->getKey(),
        'availability' => BusinessTypeModuleAvailability::Included,
        'display_order' => 10,
    ]);

    BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => 'Industry Scoped Trial Clinic',
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        $settings = $tenant->settings ?? [];
        data_set($settings, 'onboarding.completed', true);
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $startedAt = CarbonImmutable::now('UTC')->startOfSecond();
    $subscription = app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(StartWorkspaceTrial::class)->handle($startedAt),
    );

    $snapshotModuleKeys = collect(data_get($subscription?->pricing_snapshot, 'modules', []))
        ->pluck('key')
        ->all();

    expect($snapshotModuleKeys)->toContain($inventory->key)
        ->and($snapshotModuleKeys)->not->toContain($payments->key)
        ->and($tenant->modules()->where('modules.id', $inventory->getKey())->wherePivot('enabled', true)->exists())->toBeTrue()
        ->and($tenant->modules()->where('modules.id', $payments->getKey())->wherePivot('enabled', true)->exists())->toBeFalse()
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn (): bool => app(TenantModuleAccess::class)->allows('inventory'),
        ))->toBeTrue()
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn (): bool => app(TenantModuleAccess::class)->allows('payments'),
        ))->toBeFalse();
});

test('authenticated owner can create a business workspace after accepting the commercial offer', function (): void {
    $user = User::factory()->create([
        'email' => 'owner@example.com',
    ]);

    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    BusinessTypePrice::query()->create([
        'business_type_id' => $type->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.business.quote'), [
            'name' => 'Ahmed Clinic',
            'business_type_id' => $type->getKey(),
            'timezone' => 'Africa/Cairo',
            'locale' => 'ar',
        ])
        ->assertOk()
        ->assertSee('Estimated first invoice after trial');

    $quote = session('commercial_onboarding.quote');
    expect($quote)->toBeArray()
        ->and($quote['fingerprint'])->toMatch('/^[a-f0-9]{64}$/');

    $response = $this->actingAs($user)
        ->post('/onboarding/business', [
            'name' => 'Ahmed Clinic',
            'business_type_id' => $type->getKey(),
            'timezone' => 'Africa/Cairo',
            'locale' => 'ar',
            'quote_fingerprint' => $quote['fingerprint'],
            'terms_accepted' => '1',
            'terms_version' => 'industry-commercial-onboarding-v1-2026-12-10',
        ]);

    $tenant = Tenant::query()->where('slug', 'ahmed-clinic')->firstOrFail();

    $response->assertRedirect(route('dashboard', ['tenant' => $tenant->slug]));

    app(CurrentTenant::class)->set($tenant);

    expect($tenant->profile)->not->toBeNull()
        ->and(data_get($tenant->settings, 'onboarding.step'))->toBe('services')
        ->and($tenant->business_type_id)->toBe($type->id)
        ->and(data_get($tenant->settings, 'commercial_onboarding.terms_version'))->toBe('industry-commercial-onboarding-v1-2026-12-10')
        ->and(data_get($tenant->settings, 'commercial_onboarding.quote_snapshot'))->toBeNull()
        ->and(data_get($tenant->settings, 'commercial_onboarding.new_workspace_quote_snapshot.final_total_minor'))->toBe(50000)
        ->and(data_get($tenant->settings, 'commercial_onboarding.renewal_quote_estimate_snapshot.final_total_minor'))->toBe(50000)
        ->and($user->tenantMemberships()->where('tenant_id', $tenant->id)->where('status', MembershipStatus::Active)->exists())->toBeTrue()
        ->and($tenant->modules()->wherePivot('enabled', true)->count())->toBe(6);

    setPermissionsTeamId($tenant->id);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    expect($user->hasRole('owner'))->toBeTrue();

    $ownerRole = Role::query()
        ->where('tenant_id', $tenant->id)
        ->where('name', 'owner')
        ->firstOrFail();

    expect($ownerRole->permissions->pluck('name')->contains('bookings.create'))->toBeTrue()
        ->and($user->roles()->whereKey($ownerRole->getKey())->exists())->toBeTrue();
});

test('commercial onboarding refuses workspace creation when the industry base price is unconfigured', function (): void {
    $user = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $this->actingAs($user)
        ->post(route('onboarding.business.quote'), [
            'name' => 'Unpriced Clinic',
            'business_type_id' => $type->getKey(),
            'timezone' => 'Africa/Cairo',
            'locale' => 'ar',
        ])
        ->assertSessionHasErrors('business_type_id');

    expect(Tenant::query()->count())->toBe(0);
});

test('commercial onboarding invalidates an offer when the approved price changes before acceptance', function (): void {
    $user = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $price = BusinessTypePrice::query()->create([
        'business_type_id' => $type->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.business.quote'), [
            'name' => 'Price Changed Clinic',
            'business_type_id' => $type->getKey(),
            'timezone' => 'Africa/Cairo',
            'locale' => 'ar',
        ])
        ->assertOk();

    $quote = session('commercial_onboarding.quote');
    $price->forceFill(['amount_minor' => 60000])->save();

    $this->actingAs($user)
        ->post('/onboarding/business', [
            'name' => 'Price Changed Clinic',
            'business_type_id' => $type->getKey(),
            'timezone' => 'Africa/Cairo',
            'locale' => 'ar',
            'quote_fingerprint' => $quote['fingerprint'],
            'terms_accepted' => '1',
            'terms_version' => 'industry-commercial-onboarding-v1-2026-12-10',
        ])
        ->assertSessionHasErrors('quote_fingerprint');

    expect(Tenant::query()->count())->toBe(0);
});

test('business onboarding rejects inactive business types', function (): void {
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $type->update(['is_active' => false]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/onboarding/business', [
            'name' => 'Inactive Type Business',
            'business_type_id' => $type->id,
        ])
        ->assertSessionHasErrors('business_type_id');

    expect(Tenant::query()->count())->toBe(0);
});

test('business profile cannot be updated across tenant context', function (): void {
    $tenantA = Tenant::query()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::query()->create(['slug' => 'tenant-b']);

    $profileA = app(CurrentTenant::class)->run($tenantA, function () use ($tenantA) {
        return BusinessProfile::query()->create([
            'tenant_id' => $tenantA->id,
            'name' => ['en' => 'A', 'ar' => 'أ'],
        ]);
    });

    app(CurrentTenant::class)->set($tenantB);

    expect(fn () => $profileA->update(['name' => ['en' => 'Hacked', 'ar' => 'مخترق']]))
        ->toThrow(LogicException::class);

    expect(fn () => $profileA->delete())
        ->toThrow(LogicException::class);
});

test('tenant role names are isolated between workspaces', function (): void {
    $user = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $a = app(CreateBusiness::class)->handle(
        $user,
        $type,
        ['name' => 'Alpha Clinic'],
    );

    $b = app(CreateBusiness::class)->handle(
        $user,
        $type,
        ['name' => 'Beta Clinic'],
    );

    $membershipA = TenantMembership::query()
        ->where('tenant_id', $a->id)
        ->where('user_id', $user->id)
        ->firstOrFail();
    $membershipB = TenantMembership::query()
        ->where('tenant_id', $b->id)
        ->where('user_id', $user->id)
        ->firstOrFail();

    expect(Role::query()->where('name', 'owner')->where('tenant_id', $a->id)->exists())->toBeTrue()
        ->and(Role::query()->where('name', 'owner')->where('tenant_id', $b->id)->exists())->toBeTrue()
        ->and($a->id)->not->toBe($b->id)
        ->and($membershipA->is_primary)->toBeTrue()
        ->and($membershipB->is_primary)->toBeTrue();
});

test('workspace modules are managed outside onboarding', function (): void {
    $user = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle(
        $user,
        $type,
        ['name' => 'Workspace Modules Clinic'],
    );

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('business.modules.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.module_ui.feature_billing_nav'))
        ->assertSeeText(__('app.module_ui.core'))
        ->assertSeeText(__('app.module_ui.feature_catalog_title'))
        ->assertDontSee(__('app.module_ui.no_subscription'))
        ->assertDontSee('data-bookresa-modules-form', false);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->put(route('business.modules.update', ['tenant' => $tenant->slug]), [
            'module_ids' => [],
        ])
        ->assertRedirect(route('business.modules.index', ['tenant' => $tenant->slug]))
        ->assertSessionHasNoErrors();

    $coreModuleIds = Module::query()->where('is_core', true)->pluck('id');

    expect(
        $tenant->fresh()->modules()->whereIn('module_id', $coreModuleIds)->wherePivot('enabled', true)->count()
    )->toBe($coreModuleIds->count());
});

test('onboarding automatically starts a full 14-day trial when the workspace becomes ready', function (): void {
    $owner = User::factory()->create();
    $staffUser = User::factory()->create(['email' => 'onboarding-staff@example.com']);
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle(
        $owner,
        $type,
        ['name' => 'Progress Clinic'],
    );

    $beforeOnboardingTrial = app(CurrentTenant::class)->run(
        $tenant,
        fn (): ?Subscription => app(StartWorkspaceTrial::class)->handle(),
    );

    expect($beforeOnboardingTrial)->toBeNull()
        ->and(Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->exists())->toBeFalse();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('services.store', ['tenant' => $tenant->slug]), [
            'name_en' => 'Consultation',
            'name_ar' => 'كشف',
            'price' => '100.00',
            'currency' => 'EGP',
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
            'is_active' => true,
        ])
        ->assertRedirect(route('scheduling.index', ['tenant' => $tenant->slug]));

    expect(data_get($tenant->fresh()->settings, 'onboarding.step'))->toBe('hours');

    $hours = collect(range(1, 7))->map(fn (int $day): array => [
        'day_of_week' => $day,
        'opens_at' => '09:00',
        'closes_at' => '17:00',
        'is_closed' => false,
    ])->all();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->put(route('scheduling.business-hours.update', ['tenant' => $tenant->slug]), ['hours' => $hours])
        ->assertRedirect(route('staff.index', ['tenant' => $tenant->slug]));

    expect(data_get($tenant->fresh()->settings, 'onboarding.step'))->toBe('staff');

    $trialPlan = Plan::query()
        ->where('metadata->system_key', Plan::SYSTEM_TRIAL_KEY)
        ->firstOrFail();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Your 14-day free trial starts automatically')
        ->assertDontSee('Select a plan');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscribe', ['tenant' => $tenant->slug, 'plan' => $trialPlan]))
        ->assertRedirect(route('business.modules.index', ['tenant' => $tenant->slug]))
        ->assertSessionHas('status', __('app.module_ui.plans_replaced_by_features'));

    expect(Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->exists())->toBeFalse();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('staff.store', ['tenant' => $tenant->slug]), [
            'email' => $staffUser->email,
            'display_name' => 'Onboarding Staff',
            'role' => 'staff',
        ])
        ->assertRedirect(route('dashboard', ['tenant' => $tenant->slug]));

    $tenant->refresh();

    expect(data_get($tenant->settings, 'onboarding.step'))->toBe('ready')
        ->and(data_get($tenant->settings, 'onboarding.completed'))->toBeTrue();

    $subscription = Subscription::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    $coreModuleCount = Module::query()
        ->where('is_active', true)
        ->where('is_core', true)
        ->count();

    expect($subscription->status)->toBe(SubscriptionStatus::Trial)
        ->and($subscription->payment_status)->toBe(PaymentStatus::Pending)
        ->and($subscription->price_minor)->toBe(0)
        ->and($subscription->isUsable())->toBeTrue()
        ->and($subscription->end_at->equalTo($subscription->start_at->addDays(14)))->toBeTrue()
        ->and((int) data_get($subscription->pricing_snapshot, 'trial_days'))->toBe(14)
        ->and(data_get($subscription->pricing_snapshot, 'name.en'))->toBe('14-Day Free Trial')
        ->and(count(data_get($subscription->pricing_snapshot, 'modules', [])))->toBe($coreModuleCount)
        ->and($tenant->modules()->where('modules.is_active', true)->wherePivot('enabled', true)->count())->toBe($coreModuleCount);

    expect(app(CurrentTenant::class)->run(
        $tenant,
        fn (): bool => app(TenantModuleAccess::class)->allows('appointments'),
    ))->toBeTrue();

    expect(app(CurrentTenant::class)->run(
        $tenant,
        fn (): bool => app(TenantModuleAccess::class)->allows('payments'),
    ))->toBeFalse();

    $sameTrial = app(CurrentTenant::class)->run(
        $tenant,
        fn (): ?Subscription => app(StartWorkspaceTrial::class)->handle(),
    );

    expect($sameTrial?->getKey())->toBe($subscription->getKey())
        ->and(Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('14-Day Free Trial')
        ->assertSee('14');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('billing.subscription', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('No payment is required during your free trial.')
        ->assertDontSee('Continue to payment');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscription.checkout', [
            'tenant' => $tenant->slug,
            'subscription' => $subscription,
        ]))
        ->assertRedirect(route('business.modules.index', ['tenant' => $tenant->slug]))
        ->assertSessionHas('status', __('app.module_ui.plans_replaced_by_features'));

    expect(fn () => app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(SchedulePlanChange::class)->handle(
            $subscription,
            $trialPlan,
        ),
    ))->toThrow(RuntimeException::class);

    foreach ([
        route('services.index', ['tenant' => $tenant->slug]),
        route('calendar.index', ['tenant' => $tenant->slug]),
        route('booking.management.index', ['tenant' => $tenant->slug]),
    ] as $protectedUrl) {
        $this->actingAs($owner)
            ->withSession(['tenant_id' => $tenant->id])
            ->get($protectedUrl)
            ->assertOk();
    }

    app(CurrentTenant::class)->run($tenant, function () use ($subscription): void {
        $subscription->forceFill([
            'status' => SubscriptionStatus::Expired,
            'end_at' => CarbonImmutable::now('UTC')->subSecond(),
        ])->save();
    });

    $secondTrial = app(CurrentTenant::class)->run(
        $tenant,
        fn (): ?Subscription => app(StartWorkspaceTrial::class)->handle(),
    );

    expect($secondTrial)->toBeNull()
        ->and(Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1);

    expect(app(CurrentTenant::class)->run(
        $tenant,
        fn (): bool => app(TenantModuleAccess::class)->allows('payments'),
    ))->toBeFalse();
});

test('the internal trial cannot be activated through the customer checkout route', function (): void {
    $owner = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = app(CreateBusiness::class)->handle($owner, $type, ['name' => 'Trial Guard Clinic']);
    $trialPlan = Plan::query()
        ->where('metadata->system_key', Plan::SYSTEM_TRIAL_KEY)
        ->firstOrFail();

    $settings = $tenant->settings ?? [];
    data_set($settings, 'onboarding.completed', true);
    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $settings): void {
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('billing.subscribe', ['tenant' => $tenant->slug, 'plan' => $trialPlan]))
        ->assertRedirect(route('business.modules.index', ['tenant' => $tenant->slug]))
        ->assertSessionHas('status', __('app.module_ui.plans_replaced_by_features'));

    expect(Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->exists())->toBeFalse();
});

test('workspace booking maximum advance days can be cleared back to unlimited', function (): void {
    $tenant = Tenant::query()->create(['slug' => 'advance-limit-clear']);
    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        BusinessProfile::query()->create([
            'tenant_id' => $tenant->id,
            'name' => ['en' => 'Advance Limit Clinic', 'ar' => 'عيادة حد الحجز'],
            'timezone' => 'Africa/Cairo',
            'booking_settings' => [
                'payment_mode' => 'pay_later',
                'maximum_advance_days' => 30,
            ],
        ]);
    });

    app(CurrentTenant::class)->set($tenant);

    $updated = app(UpdateBusinessProfile::class)->handle([
        'name_en' => 'Advance Limit Clinic',
        'name_ar' => 'عيادة حد الحجز',
        'description_en' => '',
        'description_ar' => '',
        'phone' => '',
        'email' => 'owner@example.com',
        'location' => '',
        'address' => '',
        'website' => '',
        'facebook' => '',
        'instagram' => '',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
        'maximum_advance_days' => null,
    ]);

    expect(data_get($updated->booking_settings, 'maximum_advance_days'))->toBeNull();
});

test('the 14-day onboarding trial captures the mandatory industry base price for the first invoice', function (): void {
    $owner = User::factory()->create();
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => 'Base Trial Clinic',
    ]);

    $price = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        $settings = $tenant->settings ?? [];
        data_set($settings, 'onboarding.completed', true);
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $startedAt = CarbonImmutable::now('UTC')->startOfSecond();
    $subscription = app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(StartWorkspaceTrial::class)->handle($startedAt),
    );

    $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->firstOrFail();

    expect($subscription)->not->toBeNull()
        ->and($subscription->status)->toBe(SubscriptionStatus::Trial)
        ->and($subscription->end_at->equalTo($startedAt->addDays(14)))->toBeTrue()
        ->and($account->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Trialing)
        ->and($account->business_type_price_id)->toBe($price->getKey())
        ->and($account->base_price_snapshot['base_price']['amount_minor'])->toBe(50000)
        ->and($account->next_invoice_at->equalTo($subscription->end_at))->toBeTrue()
        ->and($account->base_price_snapshot['business_type']['slug'])->toBe('clinic');
});

test('a missing industry base price leaves the trial valid but marks commercial configuration unconfigured', function (): void {
    $owner = User::factory()->create();
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => 'Unconfigured Base Trial Clinic',
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        $settings = $tenant->settings ?? [];
        data_set($settings, 'onboarding.completed', true);
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $startedAt = CarbonImmutable::now('UTC')->startOfSecond();
    $subscription = app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(StartWorkspaceTrial::class)->handle($startedAt),
    );

    $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->firstOrFail();

    expect($subscription)->not->toBeNull()
        ->and($subscription->status)->toBe(SubscriptionStatus::Trial)
        ->and($subscription->end_at->equalTo($startedAt->addDays(14)))->toBeTrue()
        ->and($account->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Unconfigured)
        ->and($account->business_type_price_id)->toBeNull()
        ->and($account->base_price_snapshot)->toBeNull();
});

test('a new-workspace complimentary offer remains trialing when renewals must be priced separately', function (): void {
    $owner = User::factory()->create();
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => 'Temporary Complimentary Base Clinic',
    ]);

    $price = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 0,
        'is_complimentary' => true,
        'reason' => 'Complimentary first-term onboarding promotion.',
        'application_scope' => 'new_workspaces',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        $settings = $tenant->settings ?? [];
        data_set($settings, 'onboarding.completed', true);
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $startedAt = CarbonImmutable::now('UTC')->startOfSecond();
    $subscription = app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(StartWorkspaceTrial::class)->handle($startedAt),
    );

    $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->firstOrFail();

    expect($subscription)->not->toBeNull()
        ->and($subscription->end_at->equalTo($startedAt->addDays(14)))->toBeTrue()
        ->and($account->business_type_price_id)->toBe($price->getKey())
        ->and($account->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Trialing)
        ->and($account->base_price_snapshot['base_price']['is_complimentary'])->toBeTrue()
        ->and($account->base_price_snapshot['base_price']['application_scope'])->toBe('new_workspaces')
        ->and($account->next_invoice_at->equalTo($subscription->end_at))->toBeTrue()
        ->and(TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('source', ModuleEntitlementSource::BaseSubscription->value)
            ->exists())->toBeFalse();
});

test('an explicitly complimentary industry base remains free and grants included modules without payment', function (): void {
    $owner = User::factory()->create();
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => 'Complimentary Base Clinic',
    ]);

    $price = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 0,
        'is_complimentary' => true,
        'reason' => 'Founder-approved complimentary pilot workspace.',
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        $settings = $tenant->settings ?? [];
        data_set($settings, 'onboarding.completed', true);
        $tenant->forceFill(['settings' => $settings])->save();
    });

    $startedAt = CarbonImmutable::now('UTC')->startOfSecond();
    $subscription = app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(StartWorkspaceTrial::class)->handle($startedAt),
    );

    $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->firstOrFail();

    $includedModules = collect($account->base_price_snapshot['included_modules'] ?? []);
    $firstIncludedModuleId = (int) $includedModules->first()['id'];

    expect($subscription)->not->toBeNull()
        ->and($account->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Complimentary)
        ->and($account->business_type_price_id)->toBe($price->getKey())
        ->and($account->next_invoice_at)->toBeNull()
        ->and($includedModules)->not->toBeEmpty()
        ->and(TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $firstIncludedModuleId)
            ->where('source', ModuleEntitlementSource::BaseSubscription->value)
            ->where('status', 'active')
            ->exists())->toBeTrue();
});
