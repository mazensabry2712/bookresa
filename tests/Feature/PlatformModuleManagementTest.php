<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureInvoiceLine;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Billing\Services\GenerateWorkspaceFeatureInvoice;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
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

function platformModulesAdmin(): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    return $user;
}

function platformModulesTenant(User $owner, string $name): Tenant
{
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    return app(CreateBusiness::class)->handle($owner, $type, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => $name,
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);
}

function platformModulesSubscription(Tenant $tenant, Module $module): Subscription
{
    app(CurrentTenant::class)->set($tenant);

    $plan = Plan::query()->create([
        'name' => ['en' => 'Module Plan', 'ar' => 'خطة الوحدات'],
        'description' => ['en' => 'Module plan'],
        'price_minor' => 10000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 10,
        'additional_customer_price_minor' => 1000,
        'trial_days' => 14,
        'is_active' => true,
    ]);
    $plan->modules()->sync([$module->id]);

    $subscription = app(CreateSubscription::class)->handle($plan);

    app(CurrentTenant::class)->clear();

    return $subscription;
}

test('non platform admin cannot access workspace module management', function (): void {
    $user = User::factory()->create();
    $owner = User::factory()->create();
    $tenant = platformModulesTenant($owner, 'Module Clinic');

    $this->actingAs($user)
        ->get(route('admin.businesses.modules.index', $tenant))
        ->assertForbidden();
});

test('platform admin can view workspace modules', function (): void {
    $admin = platformModulesAdmin();
    $owner = User::factory()->create();
    $tenant = platformModulesTenant($owner, 'Module Clinic');

    $this->actingAs($admin)
        ->get(route('admin.businesses.modules.index', $tenant))
        ->assertOk()
        ->assertSee('Module Clinic')
        ->assertSee('Appointments')
        ->assertSee('Payments')
        ->assertSee(__('app.platform_module_ui.not_entitled'));
});

