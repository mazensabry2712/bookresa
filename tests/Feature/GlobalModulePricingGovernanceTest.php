<?php

use App\Domain\Module\Enums\GlobalModulePricingVersionStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\GlobalModulePricingVersion;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Services\GlobalModulePricingVersionService;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(ModuleSeeder::class);
});

function globalPricingGovernanceAdmin(): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
    ]);

    return $user;
}

function globalPricingGovernanceModule(string $key = 'inventory'): Module
{
    return Module::query()->where('key', $key)->firstOrFail();
}

function globalPricingGovernanceCanonicalize(array $value): array
{
    foreach ($value as $key => $item) {
        if (is_array($item)) {
            $value[$key] = globalPricingGovernanceCanonicalize($item);
        }
    }

    if (!array_is_list($value)) {
        ksort($value);
    }

    return $value;
}

function globalPricingGovernanceChecksum(array $snapshot): string
{
    return hash('sha256', json_encode(
        globalPricingGovernanceCanonicalize($snapshot),
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
    ));
}

function globalPricingGovernanceDate(int $daysFromNow = 1): CarbonImmutable
{
    return CarbonImmutable::now('UTC')->addDays($daysFromNow)->startOfMinute();
}

test('global pricing governance is isolated from industry catalog routes and requires a platform admin', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->get(route('admin.global-module-pricing.index'))
        ->assertOk()
        ->assertSee('Global Module Pricing Governance')
        ->assertSee('Capture global draft')
        ->assertSee('independent review');

    $this->actingAs($user)
        ->get(route('admin.global-module-pricing.index'))
        ->assertForbidden();
});

test('global pricing drafts capture a complete detached platform-wide snapshot', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $service = app(GlobalModulePricingVersionService::class);

    $first = $service->captureDraft($admin, 'Global pricing baseline');
    $second = $service->captureDraft($admin, 'Second global pricing baseline');

    expect($first->version)->toBe(1)
        ->and($first->status)->toBe(GlobalModulePricingVersionStatus::Draft)
        ->and($first->snapshot['schema_version'])->toBe(1)
        ->and(count($first->snapshot['modules']))->toBe(10)
        ->and($first->snapshot_checksum)->toMatch('/^[a-f0-9]{64}$/')
        ->and($first->source_checksum)->toBe($first->snapshot_checksum)
        ->and($second->version)->toBe(2)
        ->and($second->source_version_id)->toBe($first->getKey())
        ->and($second->snapshot_checksum)->toBe($first->snapshot_checksum);
});

test('global pricing mode and price changes stay inside the detached draft until publication exists', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $module = globalPricingGovernanceModule();
    $liveMode = $module->pricing_mode;
    $livePriceCount = ModulePrice::query()->count();
    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($admin, 'Propose inventory add-on pricing');

    $draft = $service->setDraftPricingMode(
        $draft,
        'inventory',
        ModulePricingMode::Paid,
        'Separate inventory as a billable global add-on.',
    );
    $draft = $service->addDraftPrice(
        $draft,
        'inventory',
        'EGP',
        'monthly',
        14900,
        globalPricingGovernanceDate(),
        null,
        'Initial global inventory add-on price.',
    );

    $inventorySnapshot = collect($draft->snapshot['modules'])
        ->first(fn (array $entry): bool => data_get($entry, 'module.key') === 'inventory');

    expect(data_get($inventorySnapshot, 'module.pricing_mode'))->toBe('paid')
        ->and($inventorySnapshot['global_prices'])->toHaveCount(1)
        ->and($draft->snapshot_checksum)->not->toBe($draft->source_checksum)
        ->and($draft->validation_report)->toBeNull()
        ->and($module->fresh()->pricing_mode)->toBe($liveMode)
        ->and(ModulePrice::query()->count())->toBe($livePriceCount);

    $report = $service->validateDraft($draft);

    expect($report['valid'])->toBeTrue()
        ->and($report['errors'])->toBe([])
        ->and($draft->fresh()->status)->toBe(GlobalModulePricingVersionStatus::Validated)
        ->and($module->fresh()->pricing_mode)->toBe($liveMode)
        ->and(ModulePrice::query()->count())->toBe($livePriceCount);
});

test('global pricing draft rejects overlapping price windows', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($admin);
    $draft = $service->setDraftPricingMode($draft, 'inventory', ModulePricingMode::Paid, 'Paid mode for overlap test.');

    $draft = $service->addDraftPrice(
        $draft,
        'inventory',
        'EGP',
        'monthly',
        10000,
        globalPricingGovernanceDate(1),
        globalPricingGovernanceDate(4),
    );

    expect(fn () => $service->addDraftPrice(
        $draft,
        'inventory',
        'EGP',
        'monthly',
        12000,
        globalPricingGovernanceDate(2),
        globalPricingGovernanceDate(5),
    ))->toThrow(LogicException::class, 'already overlaps');
});

