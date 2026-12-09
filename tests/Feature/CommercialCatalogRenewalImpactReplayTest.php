<?php

use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Business\Models\CommercialCatalogVersion;
use App\Domain\Business\Services\CommercialCatalogRenewalImpactReplayService;
use App\Domain\Business\Services\CommercialCatalogVersionService;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;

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

function commercialCatalogReplayCanonicalize(array $value): array
{
    foreach ($value as $key => $item) {
        if (is_array($item)) {
            $value[$key] = commercialCatalogReplayCanonicalize($item);
        }
    }

    if (!array_is_list($value)) {
        ksort($value);
    }

    return $value;
}

function commercialCatalogReplayChecksum(array $snapshot): string
{
    return hash('sha256', json_encode(
        commercialCatalogReplayCanonicalize($snapshot),
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
    ));
}

/**
 * @return array{source: CommercialCatalogVersion, candidate: CommercialCatalogVersion}
 */
function commercialCatalogReplayVersions(BusinessType $businessType, CarbonImmutable $startsAt): array
{
    BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'reason' => null,
        'application_scope' => 'renewals',
        'is_active' => true,
        'starts_at' => $startsAt->subDay(),
        'ends_at' => null,
    ]);

    $service = app(CommercialCatalogVersionService::class);
    $source = $service->bootstrapPublishedBaseline(
        $businessType,
        User::factory()->create(),
        'Initial published baseline for renewal impact replay tests.',
    );
    $candidate = $service->captureDraft(
        $businessType,
        User::factory()->create(),
        'Renewal impact replay candidate.',
    );

    $sourcePriceId = (int) data_get($source->snapshot, 'base_prices.0.id', 0);
    if ($sourcePriceId < 1) {
        throw new LogicException('The renewal replay fixture requires a persisted source base-price row.');
    }

    $candidate = $service->replaceDraftBasePrice(
        $candidate,
        'id:'.$sourcePriceId,
        65000,
        $startsAt->addDay(),
        'Increase the base price for renewal replay comparison.',
    );

    $report = $service->validateDraft($candidate);
    if (!($report['valid'] ?? false)) {
        throw new LogicException('The renewal replay fixture candidate must be valid: '.json_encode($report['errors'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    return [
        'source' => $source,
        'candidate' => $candidate->fresh(),
    ];
}

function commercialCatalogReplayTenant(BusinessType $businessType, string $name): Tenant
{
    $owner = User::factory()->create(['name' => $name.' Owner']);

    return app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => 'مساحة إعادة تسعير',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);
}

test('renewal impact replay compares detached catalog pricing while preserving locked add-ons and billing data', function (): void {
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = commercialCatalogReplayTenant($businessType, 'Catalog Renewal Replay');
    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $renewalAt = $now->addDays(5);
    $versions = commercialCatalogReplayVersions($businessType, $now);

    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'billing_anchor_at' => $renewalAt,
        'current_period_start' => $renewalAt->subMonth(),
        'current_period_end' => $renewalAt,
        'next_invoice_at' => $renewalAt,
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Active,
        'billing_period' => 'monthly',
        'base_price_snapshot' => [
            'business_type' => ['id' => (int) $businessType->getKey()],
            'billing_period' => 'monthly',
            'base_price' => ['amount_minor' => 50000],
        ],
    ]));

    $selection = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureSelection::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'module_id' => $module->getKey(),
        'reference' => 'WFS-CATALOG-REPLAY-001',
        'status' => WorkspaceFeatureSelectionStatus::Active,
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => [
                'id' => (int) $module->getKey(),
                'key' => 'inventory',
                'name' => ['en' => 'Locked inventory label'],
            ],
            'price' => [
                'id' => 701,
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
                'source' => 'locked_selection_price',
            ],
        ],
        'selected_at' => $now->subMonth(),
        'activated_at' => $now->subMonth(),
        'current_period_start' => $renewalAt->subMonth(),
        'current_period_end' => $renewalAt,
        'next_invoice_at' => $renewalAt,
    ]));

    $beforeAccount = $account->fresh()->getAttributes();
    $beforeSelection = $selection->fresh()->getAttributes();
    $beforeInvoiceCount = WorkspaceFeatureInvoice::withoutGlobalScopes()->count();
    $beforeEntitlementCount = TenantModuleEntitlement::withoutGlobalScopes()->count();

    $preview = app(CommercialCatalogVersionService::class)
        ->renewalImpactPreview(
            $versions['candidate'],
            app(CommercialCatalogRenewalImpactReplayService::class),
            $now,
        );
    $result = $preview['renewal_replay'];

    $afterAccount = $account->fresh()->getAttributes();
    $afterSelection = $selection->fresh()->getAttributes();
    $afterInvoiceCount = WorkspaceFeatureInvoice::withoutGlobalScopes()->count();
    $afterEntitlementCount = TenantModuleEntitlement::withoutGlobalScopes()->count();

    expect($preview['preview_schema_version'])->toBe(1)
        ->and($preview['exposure_inventory']['exposure']['feature_billing_accounts'])->toBe(1)
        ->and($preview['exposure_inventory']['exposure']['feature_selections'])->toBe(1)
        ->and($result['summary'])->toMatchArray([
            'accounts_scanned' => 1,
            'evaluated_accounts' => 1,
            'excluded_accounts' => 0,
            'increased_accounts' => 1,
            'decreased_accounts' => 0,
            'unchanged_accounts' => 0,
        ])
        ->and($result['currency_totals']['EGP']['before_total_minor'])->toBe(75000)
        ->and($result['currency_totals']['EGP']['after_total_minor'])->toBe(90000)
        ->and($result['currency_totals']['EGP']['delta_minor'])->toBe(15000)
        ->and($result['workspace_samples'][0]['locked_addon_total_minor'])->toBe(25000)
        ->and($result['workspace_samples'][0]['base_before_minor'])->toBe(50000)
        ->and($result['workspace_samples'][0]['base_after_minor'])->toBe(65000)
        ->and($result['pricing_policy']['module_catalog_price_changes_reprice_existing_selections'])->toBeFalse()
        ->and($result['mutation_policy']['billing_accounts_mutated'])->toBeFalse()
        ->and($result['mutation_policy']['feature_selections_mutated'])->toBeFalse()
        ->and($result['mutation_policy']['invoices_created'])->toBeFalse()
        ->and($beforeAccount)->toBe($afterAccount)
        ->and($beforeSelection)->toBe($afterSelection)
        ->and($beforeInvoiceCount)->toBe($afterInvoiceCount)
        ->and($beforeEntitlementCount)->toBe($afterEntitlementCount);
});

