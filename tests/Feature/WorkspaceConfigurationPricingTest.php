<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Enums\BusinessTypePriceRuleType;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Business\Models\BusinessTypePriceRule;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

function workspaceConfigurationPricingType(): BusinessType
{
    return BusinessType::query()->where('slug', 'beauty-salon')->firstOrFail();
}

function workspaceConfigurationPricingBase(
    BusinessType $businessType,
    int $amountMinor = 50000,
    string $applicationScope = 'both',
): BusinessTypePrice {
    return BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'amount_minor' => $amountMinor,
        'application_scope' => $applicationScope,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);
}

function workspaceConfigurationPricingOptionalPaid(Module $module, BusinessType $businessType): void
{
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
    ])->save();

    BusinessTypeModuleRule::query()->updateOrCreate(
        [
            'business_type_id' => $businessType->getKey(),
            'module_id' => $module->getKey(),
        ],
        [
            'availability' => BusinessTypeModuleAvailability::OptionalPaid,
            'display_order' => 10,
        ],
    );
}

function workspaceConfigurationPricingGlobalModulePrice(
    Module $module,
    int $amountMinor,
): ModulePrice {
    return ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'amount_minor' => $amountMinor,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);
}

test('an industry-only workspace quote always includes its mandatory base subscription', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $quote = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'egp',
        PlanBillingPeriod::Monthly,
    );

    expect($quote['currency'])->toBe('EGP')
        ->and($quote['base_price']['amount_minor'])->toBe(50000)
        ->and($quote['addon_total_minor'])->toBe(0)
        ->and($quote['regular_total_minor'])->toBe(50000)
        ->and($quote['final_total_minor'])->toBe(50000)
        ->and($quote['discount_minor'])->toBe(0)
        ->and($quote['included_module_keys'])->toContain('appointments', 'customers', 'services');
});

test('an industry-specific module price overrides its global default price', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    workspaceConfigurationPricingOptionalPaid($inventory, $businessType);
    workspaceConfigurationPricingGlobalModulePrice($inventory, 10000);

    BusinessTypeModulePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'amount_minor' => 7500,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $quote = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [$inventory->getKey()],
        'EGP',
        PlanBillingPeriod::Monthly,
    );

    expect($quote['selected_modules'])->toHaveCount(1)
        ->and($quote['selected_modules'][0]['price_source'])->toBe('industry_override')
        ->and($quote['selected_modules'][0]['amount_minor'])->toBe(7500)
        ->and($quote['addon_total_minor'])->toBe(7500)
        ->and($quote['final_total_minor'])->toBe(57500);
});

test('global module pricing is used when no effective industry override exists', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    workspaceConfigurationPricingOptionalPaid($inventory, $businessType);
    workspaceConfigurationPricingGlobalModulePrice($inventory, 12000);

    $quote = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [$inventory->getKey()],
        'EGP',
        'monthly',
    );

    expect($quote['selected_modules'][0]['price_source'])->toBe('global_default')
        ->and($quote['selected_modules'][0]['amount_minor'])->toBe(12000)
        ->and($quote['final_total_minor'])->toBe(62000);
});

test('a fixed group final price overrides component totals without rewriting component prices', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $branches = Module::query()->where('key', 'branches')->firstOrFail();

    workspaceConfigurationPricingOptionalPaid($inventory, $businessType);
    workspaceConfigurationPricingOptionalPaid($branches, $businessType);

    workspaceConfigurationPricingGlobalModulePrice($inventory, 10000);
    workspaceConfigurationPricingGlobalModulePrice($branches, 15000);

    $moduleKeys = [$inventory->key, $branches->key];
    sort($moduleKeys);

    $rule = BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Salon inventory and branches final price',
        'configuration_key' => WorkspaceConfigurationPricingService::configurationKey($moduleKeys),
        'module_keys' => $moduleKeys,
        'rule_type' => BusinessTypePriceRuleType::FixedFinalPrice,
        'value_minor' => 50000,
        'percentage_basis_points' => null,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'application_scope' => 'both',
        'priority' => 100,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $quote = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [$branches->getKey(), $inventory->getKey()],
        'EGP',
        PlanBillingPeriod::Monthly,
    );

    expect($quote['regular_total_minor'])->toBe(75000)
        ->and($quote['discount_minor'])->toBe(25000)
        ->and($quote['adjustment_minor'])->toBe(0)
        ->and($quote['final_total_minor'])->toBe(50000)
        ->and($quote['savings_minor'])->toBe(25000)
        ->and($quote['matched_price_rule']['id'])->toBe($rule->getKey())
        ->and($inventory->prices()->first())->not->toBeNull();
});

test('one percentage rule applies to a configuration and discounts never stack', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    workspaceConfigurationPricingOptionalPaid($inventory, $businessType);
    workspaceConfigurationPricingGlobalModulePrice($inventory, 10000);

    BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Industry launch discount',
        'configuration_key' => '*',
        'module_keys' => null,
        'rule_type' => BusinessTypePriceRuleType::PercentageDiscount,
        'value_minor' => null,
        'percentage_basis_points' => 1500,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'application_scope' => 'both',
        'priority' => 100,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $quote = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [$inventory->getKey()],
        'EGP',
        'monthly',
    );

    expect($quote['regular_total_minor'])->toBe(60000)
        ->and($quote['discount_minor'])->toBe(9000)
        ->and($quote['final_total_minor'])->toBe(51000)
        ->and($quote['matched_price_rule']['rule_type'])->toBe('percentage_discount');
});