test('platform admin can view the global module catalog with accurate enabled workspace counts', function (): void {
    $admin = platformModulesAdmin();
    $appointments = Module::query()->where('key', 'appointments')->firstOrFail();
    $enabledTenant = platformModulesTenant(User::factory()->create(), 'Enabled Module Clinic');
    $disabledTenant = platformModulesTenant(User::factory()->create(), 'Disabled Module Clinic');

    IlluminateSupportFacadesDB::table('tenant_modules')->updateOrInsert(
        [
            'tenant_id' => $enabledTenant->getKey(),
            'module_id' => $appointments->getKey(),
        ],
        [
            'enabled' => true,
            'settings' => json_encode([], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    );

    IlluminateSupportFacadesDB::table('tenant_modules')->updateOrInsert(
        [
            'tenant_id' => $disabledTenant->getKey(),
            'module_id' => $appointments->getKey(),
        ],
        [
            'enabled' => false,
            'settings' => json_encode([], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    );

    $this->actingAs($admin)
        ->get(route('admin.modules.index'))
        ->assertOk()
        ->assertViewHas('modules', function ($modules) use ($appointments): bool {
            $catalogModule = $modules->firstWhere('id', $appointments->getKey());

            return $catalogModule !== null
                && (int) $catalogModule->enabled_tenants_count === 1;
        });
});

test('platform admin can update core and entitled optional modules', function (): void {
    $admin = platformModulesAdmin();
    $owner = User::factory()->create();
    $tenant = platformModulesTenant($owner, 'Module Clinic');
    $appointments = Module::query()->where('key', 'appointments')->firstOrFail();
    $payments = Module::query()->where('key', 'payments')->firstOrFail();

    platformModulesSubscription($tenant, $payments);

    $this->actingAs($admin)
        ->put(route('admin.businesses.modules.update', $tenant), [
            'module_ids' => [$appointments->id, $payments->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'Workspace modules updated successfully.');

    expect(TenantModule::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', $appointments->id)->value('enabled'))->toBeTrue()
        ->and(TenantModule::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', $payments->id)->value('enabled'))->toBeTrue();

    $this->actingAs($admin)
        ->put(route('admin.businesses.modules.update', $tenant), [
            'module_ids' => [],
        ])
        ->assertRedirect();

    expect(TenantModule::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', $appointments->id)->value('enabled'))->toBeFalse()
        ->and(TenantModule::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', $payments->id)->value('enabled'))->toBeFalse();
});

test('platform admin cannot enable optional module outside subscription entitlement', function (): void {
    $admin = platformModulesAdmin();
    $owner = User::factory()->create();
    $tenant = platformModulesTenant($owner, 'Module Clinic');
    $payments = Module::query()->where('key', 'payments')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.businesses.modules.update', $tenant), [
            'module_ids' => [$payments->id],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('module_ids');

    expect(TenantModule::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', $payments->id)->exists())->toBeFalse();
});

test('platform admin can grant and revoke a timed administrative module entitlement', function (): void {
    $admin = platformModulesAdmin();
    $tenant = platformModulesTenant(User::factory()->create(), 'Admin Grant Clinic');
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill(['pricing_mode' => ModulePricingMode::AdminOnly])->save();

    $this->actingAs($admin)
        ->post(route('admin.businesses.modules.grants.store', $tenant), [
            'module_id' => $inventory->id,
            'reason' => 'Temporary pilot access approved by support.',
            'starts_at' => now()->subMinutes(5)->format('Y-m-d\\TH:i'),
            'ends_at' => now()->addDays(14)->format('Y-m-d\\TH:i'),
        ])
        ->assertRedirect()
        ->assertSessionHas('status', __('app.platform_module_ui.grant_created'));

    $grant = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $inventory->id)
        ->where('source', ModuleEntitlementSource::AdminGrant->value)
        ->firstOrFail();

    expect($grant->status)->toBe(ModuleEntitlementStatus::Active)
        ->and($grant->created_by_user_id)->toBe($admin->id)
        ->and($grant->reason)->toBe('Temporary pilot access approved by support.')
        ->and($grant->ends_at)->not->toBeNull()
        ->and(TenantModule::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', $inventory->id)->value('enabled'))->toBeTrue()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $inventory->fresh()))->toBeTrue();

    $this->actingAs($admin)
        ->put(route('admin.businesses.modules.update', $tenant), ['module_ids' => [$inventory->id]])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->get(route('admin.businesses.modules.index', $tenant))
        ->assertOk()
        ->assertSee(__('app.platform_module_ui.admin_grant'))
        ->assertSee('Temporary pilot access approved by support.');

    $this->actingAs($admin)
        ->delete(route('admin.businesses.modules.grants.destroy', [
            'tenant' => $tenant,
            'entitlement' => $grant->id,
        ]), ['reason' => 'The approved pilot period has ended.'])
        ->assertRedirect()
        ->assertSessionHas('status', __('app.platform_module_ui.grant_revoked'));

    $grant->refresh();

    expect($grant->status)->toBe(ModuleEntitlementStatus::Revoked)
        ->and($grant->revoked_by_user_id)->toBe($admin->id)
        ->and(data_get($grant->metadata, 'revocation_reason'))->toBe('The approved pilot period has ended.')
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $inventory->fresh()))->toBeFalse();
});

test('platform admin can grant a feature to a different business type without charging the workspace', function (): void {
    $admin = platformModulesAdmin();
    $tenant = platformModulesTenant(User::factory()->create(), 'Restricted Grant Clinic');
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $salon = BusinessType::query()->where('slug', 'beauty-salon')->firstOrFail();

    $inventory->forceFill([
        'business_type_restricted' => true,
        'pricing_mode' => ModulePricingMode::Paid,
    ])->save();
    $inventory->businessTypes()->sync([$salon->id]);

    $this->actingAs($admin)
        ->from(route('admin.businesses.modules.index', $tenant))
        ->post(route('admin.businesses.modules.grants.store', $tenant), [
            'module_id' => $inventory->id,
            'reason' => 'Complimentary feature access approved for this clinic.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', __('app.platform_module_ui.grant_created'));

    $grant = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $inventory->id)
        ->where('source', ModuleEntitlementSource::AdminGrant->value)
        ->firstOrFail();

    expect($grant->status)->toBe(ModuleEntitlementStatus::Active)
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $inventory->fresh()))->toBeTrue()
        ->and(TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('module_id', $inventory->id)
            ->value('enabled'))->toBeTrue();

    $this->actingAs($admin)
        ->get(route('admin.businesses.modules.index', $tenant))
        ->assertOk()
        ->assertSee('Complimentary feature access approved for this clinic.');
});

test('a free administrative grant stops future renewal but preserves an already issued invoice', function (): void {
    $admin = platformModulesAdmin();
    $tenant = platformModulesTenant(User::factory()->create(), 'Grant Stops Feature Renewal');
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $price = ModulePrice::query()->create([
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 25000,
        'is_active' => true,
        'starts_at' => $now->subMonth(),
    ]);

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'billing_anchor_at' => $now,
        'current_period_start' => $now->subMonth(),
        'current_period_end' => $now,
        'next_invoice_at' => $now,
    ]));

    $selection = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureSelection::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'module_id' => $inventory->getKey(),
        'module_price_id' => $price->getKey(),
        'reference' => 'WFS-ADMIN-GRANT-OPEN-INVOICE',
        'status' => WorkspaceFeatureSelectionStatus::PendingInvoice,
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => [
                'id' => (int) $inventory->getKey(),
                'key' => $inventory->key,
                'name' => $inventory->name,
            ],
            'price' => [
                'id' => (int) $price->getKey(),
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'billing_model' => 'consolidated_workspace_invoice',
        ],
        'selected_at' => $now->subDay(),
        'next_invoice_at' => $now,
    ]));

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, $now);

    expect($invoice)->toBeInstanceOf(WorkspaceFeatureInvoice::class)
        ->and($invoice->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
        ->and($invoice->lines)->toHaveCount(1);

    $this->actingAs($admin)
        ->post(route('admin.businesses.modules.grants.store', $tenant), [
            'module_id' => $inventory->id,
            'reason' => 'Complimentary feature access approved by platform support.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', __('app.platform_module_ui.grant_created'));

    $grant = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $inventory->getKey())
        ->where('source', ModuleEntitlementSource::AdminGrant->value)
        ->firstOrFail();

    expect($grant->status)->toBe(ModuleEntitlementStatus::Active)
        ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd)
        ->and($selection->fresh()->cancel_at_period_end)->toBeTrue()
        ->and($selection->fresh()->current_period_end->equalTo($invoice->period_end))->toBeTrue()
        ->and($account->fresh()->next_invoice_at)->toBeNull()
        ->and($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
        ->and(WorkspaceFeatureInvoiceLine::withoutGlobalScopes()->where('invoice_id', $invoice->getKey())->count())->toBe(1)
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $inventory->fresh()))->toBeTrue();
});