test('renewal impact replay excludes suspended accounts with an explicit reason', function (): void {
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = commercialCatalogReplayTenant($businessType, 'Catalog Renewal Replay Suspended');
    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $versions = commercialCatalogReplayVersions($businessType, $now);

    app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Suspended,
        'next_invoice_at' => $now->addDays(5),
    ]));

    $result = app(CommercialCatalogRenewalImpactReplayService::class)->replay(
        $versions['candidate'],
        $now,
    );

    expect($result['summary']['accounts_scanned'])->toBe(1)
        ->and($result['summary']['evaluated_accounts'])->toBe(0)
        ->and($result['summary']['excluded_accounts'])->toBe(1)
        ->and($result['exclusions']['counts_by_reason']['account_not_billable'])->toBe(1);
});

test('renewal impact replay rejects catalog snapshots whose checksum has been altered', function (): void {
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $versions = commercialCatalogReplayVersions($businessType, $now);

    $candidate = $versions['candidate'];
    $tampered = $candidate->snapshot;
    $tampered['base_prices'][0]['amount_minor'] = 1;
    $candidate->forceFill(['snapshot' => $tampered])->save();

    expect(fn () => app(CommercialCatalogRenewalImpactReplayService::class)->replay($candidate, $now))
        ->toThrow(LogicException::class, 'checksum');
});

