<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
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
