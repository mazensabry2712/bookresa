<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Platform\Models\PlatformAdmin;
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

function platformEntitlementLedgerAdmin(string $role = 'super_admin'): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
        'role' => $role,
        'permissions' => [],
    ]);

    return $user;
}

function platformEntitlementLedgerTenant(string $name): Tenant
{
    $owner = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    return app(CreateBusiness::class)->handle($owner, $type, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => $name.' عربي',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function platformEntitlementLedgerRecord(
    Tenant $tenant,
    User $actor,
    string $moduleKey,
    ModuleEntitlementSource $source,
    ModuleEntitlementStatus $status,
    array $overrides = [],
): TenantModuleEntitlement {
    $module = Module::query()->where('key', $moduleKey)->firstOrFail();
    $now = CarbonImmutable::now('UTC');

    return app(CurrentTenant::class)->run($tenant, function () use (
        $tenant,
        $actor,
        $module,
        $source,
        $status,
        $overrides,
        $now,
    ): TenantModuleEntitlement {
        return TenantModuleEntitlement::withoutGlobalScopes()->create(array_merge([
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
            'source' => $source,
            'status' => $status,
            'starts_at' => $now->subDay(),
            'ends_at' => null,
            'amount_minor' => null,
            'currency' => null,
            'billing_period' => null,
            'price_snapshot' => null,
            'reference' => 'ENT-'.str()->random(14),
            'created_by_user_id' => $actor->getKey(),
            'reason' => 'Access granted for platform ledger regression coverage.',
            'metadata' => [],
        ], $overrides));
    });
}

test('platform entitlement ledger combines every source across workspaces and shows effective lifecycle states', function (): void {
    $admin = platformEntitlementLedgerAdmin();
    $operator = User::factory()->create();
    $cedar = platformEntitlementLedgerTenant('Cedar Entitlement Clinic');
    $nile = platformEntitlementLedgerTenant('Nile Entitlement Dental');

    platformEntitlementLedgerRecord(
        $cedar,
        $operator,
        'inventory',
        ModuleEntitlementSource::FreeCatalog,
        ModuleEntitlementStatus::Active,
        ['reference' => 'ENT-FREE-CEDAR'],
    );

    platformEntitlementLedgerRecord(
        $cedar,
        $operator,
        'branches',
        ModuleEntitlementSource::TrialAddon,
        ModuleEntitlementStatus::Pending,
        [
            'reference' => 'ENT-TRIAL-CEDAR',
            'starts_at' => CarbonImmutable::now('UTC')->addDays(3),
            'ends_at' => CarbonImmutable::now('UTC')->addDays(10),
            'amount_minor' => 12000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
        ],
    );

    platformEntitlementLedgerRecord(
        $nile,
        $operator,
        'payments',
        ModuleEntitlementSource::PaidAddon,
        ModuleEntitlementStatus::Expired,
        [
            'reference' => 'ENT-PAID-NILE',
            'ends_at' => CarbonImmutable::now('UTC')->subDay(),
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
        ],
    );

    platformEntitlementLedgerRecord(
        $nile,
        $operator,
        'notifications',
        ModuleEntitlementSource::AdminGrant,
        ModuleEntitlementStatus::Revoked,
        [
            'reference' => 'ENT-ADMIN-NILE',
            'revoked_at' => CarbonImmutable::now('UTC')->subHours(2),
            'revoked_by_user_id' => $admin->getKey(),
            'metadata' => ['revocation_reason' => 'The temporary support grant has ended.'],
        ],
    );

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index'))
        ->assertOk()
        ->assertSee('Cedar Entitlement Clinic')
        ->assertSee('Nile Entitlement Dental')
        ->assertSee('ENT-FREE-CEDAR')
        ->assertSee('ENT-TRIAL-CEDAR')
        ->assertSee('ENT-PAID-NILE')
        ->assertSee('ENT-ADMIN-NILE')
        ->assertSee(__('app.platform_entitlement_ledger_ui.source.free_catalog'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.source.paid_addon'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.source.trial_addon'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.source.admin_grant'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.state.active'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.state.scheduled'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.state.expired'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.state.revoked'))
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === 4
            && $stats['active'] === 1
            && $stats['scheduled'] === 1
            && $stats['expired'] === 1
            && $stats['revoked'] === 1
            && $stats['suspended'] === 0);
});

test('platform entitlement ledger filters by source, module and effective status', function (): void {
    $admin = platformEntitlementLedgerAdmin();
    $actor = User::factory()->create();
    $tenant = platformEntitlementLedgerTenant('Filterable Entitlement Workspace');

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'inventory',
        ModuleEntitlementSource::AdminGrant,
        ModuleEntitlementStatus::Revoked,
        [
            'reference' => 'ENT-FILTER-REVOKED',
            'revoked_at' => CarbonImmutable::now('UTC')->subHour(),
            'revoked_by_user_id' => $admin->getKey(),
        ],
    );

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'branches',
        ModuleEntitlementSource::PaidAddon,
        ModuleEntitlementStatus::Expired,
        [
            'reference' => 'ENT-FILTER-EXPIRED',
            'ends_at' => CarbonImmutable::now('UTC')->subDay(),
        ],
    );

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'payments',
        ModuleEntitlementSource::FreeCatalog,
        ModuleEntitlementStatus::Active,
        ['reference' => 'ENT-FILTER-ACTIVE'],
    );

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index', [
            'source' => ModuleEntitlementSource::AdminGrant->value,
            'status' => 'revoked',
            'module' => Module::query()->where('key', 'inventory')->value('id'),
        ]))
        ->assertOk()
        ->assertSee('ENT-FILTER-REVOKED')
        ->assertDontSee('ENT-FILTER-EXPIRED')
        ->assertDontSee('ENT-FILTER-ACTIVE')
        ->assertViewHas('entitlements', fn ($records): bool => $records->total() === 1);

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index', ['status' => 'expired']))
        ->assertOk()
        ->assertSee('ENT-FILTER-EXPIRED')
        ->assertDontSee('ENT-FILTER-REVOKED')
        ->assertDontSee('ENT-FILTER-ACTIVE');
});

test('platform entitlement ledger search matches the workspace, module, reference, reason and administrator', function (): void {
    $admin = platformEntitlementLedgerAdmin();
    $actor = User::factory()->create(['name' => 'Ledger Operator']);
    $tenant = platformEntitlementLedgerTenant('Searchable Dental Workspace');

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'inventory',
        ModuleEntitlementSource::AdminGrant,
        ModuleEntitlementStatus::Active,
        [
            'reference' => 'ENT-SEARCH-001',
            'reason' => 'Customer success approved temporary inventory access.',
        ],
    );

    foreach (['ENT-SEARCH-001', 'Searchable Dental Workspace', 'inventory', 'Customer success', 'Ledger Operator'] as $term) {
        $this->actingAs($admin)
            ->get(route('admin.entitlements.index', ['search' => $term]))
            ->assertOk()
            ->assertSee('ENT-SEARCH-001')
            ->assertViewHas('entitlements', fn ($records): bool => $records->total() === 1);
    }
});

test('platform entitlement ledger requires workspace module visibility permission', function (): void {
    $viewer = platformEntitlementLedgerAdmin('viewer');

    $this->actingAs($viewer)
        ->get(route('admin.entitlements.index'))
        ->assertForbidden();
});
