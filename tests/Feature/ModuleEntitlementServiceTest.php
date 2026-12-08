<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

/** @return array{0: User, 1: Tenant} */
function moduleEntitlementServiceTestWorkspace(string $name): array
{
    $owner = User::factory()->create([
        'name' => $name.' Owner',
    ]);

    $businessType = BusinessType::query()
        ->where('slug', 'clinic')
        ->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => 'مساحة اختبار خدمة الاستحقاقات',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$owner, $tenant];
}

test('an explicit industry paid rule overrides legacy global included-only mode and pivot restrictions', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Industry Paid Rule Workspace');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::IncludedOnly,
        'business_type_restricted' => true,
    ])->save();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $tenant->business_type_id,
        'module_id' => $module->getKey(),
        'availability' => BusinessTypeModuleAvailability::OptionalPaid,
    ]);

    $service = app(ModuleEntitlementService::class);

    expect($service->availabilityForTenant($tenant, $module))
        ->toBe(BusinessTypeModuleAvailability::OptionalPaid)
        ->and($service->isEligibleForTenant($tenant, $module))->toBeTrue()
        ->and($service->isCustomerCatalogAvailableForTenant($tenant, $module))->toBeTrue();
});

test('an explicit unavailable industry rule overrides a globally free module and its legacy pivot', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Industry Unavailable Rule Workspace');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Free,
        'business_type_restricted' => true,
    ])->save();

    $module->businessTypes()->sync([$businessType->getKey()]);

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $module->getKey(),
        'availability' => BusinessTypeModuleAvailability::Unavailable,
    ]);

    $service = app(ModuleEntitlementService::class);

    expect($service->availabilityForTenant($tenant, $module))
        ->toBe(BusinessTypeModuleAvailability::Unavailable)
        ->and($service->isEligibleForTenant($tenant, $module))->toBeFalse()
        ->and($service->isCustomerCatalogAvailableForTenant($tenant, $module))->toBeFalse()
        ->and(fn () => $service->activateFreeCatalog($tenant, $module))
        ->toThrow(ValidationException::class);
});

test('core modules remain included even if a conflicting industry rule exists', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Core Module Industry Rule Workspace');
    $module = Module::query()->where('key', 'appointments')->firstOrFail();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $tenant->business_type_id,
        'module_id' => $module->getKey(),
        'availability' => BusinessTypeModuleAvailability::Unavailable,
    ]);

    expect(app(ModuleEntitlementService::class)->availabilityForTenant($tenant, $module))
        ->toBe(BusinessTypeModuleAvailability::Included);
});

test('business type default modules remain included without legacy module pivot mapping', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Industry Default Module Workspace');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::IncludedOnly,
        'business_type_restricted' => true,
    ])->save();

    $businessType->forceFill([
        'default_modules' => array_values(array_unique([
            ...($businessType->default_modules ?? []),
            $module->key,
        ])),
    ])->save();

    $tenant->unsetRelation('businessType');

    expect($module->businessTypes()->whereKey($businessType->getKey())->exists())->toBeFalse()
        ->and(app(ModuleEntitlementService::class)->availabilityForTenant($tenant, $module))
        ->toBe(BusinessTypeModuleAvailability::Included);
});

test('an explicit industry free rule can activate a module with a globally paid mode', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Industry Free Rule Workspace');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => true,
    ])->save();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $tenant->business_type_id,
        'module_id' => $module->getKey(),
        'availability' => BusinessTypeModuleAvailability::OptionalFree,
    ]);

    $service = app(ModuleEntitlementService::class);
    $entitlement = $service->activateFreeCatalog($tenant, $module);

    expect($entitlement->source)->toBe(ModuleEntitlementSource::FreeCatalog)
        ->and($service->availabilityForTenant($tenant, $module))
        ->toBe(BusinessTypeModuleAvailability::OptionalFree)
        ->and($service->allows($tenant, $module))->toBeTrue();
});

test('free catalog activation creates an entitlement and enables the module', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Free Catalog Workspace');

    $clinic = BusinessType::query()
        ->where('slug', 'clinic')
        ->firstOrFail();

    $module = Module::query()
        ->where('key', 'inventory')
        ->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Free,
        'business_type_restricted' => true,
    ])->save();

    $module->businessTypes()->sync([$clinic->id]);

    $service = app(ModuleEntitlementService::class);

    $entitlement = $service->activateFreeCatalog($tenant, $module);

    expect($entitlement->source)->toBe(ModuleEntitlementSource::FreeCatalog)
        ->and($entitlement->status)->toBe(ModuleEntitlementStatus::Active)
        ->and($service->allows($tenant, $module))->toBeTrue()
        ->and(
            TenantModule::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('module_id', $module->id)
                ->where('enabled', true)
                ->exists(),
        )->toBeTrue();
});

test('free catalog activation rejects an incompatible business type', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Restricted Catalog Workspace');

    $salon = BusinessType::query()
        ->where('slug', 'beauty-salon')
        ->firstOrFail();

    $module = Module::query()
        ->where('key', 'inventory')
        ->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Free,
        'business_type_restricted' => true,
    ])->save();

    $module->businessTypes()->sync([$salon->id]);

    expect(
        fn () => app(ModuleEntitlementService::class)->activateFreeCatalog($tenant, $module),
    )->toThrow(ValidationException::class);

    expect(
        TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('module_id', $module->id)
            ->count(),
    )->toBe(0);
});

