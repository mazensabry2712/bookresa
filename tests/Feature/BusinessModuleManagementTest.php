<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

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
function premiumBusinessModuleWorkspace(string $name = 'Modules Workspace'): array
{
    $owner = User::factory()->create([
        'name' => $name.' Owner',
    ]);

    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $type, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => 'مساحة الوحدات',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$owner, $tenant];
}

/**
 * @param  array<int, Module>  $modules
 */
function premiumBusinessModuleSubscription(Tenant $tenant, array $modules): Subscription
{
    $plan = Plan::query()->create([
        'name' => ['en' => 'Business Plus', 'ar' => 'بيزنس بلس'],
        'description' => ['en' => 'Optional business modules'],
        'price_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 500,
        'additional_customer_price_minor' => 0,
        'trial_days' => 0,
        'is_active' => true,
    ]);

    $plan->modules()->sync(collect($modules)->pluck('id')->all());

    app(CurrentTenant::class)->set($tenant);

    $snapshotModules = collect($modules)->map(static fn (Module $module): array => [
        'key' => $module->key,
        'settings' => [],
    ])->all();

    $subscription = app(CreateSubscription::class)->handle($plan, CarbonImmutable::now());

    $subscription->forceFill([
        'payment_status' => PaymentStatus::Paid,
        'end_at' => CarbonImmutable::now()->addMonth(),
        'pricing_snapshot' => ['modules' => $snapshotModules],
    ])->save();

    return $subscription;
}

test('workspace modules page shows core modules and every optional module when no plan is active', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace();

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertSeeText(__('app.module_ui.modules'))
        ->assertSeeText(__('app.module_ui.core'))
        ->assertSeeText(__('app.module_ui.add_ons'))
        ->assertSeeText(__('app.module_ui.no_subscription'))
        ->assertSeeText('Payments')
        ->assertSeeText('Invoices')
        ->assertSeeText('Inventory')
        ->assertSeeText('Branches')
        ->assertSeeText(__('app.module_ui.not_in_plan'))
        ->assertSee('data-bookresa-modules-page', false)
        ->assertSee('sm:grid-cols-2', false)
        ->assertSee('xl:grid-cols-3', false);
});

test('workspace page keeps locked add-ons visible beside included add-ons and saves the selected modules', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Mixed Modules Workspace');

    $payments = Module::query()->where('key', 'payments')->firstOrFail();
    $invoices = Module::query()->where('key', 'invoices')->firstOrFail();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    premiumBusinessModuleSubscription($tenant, [$payments]);

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertSeeText('Payments')
        ->assertSeeText('Invoices')
        ->assertSeeText('Inventory')
        ->assertSeeText(__('app.module_ui.included_in_plan'))
        ->assertSeeText(__('app.module_ui.not_in_plan'))
        ->assertSee('data-bookresa-modules-form', false)
        ->assertSee('data-bookresa-modules-reset', false);

    $updateUrl = route('business.modules.update', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($url)
        ->put($updateUrl, [
            'module_ids' => [$payments->id],
        ])
        ->assertRedirect($url)
        ->assertSessionHas('status', __('app.module_ui.updated'));

    $paymentRow = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $payments->id)
        ->firstOrFail();

    $invoiceRow = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $invoices->id)
        ->firstOrFail();

    $inventoryRow = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $inventory->id)
        ->firstOrFail();

    expect((bool) $paymentRow->enabled)->toBeTrue()
        ->and((bool) $invoiceRow->enabled)->toBeFalse()
        ->and((bool) $inventoryRow->enabled)->toBeFalse();
});

test('workspace modules update rejects add-ons outside the active plan without changing saved settings', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Restricted Modules Workspace');

    $payments = Module::query()->where('key', 'payments')->firstOrFail();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    premiumBusinessModuleSubscription($tenant, [$payments]);

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);
    $updateUrl = route('business.modules.update', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($url)
        ->followingRedirects()
        ->put($updateUrl, [
            'module_ids' => [$payments->id, $inventory->id],
        ])
        ->assertOk()
        ->assertSeeText(__('app.module_ui.validation_title'))
        ->assertSeeText(__('app.module_ui.unavailable_selection'));

    expect(
        TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('module_id', $payments->id)
            ->exists()
    )->toBeFalse();
});

