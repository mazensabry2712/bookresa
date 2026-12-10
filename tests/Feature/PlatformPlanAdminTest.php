<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\PlanCatalog;
use App\Domain\Billing\Services\UpsertPlan;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function platformAdminUser(bool $admin = true): User
{
    $user = User::factory()->create();
    if ($admin) {
        PlatformAdmin::query()->create(['user_id' => $user->id, 'is_active' => true]);
    }

    return $user;
}

test('non platform admin cannot access plan management', function (): void {
    $user = platformAdminUser(false);
    $this->actingAs($user)->get(route('admin.plans.index'))->assertForbidden();
});

test('legacy plan pricing writes are retired without changing historical records', function (): void {
    $user = platformAdminUser();
    $module = Module::query()->create([
        'key' => 'appointments',
        'name' => ['en' => 'Appointments', 'ar' => 'المواعيد'],
        'description' => ['en' => 'Appointments'],
        'is_core' => true,
        'is_active' => true,
    ]);

    $plan = Plan::query()->create([
        'name' => ['en' => 'Legacy Starter', 'ar' => 'الخطة القديمة'],
        'description' => ['en' => 'Historical record'],
        'price_minor' => 19900,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 20,
        'additional_customer_price_minor' => 0,
        'trial_days' => 14,
        'is_active' => true,
    ]);
    $plan->modules()->sync([$module->getKey()]);
    $before = $plan->fresh(['modules'])->getAttributes();
    $planCountBeforeLegacyWrites = Plan::query()->count();

    $this->actingAs($user)
        ->get(route('admin.plans.create'))
        ->assertRedirect(route('admin.commercial-catalog.index'));

    $this->actingAs($user)
        ->post(route('admin.plans.store'), [
            'name' => ['en' => 'Injected Starter'],
            'price' => '1.00',
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'included_customer_limit' => 1,
            'trial_days' => 0,
            'is_active' => 1,
            'module_ids' => [$module->getKey()],
        ])
        ->assertRedirect(route('admin.commercial-catalog.index'));

    $this->actingAs($user)
        ->get(route('admin.plans.edit', $plan))
        ->assertRedirect(route('admin.commercial-catalog.index'));

    $this->actingAs($user)
        ->put(route('admin.plans.update', $plan), [
            'name' => ['en' => 'Injected Update'],
            'price' => '0.00',
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'included_customer_limit' => 0,
            'trial_days' => 365,
        ])
        ->assertRedirect(route('admin.commercial-catalog.index'));

    $this->actingAs($user)
        ->patch(route('admin.plans.toggle', $plan))
        ->assertRedirect(route('admin.commercial-catalog.index'));

    expect(Plan::query()->count())->toBe($planCountBeforeLegacyWrites)
        ->and($plan->fresh()->getAttributes())->toBe($before)
        ->and($plan->fresh()->modules->modelKeys())->toBe([$module->getKey()]);
});

test('legacy plan administration no longer exposes included module plan builder', function (): void {
    $user = platformAdminUser();

    Module::query()->create([
        'key' => 'included_inventory',
        'name' => ['en' => 'Included Inventory', 'ar' => 'مخزون مشمول'],
        'is_core' => false,
        'is_active' => true,
        'pricing_mode' => ModulePricingMode::IncludedOnly,
    ]);

    $this->actingAs($user)
        ->get(route('admin.plans.create'))
        ->assertRedirect(route('admin.commercial-catalog.index'));
});

test('plan persistence filters out optional modules that are not included-only', function (): void {
    $included = Module::query()->create([
        'key' => 'plan_included_inventory',
        'name' => ['en' => 'Included Inventory'],
        'is_core' => false,
        'is_active' => true,
        'pricing_mode' => ModulePricingMode::IncludedOnly,
    ]);

    $paid = Module::query()->create([
        'key' => 'plan_paid_inventory',
        'name' => ['en' => 'Paid Inventory'],
        'is_core' => false,
        'is_active' => true,
        'pricing_mode' => ModulePricingMode::Paid,
    ]);

    $plan = app(UpsertPlan::class)->handle(null, [
        'name' => ['en' => 'Filtered Plan'],
        'description' => ['en' => 'Plan persistence guard'],
        'price_minor' => 19900,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'included_customer_limit' => 20,
        'additional_customer_price_minor' => 0,
        'trial_days' => 0,
        'is_active' => true,
    ], [$included->id, $paid->id]);

    expect($plan->modules->pluck('id')->all())->toBe([$included->id]);
});

test('platform admin can view plan listing', function (): void {
    $user = platformAdminUser();
    Plan::query()->create([
        'name' => ['en' => 'Starter', 'ar' => 'المبتدئ'],
        'description' => ['en' => 'Starter'],
        'price_minor' => 19900,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 20,
        'additional_customer_price_minor' => 1000,
        'trial_days' => 0,
        'is_active' => true,
    ]);

    $this->actingAs($user)->get(route('admin.plans.index'))->assertOk()->assertSee('Starter');
});

test('system trial plan is clearly shown as read only and cannot be edited', function (): void {
    $user = platformAdminUser();
    $trialPlan = Plan::query()
        ->where('metadata->system_key', Plan::SYSTEM_TRIAL_KEY)
        ->firstOrFail();

    $this->actingAs($user)
        ->get(route('admin.plans.index'))
        ->assertOk()
        ->assertSee('14-Day Free Trial')
        ->assertSee('System-managed')
        ->assertDontSee(route('admin.plans.edit', $trialPlan));

    $this->actingAs($user)
        ->get(route('admin.plans.edit', $trialPlan))
        ->assertNotFound();

    $this->actingAs($user)
        ->patch(route('admin.plans.toggle', $trialPlan))
        ->assertNotFound();

    $this->actingAs($user)
        ->put(route('admin.plans.update', $trialPlan), [
            'name' => ['en' => 'Hijacked', 'ar' => 'خطة معدلة'],
            'description' => ['en' => 'Changed'],
            'price' => '0.00',
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'included_customer_limit' => 1,
            'trial_days' => 365,
            'is_active' => true,
        ])
        ->assertNotFound();

    expect($trialPlan->fresh()->is_active)->toBeTrue()
        ->and((int) $trialPlan->fresh()->trial_days)->toBe(14);
});

test('the selectable billing catalog never returns the automatic trial plan', function (): void {
    $trialPlan = Plan::query()
        ->where('metadata->system_key', Plan::SYSTEM_TRIAL_KEY)
        ->firstOrFail();

    expect(app(PlanCatalog::class)->active()->pluck('id')->all())
        ->not->toContain($trialPlan->getKey());
});

test('inactive platform admin is denied', function (): void {
    $user = User::factory()->create();
    PlatformAdmin::query()->create(['user_id' => $user->id, 'is_active' => false]);
    $this->actingAs($user)->get(route('admin.plans.index'))->assertForbidden();
});
