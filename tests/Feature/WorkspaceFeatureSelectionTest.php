<?php

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\GenerateWorkspaceFeatureInvoice;
use App\Domain\Billing\Services\WorkspaceFeatureSelectionService;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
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
function workspaceFeatureSelectionTestTenant(string $name): array
{
    $owner = User::factory()->create(['name' => $name.' Owner']);
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => 'مساحة اختيار المزايا',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$owner, $tenant];
}

function workspaceFeatureSelectionTestPrice(Module $module, int $amount = 25000): ModulePrice
{
    return ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => $amount,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);
}

test('industry-specific paid price can be selected and its source survives the consolidated invoice snapshot', function (): void {
    [$owner, $tenant] = workspaceFeatureSelectionTestTenant('Industry Override Feature Selection');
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

    $globalPrice = workspaceFeatureSelectionTestPrice($module, 10000);

    $industryPrice = BusinessTypeModulePrice::query()->create([
        'business_type_id' => $tenant->business_type_id,
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 7500,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $now = CarbonImmutable::now('UTC');
    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'billing_anchor_at' => $now,
        'current_period_start' => $now,
        'current_period_end' => $now,
        'next_invoice_at' => $now,
    ]));

    $selection = app(CurrentTenant::class)->run($tenant, fn () => app(WorkspaceFeatureSelectionService::class)->select(
        $tenant,
        $module,
        $industryPrice,
        $owner,
    ));

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account->fresh(), $now);
    $line = app(CurrentTenant::class)->run(
        $tenant,
        fn () => $invoice?->lines()->firstOrFail(),
    );

    expect($selection->module_price_id)->toBeNull()
        ->and($selection->business_type_module_price_id)->toBe($industryPrice->getKey())
        ->and($selection->amount_minor)->toBe(7500)
        ->and(data_get($selection->price_snapshot, 'price.source'))->toBe('industry_override')
        ->and($invoice)->not->toBeNull()
        ->and($invoice->total_minor)->toBe(7500)
        ->and($line)->not->toBeNull()
        ->and(data_get($line->price_snapshot, 'price.source'))->toBe('industry_override')
        ->and(data_get($line->price_snapshot, 'price.id'))->toBe($industryPrice->getKey())
        ->and($globalPrice->amount_minor)->toBe(10000);
});

test('legacy checkout refuses a global price when an active industry override is configured', function (): void {
    [$owner, $tenant] = workspaceFeatureSelectionTestTenant('Industry Override Checkout Guard');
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

    $globalPrice = workspaceFeatureSelectionTestPrice($module, 10000);

    BusinessTypeModulePrice::query()->create([
        'business_type_id' => $tenant->business_type_id,
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 7500,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    expect(fn () => app(CurrentTenant::class)->run($tenant, fn () => app(WorkspaceFeatureSelectionService::class)->select(
        $tenant,
        $module,
        $globalPrice,
        $owner,
    )))->toThrow(ValidationException::class);

    expect(WorkspaceFeatureSelection::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->count())->toBe(0)
        ->and(TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $module->getKey())
            ->where('source', ModuleEntitlementSource::TrialAddon->value)
            ->count())->toBe(0);
});

test('industry optional paid rule can select a module despite its legacy global included-only mode', function (): void {
    [$owner, $tenant] = workspaceFeatureSelectionTestTenant('Industry Optional Paid Selection');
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

    $price = workspaceFeatureSelectionTestPrice($module, 18000);

    $selection = app(CurrentTenant::class)->run($tenant, fn () => app(WorkspaceFeatureSelectionService::class)->select(
        $tenant,
        $module,
        $price,
        $owner,
    ));

    expect($selection->amount_minor)->toBe(18000)
        ->and($selection->price_snapshot['billing_model'])->toBe('consolidated_workspace_invoice')
        ->and($selection->status)->toBe(WorkspaceFeatureSelectionStatus::PendingInvoice)
        ->and(app(ModuleEntitlementService::class)->availabilityForTenant($tenant, $module))
        ->toBe(BusinessTypeModuleAvailability::OptionalPaid)
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module))->toBeFalse();
});