test('core modules cannot be changed to paid or receive global prices in a draft', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($admin);

    expect(fn () => $service->setDraftPricingMode(
        $draft,
        'appointments',
        ModulePricingMode::Paid,
        'Attempt to price a core module.',
    ))->toThrow(LogicException::class, 'Core modules');

    expect(fn () => $service->addDraftPrice(
        $draft,
        'appointments',
        'EGP',
        'monthly',
        10000,
        globalPricingGovernanceDate(),
    ))->toThrow(LogicException::class, 'Core modules');
});

test('validation rejects paid global modules without an active price', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($admin);
    $draft = $service->setDraftPricingMode($draft, 'inventory', ModulePricingMode::Paid);

    $report = $service->validateDraft($draft);

    expect($report['valid'])->toBeFalse()
        ->and(collect($report['errors'])->pluck('code')->all())->toContain('paid_module_missing_price')
        ->and($draft->fresh()->status)->toBe(GlobalModulePricingVersionStatus::Draft);
});

test('global pricing validation detects live source drift after capture', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($admin, 'Stale source baseline');

    globalPricingGovernanceModule()->forceFill([
        'pricing_mode' => ModulePricingMode::Free,
    ])->save();

    $report = $service->validateDraft($draft);

    expect($report['valid'])->toBeFalse()
        ->and(collect($report['errors'])->pluck('code')->all())->toContain('live_source_drift')
        ->and($draft->fresh()->status)->toBe(GlobalModulePricingVersionStatus::Draft);

    expect(fn () => $service->submitForApproval($draft, $admin))
        ->toThrow(LogicException::class, 'Only a validated');
});

test('global pricing maker cannot approve and an independent reviewer must preview before approval', function (): void {
    $maker = globalPricingGovernanceAdmin();
    $reviewer = globalPricingGovernanceAdmin();
    $module = globalPricingGovernanceModule();
    $originalMode = $module->pricing_mode;
    $originalPrices = ModulePrice::query()->count();

    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($maker, 'Inventory global pricing proposal');
    $draft = $service->setDraftPricingMode($draft, 'inventory', ModulePricingMode::Paid, 'Proposed global paid mode.');
    $draft = $service->addDraftPrice(
        $draft,
        'inventory',
        'EGP',
        'monthly',
        15900,
        globalPricingGovernanceDate(),
        null,
        'Proposed monthly global price.',
    );
    expect($service->validateDraft($draft)['valid'])->toBeTrue();

    $this->actingAs($maker)
        ->post(route('admin.global-module-pricing.versions.submit', $draft))
        ->assertRedirect()
        ->assertSessionHas('status');

    $pending = $draft->fresh();

    $this->actingAs($maker)
        ->post(route('admin.global-module-pricing.versions.approve', $pending))
        ->assertRedirect()
        ->assertSessionHasErrors('global_pricing_approval');

    expect($pending->fresh()->status)->toBe(GlobalModulePricingVersionStatus::PendingApproval)
        ->and($pending->fresh()->approved_by_user_id)->toBeNull();

    $this->actingAs($reviewer)
        ->post(route('admin.global-module-pricing.versions.review-preview', $pending))
        ->assertRedirect()
        ->assertSessionHas('status');

    $this->actingAs($reviewer)
        ->post(route('admin.global-module-pricing.versions.approve', $pending))
        ->assertRedirect()
        ->assertSessionHas('status');

    $approved = $pending->fresh();

    expect($approved->status)->toBe(GlobalModulePricingVersionStatus::Approved)
        ->and($approved->created_by_user_id)->toBe($maker->getKey())
        ->and($approved->submitted_by_user_id)->toBe($maker->getKey())
        ->and($approved->approved_by_user_id)->toBe($reviewer->getKey())
        ->and(data_get($approved->metadata, 'review_decision.action'))->toBe('approved')
        ->and(data_get($approved->metadata, 'review_decision.publication_status'))->toBe('not_published')
        ->and($module->fresh()->pricing_mode)->toBe($originalMode)
        ->and(ModulePrice::query()->count())->toBe($originalPrices)
        ->and(data_get($approved->metadata, 'review_decision.candidate_checksum'))->toBe($approved->snapshot_checksum);
});

test('a global pricing proposal cannot be rejected without an independent review preview', function (): void {
    $maker = globalPricingGovernanceAdmin();
    $reviewer = globalPricingGovernanceAdmin();
    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($maker, 'Reject path');
    $draft = $service->setDraftPricingMode($draft, 'inventory', ModulePricingMode::Paid);
    $draft = $service->addDraftPrice(
        $draft,
        'inventory',
        'EGP',
        'monthly',
        9900,
        globalPricingGovernanceDate(),
    );
    expect($service->validateDraft($draft)['valid'])->toBeTrue();

    $pending = $service->submitForApproval($draft, $maker);

    expect(fn () => $service->rejectForReview($pending, $reviewer, 'Not enough pricing rationale.'))
        ->toThrow(LogicException::class, 'must open the current impact preview');

    $service->reviewPreview($pending, $reviewer);
    $rejected = $service->rejectForReview($pending, $reviewer, 'Finance requested a clearer pricing rationale.');

    expect($rejected->status)->toBe(GlobalModulePricingVersionStatus::Rejected)
        ->and(data_get($rejected->metadata, 'review_decision.action'))->toBe('rejected')
        ->and(data_get($rejected->metadata, 'review_decision.reviewer_id'))->toBe($reviewer->getKey())
        ->and(data_get($rejected->metadata, 'review_decision.publication_status'))->toBe('not_published');
});