test('paid module requires an active paid add-on entitlement', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Paid Add-on Workspace');

    $module = Module::query()
        ->where('key', 'inventory')
        ->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
    ])->save();

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $module): void {
        TenantModule::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'module_id' => $module->id,
            ],
            [
                'enabled' => true,
            ],
        );

        $service = app(ModuleEntitlementService::class);

        expect($service->allows($tenant, $module))->toBeFalse();

        TenantModuleEntitlement::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'module_id' => $module->id,
            'source' => ModuleEntitlementSource::PaidAddon,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => now()->subMinute(),
            'reference' => 'paid-addon:verified-payment-test',
            'price_snapshot' => [
                'amount_minor' => 15000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
        ]);

        expect($service->allows($tenant, $module))->toBeTrue();
    });
});

test('administrative grant can enable a paid module and can be revoked', function (): void {
    [$owner, $tenant] = moduleEntitlementServiceTestWorkspace('Admin Grant Workspace');

    $module = Module::query()
        ->where('key', 'inventory')
        ->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
    ])->save();

    $service = app(ModuleEntitlementService::class);

    $entitlement = $service->grantAdminAccess(
        $tenant,
        $module,
        $owner,
        'Complimentary pilot access',
        now()->subMinute(),
        now()->addDays(14),
    );

    expect($entitlement->source)->toBe(ModuleEntitlementSource::AdminGrant)
        ->and($service->allows($tenant, $module))->toBeTrue();

    $revoked = $service->revoke(
        $entitlement,
        $owner,
        'Pilot access completed',
    );

    expect($revoked->status)->toBe(ModuleEntitlementStatus::Revoked)
        ->and($revoked->revoked_by_user_id)->toBe($owner->id)
        ->and($service->allows($tenant, $module))->toBeFalse();
});

test('scheduled expiry command marks only due active entitlements as expired and is idempotent', function (): void {
    [, $tenant] = moduleEntitlementServiceTestWorkspace('Expiry Lifecycle Workspace');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $currentTenant = app(CurrentTenant::class);

    $entitlements = $currentTenant->run($tenant, function () use ($tenant, $module): array {
        $expired = TenantModuleEntitlement::query()->create([
            'tenant_id' => $tenant->id,
            'module_id' => $module->id,
            'source' => ModuleEntitlementSource::AdminGrant,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subMinute(),
            'reference' => 'admin-grant:expiry-test-due',
            'reason' => 'Temporary grant for expiry test.',
        ]);

        $future = TenantModuleEntitlement::query()->create([
            'tenant_id' => $tenant->id,
            'module_id' => $module->id,
            'source' => ModuleEntitlementSource::FreeCatalog,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addDay(),
            'reference' => 'free-catalog:expiry-test-future',
        ]);

        $permanent = TenantModuleEntitlement::query()->create([
            'tenant_id' => $tenant->id,
            'module_id' => $module->id,
            'source' => ModuleEntitlementSource::PaidAddon,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => now()->subMinute(),
            'reference' => 'paid-addon:expiry-test-permanent',
        ]);

        $revoked = TenantModuleEntitlement::query()->create([
            'tenant_id' => $tenant->id,
            'module_id' => $module->id,
            'source' => ModuleEntitlementSource::AdminGrant,
            'status' => ModuleEntitlementStatus::Revoked,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->subDay(),
            'revoked_at' => now()->subDays(2),
            'reference' => 'admin-grant:expiry-test-revoked',
            'reason' => 'Already revoked.',
        ]);

        return [$expired->id, $future->id, $permanent->id, $revoked->id];
    });

    $this->artisan('modules:expire-entitlements')
        ->expectsOutput('Expired 1 module entitlement(s); 0 workspace error(s).')
        ->assertSuccessful();

    $expired = TenantModuleEntitlement::withoutGlobalScopes()->findOrFail($entitlements[0]);
    $future = TenantModuleEntitlement::withoutGlobalScopes()->findOrFail($entitlements[1]);
    $permanent = TenantModuleEntitlement::withoutGlobalScopes()->findOrFail($entitlements[2]);
    $revoked = TenantModuleEntitlement::withoutGlobalScopes()->findOrFail($entitlements[3]);

    expect($expired->status)->toBe(ModuleEntitlementStatus::Expired)
        ->and(data_get($expired->metadata, 'expired_at'))->not->toBeNull()
        ->and(data_get($expired->metadata, 'expiration_reason'))->toBe('The entitlement access window ended.')
        ->and($future->status)->toBe(ModuleEntitlementStatus::Active)
        ->and($permanent->status)->toBe(ModuleEntitlementStatus::Active)
        ->and($revoked->status)->toBe(ModuleEntitlementStatus::Revoked);

    $this->artisan('modules:expire-entitlements')
        ->expectsOutput('Expired 0 module entitlement(s); 0 workspace error(s).')
        ->assertSuccessful();
});
