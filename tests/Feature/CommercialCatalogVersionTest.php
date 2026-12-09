<?php

use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\CommercialCatalogVersion;
use App\Domain\Business\Services\CommercialCatalogVersionService;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Database\Seeders\ModuleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;

uses(RefreshDatabase::class);

function expectCommercialCatalogVersionValidationToPass(array $report): void
{
    if (!($report['valid'] ?? false)) {
        throw new LogicException('Commercial catalog validation failed: '.json_encode($report['errors'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    expect($report['valid'])->toBeTrue();
}

function commercialCatalogVersionBaseline(BusinessType $businessType, User $actor): CommercialCatalogVersion
{
    return app(CommercialCatalogVersionService::class)->bootstrapPublishedBaseline(
        $businessType,
        $actor,
        'Initial published baseline for commercial catalog feature tests.',
    );
}

function commercialCatalogVersionCanonicalize(array $value): array
{
    foreach ($value as $key => $item) {
        if (is_array($item)) {
            $value[$key] = commercialCatalogVersionCanonicalize($item);
        }
    }

    if (!array_is_list($value)) {
        ksort($value);
    }

    return $value;
}

test('commercial catalog versions persist detached snapshots with unique industry version numbers', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'catalog-version-test',
        'name' => ['en' => 'Catalog Version Test'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $admin = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $admin->getKey(),
        'is_active' => true,
    ]);

    $snapshot = [
        'schema_version' => 1,
        'business_type' => ['id' => $businessType->getKey(), 'slug' => $businessType->slug],
        'base_prices' => [],
        'module_rules' => [],
        'module_prices' => [],
        'price_rules' => [],
    ];

    $version = CommercialCatalogVersion::query()->create([
        'business_type_id' => $businessType->getKey(),
        'version' => 1,
        'status' => CommercialCatalogVersionStatus::Draft,
        'snapshot' => $snapshot,
        'snapshot_checksum' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
        'created_by_user_id' => $admin->getKey(),
    ]);

    expect($version->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($version->fresh()->snapshot)->toBe($snapshot)
        ->and($version->fresh()->createdBy->is($admin))->toBeTrue();

    expect(fn () => CommercialCatalogVersion::query()->create([
        'business_type_id' => $businessType->getKey(),
        'version' => 1,
        'status' => CommercialCatalogVersionStatus::Draft,
        'snapshot' => $snapshot,
        'snapshot_checksum' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
    ]))->toThrow(QueryException::class);
});

test('published commercial catalog snapshots cannot be mutated', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'immutable-catalog-test',
        'name' => ['en' => 'Immutable Catalog Test'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);

    $version = commercialCatalogVersionBaseline($businessType, User::factory()->create());
    $snapshot = $version->snapshot;

    expect(fn () => $version->forceFill([
        'snapshot' => ['schema_version' => 1, 'base_prices' => [['amount_minor' => 999999]]],
    ])->save())->toThrow(LogicException::class, 'immutable');

    expect($version->fresh()->snapshot)->toBe($snapshot);
});

test('catalog capture creates sequential detached snapshots with canonical checksums', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'snapshot-capture-test',
        'name' => ['en' => 'Snapshot Capture Test'],
        'description' => ['en' => 'Initial description'],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $actor = User::factory()->create();
    $service = app(CommercialCatalogVersionService::class);

    $first = $service->captureDraft($businessType, $actor, 'Initial commercial baseline');

    expect($first->version)->toBe(1)
        ->and($first->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($first->snapshot['business_type']['slug'])->toBe('snapshot-capture-test')
        ->and($first->snapshot_checksum)->toMatch('/^[a-f0-9]{64}$/')
        ->and($first->created_by_user_id)->toBe($actor->getKey());

    $businessType->update([
        'name' => ['en' => 'Updated Snapshot Capture Test'],
    ]);

    $second = $service->captureDraft($businessType->fresh(), $actor, 'Updated industry metadata');

    expect($second->version)->toBe(2)
        ->and($second->snapshot['business_type']['name']['en'])->toBe('Updated Snapshot Capture Test')
        ->and($first->fresh()->snapshot['business_type']['name']['en'])->toBe('Snapshot Capture Test')
        ->and($second->snapshot_checksum)->not->toBe($first->snapshot_checksum);
});

test('valid catalog drafts receive a persisted validation report and validated status', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'validated-catalog-test',
        'name' => ['en' => 'Validated Catalog Test'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $actor = User::factory()->create();
    $service = app(CommercialCatalogVersionService::class);
    commercialCatalogVersionBaseline($businessType, $actor);
    $draft = $service->captureDraft($businessType, $actor, 'Validation baseline');

    $report = $service->validateDraft($draft);

    expectCommercialCatalogVersionValidationToPass($report);
    expect($report['errors'])->toBe([])
        ->and($report['warnings'])->not->toBeEmpty()
        ->and($draft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated)
        ->and($draft->fresh()->validation_report['valid'])->toBeTrue();
});

test('catalog validation rejects snapshots whose checksum no longer matches', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'tampered-catalog-test',
        'name' => ['en' => 'Tampered Catalog Test'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $actor = User::factory()->create();
    $service = app(CommercialCatalogVersionService::class);
    commercialCatalogVersionBaseline($businessType, $actor);
    $draft = $service->captureDraft($businessType, $actor);
    $draft->forceFill([
        'snapshot' => ['schema_version' => 1, 'business_type' => ['id' => 999], 'base_prices' => []],
    ])->save();

    $report = $service->validateDraft($draft);

    expect($report['valid'])->toBeFalse()
        ->and(collect($report['errors'])->pluck('code')->all())->toContain('checksum_mismatch', 'industry_mismatch')
        ->and($draft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft);
});

test('catalog impact preview reports changed sections and historical data protection', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'impact-catalog-test',
        'name' => ['en' => 'Impact Catalog Test'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $actor = User::factory()->create();
    $service = app(CommercialCatalogVersionService::class);
    $draft = $service->captureDraft($businessType, $actor, 'Impact baseline');

    $impact = $service->impactPreview($draft);

    expect($impact['business_type_id'])->toBe($businessType->getKey())
        ->and($impact['version'])->toBe(1)
        ->and($impact['changed_sections'])->toContain('business_type', 'base_prices', 'modules')
        ->and($impact['exposure']['workspaces'])->toBe(0)
        ->and($impact['historical_data_policy']['issued_invoices_mutated'])->toBeFalse()
        ->and($draft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft);
});

test('catalog validation treats industry module price windows independently per module', function (): void {
    $this->seed(ModuleSeeder::class);

    $businessType = BusinessType::query()->create([
        'slug' => 'independent-module-prices',
        'name' => ['en' => 'Independent Module Prices'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $modules = Module::query()->whereIn('key', ['inventory', 'branches'])->get()->keyBy('key');

    expect($modules->keys()->all())->toContain('inventory', 'branches');

    foreach (['inventory', 'branches'] as $key) {
        $modules[$key]->forceFill([
            'pricing_mode' => ModulePricingMode::Paid,
            'business_type_restricted' => true,
        ])->save();

        BusinessTypeModulePrice::query()->create([
            'business_type_id' => $businessType->getKey(),
            'module_id' => $modules[$key]->getKey(),
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'amount_minor' => 10000,
            'application_scope' => 'both',
            'is_active' => true,
            'starts_at' => now()->subDay(),
        ]);
    }

    $actor = User::factory()->create();
    $service = app(CommercialCatalogVersionService::class);
    commercialCatalogVersionBaseline($businessType, $actor);
    $draft = $service->captureDraft($businessType, $actor, 'Two independent module prices');

    $report = $service->validateDraft($draft);

    expectCommercialCatalogVersionValidationToPass($report);
    expect($report['errors'])->toBe([])
        ->and(collect($report['errors'])->pluck('code')->all())->not->toContain('overlapping_effective_prices')
        ->and($draft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated);
});

test('catalog validation rejects malformed snapshot collection shapes without crashing', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'malformed-catalog-test',
        'name' => ['en' => 'Malformed Catalog Test'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $actor = User::factory()->create();
    $service = app(CommercialCatalogVersionService::class);
    commercialCatalogVersionBaseline($businessType, $actor);
    $draft = $service->captureDraft($businessType, $actor, 'Malformed collection validation');

    $snapshot = $draft->snapshot;
    $snapshot['base_prices'] = ['unexpected' => []];
    $snapshot['module_rules'] = 'not-a-list';
    $snapshot['module_prices'] = ['unexpected' => []];
    $snapshot['price_rules'] = 'not-a-list';
    $snapshot['modules'] = ['unexpected' => []];

    $draft->forceFill([
        'snapshot' => $snapshot,
        'snapshot_checksum' => hash('sha256', json_encode(
            $snapshot,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        )),
    ])->save();

    $report = $service->validateDraft($draft);

    expect($report['valid'])->toBeFalse()
        ->and(collect($report['errors'])->pluck('code')->all())->toContain(
            'invalid_base_prices',
            'invalid_module_rules',
            'invalid_module_prices',
            'invalid_price_rules',
            'invalid_modules',
        )
        ->and($draft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft);
});

test('catalog validation rejects overlapping and malformed group-price rule windows', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'group-price-window-validation',
        'name' => ['en' => 'Group Price Window Validation'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $actor = User::factory()->create();
    $service = app(CommercialCatalogVersionService::class);
    $draft = $service->captureDraft($businessType, $actor, 'Group price window validation');

    $startsAt = now()->subDay()->toIso8601String();
    $snapshot = $draft->snapshot;
    $snapshot['price_rules'] = [
        [
            'id' => 1,
            'name' => 'First renewal rule',
            'configuration_key' => '*',
            'module_keys' => null,
            'rule_type' => 'fixed_final_price',
            'value_minor' => 40000,
            'percentage_basis_points' => null,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'application_scope' => 'renewals',
            'priority' => 100,
            'is_active' => true,
            'starts_at' => $startsAt,
            'ends_at' => null,
        ],
        [
            'id' => 2,
            'name' => 'Overlapping renewal rule',
            'configuration_key' => '*',
            'module_keys' => null,
            'rule_type' => 'fixed_final_price',
            'value_minor' => 42000,
            'percentage_basis_points' => null,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'application_scope' => 'both',
            'priority' => 100,
            'is_active' => true,
            'starts_at' => $startsAt,
            'ends_at' => null,
        ],
        [
            'id' => 3,
            'name' => 'Invalid scoped rule',
            'configuration_key' => '*',
            'module_keys' => ['inventory'],
            'rule_type' => 'percentage_discount',
            'value_minor' => null,
            'percentage_basis_points' => 15000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'application_scope' => 'unknown_scope',
            'priority' => 70000,
            'is_active' => true,
            'starts_at' => 'not-a-date',
            'ends_at' => null,
        ],
    ];

    $draft->forceFill([
        'snapshot' => $snapshot,
        'snapshot_checksum' => hash('sha256', json_encode(
            commercialCatalogVersionCanonicalize($snapshot),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        )),
    ])->save();

    $report = $service->validateDraft($draft);
    $errorCodes = collect($report['errors'])->pluck('code')->all();

    expect($report['valid'])->toBeFalse()
        ->and($errorCodes)->toContain(
            'overlapping_effective_price_rules',
            'invalid_group_price_modules',
            'invalid_group_price_scope',
            'invalid_group_price_priority',
            'invalid_group_price_date',
        )
        ->and($draft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft);
});
