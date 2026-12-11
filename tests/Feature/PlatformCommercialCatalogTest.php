<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Enums\BusinessTypePriceRuleType;
use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Business\Models\BusinessTypePriceRule;
use App\Domain\Business\Models\CommercialCatalogPublicationEvent;
use App\Domain\Business\Models\CommercialCatalogVersion;
use App\Domain\Business\Services\CommercialCatalogRenewalImpactReplayService;
use App\Domain\Business\Services\CommercialCatalogVersionService;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
});

function platformCommercialCatalogCanonicalize(array $value): array
{
    foreach ($value as $key => $item) {
        if (is_array($item)) {
            $value[$key] = platformCommercialCatalogCanonicalize($item);
        }
    }

    if (!array_is_list($value)) {
        ksort($value);
    }

    return $value;
}

function platformCommercialCatalogChecksum(array $snapshot): string
{
    return hash('sha256', json_encode(
        platformCommercialCatalogCanonicalize($snapshot),
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
    ));
}

function commercialCatalogAdmin(): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
    ]);

    return $user;
}

function commercialCatalogType(): BusinessType
{
    return BusinessType::query()->where('slug', 'beauty-salon')->firstOrFail();
}

function expectCommercialCatalogValidationToPass(array $report, string $context = 'commercial catalog validation'): void
{
    if (!($report['valid'] ?? false)) {
        throw new LogicException($context.': '.json_encode($report['errors'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    expect($report['valid'])->toBeTrue();
}

function commercialCatalogPublishedBaseline(
    BusinessType $businessType,
    User $actor,
    string $reason = 'Initial published industry baseline for governance tests.',
): CommercialCatalogVersion {
    return app(CommercialCatalogVersionService::class)->bootstrapPublishedBaseline(
        $businessType,
        $actor,
        $reason,
    );
}

function commercialCatalogPricePayload(array $overrides = []): array
{
    return array_merge([
        'amount' => '500.00',
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'application_scope' => 'both',
        'starts_at' => CarbonImmutable::now('UTC')->subHour()->format('Y-m-d\TH:i'),
        'ends_at' => '',
    ], $overrides);
}

function commercialCatalogSeedBasePrice(
    BusinessType $businessType,
    array $overrides = [],
): BusinessTypePrice {
    $payload = commercialCatalogPricePayload($overrides);
    $amount = (string) $payload['amount'];
    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');
    $amountMinor = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    $complimentary = (bool) ($payload['is_complimentary'] ?? false);

    return BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => strtoupper((string) $payload['currency']),
        'billing_period' => (string) $payload['billing_period'],
        'amount_minor' => $amountMinor,
        'is_complimentary' => $complimentary,
        'reason' => $payload['reason'] ?? null,
        'application_scope' => (string) $payload['application_scope'],
        'is_active' => true,
        'starts_at' => CarbonImmutable::parse((string) ($payload['starts_at'] ?: now()->subHour()))->utc(),
        'ends_at' => filled($payload['ends_at'] ?? null)
            ? CarbonImmutable::parse((string) $payload['ends_at'])->utc()
            : null,
    ]);
}

function commercialCatalogDraftWithBasePriceChange(
    CommercialCatalogVersionService $catalogs,
    CommercialCatalogVersion $draft,
    int $amountMinor,
    string $reason,
): CommercialCatalogVersion {
    $source = collect($draft->snapshot['base_prices'] ?? [])
        ->filter(fn ($price) => is_array($price)
            && (bool) ($price['is_active'] ?? false)
            && blank($price['ends_at'] ?? null)
            && (int) ($price['id'] ?? 0) > 0)
        ->sortBy('id')
        ->last();

    if (!is_array($source)) {
        throw new LogicException('The commercial catalog test requires an active, open-ended source base price.');
    }

    $sourceStart = CarbonImmutable::parse((string) $source['starts_at'])->utc();
    $replacementStart = CarbonImmutable::now('UTC')->addDays(2);
    if (!$replacementStart->greaterThan($sourceStart)) {
        $replacementStart = $sourceStart->addMinute();
    }

    return $catalogs->replaceDraftBasePrice(
        $draft,
        'id:'.(int) $source['id'],
        $amountMinor,
        $replacementStart->startOfMinute(),
        $reason,
    );
}

function commercialCatalogRawPriceRuleSnapshot(BusinessTypePriceRule|BusinessTypeModuleRule $rule): array
{
    $table = $rule instanceof BusinessTypeModuleRule
        ? 'business_type_module_rules'
        : 'business_type_price_rules';

    $attributes = (array) DB::table($table)
        ->where('id', $rule->getKey())
        ->first();

    ksort($attributes);

    return $attributes;
}

function commercialCatalogMakePaidOptional(BusinessType $businessType, Module $module): void
{
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => true,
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

test('platform admin can open the industry commercial catalog studio', function (): void {
    $admin = commercialCatalogAdmin();

    $this->actingAs($admin)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Commercial Catalog Studio')
        ->assertSee('Mandatory industry base')
        ->assertSee('Module availability')
        ->assertSee('Configuration-level pricing')
        ->assertSee('one tested invoice lifecycle for the mandatory industry base and paid add-ons')
        ->assertSee('Changes made here are saved as effective-dated records, not drafts')
        ->assertSee('Draft approval, published-version rollback')
        ->assertSee('beauty-salon')
        ->assertSee('inventory');
});

test('non platform users cannot open the commercial catalog studio', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.commercial-catalog.index'))
        ->assertForbidden();
});

test('legacy industry commercial write endpoints are blocked without mutating live catalog rows', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $basePrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $moduleRule = BusinessTypeModuleRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $module->getKey(),
        'availability' => BusinessTypeModuleAvailability::OptionalPaid,
        'display_order' => 10,
        'trial_access_enabled' => false,
    ]);

    $modulePrice = BusinessTypeModulePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 10000,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $priceRule = BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Governed test rule',
        'configuration_key' => '*',
        'module_keys' => [],
        'rule_type' => BusinessTypePriceRuleType::PercentageDiscount,
        'value_minor' => null,
        'percentage_basis_points' => 1000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'application_scope' => 'both',
        'priority' => 10,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.base-prices.store', $businessType), commercialCatalogPricePayload([
            'amount' => '900.00',
        ]))
        ->assertSessionHasErrors('commercial_catalog');

    $this->actingAs($admin)
        ->put(route('admin.commercial-catalog.modules.rule', [$businessType, $module]), [
            'availability' => 'optional_free',
            'display_order' => 99,
        ])
        ->assertSessionHasErrors('commercial_catalog');

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.modules.prices.store', [$businessType, $module]), commercialCatalogPricePayload([
            'amount' => '125.00',
        ]))
        ->assertSessionHasErrors('commercial_catalog');

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.price-rules.store', $businessType), [
            'name' => 'Legacy attempted rule',
            'rule_type' => 'percentage_discount',
            'percentage' => '20.00',
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'application_scope' => 'both',
            'priority' => 20,
            'starts_at' => CarbonImmutable::now('UTC')->subDay()->format('Y-m-d\TH:i'),
        ])
        ->assertSessionHasErrors('commercial_catalog');

    $this->actingAs($admin)
        ->delete(route('admin.commercial-catalog.base-prices.destroy', [$businessType, $basePrice]))
        ->assertSessionHasErrors('commercial_catalog');

    $this->actingAs($admin)
        ->delete(route('admin.commercial-catalog.modules.prices.destroy', [$businessType, $modulePrice]))
        ->assertSessionHasErrors('commercial_catalog');

    $this->actingAs($admin)
        ->delete(route('admin.commercial-catalog.price-rules.destroy', [$businessType, $priceRule]))
        ->assertSessionHasErrors('commercial_catalog');

    expect($basePrice->fresh()->amount_minor)->toBe(50000)
        ->and($basePrice->fresh()->is_active)->toBeTrue()
        ->and($moduleRule->fresh()->availability)->toBe(BusinessTypeModuleAvailability::OptionalPaid)
        ->and($moduleRule->fresh()->display_order)->toBe(10)
        ->and($modulePrice->fresh()->amount_minor)->toBe(10000)
        ->and($modulePrice->fresh()->is_active)->toBeTrue()
        ->and($priceRule->fresh()->is_active)->toBeTrue();
});

test('pricing engine uses the admin-configured industry rule and module availability', function (): void {
    $businessType = commercialCatalogType();

    BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    BusinessTypeModulePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 10000,
        'application_scope' => 'both',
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
        ->and($quote['selected_modules'][0]['price_source'])->toBe('industry_override')
        ->and($quote['final_total_minor'])->toBe(60000);
});