test('paid feature selected during trial stays locked unless the industry explicitly enables trial access', function (): void {
    [$owner, $tenant] = workspaceFeatureSelectionTestTenant('Feature Selection Trial Locked');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill(['pricing_mode' => ModulePricingMode::Paid])->save();
    BusinessTypeModuleRule::query()->updateOrCreate(
        [
            'business_type_id' => $tenant->business_type_id,
            'module_id' => $module->getKey(),
        ],
        [
            'availability' => BusinessTypeModuleAvailability::OptionalPaid,
            'trial_access_enabled' => false,
        ],
    );

    $price = workspaceFeatureSelectionTestPrice($module, 25000);
    $trialEndsAt = CarbonImmutable::now('UTC')->addDays(10)->startOfSecond();

    app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Trialing,
        'trial_ends_at' => $trialEndsAt,
        'billing_anchor_at' => $trialEndsAt,
        'current_period_start' => CarbonImmutable::now('UTC')->subDays(4),
        'current_period_end' => $trialEndsAt,
        'next_invoice_at' => $trialEndsAt,
    ]));

    $selection = app(CurrentTenant::class)->run($tenant, fn () => app(WorkspaceFeatureSelectionService::class)->select(
        $tenant,
        $module,
        $price,
        $owner,
    ));

    expect($selection->status)->toBe(WorkspaceFeatureSelectionStatus::PendingInvoice)
        ->and($selection->next_invoice_at->equalTo($trialEndsAt))->toBeTrue()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module))->toBeFalse()
        ->and(TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $module->getKey())
            ->where('source', ModuleEntitlementSource::TrialAddon->value)
            ->exists())->toBeFalse();
});

test('selecting a paid feature during trial creates temporary access and captures its price', function (): void {
    [$owner, $tenant] = workspaceFeatureSelectionTestTenant('Feature Selection Trial');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill(['pricing_mode' => ModulePricingMode::Paid])->save();
    BusinessTypeModuleRule::query()->updateOrCreate(
        [
            'business_type_id' => $tenant->business_type_id,
            'module_id' => $module->getKey(),
        ],
        [
            'availability' => BusinessTypeModuleAvailability::OptionalPaid,
            'trial_access_enabled' => true,
        ],
    );
    $price = workspaceFeatureSelectionTestPrice($module, 25000);
    $trialEndsAt = CarbonImmutable::now('UTC')->addDays(10)->startOfSecond();

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Trialing,
        'trial_ends_at' => $trialEndsAt,
        'billing_anchor_at' => $trialEndsAt,
        'current_period_start' => CarbonImmutable::now('UTC')->subDays(4),
        'current_period_end' => $trialEndsAt,
        'next_invoice_at' => $trialEndsAt,
    ]));

    $selection = app(CurrentTenant::class)->run($tenant, fn () => app(WorkspaceFeatureSelectionService::class)->select(
        $tenant,
        $module,
        $price,
        $owner,
    ));

    $entitlement = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $module->getKey())
        ->where('source', ModuleEntitlementSource::TrialAddon->value)
        ->firstOrFail();

    expect($selection->status)->toBe(WorkspaceFeatureSelectionStatus::Active)
        ->and($selection->amount_minor)->toBe(25000)
        ->and($selection->currency)->toBe('EGP')
        ->and($selection->price_snapshot['price']['amount_minor'])->toBe(25000)
        ->and($selection->next_invoice_at->equalTo($trialEndsAt))->toBeTrue()
        ->and($entitlement->ends_at->equalTo($trialEndsAt))->toBeTrue()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module))->toBeTrue()
        ->and(WorkspaceFeatureSelection::withoutGlobalScopes()->where('billing_account_id', $account->getKey())->count())->toBe(1);
});