test('legacy direct global price routes are explicitly blocked and leave live price rows unchanged', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $module = globalPricingGovernanceModule();
    $originalPrices = ModulePrice::query()->count();

    $this->actingAs($admin)
        ->post(route('admin.modules.prices.store', $module), [
            'amount' => '149.00',
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'starts_at' => globalPricingGovernanceDate()->format('Y-m-d\TH:i'),
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('amount');

    expect(ModulePrice::query()->count())->toBe($originalPrices);
});

test('legacy global module editor cannot directly change a module pricing mode', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $module = globalPricingGovernanceModule();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $module), [
            'name_en' => 'Inventory',
            'name_ar' => 'المخزون',
            'description_en' => 'Inventory management',
            'description_ar' => 'إدارة المخزون',
            'is_active' => true,
            'pricing_mode' => 'paid',
            'business_type_restricted' => false,
            'business_type_ids_present' => true,
            'business_type_ids' => [],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('pricing_mode');

    expect($module->fresh()->pricing_mode)->toBe(ModulePricingMode::IncludedOnly);
});


test('global pricing candidates cannot alter captured module identity or delete source price history', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $module = globalPricingGovernanceModule();

    $module->forceFill(['pricing_mode' => ModulePricingMode::Paid])->save();
    ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 12900,
        'is_active' => true,
        'starts_at' => CarbonImmutable::now('UTC')->subHour(),
        'ends_at' => null,
    ]);

    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($admin, 'Validate immutable global baseline');

    $snapshot = $draft->snapshot;
    $moduleIndex = array_search(
        'inventory',
        array_map(static fn (array $entry): string => (string) data_get($entry, 'module.key'), $snapshot['modules']),
        true,
    );

    expect($moduleIndex)->toBeInt();

    $snapshot['modules'][$moduleIndex]['module']['is_active'] = false;
    $snapshot['modules'][$moduleIndex]['global_prices'] = [];

    $draft->forceFill([
        'snapshot' => $snapshot,
        'snapshot_checksum' => globalPricingGovernanceChecksum($snapshot),
    ])->save();

    $report = $service->validateDraft($draft);
    $errorCodes = collect($report['errors'])->pluck('code');

    expect($report['valid'])->toBeFalse()
        ->and($errorCodes)->toContain('immutable_module_identity_changed')
        ->and($errorCodes)->toContain('source_global_price_removed')
        ->and($module->fresh()->is_active)->toBeTrue()
        ->and(ModulePrice::query()->count())->toBe(1);
});

test('global pricing candidates reject forged live price IDs from another module or missing source rows', function (): void {
    $admin = globalPricingGovernanceAdmin();
    $service = app(GlobalModulePricingVersionService::class);
    $draft = $service->captureDraft($admin, 'Validate global price references');

    $snapshot = $draft->snapshot;
    $moduleIndex = array_search(
        'inventory',
        array_map(static fn (array $entry): string => (string) data_get($entry, 'module.key'), $snapshot['modules']),
        true,
    );

    expect($moduleIndex)->toBeInt();

    $snapshot['modules'][$moduleIndex]['module']['pricing_mode'] = 'paid';
    $snapshot['modules'][$moduleIndex]['global_prices'][] = [
        'id' => 987654321,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 15000,
        'is_active' => true,
        'starts_at' => globalPricingGovernanceDate()->toIso8601String(),
        'ends_at' => null,
        'metadata' => [],
    ];

    $draft->forceFill([
        'snapshot' => $snapshot,
        'snapshot_checksum' => globalPricingGovernanceChecksum($snapshot),
    ])->save();

    $report = $service->validateDraft($draft);

    expect($report['valid'])->toBeFalse()
        ->and(collect($report['errors'])->pluck('code')->all())->toContain('unknown_live_price_reference');
});

test('legacy global module screen links to governed pricing and no longer renders direct price mutation forms', function (): void {
    $admin = globalPricingGovernanceAdmin();

    $this->actingAs($admin)
        ->get(route('admin.modules.index'))
        ->assertOk()
        ->assertSee(route('admin.global-module-pricing.index'))
        ->assertSee('Historical live records are read-only here.')
        ->assertDontSee('Add a price version')
        ->assertDontSee('admin.modules.prices.store');
});