test('a free administrative grant immediately cancels a selected feature that has not been invoiced', function (): void {
    $admin = platformModulesAdmin();
    $tenant = platformModulesTenant(User::factory()->create(), 'Grant Stops Pending Feature');
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $price = ModulePrice::query()->create([
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 25000,
        'is_active' => true,
        'starts_at' => $now->subMonth(),
    ]);

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'billing_anchor_at' => $now,
        'current_period_start' => $now,
        'current_period_end' => $now,
        'next_invoice_at' => $now,
    ]));

    $selection = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureSelection::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'module_id' => $inventory->getKey(),
        'module_price_id' => $price->getKey(),
        'reference' => 'WFS-ADMIN-GRANT-PENDING',
        'status' => WorkspaceFeatureSelectionStatus::PendingInvoice,
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => [
                'id' => (int) $inventory->getKey(),
                'key' => $inventory->key,
                'name' => $inventory->name,
            ],
            'price' => [
                'id' => (int) $price->getKey(),
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'billing_model' => 'consolidated_workspace_invoice',
        ],
        'selected_at' => $now,
        'next_invoice_at' => $now,
    ]));

    $this->actingAs($admin)
        ->post(route('admin.businesses.modules.grants.store', $tenant), [
            'module_id' => $inventory->id,
            'reason' => 'Complimentary feature access approved by platform support.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', __('app.platform_module_ui.grant_created'));

    expect($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::Cancelled)
        ->and($selection->fresh()->cancel_at_period_end)->toBeFalse()
        ->and($selection->fresh()->cancelled_at)->not->toBeNull()
        ->and($account->fresh()->next_invoice_at)->toBeNull()
        ->and(WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())->count())->toBe(0)
        ->and(TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $inventory->getKey())
            ->where('source', ModuleEntitlementSource::AdminGrant->value)
            ->exists())->toBeTrue();
});

test('platform admin cannot revoke an administrative grant belonging to another workspace', function (): void {
    $admin = platformModulesAdmin();
    $tenant = platformModulesTenant(User::factory()->create(), 'Original Grant Clinic');
    $otherTenant = platformModulesTenant(User::factory()->create(), 'Other Grant Clinic');
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    $grant = app(ModuleEntitlementService::class)->grantAdminAccess(
        $tenant,
        $inventory,
        $admin,
        'Approved temporary access for the original workspace.',
    );

    $this->actingAs($admin)
        ->delete(route('admin.businesses.modules.grants.destroy', [
            'tenant' => $otherTenant,
            'entitlement' => $grant->id,
        ]), ['reason' => 'Attempted cross-workspace revocation.'])
        ->assertNotFound();

    expect($grant->fresh()->status)->toBe(ModuleEntitlementStatus::Active);
});
