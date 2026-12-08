<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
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

test('workspace modules page explains the individual feature catalog when no optional feature is configured', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace();
    $url = route('business.modules.index', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertSeeText(__('app.module_ui.feature_billing_nav'))
        ->assertSeeText(__('app.module_ui.core'))
        ->assertSeeText(__('app.module_ui.feature_catalog_title'))
        ->assertSeeText(__('app.module_ui.feature_catalog_empty_title'))
        ->assertSee('data-bookresa-modules-page', false)
        ->assertDontSee(__('app.module_ui.no_subscription'))
        ->assertDontSee(__('app.module_ui.not_in_plan'))
        ->assertDontSee('data-bookresa-modules-form', false);
});

test('legacy standalone module purchase route redirects without creating a separate purchase or payment', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Legacy Module Purchase Guard');
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    $price = ModulePrice::query()->create([
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'amount_minor' => 25000,
        'is_active' => true,
        'starts_at' => now()->subDay(),
    ]);

    $featuresUrl = route('business.modules.index', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->from($featuresUrl)
        ->post(route('business.modules.purchases.store', [
            'tenant' => $tenant->slug,
            'module' => $inventory,
        ]), [
            'module_price_id' => $price->getKey(),
        ])
        ->assertRedirect($featuresUrl)
        ->assertSessionHas('status', __('app.module_ui.plans_replaced_by_features'));

    expect(ModulePurchase::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $inventory->getKey())
        ->exists())->toBeFalse();
    expect(Payment::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->exists())->toBeFalse();
});

test('legacy bulk module updates redirect without changing saved access records', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Retained Module Access Workspace');
    $payments = Module::query()->where('key', 'payments')->firstOrFail();
    premiumBusinessModuleSubscription($tenant, [$payments]);

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);
    $before = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $payments->id)
        ->value('enabled');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertSeeText(__('app.module_ui.feature_billing_nav'))
        ->assertSeeText(__('app.module_ui.retained_feature_access_title'))
        ->assertSeeText('Payments')
        ->assertDontSee('data-bookresa-modules-form', false)
        ->assertDontSee(__('app.module_ui.not_in_plan'));

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($url)
        ->put(route('business.modules.update', ['tenant' => $tenant->slug]), [
            'module_ids' => [$payments->id],
        ])
        ->assertRedirect($url)
        ->assertSessionHas('status', __('app.module_ui.plans_replaced_by_features'));

    expect(TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $payments->id)
        ->value('enabled'))->toBe($before);
});

test('legacy optional module writes cannot mutate workspace access', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Legacy Module Write Guard');
    $payments = Module::query()->where('key', 'payments')->firstOrFail();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    premiumBusinessModuleSubscription($tenant, [$payments]);

    $before = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->orderBy('module_id')
        ->get(['module_id', 'enabled'])
        ->map(static fn ($row): array => [(int) $row->module_id, (bool) $row->enabled])
        ->all();

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);
    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($url)
        ->put(route('business.modules.update', ['tenant' => $tenant->slug]), [
            'module_ids' => [$payments->id, $inventory->id],
        ])
        ->assertRedirect($url)
        ->assertSessionHas('status', __('app.module_ui.plans_replaced_by_features'));

    $after = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->orderBy('module_id')
        ->get(['module_id', 'enabled'])
        ->map(static fn ($row): array => [(int) $row->module_id, (bool) $row->enabled])
        ->all();

    expect($after)->toBe($before);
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

test('workspace can activate an eligible free catalog feature and it becomes immediately available', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Free Catalog Workspace');
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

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

    expect($entitlement->status->value)->toBe('active')
        ->and(TenantModule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('module_id', $inventory->id)
            ->value('enabled'))->toBeTrue()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $inventory))->toBeTrue();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($url)
        ->assertOk()
        ->assertSeeText(__('app.module_ui.free_active'))
        ->assertSeeText(__('app.module_ui.free_catalog_title'))
        ->assertDontSee('data-bookresa-modules-form', false);
});


test('workspace owner sees and selects the effective industry-specific module price', function (): void {
    [$owner, $tenant] = premiumBusinessModuleWorkspace('Industry Module Price Workspace');

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::IncludedOnly,
        'business_type_restricted' => true,
    ])->save();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $tenant->business_type_id,
        'module_id' => $inventory->getKey(),
        'availability' => BusinessTypeModuleAvailability::OptionalPaid,
    ]);

    ModulePrice::query()->create([
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 10000,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $industryPrice = BusinessTypeModulePrice::query()->create([
        'business_type_id' => $tenant->business_type_id,
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 7500,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);
    $selectUrl = route('business.modules.features.select', [
        'tenant' => $tenant->slug,
        'module' => $inventory,
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get($url)
        ->assertOk()
        ->assertSee('75.00')
        ->assertDontSee('100.00')
        ->assertSee(__('app.module_ui.industry_price_badge'));

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->from($url)
        ->post($selectUrl, [
            'price_selection' => 'industry_override:'.$industryPrice->getKey(),
        ])
        ->assertRedirect($url)
        ->assertSessionHas('status', __('app.module_ui.feature_selected'));

    $selection = WorkspaceFeatureSelection::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $inventory->getKey())
        ->firstOrFail();

    expect($selection->module_price_id)->toBeNull()
        ->and($selection->business_type_module_price_id)->toBe($industryPrice->getKey())
        ->and($selection->amount_minor)->toBe(7500)
        ->and(data_get($selection->price_snapshot, 'price.source'))->toBe('industry_override');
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
