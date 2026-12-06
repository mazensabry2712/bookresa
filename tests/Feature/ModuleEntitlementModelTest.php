<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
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

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

/** @return array{0: User, 1: Tenant} */
function modularEntitlementTestWorkspace(string $name): array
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
        'name_ar' => 'مساحة اختبار الاستحقاقات',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$owner, $tenant];
}

test('module exposes pricing and eligible business type relationships', function (): void {
    $module = Module::query()
        ->where('key', 'inventory')
        ->firstOrFail();

    $clinic = BusinessType::query()
        ->where('slug', 'clinic')
        ->firstOrFail();

    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => true,
    ])->save();

    $module->businessTypes()->sync([$clinic->id]);

    $price = ModulePrice::query()->create([
        'module_id' => $module->id,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 15000,
        'is_active' => true,
        'starts_at' => CarbonImmutable::parse('2026-12-01 00:00:00'),
        'ends_at' => CarbonImmutable::parse('2027-01-01 00:00:00'),
    ]);

    $freshModule = $module->fresh(['prices', 'businessTypes']);

    expect($freshModule->pricing_mode)->toBe(ModulePricingMode::Paid)
        ->and($freshModule->business_type_restricted)->toBeTrue()
        ->and($freshModule->prices)->toHaveCount(1)
        ->and($freshModule->prices->first()->is($price))->toBeTrue()
        ->and($freshModule->businessTypes->contains('id', $clinic->id))->toBeTrue()
        ->and($clinic->fresh()->modules->contains('id', $module->id))->toBeTrue();
});

test('module price respects its effective date window', function (): void {
    $module = Module::query()
        ->where('key', 'inventory')
        ->firstOrFail();

    $price = ModulePrice::query()->create([
        'module_id' => $module->id,
        'currency' => 'EGP',
        'billing_period' => 'yearly',
        'amount_minor' => 150000,
        'is_active' => true,
        'starts_at' => CarbonImmutable::parse('2026-12-01 00:00:00'),
        'ends_at' => CarbonImmutable::parse('2027-01-01 00:00:00'),
    ]);

    expect($price->isEffectiveAt(CarbonImmutable::parse('2026-11-30 23:59:59')))->toBeFalse()
        ->and($price->isEffectiveAt(CarbonImmutable::parse('2026-12-15 12:00:00')))->toBeTrue()
        ->and($price->isEffectiveAt(CarbonImmutable::parse('2027-01-01 00:00:00')))->toBeFalse();

    $price->forceFill(['is_active' => false])->save();

    expect($price->fresh()->isEffectiveAt(CarbonImmutable::parse('2026-12-15 12:00:00')))->toBeFalse();
});

test('tenant module entitlement respects status dates and grantor relationship', function (): void {
    [$owner, $tenant] = modularEntitlementTestWorkspace('Entitlement Lifecycle Workspace');

    $module = Module::query()
        ->where('key', 'inventory')
        ->firstOrFail();

    app(CurrentTenant::class)->run($tenant, function () use ($owner, $tenant, $module): void {
        $entitlement = TenantModuleEntitlement::query()->create([
            'module_id' => $module->id,
            'source' => ModuleEntitlementSource::AdminGrant,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => CarbonImmutable::parse('2026-12-01 00:00:00'),
            'ends_at' => CarbonImmutable::parse('2027-01-01 00:00:00'),
            'reference' => 'admin-grant:entitlement-lifecycle',
            'created_by_user_id' => $owner->id,
            'reason' => 'Complimentary evaluation access',
        ]);

        $loaded = $tenant->moduleEntitlements()
            ->with(['module', 'createdBy'])
            ->firstOrFail();

        expect($loaded->is($entitlement))->toBeTrue()
            ->and($loaded->source)->toBe(ModuleEntitlementSource::AdminGrant)
            ->and($loaded->status)->toBe(ModuleEntitlementStatus::Active)
            ->and($loaded->createdBy->is($owner))->toBeTrue()
            ->and($loaded->module->is($module))->toBeTrue()
            ->and($loaded->isUsableAt(CarbonImmutable::parse('2026-11-30 23:59:59')))->toBeFalse()
            ->and($loaded->isUsableAt(CarbonImmutable::parse('2026-12-15 12:00:00')))->toBeTrue()
            ->and($loaded->isUsableAt(CarbonImmutable::parse('2027-01-01 00:00:00')))->toBeFalse();

        $loaded->forceFill([
            'status' => ModuleEntitlementStatus::Revoked,
            'revoked_by_user_id' => $owner->id,
            'revoked_at' => CarbonImmutable::parse('2026-12-20 12:00:00'),
        ])->save();

        expect($loaded->fresh()->isUsableAt(CarbonImmutable::parse('2026-12-21 12:00:00')))->toBeFalse();
    });
});

test('tenant module entitlements remain isolated between workspaces', function (): void {
    [$ownerA, $tenantA] = modularEntitlementTestWorkspace('Entitlement Workspace A');
    [, $tenantB] = modularEntitlementTestWorkspace('Entitlement Workspace B');

    $module = Module::query()
        ->where('key', 'inventory')
        ->firstOrFail();

    app(CurrentTenant::class)->run($tenantA, function () use ($ownerA, $module): void {
        TenantModuleEntitlement::query()->create([
            'module_id' => $module->id,
            'source' => ModuleEntitlementSource::AdminGrant,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => now()->subMinute(),
            'reference' => 'admin-grant:workspace-a',
            'created_by_user_id' => $ownerA->id,
            'reason' => 'Workspace A test grant',
        ]);

        expect(TenantModuleEntitlement::query()->count())->toBe(1);
    });

    app(CurrentTenant::class)->run($tenantB, function (): void {
        expect(TenantModuleEntitlement::query()->count())->toBe(0);
    });

    expect(TenantModuleEntitlement::withoutGlobalScopes()->count())->toBe(1);
});