test('reselecting the same active feature is idempotent and does not create another charge selection', function (): void {
    [$owner, $tenant] = workspaceFeatureSelectionTestTenant('Feature Selection Idempotency');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill(['pricing_mode' => ModulePricingMode::Paid])->save();
    BusinessTypeModuleRule::query()->updateOrCreate(
        [
            'business_type_id' => $tenant->business_type_id,
            'module_id' => $module->getKey(),
        ],
        [
            'availability' => BusinessTypeModuleAvailability::OptionalPaid,
            'trial_access_enabled' => true,
        ],
    );
    $price = workspaceFeatureSelectionTestPrice($module);
    $trialEndsAt = CarbonImmutable::now('UTC')->addDays(5);

    app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Trialing,
        'trial_ends_at' => $trialEndsAt,
        'billing_anchor_at' => $trialEndsAt,
        'current_period_start' => now(),
        'current_period_end' => $trialEndsAt,
        'next_invoice_at' => $trialEndsAt,
    ]));

    $currentTenant = app(CurrentTenant::class);
    $service = app(WorkspaceFeatureSelectionService::class);

    $first = $currentTenant->run($tenant, fn () => $service->select($tenant, $module, $price, $owner));
    $second = $currentTenant->run($tenant, fn () => $service->select($tenant, $module, $price, $owner));

    expect($second->is($first))->toBeTrue()
        ->and(WorkspaceFeatureSelection::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->count())->toBe(1)
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->where('source', ModuleEntitlementSource::TrialAddon->value)->count())->toBe(1);
});

test('selection rejects duplicate charges for an admin-granted legacy paid feature', function (): void {
    [$owner, $tenant] = workspaceFeatureSelectionTestTenant('Feature Selection Free Grant');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill(['pricing_mode' => ModulePricingMode::Paid])->save();
    $price = workspaceFeatureSelectionTestPrice($module);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $owner, $module, $price): void {
        TenantModuleEntitlement::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
            'source' => ModuleEntitlementSource::AdminGrant,
            'status' => 'active',
            'starts_at' => now()->subMinute(),
            'reference' => 'admin-grant:feature-selection-no-charge',
            'created_by_user_id' => $owner->getKey(),
            'reason' => 'Free access for this workspace.',
        ]);

        expect(fn () => app(WorkspaceFeatureSelectionService::class)->select($tenant, $module, $price, $owner))
            ->toThrow(ValidationException::class);
    });

    expect(WorkspaceFeatureSelection::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->count())->toBe(0);
});

test('all feature selections in one billing account share currency and billing period', function (): void {
    [$owner, $tenant] = workspaceFeatureSelectionTestTenant('Feature Selection Currency');
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $branches = Module::query()->where('key', 'branches')->firstOrFail();
    $payments = Module::query()->where('key', 'payments')->firstOrFail();

    foreach ([$inventory, $branches, $payments] as $module) {
        $module->forceFill(['pricing_mode' => ModulePricingMode::Paid])->save();
    }

    $monthlyUsdPrice = ModulePrice::query()->create([
        'module_id' => $inventory->getKey(),
        'currency' => 'USD',
        'billing_period' => 'monthly',
        'amount_minor' => 2500,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $firstSelection = app(CurrentTenant::class)->run($tenant, fn () => app(WorkspaceFeatureSelectionService::class)->select(
        $tenant,
        $inventory,
        $monthlyUsdPrice,
        $owner,
    ));

    $monthlyEgpPrice = ModulePrice::query()->create([
        'module_id' => $branches->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 15000,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    expect(
        fn () => app(CurrentTenant::class)->run($tenant, fn () => app(WorkspaceFeatureSelectionService::class)->select(
            $tenant,
            $branches,
            $monthlyEgpPrice,
            $owner,
        )),
    )->toThrow(ValidationException::class);

    $yearlyUsdPrice = ModulePrice::query()->create([
        'module_id' => $payments->getKey(),
        'currency' => 'USD',
        'billing_period' => 'yearly',
        'amount_minor' => 25000,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    expect(
        fn () => app(CurrentTenant::class)->run($tenant, fn () => app(WorkspaceFeatureSelectionService::class)->select(
            $tenant,
            $payments,
            $yearlyUsdPrice,
            $owner,
        )),
    )->toThrow(ValidationException::class)
        ->and($firstSelection->currency)->toBe('USD')
        ->and(WorkspaceFeatureSelection::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->count())->toBe(1);
});