test('renewal impact replay does not reprice a billing account with an already issued open invoice', function (): void {
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = commercialCatalogReplayTenant($businessType, 'Catalog Renewal Replay Open Invoice');
    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $renewalAt = $now->addDays(5);
    $versions = commercialCatalogReplayVersions($businessType, $now);

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'next_invoice_at' => $renewalAt,
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Active,
        'billing_period' => 'monthly',
        'base_price_snapshot' => [
            'business_type' => ['id' => (int) $businessType->getKey()],
            'billing_period' => 'monthly',
            'base_price' => ['amount_minor' => 50000],
        ],
    ]));

    app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureInvoice::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'reference' => 'WFI-CATALOG-REPLAY-OPEN-001',
        'invoice_number' => 'BR-REPLAY-OPEN-001',
        'idempotency_key' => 'catalog-replay-open-invoice-001',
        'status' => WorkspaceFeatureInvoiceStatus::Open,
        'currency' => 'EGP',
        'period_start' => $renewalAt,
        'period_end' => $renewalAt->addMonth(),
        'issued_at' => $now,
        'due_at' => $renewalAt,
        'subtotal_minor' => 50000,
        'discount_minor' => 0,
        'tax_minor' => 0,
        'total_minor' => 50000,
        'refunded_minor' => 0,
        'pricing_snapshot' => ['currency' => 'EGP', 'total_minor' => 50000],
    ]));

    $result = app(CommercialCatalogRenewalImpactReplayService::class)->replay(
        $versions['candidate'],
        $now,
    );

    expect($result['summary']['accounts_scanned'])->toBe(1)
        ->and($result['summary']['evaluated_accounts'])->toBe(0)
        ->and($result['summary']['excluded_accounts'])->toBe(1)
        ->and($result['exclusions']['counts_by_reason']['open_invoice_already_issued'])->toBe(1);
});

test('renewal impact replay excludes a billing cycle that already has a paid invoice', function (): void {
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = commercialCatalogReplayTenant($businessType, 'Catalog Renewal Replay Paid Invoice');
    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $periodStart = $now->subDays(2);
    $periodEnd = $periodStart->addMonth();
    $versions = commercialCatalogReplayVersions($businessType, $periodStart);

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'current_period_start' => $periodStart->subMonth(),
        'current_period_end' => $periodStart,
        'next_invoice_at' => $periodStart,
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Active,
        'billing_period' => 'monthly',
        'base_price_snapshot' => [
            'business_type' => ['id' => (int) $businessType->getKey()],
            'billing_period' => 'monthly',
            'base_price' => ['amount_minor' => 50000],
        ],
    ]));

    app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureInvoice::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'reference' => 'WFI-CATALOG-REPLAY-PAID-001',
        'invoice_number' => 'BR-REPLAY-PAID-001',
        'idempotency_key' => 'catalog-replay-paid-invoice-001',
        'status' => WorkspaceFeatureInvoiceStatus::Paid,
        'currency' => 'EGP',
        'period_start' => $periodStart,
        'period_end' => $periodEnd,
        'issued_at' => $periodStart,
        'due_at' => $periodStart->addDays(7),
        'paid_at' => $periodStart->addDay(),
        'subtotal_minor' => 50000,
        'discount_minor' => 0,
        'tax_minor' => 0,
        'total_minor' => 50000,
        'refunded_minor' => 0,
        'pricing_snapshot' => ['currency' => 'EGP', 'total_minor' => 50000],
    ]));

    $result = app(CommercialCatalogRenewalImpactReplayService::class)->replay(
        $versions['candidate'],
        $now,
    );

    expect($result['summary']['accounts_scanned'])->toBe(1)
        ->and($result['summary']['evaluated_accounts'])->toBe(0)
        ->and($result['summary']['excluded_accounts'])->toBe(1)
        ->and($result['exclusions']['counts_by_reason']['invoice_cycle_already_recorded'])->toBe(1);
});

test('renewal impact replay refuses a published baseline that has drifted from live pricing tables', function (): void {
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $versions = commercialCatalogReplayVersions($businessType, $now);

    BusinessTypePrice::query()
        ->where('business_type_id', $businessType->getKey())
        ->update(['amount_minor' => 52000]);

    expect(fn () => app(CommercialCatalogRenewalImpactReplayService::class)->replay($versions['candidate'], $now))
        ->toThrow(LogicException::class, 'do not match the published source catalog');
});