test('workspace module update always keeps core modules enabled when optional selections are empty', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Core Modules Workspace');

    $url = route('business.modules.update', ['tenant' => $tenant->slug]);

    $indexUrl = route('business.modules.index', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($indexUrl)
        ->put($url, [
            'module_ids' => [],
        ])
        ->assertRedirect($indexUrl)
        ->assertSessionHasNoErrors();

    $coreModuleIds = Module::query()
        ->where('is_active', true)
        ->where('is_core', true)
        ->pluck('id');

    expect(
        TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereIn('module_id', $coreModuleIds)
            ->where('enabled', true)
            ->count()
    )->toBe($coreModuleIds->count());
});

test('workspace can activate an eligible free catalog module and manage it beside plan modules', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Free Catalog Workspace');

    $payments = Module::query()->where('key', 'payments')->firstOrFail();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    premiumBusinessModuleSubscription($tenant, [$payments]);

    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::Free,
        'business_type_restricted' => false,
    ])->save();

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);
    $activateUrl = route('business.modules.free.activate', [
        'tenant' => $tenant->slug,
        'module' => $inventory,
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertSeeText(__('app.module_ui.free_catalog_title'))
        ->assertSeeText(__('app.module_ui.activate_free'))
        ->assertSeeText('Inventory');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($url)
        ->post($activateUrl)
        ->assertRedirect($url)
        ->assertSessionHas('status', __('app.module_ui.free_activated'));

    $entitlement = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $inventory->id)
        ->where('source', ModuleEntitlementSource::FreeCatalog->value)
        ->firstOrFail();

    expect($entitlement->status->value)->toBe('active');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertSeeText(__('app.module_ui.free_active'))
        ->assertSeeText(__('app.module_ui.included_in_plan'));

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($url)
        ->put(route('business.modules.update', ['tenant' => $tenant->slug]), [
            'module_ids' => [$payments->id, $inventory->id],
        ])
        ->assertRedirect($url)
        ->assertSessionHasNoErrors();

    $enabledRows = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->whereIn('module_id', [$payments->id, $inventory->id])
        ->where('enabled', true)
        ->count();

    expect($enabledRows)->toBe(2)
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $inventory))->toBeTrue();
});


test('workspace owner selects a paid feature for consolidated invoicing instead of creating a one-off purchase', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Feature Catalog Selection Workspace');

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    $price = ModulePrice::query()->create([
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 25000,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);
    $selectUrl = route('business.modules.features.select', [
        'tenant' => $tenant->slug,
        'module' => $inventory,
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($url)
        ->post($selectUrl, ['module_price_id' => $price->getKey()])
        ->assertRedirect($url)
        ->assertSessionHas('status', __('app.module_ui.feature_selected'));

    $selection = WorkspaceFeatureSelection::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $inventory->getKey())
        ->firstOrFail();

    expect($selection->status)->toBe(WorkspaceFeatureSelectionStatus::PendingInvoice)
        ->and($selection->amount_minor)->toBe(25000)
        ->and($selection->currency)->toBe('EGP')
        ->and(data_get($selection->price_snapshot, 'billing_model'))->toBe('consolidated_workspace_invoice')
        ->and(WorkspaceFeatureSelection::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->count())->toBe(1)
        ->and(DB::table('module_purchases')->where('tenant_id', $tenant->getKey())->count())->toBe(0)
        ->and(DB::table('payments')->where('tenant_id', $tenant->getKey())->count())->toBe(0);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertSeeText(__('app.module_ui.feature_catalog_title'))
        ->assertSeeText(__('app.module_ui.feature_pending_invoice'))
        ->assertDontSee(route('business.modules.purchases.store', ['tenant' => $tenant->slug, 'module' => $inventory]), false);
});

test('workspace cannot activate a free module restricted to another business type', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Ineligible Free Module Workspace');

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $salon = BusinessType::query()->where('slug', 'beauty-salon')->firstOrFail();

    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::Free,
        'business_type_restricted' => true,
    ])->save();
    $inventory->businessTypes()->sync([$salon->id]);

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);
    $activateUrl = route('business.modules.free.activate', [
        'tenant' => $tenant->slug,
        'module' => $inventory,
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertDontSeeText('Inventory');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($url)
        ->post($activateUrl)
        ->assertRedirect($url)
        ->assertSessionHasErrors();

    expect(
        TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('module_id', $inventory->id)
            ->exists(),
    )->toBeFalse();
});
