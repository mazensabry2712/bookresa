<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

function globalModuleCatalogAdmin(): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
    ]);

    return $user;
}

function globalModuleCatalogPayload(Module $module, array $overrides = []): array
{
    return array_merge([
        'name_en' => data_get($module->name, 'en'),
        'name_ar' => data_get($module->name, 'ar'),
        'description_en' => data_get($module->description, 'en', ''),
        'description_ar' => data_get($module->description, 'ar', ''),
        'is_active' => 1,
        'pricing_mode' => 'included_only',
        'business_type_restricted' => 0,
        'business_type_ids' => [],
    ], $overrides);
}

function globalModuleCatalogWorkspace(User $owner): Tenant
{
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    return app(CreateBusiness::class)->handle($owner, $type, [
        'name' => 'Catalog Guard Workspace',
        'name_en' => 'Catalog Guard Workspace',
        'name_ar' => 'مساحة اختبار كتالوج الوحدات',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);
}

test('platform admin can review the module catalog and supported business types', function (): void {
    $admin = globalModuleCatalogAdmin();

    $this->actingAs($admin)
        ->get(route('admin.modules.index'))
        ->assertOk()
        ->assertSee('Platform module catalog')
        ->assertSee('inventory')
        ->assertSee('Clinic')
        ->assertSee('Pricing mode')
        ->assertSee('Price history');
});

test('non platform users cannot manage the global module catalog', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.modules.index'))
        ->assertForbidden();
});

test('platform admin can configure a free module and restrict it to selected business types', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $clinic = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'pricing_mode' => 'free',
            'business_type_restricted' => 1,
            'business_type_ids' => [$clinic->getKey()],
        ]))
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($module->fresh()->pricing_mode)->toBe(ModulePricingMode::Free)
        ->and($module->fresh()->business_type_restricted)->toBeTrue()
        ->and($module->fresh()->businessTypes()->whereKey($clinic->getKey())->exists())->toBeTrue();
});

test('business type restriction requires at least one selected type', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'business_type_restricted' => 1,
            'business_type_ids' => [],
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors('business_type_ids');

    expect($module->fresh()->business_type_restricted)->toBeFalse();
});

test('core modules cannot be changed to a non included pricing mode', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'appointments')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'pricing_mode' => 'free',
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors('pricing_mode');

    expect($module->fresh()->pricing_mode)->toBe(ModulePricingMode::IncludedOnly);
});

test('paid mode stays locked until the paid add-on checkout flow is implemented', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'pricing_mode' => 'paid',
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors('pricing_mode');

    expect($module->fresh()->pricing_mode)->toBe(ModulePricingMode::IncludedOnly);
});

test('pricing mode cannot change while an existing subscription includes the module', function (): void {
    $admin = globalModuleCatalogAdmin();
    $owner = User::factory()->create();
    $tenant = globalModuleCatalogWorkspace($owner);
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    app(CurrentTenant::class)->set($tenant);

    $plan = Plan::query()->create([
        'name' => ['en' => 'Catalog Guard Plan', 'ar' => 'خطة اختبار الكتالوج'],
        'description' => ['en' => 'Plan used to protect existing module access.'],
        'price_minor' => 15000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 100,
        'additional_customer_price_minor' => 0,
        'trial_days' => 14,
        'is_active' => true,
    ]);
    $plan->modules()->sync([$module->getKey()]);
    app(CreateSubscription::class)->handle($plan);
    app(CurrentTenant::class)->clear();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'pricing_mode' => 'free',
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors('pricing_mode');

    expect($module->fresh()->pricing_mode)->toBe(ModulePricingMode::IncludedOnly);
});

test('business type restrictions cannot remove access from an active workspace', function (): void {
    $admin = globalModuleCatalogAdmin();
    $owner = User::factory()->create();
    $tenant = globalModuleCatalogWorkspace($owner);
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $dental = BusinessType::query()->where('slug', 'dental-clinic')->firstOrFail();

    app(CurrentTenant::class)->set($tenant);

    TenantModule::withoutGlobalScopes()->updateOrCreate(
        [
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
        ],
        ['enabled' => true],
    );

    app(CurrentTenant::class)->clear();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'business_type_restricted' => 1,
            'business_type_ids' => [$dental->getKey()],
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors('business_type_ids');

    expect($module->fresh()->business_type_restricted)->toBeFalse();
});

test('empty business type selection clears prior catalog mappings', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $clinic = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $module->businessTypes()->sync([$clinic->getKey()]);

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'business_type_ids' => [],
            'business_type_ids_present' => 1,
        ]))
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($module->fresh()->businessTypes()->count())->toBe(0);
});

test('inactive business types cannot be added to the module catalog', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $inactiveType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $inactiveType->forceFill(['is_active' => false])->save();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'business_type_restricted' => 1,
            'business_type_ids' => [$inactiveType->getKey()],
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors('business_type_ids.0');

    expect($module->fresh()->businessTypes()->count())->toBe(0);
});

test('platform admin can add a versioned module price using minor units', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.modules.prices.store', $module), [
            'amount' => '129.50',
            'currency' => 'egp',
            'billing_period' => 'monthly',
            'starts_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'ends_at' => '',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $price = ModulePrice::query()->where('module_id', $module->getKey())->firstOrFail();

    expect($price->amount_minor)->toBe(12950)
        ->and($price->currency)->toBe('EGP')
        ->and($price->billing_period)->toBe('monthly')
        ->and($price->is_active)->toBeTrue();
});

test('overlapping active prices for the same currency and period are rejected', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $payload = [
        'amount' => '129.50',
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'starts_at' => now()->subHour()->format('Y-m-d\TH:i'),
        'ends_at' => '',
    ];

    $this->actingAs($admin)
        ->post(route('admin.modules.prices.store', $module), $payload)
        ->assertRedirect()
        ->assertSessionHas('status');

    $this->actingAs($admin)
        ->post(route('admin.modules.prices.store', $module), array_merge($payload, [
            'amount' => '149.00',
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors('amount');

    expect(ModulePrice::query()->where('module_id', $module->getKey())->count())->toBe(1);
});

test('deactivating a module price preserves its history', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $price = ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 12950,
        'is_active' => true,
        'starts_at' => now()->subDay(),
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.modules.prices.destroy', [$module, $price]))
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($price->fresh()->is_active)->toBeFalse()
        ->and(ModulePrice::query()->whereKey($price->getKey())->exists())->toBeTrue();
});

test('a price cannot be deactivated through a different module route', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $otherModule = Module::query()->where('key', 'invoices')->firstOrFail();

    $price = ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 12950,
        'is_active' => true,
        'starts_at' => now()->subDay(),
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.modules.prices.destroy', [$otherModule, $price]))
        ->assertNotFound();

    expect($price->fresh()->is_active)->toBeTrue();
});
