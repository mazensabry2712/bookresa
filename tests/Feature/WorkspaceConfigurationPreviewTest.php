<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Business\Actions\CreateBusiness;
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
function workspaceConfigurationPreviewTenant(string $name): array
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
        'name_ar' => 'مساحة معاينة التسعير',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$owner, $tenant];
}

function workspaceConfigurationPreviewBase(BusinessType $businessType, int $amountMinor = 50000): BusinessTypePrice
{
    return BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'amount_minor' => $amountMinor,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);
}

function workspaceConfigurationPreviewOptionalPaid(Module $module, BusinessType $businessType): void
{
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::IncludedOnly,
        'business_type_restricted' => true,
    ])->save();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $module->getKey(),
        'availability' => BusinessTypeModuleAvailability::OptionalPaid,
        'display_order' => 10,
    ]);
}

test('workspace owner can preview mandatory base and optional add-ons using server pricing without creating billing records', function (): void {
    [$owner, $tenant] = workspaceConfigurationPreviewTenant('Workspace Price Preview');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    workspaceConfigurationPreviewBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    workspaceConfigurationPreviewOptionalPaid($inventory, $businessType);

    ModulePrice::query()->create([
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'amount_minor' => 10000,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);
    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('business.modules.configuration.preview', ['tenant' => $tenant->slug]), [
            'module_ids' => [$inventory->getKey()],
            'currency' => 'EGP',
            'billing_period' => PlanBillingPeriod::Monthly->value,
        ])
        ->assertRedirect()
        ->assertSessionHas('workspace_configuration_preview.quote.base_price.amount_minor', 50000)
        ->assertSessionHas('workspace_configuration_preview.quote.addon_total_minor', 10000)
        ->assertSessionHas('workspace_configuration_preview.quote.regular_total_minor', 60000)
        ->assertSessionHas('workspace_configuration_preview.quote.final_total_minor', 60000);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get($url)
        ->assertOk()
        ->assertSee(__('app.module_ui.configuration_preview_title'))
        ->assertSee(__('app.module_ui.configuration_preview_read_only'))
        ->assertSee('600.00');

    expect(DB::table('workspace_feature_billing_accounts')->where('tenant_id', $tenant->getKey())->count())->toBe(0)
        ->and(DB::table('workspace_feature_selections')->where('tenant_id', $tenant->getKey())->count())->toBe(0)
        ->and(DB::table('workspace_feature_invoices')->where('tenant_id', $tenant->getKey())->count())->toBe(0)
        ->and(TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $inventory->getKey())
            ->where('source', ModuleEntitlementSource::PaidAddon->value)
            ->count())->toBe(0);
});

test('workspace quote preview refuses to invent an industry base price when none is configured', function (): void {
    [$owner, $tenant] = workspaceConfigurationPreviewTenant('Missing Base Price Preview');
    $url = route('business.modules.index', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->from($url)
        ->post(route('business.modules.configuration.preview', ['tenant' => $tenant->slug]), [
            'currency' => 'EGP',
            'billing_period' => PlanBillingPeriod::Monthly->value,
        ])
        ->assertRedirect($url)
        ->assertSessionHasErrors('business_type');

    expect(DB::table('workspace_feature_invoices')->where('tenant_id', $tenant->getKey())->count())->toBe(0);
});

test('workspace quote preview rejects a module that is not available for the selected industry', function (): void {
    [$owner, $tenant] = workspaceConfigurationPreviewTenant('Unavailable Module Preview');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    workspaceConfigurationPreviewBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $inventory->getKey(),
        'availability' => BusinessTypeModuleAvailability::Unavailable,
    ]);

    $url = route('business.modules.index', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->from($url)
        ->post(route('business.modules.configuration.preview', ['tenant' => $tenant->slug]), [
            'module_ids' => [$inventory->getKey()],
            'currency' => 'EGP',
            'billing_period' => PlanBillingPeriod::Monthly->value,
        ])
        ->assertRedirect($url)
        ->assertSessionHasErrors('modules');

    expect(DB::table('workspace_feature_invoices')->where('tenant_id', $tenant->getKey())->count())->toBe(0);
});