test('pricing rejects group-price rules that reduce a payable subscription to zero', function (): void {
    $businessType = commercialCatalogType();
    commercialCatalogSeedBasePrice($businessType, ['amount' => '500.00']);
    $pricing = app(WorkspaceConfigurationPricingService::class);

    $ruleCases = [
        [BusinessTypePriceRuleType::FixedFinalPrice, 0, null],
        [BusinessTypePriceRuleType::FixedDiscount, 50000, null],
        [BusinessTypePriceRuleType::PercentageDiscount, null, 10000],
    ];

    foreach ($ruleCases as [$type, $valueMinor, $percentageBasisPoints]) {
        $rule = BusinessTypePriceRule::query()->create([
            'business_type_id' => $businessType->getKey(),
            'name' => 'Zero-value test rule',
            'configuration_key' => '*',
            'module_keys' => [],
            'rule_type' => $type,
            'value_minor' => $valueMinor,
            'percentage_basis_points' => $percentageBasisPoints,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'application_scope' => 'both',
            'priority' => 100,
            'is_active' => true,
            'starts_at' => CarbonImmutable::now('UTC')->subDay(),
        ]);

        expect(fn () => $pricing->quote($businessType, [], 'EGP', 'monthly'))
            ->toThrow(ValidationException::class);

        $rule->delete();
    }

    $snapshotRule = [
        'name' => 'Zero-value snapshot rule',
        'configuration_key' => '*',
        'module_keys' => [],
        'rule_type' => BusinessTypePriceRuleType::FixedDiscount->value,
        'value_minor' => 50000,
        'percentage_basis_points' => null,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'application_scope' => 'both',
        'priority' => 100,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
        'ends_at' => null,
    ];

    expect(fn () => $pricing->quoteFromSnapshots(
        $businessType,
        50000,
        [],
        'EGP',
        'monthly',
        CarbonImmutable::now('UTC'),
        false,
        [$snapshotRule],
    ))->toThrow(ValidationException::class);
});

test('the quote simulator previews a server-calculated total without creating an invoice', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    BusinessTypeModulePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 10000,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.preview', $businessType), [
            'module_ids' => [$inventory->getKey()],
            'currency' => 'EGP',
            'billing_period' => 'monthly',
        ])
        ->assertRedirect()
        ->assertSessionHas('commercial_catalog_preview.quote.final_total_minor', 60000);

    $this->actingAs($admin)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('600.00')
        ->assertSee('Quote simulator');

    expect(DB::table('workspace_feature_invoices')->count())->toBe(0)
        ->and(DB::table('workspace_feature_invoice_lines')->count())->toBe(0);
});

test('the quote simulator does not fall back to a zero base when industry pricing is missing', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    $this->actingAs($admin)
        ->from(route('admin.commercial-catalog.index'))
        ->post(route('admin.commercial-catalog.preview', $businessType), [
            'currency' => 'EGP',
            'billing_period' => 'monthly',
        ])
        ->assertRedirect(route('admin.commercial-catalog.index'))
        ->assertSessionHasErrors('business_type');
});

test('platform admins can capture and validate detached catalog versions without publishing', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $baseline = commercialCatalogPublishedBaseline($businessType, $admin, 'Record the first published test baseline before draft governance.');
    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.store', $businessType), [
            'change_summary' => 'Initial catalog snapshot for governance review',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $draft = CommercialCatalogVersion::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('status', CommercialCatalogVersionStatus::Draft->value)
        ->firstOrFail();

    expect($draft->created_by_user_id)->toBe($admin->getKey())
        ->and($draft->source_version_id)->toBe($baseline->getKey());

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.validate', [$businessType, $draft]))
        ->assertRedirect()
        ->assertSessionHas('commercial_catalog_validation.report.valid', true);

    expect($draft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated)
        ->and($draft->fresh()->snapshot_checksum)->toBe($draft->snapshot_checksum);

    $this->actingAs($admin)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Catalog versions &amp; renewal impact', false)
        ->assertSee('Capture draft version')
        ->assertSee('Current published source: version');
});

test('industry catalog candidates cannot modify platform-wide module pricing snapshots', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    commercialCatalogPublishedBaseline($businessType, $admin, 'Initial baseline before cross-scope isolation test.');
    $service = app(CommercialCatalogVersionService::class);
    $draft = $service->captureDraft($businessType, $admin, 'Attempt to change a global module price from one industry');

    $snapshot = $draft->snapshot;
    $inventoryIndex = array_search(
        'inventory',
        array_map(static fn (array $entry): string => (string) data_get($entry, 'module.key'), $snapshot['modules']),
        true,
    );

    expect($inventoryIndex)->toBeInt();

    $snapshot['modules'][$inventoryIndex]['module']['pricing_mode'] = 'paid';
    $snapshot['modules'][$inventoryIndex]['global_prices'][] = [
        'id' => null,
        'draft_key' => 'industry-scope-global-price-tamper',
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 15900,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->addDay()->toIso8601String(),
        'ends_at' => null,
        'metadata' => ['draft_only' => true],
    ];

    $draft->forceFill([
        'snapshot' => $snapshot,
        'snapshot_checksum' => platformCommercialCatalogChecksum($snapshot),
    ])->save();

    $report = $service->validateDraft($draft);

    expect($report['valid'])->toBeFalse()
        ->and(collect($report['errors'])->pluck('code')->all())->toContain('global_module_catalog_scope_changed')
        ->and(Module::query()->where('key', 'inventory')->firstOrFail()->pricing_mode)->toBe(ModulePricingMode::IncludedOnly)
        ->and(DB::table('module_prices')->count())->toBe(0);
});

test('platform admin can replace a base price inside a draft snapshot without changing live pricing', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $livePrice = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->firstOrFail();
    $originalLiveAttributes = $livePrice->getAttributes();
    $catalogs = app(CommercialCatalogVersionService::class);
    commercialCatalogPublishedBaseline($businessType, $admin, 'Initial baseline before draft-only base price edit.');
    $draft = $catalogs->captureDraft($businessType, $admin, 'Draft-only pricing change');
    $sourcePriceKey = 'id:'.(int) $draft->snapshot['base_prices'][0]['id'];
    $effectiveAt = CarbonImmutable::now('UTC')->subMinute();

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.base-prices.store', [$businessType, $draft]), [
            'source_price_key' => $sourcePriceKey,
            'amount' => '650.00',
            'starts_at' => $effectiveAt->format('Y-m-d\\TH:i'),
            'reason' => 'Approved commercial pricing proposal.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $updatedDraft = $draft->fresh();
    $draftPrices = $updatedDraft->snapshot['base_prices'];
    $replacement = collect($draftPrices)->first(fn ($price) => is_array($price)
        && (int) ($price['amount_minor'] ?? 0) === 65000
        && (string) data_get($price, 'metadata.replaces_source_price_key') === $sourcePriceKey);

    expect($updatedDraft->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($updatedDraft->validation_report)->toBeNull()
        ->and(count($draftPrices))->toBe(2)
        ->and($draftPrices[0]['ends_at'])->not->toBeNull()
        ->and($replacement)->not->toBeNull()
        ->and($replacement['starts_at'])->toBe($draftPrices[0]['ends_at']);

    $secondEffectiveAt = $effectiveAt->addMinute();

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.base-prices.store', [$businessType, $draft]), [
            'source_price_key' => 'draft:'.$replacement['draft_key'],
            'amount' => '700.00',
            'starts_at' => $secondEffectiveAt->format('Y-m-d\\TH:i'),
            'reason' => 'Second pricing iteration.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $finalDraft = $draft->fresh();
    $finalPrices = $finalDraft->snapshot['base_prices'];
    $firstReplacementAfterSecond = collect($finalPrices)->first(fn ($price) => is_array($price)
        && (string) ($price['draft_key'] ?? '') === (string) $replacement['draft_key']);
    $secondReplacement = collect($finalPrices)->first(fn ($price) => is_array($price)
        && (int) ($price['amount_minor'] ?? 0) === 70000
        && (string) data_get($price, 'metadata.replaces_source_price_key') === 'draft:'.$replacement['draft_key']);

    expect($finalDraft->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($finalDraft->validation_report)->toBeNull()
        ->and(count($finalPrices))->toBe(3)
        ->and($firstReplacementAfterSecond)->not->toBeNull()
        ->and($secondReplacement)->not->toBeNull()
        ->and($firstReplacementAfterSecond['ends_at'])->toBe($secondReplacement['starts_at'])
        ->and($livePrice->fresh()->getAttributes())->toBe($originalLiveAttributes)
        ->and(BusinessTypePrice::query()->count())->toBe(1);

    $report = $catalogs->validateDraft($finalDraft);

    expectCommercialCatalogValidationToPass($report, 'two-step base-price replacement validation');
    $persistedSource = collect($finalPrices)->first(
        fn ($price) => (int) ($price['id'] ?? 0) === (int) $draft->source_snapshot['base_prices'][0]['id'],
    );

    expect($persistedSource['amount_minor'])->toBe($draft->source_snapshot['base_prices'][0]['amount_minor'])
        ->and($finalDraft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated);
});

test('platform admins can run a read-only renewal preview from a validated catalog version', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $pricePayload = commercialCatalogPricePayload();

    commercialCatalogSeedBasePrice($businessType, $pricePayload);

    $catalogs = app(CommercialCatalogVersionService::class);
    $baseline = commercialCatalogPublishedBaseline($businessType, $admin, 'Initial live industry pricing baseline for renewal replay.');

    $candidate = $catalogs->captureDraft($businessType, $admin, 'Candidate renewal pricing');
    $candidate = commercialCatalogDraftWithBasePriceChange(
        $catalogs,
        $candidate,
        65000,
        'Raise the mandatory industry base price for renewal comparison.',
    );

    $report = $catalogs->validateDraft($candidate);

    expectCommercialCatalogValidationToPass($report, 'catalog renewal validation');
    expect($candidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated)
        ->and($candidate->fresh()->source_version_id)->toBe($baseline->getKey());

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.renewal-preview', [$businessType, $candidate]))
        ->assertRedirect()
        ->assertSessionHas('commercial_catalog_renewal_preview.preview.renewal_replay.source_live_alignment.verified', true)
        ->assertSessionHas('commercial_catalog_renewal_preview.preview.renewal_replay.summary.accounts_scanned', 0);

    $this->actingAs($admin)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Renewal impact replay')
        ->assertSee('Published baseline alignment with live base prices and group rules was verified')
        ->assertSee('Read-only');
});

