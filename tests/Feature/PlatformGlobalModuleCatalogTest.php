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
        ->assertViewHas('businessTypes', fn ($types): bool => $types->contains('slug', 'clinic'))
        ->assertSee('Pricing mode')
        ->assertSee('Global price history')
        ->assertSee('Global Pricing Governance');
});

test('non platform users cannot manage the global module catalog', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.modules.index'))
        ->assertForbidden();
});

test('global module editor rejects commercial writes but permits descriptive metadata updates', function (): void {
    $admin = globalModuleCatalogAdmin();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $beforeMode = $module->pricing_mode;
    $beforeActive = $module->is_active;
    $beforeRestricted = $module->business_type_restricted;
    $beforeTypes = $module->businessTypes()->pluck('business_types.id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), globalModuleCatalogPayload($module, [
            'pricing_mode' => $beforeMode->value,
            'business_type_restricted' => 1,
            'business_type_ids' => BusinessType::query()->where('is_active', true)->limit(1)->pluck('id')->all(),
            'business_type_ids_present' => 1,
            'is_active' => 0,
        ]))
        ->assertSessionHasErrors('commercial_settings');

    $module->refresh();

    expect($module->pricing_mode)->toBe($beforeMode)
        ->and($module->is_active)->toBe($beforeActive)
        ->and($module->business_type_restricted)->toBe($beforeRestricted)
        ->and($module->businessTypes()->pluck('business_types.id')->map(static fn ($id): int => (int) $id)->sort()->values()->all())->toBe($beforeTypes);

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), [
            'name_en' => 'Inventory Studio',
            'name_ar' => 'استوديو المخزون',
            'description_en' => 'Updated descriptive metadata only.',
            'description_ar' => 'تحديث وصفي فقط.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $module->refresh();

    expect(data_get($module->name, 'en'))->toBe('Inventory Studio')
        ->and(data_get($module->description, 'en'))->toBe('Updated descriptive metadata only.')
        ->and($module->pricing_mode)->toBe($beforeMode)
        ->and($module->is_active)->toBe($beforeActive)
        ->and($module->business_type_restricted)->toBe($beforeRestricted);
});

test('legacy global module price creation redirects administrators to governed drafts', function (): void {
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
        ->assertSessionHasErrors('amount');

    expect(ModulePrice::query()->where('module_id', $module->getKey())->count())->toBe(0);
});

test('legacy global module price writes remain blocked regardless of overlap', function (): void {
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
        ->assertSessionHasErrors('amount');

    $this->actingAs($admin)
        ->post(route('admin.modules.prices.store', $module), array_merge($payload, [
            'amount' => '149.00',
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors('amount');

    expect(ModulePrice::query()->where('module_id', $module->getKey())->count())->toBe(0);
});

test('legacy global module price deactivation redirects administrators to governed drafts', function (): void {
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
        ->assertSessionHasErrors('amount');

    expect($price->fresh()->is_active)->toBeTrue()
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