test('the quote refuses to invent a free base price when industry pricing is missing', function (): void {
    $businessType = workspaceConfigurationPricingType();

    expect(fn () => app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
    ))->toThrow(ValidationException::class);
});

test('a module unavailable in an industry cannot be selected by a workspace owner', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $inventory->getKey(),
        'availability' => BusinessTypeModuleAvailability::Unavailable,
    ]);

    expect(fn () => app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [$inventory->getKey()],
        'EGP',
        'monthly',
    ))->toThrow(ValidationException::class);
});

test('a paid optional module without an effective price cannot be quoted', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    workspaceConfigurationPricingOptionalPaid($inventory, $businessType);

    expect(fn () => app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [$inventory->getKey()],
        'EGP',
        'monthly',
    ))->toThrow(ValidationException::class);
});

test('a price configured for new workspaces is not silently reused for a renewal', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType, 50000, 'new_workspaces');

    expect(fn () => app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
        CarbonImmutable::now('UTC'),
        true,
    ))->toThrow(ValidationException::class);
});

test('overlapping effective base prices are treated as a catalog configuration error', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType, 50000);
    workspaceConfigurationPricingBase($businessType, 65000);

    expect(fn () => app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
    ))->toThrow(LogicException::class);
});


test('a zero-price industry base is accepted only as an explicit complimentary price with a reason', function (): void {
    $businessType = workspaceConfigurationPricingType();

    BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 0,
        'is_complimentary' => true,
        'reason' => 'Founder-approved complimentary launch workspace.',
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $quote = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
    );

    expect($quote['base_price']['is_complimentary'])->toBeTrue()
        ->and($quote['base_price']['reason'])->toBe('Founder-approved complimentary launch workspace.')
        ->and($quote['final_total_minor'])->toBe(0);
});

test('a complimentary base price without an administrative reason is rejected', function (): void {
    $businessType = workspaceConfigurationPricingType();

    BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 0,
        'is_complimentary' => true,
        'reason' => null,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    expect(fn () => app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
    ))->toThrow(LogicException::class);
});

test('essential modules cannot be charged again as customer-selected add-ons', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $appointments = Module::query()->where('key', 'appointments')->firstOrFail();

    expect(fn () => app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [$appointments->getKey()],
        'EGP',
        'monthly',
    ))->toThrow(ValidationException::class);
});


test('an unconfigured non-core included-only module is not automatically exposed in every industry', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    $quote = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
    );

    expect($quote['included_module_keys'])->not->toContain('inventory')
        ->and(fn () => app(WorkspaceConfigurationPricingService::class)->quote(
            $businessType,
            [$inventory->getKey()],
            'EGP',
            'monthly',
        ))->toThrow(ValidationException::class);
});


test('an explicit industry module rule can authorize a module restricted by the legacy global pivot', function (): void {
    $businessType = workspaceConfigurationPricingType();
    workspaceConfigurationPricingBase($businessType);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => true,
    ])->save();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $inventory->getKey(),
        'availability' => BusinessTypeModuleAvailability::OptionalPaid,
    ]);

    workspaceConfigurationPricingGlobalModulePrice($inventory, 10000);

    $quote = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [$inventory->getKey()],
        'EGP',
        'monthly',
    );

    expect($quote['selected_module_keys'])->toBe(['inventory'])
        ->and($quote['final_total_minor'])->toBe(60000);
});

test('snapshot-based re-quotes use only the supplied catalog group-price rules', function (): void {
    $businessType = workspaceConfigurationPricingType();
    $now = CarbonImmutable::now('UTC');

    BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Live rule that must not leak into a candidate replay',
        'configuration_key' => '*',
        'module_keys' => null,
        'rule_type' => BusinessTypePriceRuleType::FixedFinalPrice,
        'value_minor' => 25000,
        'percentage_basis_points' => null,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'application_scope' => 'renewals',
        'priority' => 100,
        'is_active' => true,
        'starts_at' => $now->subDay(),
    ]);

    $selectedSnapshots = [[
        'key' => 'inventory',
        'name' => ['en' => 'Inventory'],
        'amount_minor' => 10000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'price_source' => 'locked_price_snapshot',
        'price_id' => 41,
    ]];

    $candidateRules = [[
        'id' => 900001,
        'name' => 'Candidate catalog final price',
        'configuration_key' => '*',
        'module_keys' => null,
        'rule_type' => BusinessTypePriceRuleType::FixedFinalPrice->value,
        'value_minor' => 55000,
        'percentage_basis_points' => null,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'application_scope' => 'renewals',
        'priority' => 200,
        'is_active' => true,
        'starts_at' => $now->subDay()->toIso8601String(),
        'ends_at' => null,
    ]];

    $pricing = app(WorkspaceConfigurationPricingService::class);
    $candidateQuote = $pricing->quoteFromSnapshots(
        $businessType,
        50000,
        $selectedSnapshots,
        'EGP',
        PlanBillingPeriod::Monthly,
        $now,
        true,
        $candidateRules,
    );
    $emptyCatalogQuote = $pricing->quoteFromSnapshots(
        $businessType,
        50000,
        $selectedSnapshots,
        'EGP',
        PlanBillingPeriod::Monthly,
        $now,
        true,
        [],
    );

    expect($candidateQuote['regular_total_minor'])->toBe(60000)
        ->and($candidateQuote['final_total_minor'])->toBe(55000)
        ->and($candidateQuote['matched_price_rule']['id'])->toBe(900001)
        ->and($emptyCatalogQuote['final_total_minor'])->toBe(60000)
        ->and($emptyCatalogQuote['matched_price_rule'])->toBeNull();
});