test('non platform users cannot capture commercial catalog versions', function (): void {
    $user = User::factory()->create();
    $businessType = commercialCatalogType();

    $this->actingAs($user)
        ->post(route('admin.commercial-catalog.versions.store', $businessType), [
            'change_summary' => 'Unauthorized attempt',
        ])
        ->assertForbidden();

    expect(CommercialCatalogVersion::query()->count())->toBe(0);
});

test('commercial catalog maker cannot approve their own submission and an independent reviewer can approve without publishing', function (): void {
    $maker = commercialCatalogAdmin();
    $reviewer = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $livePrice = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->firstOrFail();
    $livePriceBefore = $livePrice->getAttributes();

    $catalogs = app(CommercialCatalogVersionService::class);
    $baseline = commercialCatalogPublishedBaseline($businessType, $maker, 'Initial published source baseline for independent commercial review.');

    $candidate = $catalogs->captureDraft($businessType, $maker, 'Independent review candidate');
    $candidate = commercialCatalogDraftWithBasePriceChange(
        $catalogs,
        $candidate,
        65000,
        'Propose the mandatory base price for independent review.',
    );

    $validation = $catalogs->validateDraft($candidate);

    expectCommercialCatalogValidationToPass($validation, 'independent review candidate validation');
    expect($candidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated);

    $this->actingAs($maker)
        ->post(route('admin.commercial-catalog.versions.renewal-preview', [$businessType, $candidate]))
        ->assertRedirect()
        ->assertSessionHas('commercial_catalog_renewal_preview.preview.renewal_replay.source_live_alignment.verified', true);

    $candidate->refresh();

    expect(data_get($candidate->metadata, 'renewal_impact_preview.candidate_checksum'))
        ->toBe($candidate->snapshot_checksum)
        ->and(data_get($candidate->metadata, 'renewal_impact_preview.source_live_alignment_verified'))
        ->toBeTrue();

    $this->actingAs($maker)
        ->post(route('admin.commercial-catalog.versions.submit', [$businessType, $candidate]))
        ->assertRedirect()
        ->assertSessionHas('status');

    $pending = $candidate->fresh();

    expect($pending->status)->toBe(CommercialCatalogVersionStatus::PendingApproval)
        ->and($pending->submitted_by_user_id)->toBe($maker->getKey())
        ->and($pending->submitted_at)->not->toBeNull();

    $this->actingAs($maker)
        ->from(route('admin.commercial-catalog.index'))
        ->post(route('admin.commercial-catalog.versions.approve', [$businessType, $pending]))
        ->assertRedirect(route('admin.commercial-catalog.index'))
        ->assertSessionHasErrors('catalog_approval');

    expect($pending->fresh()->status)->toBe(CommercialCatalogVersionStatus::PendingApproval)
        ->and($pending->fresh()->approved_by_user_id)->toBeNull();

    $this->actingAs($reviewer)
        ->post(route('admin.commercial-catalog.versions.approve', [$businessType, $pending]))
        ->assertRedirect()
        ->assertSessionHas('status');

    $approved = $candidate->fresh();

    expect($approved->status)->toBe(CommercialCatalogVersionStatus::Approved)
        ->and($approved->submitted_by_user_id)->toBe($maker->getKey())
        ->and($approved->approved_by_user_id)->toBe($reviewer->getKey())
        ->and($approved->approved_at)->not->toBeNull()
        ->and(data_get($approved->metadata, 'review_decision.action'))->toBe('approved')
        ->and(data_get($approved->metadata, 'review_decision.publication_status'))->toBe('not_published')
        ->and(data_get($approved->metadata, 'renewal_impact_preview.candidate_checksum'))->toBe($approved->snapshot_checksum)
        ->and($approved->fresh()->status)->not->toBe(CommercialCatalogVersionStatus::Published)
        ->and($baseline->fresh()->status)->toBe(CommercialCatalogVersionStatus::Published)
        ->and($livePrice->fresh()->getAttributes())->toBe($livePriceBefore)
        ->and(BusinessTypePrice::query()->count())->toBe(1);

    $this->actingAs($reviewer)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Approved · not published')
        ->assertSee($reviewer->name);
});

test('an independent catalog reviewer can reject a pending version with an auditable reason', function (): void {
    $maker = commercialCatalogAdmin();
    $reviewer = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $catalogs = app(CommercialCatalogVersionService::class);
    $baseline = commercialCatalogPublishedBaseline($businessType, $maker, 'Initial published source baseline for independent commercial review.');

    $candidate = $catalogs->captureDraft($businessType, $maker, 'Candidate requiring review');
    $candidate = commercialCatalogDraftWithBasePriceChange(
        $catalogs,
        $candidate,
        67500,
        'Prepare a reviewed price proposal for the rejection path.',
    );

    expectCommercialCatalogValidationToPass($catalogs->validateDraft($candidate), 'catalog review validation');

    $this->actingAs($maker)
        ->post(route('admin.commercial-catalog.versions.renewal-preview', [$businessType, $candidate]))
        ->assertRedirect();

    $this->actingAs($maker)
        ->post(route('admin.commercial-catalog.versions.submit', [$businessType, $candidate]))
        ->assertRedirect();

    $pending = $candidate->fresh();

    $this->actingAs($maker)
        ->from(route('admin.commercial-catalog.index'))
        ->post(route('admin.commercial-catalog.versions.reject', [$businessType, $pending]), [
            'reason' => 'Pricing rationale needs another finance review.',
        ])
        ->assertRedirect(route('admin.commercial-catalog.index'))
        ->assertSessionHasErrors('catalog_rejection');

    expect($pending->fresh()->status)->toBe(CommercialCatalogVersionStatus::PendingApproval);

    $reason = 'The effective date does not match the approved commercial plan.';

    $this->actingAs($reviewer)
        ->post(route('admin.commercial-catalog.versions.reject', [$businessType, $pending]), [
            'reason' => $reason,
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $rejected = $candidate->fresh();

    expect($rejected->status)->toBe(CommercialCatalogVersionStatus::Rejected)
        ->and(data_get($rejected->metadata, 'review_decision.action'))->toBe('rejected')
        ->and(data_get($rejected->metadata, 'review_decision.reviewer_id'))->toBe($reviewer->getKey())
        ->and(data_get($rejected->metadata, 'review_decision.reason'))->toBe($reason)
        ->and($rejected->approved_by_user_id)->toBeNull()
        ->and($baseline->fresh()->status)->toBe(CommercialCatalogVersionStatus::Published);
});

test('a validated catalog version cannot be submitted without a matching live-aligned renewal preview', function (): void {
    $maker = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $catalogs = app(CommercialCatalogVersionService::class);
    $baseline = commercialCatalogPublishedBaseline($businessType, $maker, 'Initial published source baseline for independent commercial review.');

    $candidate = $catalogs->captureDraft($businessType, $maker, 'Candidate without impact evidence');
    $candidate = commercialCatalogDraftWithBasePriceChange(
        $catalogs,
        $candidate,
        68000,
        'Create a pricing change without renewal preview evidence.',
    );

    expect($catalogs->validateDraft($candidate)['valid'])->toBeTrue();

    $this->actingAs($maker)
        ->from(route('admin.commercial-catalog.index'))
        ->post(route('admin.commercial-catalog.versions.submit', [$businessType, $candidate]))
        ->assertRedirect(route('admin.commercial-catalog.index'))
        ->assertSessionHasErrors('catalog_submission');

    expect($candidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated)
        ->and($candidate->fresh()->submitted_by_user_id)->toBeNull();
});

test('checker approval stops and refreshes evidence when renewal impact changed after review preview', function (): void {
    $maker = commercialCatalogAdmin();
    $reviewer = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $catalogs = app(CommercialCatalogVersionService::class);
    $baseline = commercialCatalogPublishedBaseline($businessType, $maker, 'Initial published source baseline for independent commercial review.');

    $candidate = $catalogs->captureDraft($businessType, $maker, 'Candidate subject to independent review');
    $candidate = commercialCatalogDraftWithBasePriceChange(
        $catalogs,
        $candidate,
        69000,
        'Create a proposal for a refreshed financial review.',
    );

    expect($catalogs->validateDraft($candidate)['valid'])->toBeTrue();

    $this->actingAs($maker)
        ->post(route('admin.commercial-catalog.versions.renewal-preview', [$businessType, $candidate]))
        ->assertRedirect();

    $this->actingAs($maker)
        ->post(route('admin.commercial-catalog.versions.submit', [$businessType, $candidate]))
        ->assertRedirect();

    $pending = $candidate->fresh();
    $previousFingerprint = data_get($pending->metadata, 'renewal_impact_preview.impact_fingerprint');

    $owner = User::factory()->create(['name' => 'Replay Scope Change Owner']);
    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => 'Replay Scope Change Workspace',
        'name_en' => 'Replay Scope Change Workspace',
        'name_ar' => 'مساحة اختبار تحديث المراجعة',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    // Adding a suspended billing profile changes the live replay population,
    // but it must not be treated as a billable financial delta.
    app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Suspended,
        'next_invoice_at' => CarbonImmutable::now('UTC')->addDays(5),
    ]));

    expect(fn () => $catalogs->approveForReview(
        $pending,
        $reviewer,
        app(CommercialCatalogRenewalImpactReplayService::class),
    ))->toThrow(LogicException::class, 'renewal impact changed since the reviewer last opened it');

    $refreshed = $candidate->fresh();

    expect($refreshed->status)->toBe(CommercialCatalogVersionStatus::PendingApproval)
        ->and($refreshed->approved_by_user_id)->toBeNull()
        ->and(data_get($refreshed->metadata, 'review_refresh_required_by'))->toBe($reviewer->getKey())
        ->and(data_get($refreshed->metadata, 'review_refresh_required_at'))->not->toBeNull()
        ->and(data_get($refreshed->metadata, 'renewal_impact_preview.impact_fingerprint'))->not->toBe($previousFingerprint)
        ->and(data_get($refreshed->metadata, 'renewal_impact_preview.summary.accounts_scanned'))->toBe(1)
        ->and(data_get($refreshed->metadata, 'renewal_impact_preview.summary.excluded_accounts'))->toBe(1)
        ->and(data_get($refreshed->metadata, 'renewal_impact_preview.exclusion_counts.account_not_billable'))->toBe(1)
        ->and(data_get($refreshed->metadata, 'renewal_impact_preview.evidence_checksum'))->not->toBeNull();
});

test('platform admin can add a group-price rule to a detached draft without mutating live pricing', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    commercialCatalogSeedBasePrice($businessType);

    $catalogs = app(CommercialCatalogVersionService::class);
    $baseline = commercialCatalogPublishedBaseline($businessType, $admin, 'Initial published source baseline for group pricing.');

    $candidate = $catalogs->captureDraft($businessType, $admin, 'Draft configuration discount');
    $livePriceCountBefore = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->count();
    $liveRuleCountBefore = BusinessTypePriceRule::query()
        ->where('business_type_id', $businessType->getKey())
        ->count();

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.price-rules.store', [$businessType, $candidate]), [
            'name' => 'Inventory configuration discount',
            'module_keys' => ['inventory'],
            'rule_type' => 'percentage_discount',
            'percentage' => '12.50',
            'currency' => 'EGP',
            'billing_period' => PlanBillingPeriod::Monthly->value,
            'application_scope' => 'renewals',
            'priority' => 120,
            'starts_at' => CarbonImmutable::now('UTC')->addDay()->format('Y-m-d\\TH:i'),
            'reason' => 'Candidate pricing proposal for finance review.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $updatedCandidate = $candidate->fresh();
    $draftRule = $updatedCandidate->snapshot['price_rules'][0] ?? [];

    $this->actingAs($admin)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Add a group-price rule to this draft')
        ->assertSee('Inventory configuration discount');

    expect($updatedCandidate->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($updatedCandidate->validation_report)->toBeNull()
        ->and($draftRule['id'])->toBeNull()
        ->and($draftRule['draft_key'])->not->toBeEmpty()
        ->and($draftRule['configuration_key'])->toBe(WorkspaceConfigurationPricingService::configurationKey(['inventory']))
        ->and($draftRule['module_keys'])->toBe(['inventory'])
        ->and($draftRule['rule_type'])->toBe('percentage_discount')
        ->and($draftRule['percentage_basis_points'])->toBe(1250)
        ->and($draftRule['application_scope'])->toBe('renewals')
        ->and($draftRule['priority'])->toBe(120)
        ->and(data_get($draftRule, 'metadata.draft_only'))->toBeTrue()
        ->and(BusinessTypePrice::query()->where('business_type_id', $businessType->getKey())->count())->toBe($livePriceCountBefore)
        ->and(BusinessTypePriceRule::query()->where('business_type_id', $businessType->getKey())->count())->toBe($liveRuleCountBefore);

    expectCommercialCatalogValidationToPass($catalogs->validateDraft($updatedCandidate), 'group rule draft validation');
    expect($updatedCandidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated);
});

test('platform admin can change module availability inside a draft without mutating live rules', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    commercialCatalogMakePaidOptional($businessType, $inventory);

    $liveRule = BusinessTypeModuleRule::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('module_id', $inventory->getKey())
        ->firstOrFail();
    $liveRuleBefore = commercialCatalogRawPriceRuleSnapshot($liveRule);

    $catalogs = app(CommercialCatalogVersionService::class);
    commercialCatalogPublishedBaseline($businessType, $admin, 'Initial baseline before draft module availability change.');
    $candidate = $catalogs->captureDraft($businessType, $admin, 'Draft module availability change');
    $checksumBefore = $candidate->snapshot_checksum;

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.modules.rule', [$businessType, $candidate, $inventory]), [
            'availability' => BusinessTypeModuleAvailability::OptionalFree->value,
            'display_order' => 42,
            'reason' => 'Include inventory as a free salon option in this candidate.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $updatedCandidate = $candidate->fresh();
    $draftRule = collect($updatedCandidate->snapshot['module_rules'])
        ->first(fn ($entry) => (int) data_get($entry, 'module.id') === (int) $inventory->getKey());

    $this->actingAs($admin)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Change module availability in this draft')
        ->assertSee('Save to draft only');

    expect($updatedCandidate->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($updatedCandidate->validation_report)->toBeNull()
        ->and($updatedCandidate->snapshot_checksum)->not->toBe($checksumBefore)
        ->and(data_get($draftRule, 'rule.id'))->toBe($liveRule->getKey())
        ->and(data_get($draftRule, 'rule.availability'))->toBe(BusinessTypeModuleAvailability::OptionalFree->value)
        ->and(data_get($draftRule, 'rule.display_order'))->toBe(42)
        ->and(data_get($draftRule, 'rule.trial_access_enabled'))->toBeFalse()
        ->and(data_get($draftRule, 'rule.metadata.draft_only'))->toBeTrue()
        ->and(data_get($draftRule, 'rule.metadata.change_reason'))->toBe('Include inventory as a free salon option in this candidate.')
        ->and(commercialCatalogRawPriceRuleSnapshot($liveRule))->toBe($liveRuleBefore);
});

test('draft module availability can add a detached rule and protects essential modules', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();

    BusinessTypeModuleRule::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('module_id', $inventory->getKey())
        ->delete();

    $inventory->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => true,
    ])->save();

    expect(BusinessTypeModuleRule::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('module_id', $inventory->getKey())
        ->exists())->toBeFalse();

    commercialCatalogPublishedBaseline($businessType, $admin, 'Initial baseline before optional module trial rule test.');
    $candidate = app(CommercialCatalogVersionService::class)
        ->captureDraft($businessType, $admin, 'Draft optional module rule');

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.modules.rule', [$businessType, $candidate, $inventory]), [
            'availability' => BusinessTypeModuleAvailability::OptionalPaid->value,
            'display_order' => 25,
            'trial_access_enabled' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $draftRule = collect($candidate->fresh()->snapshot['module_rules'])
        ->first(fn ($entry) => (int) data_get($entry, 'module.id') === (int) $inventory->getKey());

    expect(data_get($draftRule, 'rule.id'))->toBeNull()
        ->and(data_get($draftRule, 'draft_key'))->not->toBeEmpty()
        ->and(data_get($draftRule, 'rule.availability'))->toBe(BusinessTypeModuleAvailability::OptionalPaid->value)
        ->and(data_get($draftRule, 'rule.trial_access_enabled'))->toBeTrue()
        ->and(BusinessTypeModuleRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $inventory->getKey())
            ->exists())->toBeFalse();

    $coreModule = Module::query()->where('is_core', true)->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.modules.rule', [$businessType, $candidate, $coreModule]), [
            'availability' => BusinessTypeModuleAvailability::Unavailable->value,
            'display_order' => 1,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('draft_module_rule');

    expect($candidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and(BusinessTypeModuleRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $coreModule->getKey())
            ->exists())->toBeFalse();
});

test('draft optional-free module cannot be configured with paid-trial access', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    commercialCatalogPublishedBaseline($businessType, $admin, 'Initial baseline before invalid trial configuration test.');
    $candidate = app(CommercialCatalogVersionService::class)
        ->captureDraft($businessType, $admin, 'Reject invalid draft trial configuration');
    $checksumBefore = $candidate->snapshot_checksum;

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.modules.rule', [$businessType, $candidate, $inventory]), [
            'availability' => BusinessTypeModuleAvailability::OptionalFree->value,
            'display_order' => 10,
            'trial_access_enabled' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('draft_module_rule');

    $unchangedDraftRule = collect($candidate->fresh()->snapshot['module_rules'])
        ->first(fn ($entry) => (int) data_get($entry, 'module.id') === (int) $inventory->getKey());

    expect($candidate->fresh()->snapshot_checksum)->toBe($checksumBefore)
        ->and(data_get($unchangedDraftRule, 'rule.availability'))->toBe(BusinessTypeModuleAvailability::OptionalPaid->value);
});

test('platform admin can add and replace an industry module price inside a detached draft', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    $catalogs = app(CommercialCatalogVersionService::class);
    $baseline = commercialCatalogPublishedBaseline($businessType, $admin, 'Initial published source baseline for industry module pricing.');

    $candidate = $catalogs->captureDraft($businessType, $admin, 'Draft inventory module price');
    $livePricesBefore = BusinessTypeModulePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('module_id', $inventory->getKey())
        ->get()
        ->map(fn (BusinessTypeModulePrice $price) => $price->getAttributes())
        ->all();

    $startsAt = CarbonImmutable::now('UTC')->addDay()->startOfMinute();

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.modules.prices.store', [$businessType, $candidate, $inventory]), [
            'amount' => '75.50',
            'currency' => 'EGP',
            'billing_period' => PlanBillingPeriod::Monthly->value,
            'application_scope' => 'both',
            'starts_at' => $startsAt->format('Y-m-d\\TH:i'),
            'ends_at' => '',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $firstDraftPrice = $candidate->fresh()->snapshot['module_prices'][0] ?? [];
    $firstPrice = (array) ($firstDraftPrice['price'] ?? []);

    $this->actingAs($admin)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Add price to draft only')
        ->assertSee('Industry prices in this draft');

    expect($candidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($candidate->fresh()->validation_report)->toBeNull()
        ->and(data_get($firstDraftPrice, 'module.key'))->toBe('inventory')
        ->and($firstPrice['id'])->toBeNull()
        ->and($firstPrice['draft_key'])->not->toBeEmpty()
        ->and($firstPrice['amount_minor'])->toBe(7550)
        ->and($firstPrice['application_scope'])->toBe('both')
        ->and(data_get($firstPrice, 'metadata.draft_only'))->toBeTrue()
        ->and(BusinessTypeModulePrice::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $inventory->getKey())
            ->count())->toBe(0);

    $replacementStartsAt = $startsAt->addHour();

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.modules.prices.replace', [$businessType, $candidate, $inventory]), [
            'source_price_key' => 'draft:'.$firstPrice['draft_key'],
            'amount' => '85.00',
            'starts_at' => $replacementStartsAt->format('Y-m-d\\TH:i'),
            'reason' => 'Draft-only module repricing proposal.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $updatedDraft = $candidate->fresh();
    $draftPrices = collect($updatedDraft->snapshot['module_prices']);
    $closedPrice = $draftPrices->first(
        fn ($entry) => data_get($entry, 'price.draft_key') === $firstPrice['draft_key'],
    );
    $replacement = $draftPrices->first(
        fn ($entry) => data_get($entry, 'price.amount_minor') === 8500,
    );

    expect($updatedDraft->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($updatedDraft->validation_report)->toBeNull()
        ->and($draftPrices)->toHaveCount(2)
        ->and(data_get($closedPrice, 'price.ends_at'))->toBe(data_get($replacement, 'price.starts_at'))
        ->and(data_get($replacement, 'price.id'))->toBeNull()
        ->and(data_get($replacement, 'price.metadata.draft_only'))->toBeTrue()
        ->and(BusinessTypeModulePrice::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $inventory->getKey())
            ->get()
            ->map(fn (BusinessTypeModulePrice $price) => $price->getAttributes())
            ->all())->toBe($livePricesBefore);

    expectCommercialCatalogValidationToPass($catalogs->validateDraft($updatedDraft), 'module price draft validation');
    expect($updatedDraft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated);
});

test('platform admin can replace a group-price rule in a draft without mutating live pricing', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    $sourceStartsAt = CarbonImmutable::now('UTC')->subDays(3)->startOfMinute();
    $liveRule = BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Inventory configuration discount',
        'configuration_key' => WorkspaceConfigurationPricingService::configurationKey(['inventory']),
        'module_keys' => ['inventory'],
        'rule_type' => BusinessTypePriceRuleType::PercentageDiscount,
        'value_minor' => null,
        'percentage_basis_points' => 1000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'application_scope' => 'renewals',
        'priority' => 120,
        'is_active' => true,
        'starts_at' => $sourceStartsAt,
        'ends_at' => null,
        'created_by_user_id' => $admin->getKey(),
        'metadata' => ['origin' => 'fixture'],
    ]);
    $liveRuleBefore = commercialCatalogRawPriceRuleSnapshot($liveRule);

    $catalogs = app(CommercialCatalogVersionService::class);
    commercialCatalogPublishedBaseline($businessType, $admin, 'Initial baseline before group rule replacement.');
    $candidate = $catalogs->captureDraft($businessType, $admin, 'Replace a group-price rule');
    $replacementStartsAt = CarbonImmutable::now('UTC')->addDays(2)->startOfMinute();

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.price-rules.replace', [$businessType, $candidate]), [
            'source_rule_key' => 'id:'.$liveRule->getKey(),
            'percentage' => '15.00',
            'starts_at' => $replacementStartsAt->format('Y-m-d\\TH:i'),
            'reason' => 'Approved percentage refresh for the next billing window.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $updatedCandidate = $candidate->fresh();
    $draftRules = collect($updatedCandidate->snapshot['price_rules']);
    $closedSource = $draftRules->first(
        fn ($rule) => (int) ($rule['id'] ?? 0) === (int) $liveRule->getKey(),
    );
    $replacement = $draftRules->first(
        fn ($rule) => data_get($rule, 'metadata.replacement_of') === 'id:'.$liveRule->getKey(),
    );

    $this->actingAs($admin)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Schedule a replacement')
        ->assertSee('Deactivate in this draft');

    expect($draftRules)->toHaveCount(2)
        ->and(data_get($closedSource, 'ends_at'))->toBe(data_get($replacement, 'starts_at'))
        ->and(data_get($replacement, 'id'))->toBeNull()
        ->and(data_get($replacement, 'draft_key'))->not->toBeEmpty()
        ->and(data_get($replacement, 'percentage_basis_points'))->toBe(1500)
        ->and(data_get($replacement, 'value_minor'))->toBeNull()
        ->and(data_get($replacement, 'metadata.draft_only'))->toBeTrue()
        ->and($updatedCandidate->validation_report)->toBeNull()
        ->and(commercialCatalogRawPriceRuleSnapshot($liveRule))->toBe($liveRuleBefore);

    expectCommercialCatalogValidationToPass($catalogs->validateDraft($updatedCandidate), 'draft group rule validation');
    expect($updatedCandidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated);
});

test('platform admin can deactivate a group-price rule in a draft while retaining its history', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    $sourceStartsAt = CarbonImmutable::now('UTC')->subDays(2)->startOfMinute();
    $liveRule = BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Inventory fixed discount',
        'configuration_key' => WorkspaceConfigurationPricingService::configurationKey(['inventory']),
        'module_keys' => ['inventory'],
        'rule_type' => BusinessTypePriceRuleType::FixedDiscount,
        'value_minor' => 2500,
        'percentage_basis_points' => null,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'application_scope' => 'renewals',
        'priority' => 130,
        'is_active' => true,
        'starts_at' => $sourceStartsAt,
        'ends_at' => null,
        'created_by_user_id' => $admin->getKey(),
        'metadata' => ['origin' => 'fixture'],
    ]);
    $liveRuleBefore = commercialCatalogRawPriceRuleSnapshot($liveRule);

    $catalogs = app(CommercialCatalogVersionService::class);
    commercialCatalogPublishedBaseline($businessType, $admin, 'Initial baseline before group rule deactivation.');
    $candidate = $catalogs->captureDraft($businessType, $admin, 'Deactivate a group-price rule');

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.versions.price-rules.deactivate', [$businessType, $candidate]), [
            'source_rule_key' => 'id:'.$liveRule->getKey(),
            'reason' => 'Commercial offer withdrawn before release.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $updatedCandidate = $candidate->fresh();
    $draftRule = collect($updatedCandidate->snapshot['price_rules'])
        ->first(fn ($rule) => (int) ($rule['id'] ?? 0) === (int) $liveRule->getKey());

    expect($draftRule)->not->toBeNull()
        ->and(data_get($draftRule, 'is_active'))->toBeFalse()
        ->and(data_get($draftRule, 'metadata.draft_only'))->toBeTrue()
        ->and(data_get($draftRule, 'metadata.deactivation_reason'))->toBe('Commercial offer withdrawn before release.')
        ->and(data_get($draftRule, 'starts_at'))->not->toBeEmpty()
        ->and(data_get($draftRule, 'ends_at'))->toBeNull()
        ->and($updatedCandidate->validation_report)->toBeNull()
        ->and(commercialCatalogRawPriceRuleSnapshot($liveRule))->toBe($liveRuleBefore);

    expect($catalogs->validateDraft($updatedCandidate)['valid'])->toBeTrue()
        ->and($updatedCandidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated);
});

test('platform admin can capture an initial published industry baseline without mutating live prices', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $liveBasePrices = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->get()
        ->map(fn (BusinessTypePrice $price) => $price->getAttributes())
        ->all();

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.baseline', $businessType), [
            'reason' => 'Initial live catalog baseline approved for controlled pricing governance.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $baseline = CommercialCatalogVersion::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('status', CommercialCatalogVersionStatus::Published->value)
        ->firstOrFail();
    $event = CommercialCatalogPublicationEvent::query()
        ->where('version_id', $baseline->getKey())
        ->firstOrFail();

    expect($baseline->source_version_id)->toBeNull()
        ->and($baseline->source_checksum)->toBe($baseline->snapshot_checksum)
        ->and($baseline->source_snapshot)->toBe($baseline->snapshot)
        ->and($baseline->published_by_user_id)->toBe($admin->getKey())
        ->and(data_get($baseline->metadata, 'publication.event_type'))->toBe('baseline')
        ->and($event->event_type)->toBe('baseline')
        ->and($event->previous_published_version_id)->toBeNull()
        ->and($event->published_snapshot_checksum)->toBe($baseline->snapshot_checksum)
        ->and(BusinessTypePrice::query()
            ->where('business_type_id', $businessType->getKey())
            ->get()
            ->map(fn (BusinessTypePrice $price) => $price->getAttributes())
            ->all())->toBe($liveBasePrices);

    $this->actingAs($admin)
        ->post(route('admin.commercial-catalog.baseline', $businessType), [
            'reason' => 'Attempt to create a second initial baseline.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('catalog_baseline');

    expect(CommercialCatalogVersion::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('status', CommercialCatalogVersionStatus::Published->value)
        ->count())->toBe(1);
});

test('approved industry catalog publishes all four industry pricing sections atomically and supersedes its source', function (): void {
    $maker = commercialCatalogAdmin();
    $reviewer = commercialCatalogAdmin();
    $publisher = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    commercialCatalogSeedBasePrice($businessType);

    $liveBasePrice = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->firstOrFail();

    $baseline = commercialCatalogPublishedBaseline(
        $businessType,
        $maker,
        'Initial source baseline before atomic industry catalog publish.',
    );

    $catalogs = app(CommercialCatalogVersionService::class);
    $draft = $catalogs->captureDraft($businessType, $maker, 'Publish a complete salon commercial catalog');
    $baseReplacementStartsAt = CarbonImmutable::now('UTC')->addDays(2)->startOfMinute();
    $moduleStartsAt = CarbonImmutable::now('UTC')->addDays(2)->startOfMinute();

    $draft = $catalogs->replaceDraftBasePrice(
        $draft,
        'id:'.$liveBasePrice->getKey(),
        65000,
        $baseReplacementStartsAt,
        'Updated mandatory salon subscription after finance review.',
    );

    $draft = $catalogs->setDraftModuleAvailability(
        $draft,
        'inventory',
        BusinessTypeModuleAvailability::OptionalPaid,
        42,
        true,
        'Enable the optional inventory module with controlled trial access.',
    );

    $draft = $catalogs->addDraftModulePrice(
        $draft,
        'inventory',
        15900,
        'EGP',
        PlanBillingPeriod::Monthly,
        'both',
        $moduleStartsAt,
        null,
    );

    $draft = $catalogs->addDraftPriceRule(
        $draft,
        'Inventory bundle renewal discount',
        ['inventory'],
        BusinessTypePriceRuleType::PercentageDiscount,
        null,
        1250,
        'EGP',
        PlanBillingPeriod::Monthly,
        'both',
        125,
        $moduleStartsAt,
        'A controlled group offer for inventory-enabled salon workspaces.',
    );

    $validation = $catalogs->validateDraft($draft);

    expect($validation['valid'])->toBeTrue()
        ->and($draft->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated);

    $replay = app(CommercialCatalogRenewalImpactReplayService::class);
    $catalogs->renewalImpactPreview($draft, $replay);
    $pending = $catalogs->submitForApproval($draft->fresh(), $maker);
    $approved = $catalogs->approveForReview($pending, $reviewer, $replay);
    $approvedCandidateChecksum = $approved->snapshot_checksum;

    $baseCountBeforePublish = BusinessTypePrice::query()->where('business_type_id', $businessType->getKey())->count();
    $moduleRuleCountBeforePublish = BusinessTypeModuleRule::query()->where('business_type_id', $businessType->getKey())->count();
    $modulePriceCountBeforePublish = BusinessTypeModulePrice::query()->where('business_type_id', $businessType->getKey())->count();
    $groupRuleCountBeforePublish = BusinessTypePriceRule::query()->where('business_type_id', $businessType->getKey())->count();

    $this->actingAs($publisher)
        ->post(route('admin.commercial-catalog.versions.publish', [$businessType, $approved]), [
            'reason' => 'Publish the finance-reviewed salon catalog as one atomic release.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $published = $approved->fresh();
    $event = CommercialCatalogPublicationEvent::query()
        ->where('version_id', $published->getKey())
        ->firstOrFail();
    $replacementBasePrice = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('amount_minor', 65000)
        ->firstOrFail();
    $publishedModuleRule = BusinessTypeModuleRule::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('module_id', $inventory->getKey())
        ->firstOrFail();

    expect($published->status)->toBe(CommercialCatalogVersionStatus::Published)
        ->and($published->published_by_user_id)->toBe($publisher->getKey())
        ->and($published->published_at)->not->toBeNull()
        ->and($published->snapshot_checksum)->toBe(platformCommercialCatalogChecksum($published->snapshot))
        ->and(data_get($published->metadata, 'publication.approved_candidate_checksum'))->toBe($approvedCandidateChecksum)
        ->and(data_get($published->metadata, 'publication.event_type'))->toBe('publish')
        ->and($event->event_type)->toBe('publish')
        ->and($event->actor_user_id)->toBe($publisher->getKey())
        ->and($event->previous_published_version_id)->toBe($baseline->getKey())
        ->and($event->approved_candidate_checksum)->toBe($approvedCandidateChecksum)
        ->and($event->published_snapshot_checksum)->toBe($published->snapshot_checksum)
        ->and($baseline->fresh()->status)->toBe(CommercialCatalogVersionStatus::Superseded)
        ->and($baseline->fresh()->superseded_at)->not->toBeNull()
        ->and(BusinessTypePrice::query()->where('business_type_id', $businessType->getKey())->count())->toBe($baseCountBeforePublish + 1)
        ->and($replacementBasePrice->starts_at->toIso8601String())->toBe($baseReplacementStartsAt->toIso8601String())
        ->and($liveBasePrice->fresh()->ends_at)->not->toBeNull()
        ->and($publishedModuleRule->display_order)->toBe(42)
        ->and($publishedModuleRule->trial_access_enabled)->toBeTrue()
        ->and(BusinessTypeModuleRule::query()->where('business_type_id', $businessType->getKey())->count())->toBe($moduleRuleCountBeforePublish)
        ->and(BusinessTypeModulePrice::query()->where('business_type_id', $businessType->getKey())->count())->toBe($modulePriceCountBeforePublish + 1)
        ->and(BusinessTypePriceRule::query()->where('business_type_id', $businessType->getKey())->count())->toBe($groupRuleCountBeforePublish + 1)
        ->and(BusinessTypeModulePrice::query()->where('business_type_id', $businessType->getKey())->firstOrFail()->metadata['published_commercial_catalog_version_id'])->toBe($published->getKey())
        ->and(CommercialCatalogPublicationEvent::query()->count())->toBe(2);

    $this->actingAs($publisher)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Published live version')
        ->assertSee('Publish the finance-reviewed salon catalog as one atomic release.');
});

test('industry catalog rollback creates a new reviewed version and never reactivates historical price rows', function (): void {
    $maker = commercialCatalogAdmin();
    $reviewer = commercialCatalogAdmin();
    $publisher = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $initialPrice = commercialCatalogSeedBasePrice($businessType);
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);
    $initialModulePrice = BusinessTypeModulePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $inventory->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 15900,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
        'created_by_user_id' => $maker->getKey(),
        'metadata' => [],
    ]);
    $initialPriceRule = BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Inventory rollback discount',
        'configuration_key' => WorkspaceConfigurationPricingService::configurationKey(['inventory']),
        'module_keys' => ['inventory'],
        'rule_type' => BusinessTypePriceRuleType::PercentageDiscount,
        'value_minor' => null,
        'percentage_basis_points' => 1000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'application_scope' => 'both',
        'priority' => 120,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay(),
        'ends_at' => null,
        'created_by_user_id' => $maker->getKey(),
        'metadata' => [],
    ]);

    $baseline = commercialCatalogPublishedBaseline(
        $businessType,
        $maker,
        'Original published salon price before rollback regression.',
    );
    $catalogs = app(CommercialCatalogVersionService::class);
    $replay = app(CommercialCatalogRenewalImpactReplayService::class);

    $draft = $catalogs->captureDraft($businessType, $maker, 'Increase salon base price before rollback.');
    $draft = commercialCatalogDraftWithBasePriceChange(
        $catalogs,
        $draft,
        65000,
        'Increase the mandatory salon base price before testing rollback.',
    );
    $validation = $catalogs->validateDraft($draft);
    expectCommercialCatalogValidationToPass($validation, 'pre-rollback catalog validation');

    $catalogs->renewalImpactPreview($draft, $replay);
    $pending = $catalogs->submitForApproval($draft->fresh(), $maker);
    $approved = $catalogs->approveForReview($pending, $reviewer, $replay);
    $published = $catalogs->publishApproved(
        $approved,
        $publisher,
        'Publish the revised salon base price for rollback coverage.',
        $replay,
    );

    $revisedPrice = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('amount_minor', 65000)
        ->firstOrFail();

    expect($baseline->fresh()->status)->toBe(CommercialCatalogVersionStatus::Superseded)
        ->and($published->status)->toBe(CommercialCatalogVersionStatus::Published)
        ->and($initialPrice->fresh()->is_active)->toBeTrue()
        ->and($revisedPrice->is_active)->toBeTrue();

    $this->actingAs($publisher)
        ->get(route('admin.commercial-catalog.index'))
        ->assertOk()
        ->assertSee('Restore as new Draft');

    $this->actingAs($maker)
        ->post(route('admin.commercial-catalog.versions.rollback', [$businessType, $baseline]), [
            'reason' => 'Restore the previous finance-reviewed salon catalog.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $rollbackDraft = CommercialCatalogVersion::query()
        ->where('business_type_id', $businessType->getKey())
        ->orderByDesc('version')
        ->firstOrFail();
    $restoredBasePrice = collect($rollbackDraft->snapshot['base_prices'])
        ->first(fn (array $row): bool => (int) ($row['id'] ?? 0) === 0
            && (int) ($row['amount_minor'] ?? 0) === 50000
            && (bool) ($row['is_active'] ?? false));

    expect($rollbackDraft->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and(data_get($rollbackDraft->metadata, 'rollback.target_version_id'))->toBe($baseline->getKey())
        ->and(data_get($rollbackDraft->metadata, 'rollback.source_version_id'))->toBe($published->getKey())
        ->and(data_get($rollbackDraft->metadata, 'rollback.restored_rows.base_prices'))->toBe(1)
        ->and(data_get($rollbackDraft->metadata, 'rollback.restored_rows.module_prices'))->toBe(1)
        ->and(data_get($rollbackDraft->metadata, 'rollback.restored_rows.price_rules'))->toBe(1)
        ->and($initialPrice->fresh()->is_active)->toBeTrue()
        ->and($revisedPrice->fresh()->is_active)->toBeTrue()
        ->and($initialModulePrice->fresh()->is_active)->toBeTrue()
        ->and($initialPriceRule->fresh()->is_active)->toBeTrue()
        ->and($restoredBasePrice)->toBeArray()
        ->and($restoredBasePrice['id'])->toBeNull();

    $rollbackValidation = $catalogs->validateDraft($rollbackDraft);
    expectCommercialCatalogValidationToPass($rollbackValidation, 'industry rollback Draft validation');
    $catalogs->renewalImpactPreview($rollbackDraft->fresh(), $replay);
    $rollbackPending = $catalogs->submitForApproval($rollbackDraft->fresh(), $maker);
    $rollbackApproved = $catalogs->approveForReview($rollbackPending, $reviewer, $replay);
    $rollbackPublished = $catalogs->publishApproved(
        $rollbackApproved,
        $publisher,
        'Publish rollback to the previous finance-reviewed salon catalog.',
        $replay,
    );

    $rollbackEvent = CommercialCatalogPublicationEvent::query()
        ->where('version_id', $rollbackPublished->getKey())
        ->firstOrFail();
    $activeBasePrices = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('is_active', true)
        ->get();
    $activeModulePrices = BusinessTypeModulePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('module_id', $inventory->getKey())
        ->where('is_active', true)
        ->get();
    $activePriceRules = BusinessTypePriceRule::query()
        ->where('business_type_id', $businessType->getKey())
        ->where('is_active', true)
        ->get();

    expect($rollbackPublished->status)->toBe(CommercialCatalogVersionStatus::Published)
        ->and($published->fresh()->status)->toBe(CommercialCatalogVersionStatus::Superseded)
        ->and($baseline->fresh()->status)->toBe(CommercialCatalogVersionStatus::Superseded)
        ->and($rollbackEvent->event_type)->toBe('rollback')
        ->and($rollbackEvent->previous_published_version_id)->toBe($published->getKey())
        ->and(data_get($rollbackPublished->metadata, 'publication.rollback_target_version_id'))->toBe($baseline->getKey())
        ->and($initialPrice->fresh()->is_active)->toBeFalse()
        ->and($revisedPrice->fresh()->is_active)->toBeFalse()
        ->and($initialModulePrice->fresh()->is_active)->toBeFalse()
        ->and($initialPriceRule->fresh()->is_active)->toBeFalse()
        ->and($activeBasePrices)->toHaveCount(1)
        ->and($activeBasePrices->first()->amount_minor)->toBe(50000)
        ->and((int) $activeBasePrices->first()->getKey())->not->toBe((int) $initialPrice->getKey())
        ->and($activeModulePrices)->toHaveCount(1)
        ->and($activeModulePrices->first()->amount_minor)->toBe(15900)
        ->and((int) $activeModulePrices->first()->getKey())->not->toBe((int) $initialModulePrice->getKey())
        ->and($activePriceRules)->toHaveCount(1)
        ->and($activePriceRules->first()->percentage_basis_points)->toBe(1000)
        ->and((int) $activePriceRules->first()->getKey())->not->toBe((int) $initialPriceRule->getKey());
});

test('industry catalog rollback cannot target the current published version', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    commercialCatalogSeedBasePrice($businessType);
    $baseline = commercialCatalogPublishedBaseline(
        $businessType,
        $admin,
        'Initial current published salon baseline for rollback guard.',
    );

    expect(fn () => app(CommercialCatalogVersionService::class)->captureRollbackDraft(
        $baseline,
        $admin,
        'Try to roll back the already current catalog.',
    ))->toThrow(LogicException::class, 'already the current published catalog');

    expect(CommercialCatalogVersion::query()
        ->where('business_type_id', $businessType->getKey())
        ->count())->toBe(1);
});

test('industry catalog publication fails closed if live source changes after approval', function (): void {
    $maker = commercialCatalogAdmin();
    $reviewer = commercialCatalogAdmin();
    $publisher = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $livePrice = BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->firstOrFail();
    $baseline = commercialCatalogPublishedBaseline(
        $businessType,
        $maker,
        'Initial source baseline before testing publication drift protection.',
    );

    $catalogs = app(CommercialCatalogVersionService::class);
    $draft = $catalogs->captureDraft($businessType, $maker, 'Candidate that must not publish after source drift.');
    $catalogs->replaceDraftBasePrice(
        $draft,
        'id:'.$livePrice->getKey(),
        69000,
        CarbonImmutable::now('UTC')->addDays(2)->startOfMinute(),
        'Proposed base price increase pending review.',
    );

    expectCommercialCatalogValidationToPass($catalogs->validateDraft($draft), 'publisher candidate validation');

    $replay = app(CommercialCatalogRenewalImpactReplayService::class);
    $catalogs->renewalImpactPreview($draft, $replay);
    $pending = $catalogs->submitForApproval($draft->fresh(), $maker);
    $approved = $catalogs->approveForReview($pending, $reviewer, $replay);

    $livePrice->forceFill(['amount_minor' => 99000])->save();
    $baselineCount = BusinessTypePrice::query()->where('business_type_id', $businessType->getKey())->count();
    $publicationEventsBefore = CommercialCatalogPublicationEvent::query()->count();

    expect(fn () => $catalogs->publishApproved(
        $approved,
        $publisher,
        'Attempt publication after live source drift.',
        $replay,
    ))->toThrow(LogicException::class, 'changed after this Draft was captured');

    expect($approved->fresh()->status)->toBe(CommercialCatalogVersionStatus::Approved)
        ->and($livePrice->fresh()->amount_minor)->toBe(99000)
        ->and(BusinessTypePrice::query()->where('business_type_id', $businessType->getKey())->count())->toBe($baselineCount)
        ->and(CommercialCatalogPublicationEvent::query()->count())->toBe($publicationEventsBefore)
        ->and($baseline->fresh()->status)->toBe(CommercialCatalogVersionStatus::Published);
});

test('a commercial catalog maker cannot publish an approved version they created', function (): void {
    $maker = commercialCatalogAdmin();
    $reviewer = commercialCatalogAdmin();
    $businessType = commercialCatalogType();

    commercialCatalogSeedBasePrice($businessType);

    $baseline = commercialCatalogPublishedBaseline($businessType, $maker, 'Initial baseline for publisher independence check.');
    $catalogs = app(CommercialCatalogVersionService::class);
    $draft = $catalogs->captureDraft($businessType, $maker, 'Maker must not publish this candidate.');
    $livePrice = BusinessTypePrice::query()->where('business_type_id', $businessType->getKey())->firstOrFail();
    $catalogs->replaceDraftBasePrice(
        $draft,
        'id:'.$livePrice->getKey(),
        62000,
        CarbonImmutable::now('UTC')->addDays(2)->startOfMinute(),
        'Price change subject to independent publisher.',
    );

    expect($catalogs->validateDraft($draft)['valid'])->toBeTrue();

    $replay = app(CommercialCatalogRenewalImpactReplayService::class);
    $catalogs->renewalImpactPreview($draft, $replay);
    $pending = $catalogs->submitForApproval($draft->fresh(), $maker);
    $approved = $catalogs->approveForReview($pending, $reviewer, $replay);

    expect(fn () => $catalogs->publishApproved(
        $approved,
        $maker,
        'Maker attempts self-publication after independent approval.',
        $replay,
    ))->toThrow(LogicException::class, 'maker cannot publish their own proposal');

    expect($approved->fresh()->status)->toBe(CommercialCatalogVersionStatus::Approved)
        ->and($baseline->fresh()->status)->toBe(CommercialCatalogVersionStatus::Published)
        ->and(CommercialCatalogPublicationEvent::query()->count())->toBe(1);
});

test('draft validation requires active group-price rules to target optional-paid modules in the same snapshot', function (): void {
    $admin = commercialCatalogAdmin();
    $businessType = commercialCatalogType();
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    commercialCatalogMakePaidOptional($businessType, $inventory);

    $liveRule = BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Inventory configuration discount',
        'configuration_key' => WorkspaceConfigurationPricingService::configurationKey(['inventory']),
        'module_keys' => ['inventory'],
        'rule_type' => BusinessTypePriceRuleType::PercentageDiscount,
        'value_minor' => null,
        'percentage_basis_points' => 1000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'application_scope' => 'renewals',
        'priority' => 120,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subDay()->startOfMinute(),
        'ends_at' => null,
        'created_by_user_id' => $admin->getKey(),
        'metadata' => [],
    ]);
    $liveRuleBefore = commercialCatalogRawPriceRuleSnapshot($liveRule);

    $catalogs = app(CommercialCatalogVersionService::class);
    commercialCatalogPublishedBaseline($businessType, $admin, 'Initial baseline before paid-only group rule validation.');
    $candidate = $catalogs->captureDraft($businessType, $admin, 'Free inventory with a paid-only group rule');
    $catalogs->setDraftModuleAvailability(
        $candidate,
        'inventory',
        BusinessTypeModuleAvailability::OptionalFree,
        10,
        false,
        'Make inventory available without a module charge.',
    );

    $invalidReport = $catalogs->validateDraft($candidate);

    expect($invalidReport['valid'])->toBeFalse()
        ->and(collect($invalidReport['errors'])->pluck('code')->all())->toContain('group_price_requires_optional_paid')
        ->and($candidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and(commercialCatalogRawPriceRuleSnapshot($liveRule))->toBe($liveRuleBefore);

    $catalogs->deactivateDraftPriceRule(
        $candidate,
        'id:'.$liveRule->getKey(),
        'The optional paid group offer was retired with the module price.',
    );
    $validReport = $catalogs->validateDraft($candidate);
    expectCommercialCatalogValidationToPass($validReport, 'deactivated group rule validation');

    expect($candidate->fresh()->status)->toBe(CommercialCatalogVersionStatus::Validated)
        ->and(commercialCatalogRawPriceRuleSnapshot($liveRule))->toBe($liveRuleBefore);
});
