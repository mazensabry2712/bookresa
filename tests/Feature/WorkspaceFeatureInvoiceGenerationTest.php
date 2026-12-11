<?php

use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceLineType;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\GenerateWorkspaceFeatureInvoice;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Enums\BusinessTypePriceRuleType;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Billing\Services\WorkspaceFeatureSelectionService;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Business\Models\BusinessTypePriceRule;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

/** @return array{0: Tenant, 1: User} */
function workspaceInvoiceGenerationTenant(string $name): array
{
    $owner = User::factory()->create(['name' => $name.' Owner']);
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => 'مساحة فواتير',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$tenant, $owner];
}

/** @return array{0: WorkspaceFeatureBillingAccount, 1: CarbonImmutable} */
function workspaceInvoiceGenerationAccount(Tenant $tenant, string $status = 'active'): array
{
    $dueAt = CarbonImmutable::now('UTC')->subDay()->startOfSecond();

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => $status,
        'trial_ends_at' => $status === 'trialing' ? $dueAt : null,
        'billing_anchor_at' => $dueAt,
        'current_period_start' => $dueAt->subMonth(),
        'current_period_end' => $dueAt,
        'next_invoice_at' => $dueAt,
    ]));

    return [$account, $dueAt];
}

function workspaceInvoiceGenerationSelection(
    Tenant $tenant,
    WorkspaceFeatureBillingAccount $account,
    string $moduleKey,
    int $amountMinor,
    CarbonImmutable $dueAt,
    string $status = 'active',
    array $moduleName = ['en' => 'Stored feature name', 'ar' => 'اسم الميزة المحفوظ'],
): WorkspaceFeatureSelection {
    $module = Module::query()->where('key', $moduleKey)->firstOrFail();
    $module->forceFill(['pricing_mode' => ModulePricingMode::Paid])->save();

    $price = ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => $amountMinor,
        'is_active' => true,
        'starts_at' => $dueAt->subMonth(),
    ]);

    return app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureSelection::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'module_id' => $module->getKey(),
        'module_price_id' => $price->getKey(),
        'reference' => 'WFS-'.Str::upper(Str::random(12)),
        'status' => $status,
        'amount_minor' => $amountMinor,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => [
                'id' => (int) $module->getKey(),
                'key' => $moduleKey,
                'name' => $moduleName,
            ],
            'price' => [
                'id' => (int) $price->getKey(),
                'amount_minor' => $amountMinor,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'billing_model' => 'consolidated_workspace_invoice',
        ],
        'selected_at' => $dueAt->subDays(2),
        'activated_at' => $status === 'active' ? $dueAt->subDays(2) : null,
        'current_period_start' => $dueAt->subDays(2),
        'current_period_end' => $dueAt,
        'next_invoice_at' => $dueAt,
    ]));
}

test('one consolidated invoice contains every due feature and preserves selection snapshots', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Invoice Generation Bundle');
    [$account, $dueAt] = workspaceInvoiceGenerationAccount($tenant);
    $first = workspaceInvoiceGenerationSelection($tenant, $account, 'inventory', 25000, $dueAt);
    $second = workspaceInvoiceGenerationSelection(
        $tenant,
        $account,
        'branches',
        15000,
        $dueAt,
        moduleName: ['en' => 'Historical branch feature', 'ar' => 'ميزة الفروع التاريخية'],
    );

    $firstModule = Module::query()->where('key', 'inventory')->firstOrFail();
    $firstModule->forceFill(['name' => ['en' => 'Changed current catalog name', 'ar' => 'اسم كتالوج جديد']])->save();
    $firstPrice = ModulePrice::query()->findOrFail($first->module_price_id);
    $firstPrice->forceFill(['amount_minor' => 99000])->save();

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, CarbonImmutable::now('UTC'));

    $lineSelectionIds = $invoice->lines
        ->pluck('selection_id')
        ->map(fn ($id) => (int) $id)
        ->all();

    expect($invoice)->toBeInstanceOf(WorkspaceFeatureInvoice::class);
    expect($invoice->status)->toBe(WorkspaceFeatureInvoiceStatus::Open);
    expect($invoice->currency)->toBe('EGP');
    expect($invoice->subtotal_minor)->toBe(40000);
    expect($invoice->total_minor)->toBe(40000);
    expect($invoice->lines)->toHaveCount(2);
    expect($lineSelectionIds)->toBe([(int) $first->getKey(), (int) $second->getKey()]);
    expect($invoice->lines->first()->unit_amount_minor)->toBe(25000);
    expect(data_get($invoice->lines->first()->price_snapshot, 'price.amount_minor'))->toBe(25000);
    expect(data_get($invoice->lines->first()->module_name, 'en'))->toBe('Stored feature name');
    expect(data_get($invoice->lines->last()->module_name, 'en'))->toBe('Historical branch feature');
    expect($invoice->period_start->equalTo($dueAt))->toBeTrue();
    expect($invoice->period_end->equalTo($dueAt->addMonth()))->toBeTrue();
    expect($invoice->idempotency_key)->not->toBeEmpty();
});

test('invoice generation is idempotent and returns the existing open invoice', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Invoice Generation Idempotency');
    [$account, $dueAt] = workspaceInvoiceGenerationAccount($tenant);
    workspaceInvoiceGenerationSelection($tenant, $account, 'inventory', 25000, $dueAt);

    $service = app(GenerateWorkspaceFeatureInvoice::class);
    $first = $service->handle($account, CarbonImmutable::now('UTC'));
    $second = $service->handle($account, CarbonImmutable::now('UTC'));

    $invoiceCount = WorkspaceFeatureInvoice::withoutGlobalScopes()
        ->where('billing_account_id', $account->getKey())
        ->count();

    expect($first)->not->toBeNull();
    expect($second)->not->toBeNull();
    expect($second->is($first))->toBeTrue();
    expect($invoiceCount)->toBe(1);
});

test('a new-workspace complimentary base uses the separately configured paid renewal price', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('New Workspace Complimentary Renewal');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $trialEndsAt = $now->subMinute();
    $trialStartedAt = $trialEndsAt->subDays(14);

    $newWorkspacePrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 0,
        'is_complimentary' => true,
        'reason' => 'Complimentary first workspace term only.',
        'application_scope' => 'new_workspaces',
        'is_active' => true,
        'starts_at' => $trialStartedAt->subDay(),
    ]);

    $renewalPrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 35000,
        'is_complimentary' => false,
        'application_scope' => 'renewals',
        'is_active' => true,
        'starts_at' => $trialEndsAt->subDay(),
    ]);

    $trialSnapshot = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
        $trialStartedAt,
    );

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Trialing,
        'trial_ends_at' => $trialEndsAt,
        'billing_anchor_at' => $trialEndsAt,
        'current_period_start' => $trialStartedAt,
        'current_period_end' => $trialEndsAt,
        'next_invoice_at' => $trialEndsAt,
        'business_type_price_id' => $newWorkspacePrice->getKey(),
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Trialing,
        'billing_period' => 'monthly',
        'base_price_snapshot' => $trialSnapshot,
    ]));

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, $now);

    expect($invoice)->not->toBeNull()
        ->and($invoice->total_minor)->toBe(35000)
        ->and($invoice->lines)->toHaveCount(1)
        ->and($invoice->lines->first()->line_type)->toBe(WorkspaceFeatureInvoiceLineType::IndustryBase)
        ->and($invoice->lines->first()->business_type_price_id)->toBe($renewalPrice->getKey())
        ->and($invoice->lines->first()->amount_minor)->toBe(35000)
        ->and($account->fresh()->business_type_price_id)->toBe($renewalPrice->getKey())
        ->and($account->fresh()->base_price_snapshot['base_price']['amount_minor'])->toBe(35000);
});

test('a complimentary renewal period expires and a later paid renewal is invoiced', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Temporary Complimentary Renewal Period');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $trialEndsAt = $now->subMinute();
    $trialStartedAt = $trialEndsAt->subDays(14);
    $complimentaryPeriodEnd = $trialEndsAt->addMonth();

    $newWorkspacePrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'new_workspaces',
        'is_active' => true,
        'starts_at' => $trialStartedAt->subDay(),
        'ends_at' => $trialEndsAt,
    ]);

    $complimentaryRenewalPrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 0,
        'is_complimentary' => true,
        'reason' => 'Approved one-cycle renewal credit.',
        'application_scope' => 'renewals',
        'is_active' => true,
        'starts_at' => $trialEndsAt->subMinute(),
        'ends_at' => $complimentaryPeriodEnd,
    ]);

    $paidRenewalPrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 40000,
        'is_complimentary' => false,
        'application_scope' => 'renewals',
        'is_active' => true,
        'starts_at' => $complimentaryPeriodEnd,
    ]);

    $trialSnapshot = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
        $trialStartedAt,
    );

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Trialing,
        'trial_ends_at' => $trialEndsAt,
        'billing_anchor_at' => $trialEndsAt,
        'current_period_start' => $trialStartedAt,
        'current_period_end' => $trialEndsAt,
        'next_invoice_at' => $trialEndsAt,
        'business_type_price_id' => $newWorkspacePrice->getKey(),
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Trialing,
        'billing_period' => 'monthly',
        'base_price_snapshot' => $trialSnapshot,
    ]));

    $firstCycleInvoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, $now);
    $complimentaryAccount = $account->fresh();
    $complimentaryEntitlements = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
        ->where('reference', 'like', 'industry-base-complimentary:%')
        ->get();

    expect($firstCycleInvoice)->toBeNull()
        ->and($complimentaryAccount->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Active)
        ->and($complimentaryAccount->business_type_price_id)->toBe($complimentaryRenewalPrice->getKey())
        ->and($complimentaryAccount->next_invoice_at->equalTo($complimentaryPeriodEnd))->toBeTrue()
        ->and($complimentaryEntitlements)->not->toBeEmpty()
        ->and($complimentaryEntitlements->every(
            fn ($entitlement): bool => $entitlement->ends_at?->equalTo($complimentaryPeriodEnd) === true,
        ))->toBeTrue()
        ->and(WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())
            ->count())->toBe(0);

    $paidRenewalInvoice = app(GenerateWorkspaceFeatureInvoice::class)->handle(
        $account->fresh(),
        $complimentaryPeriodEnd->addMinute(),
    );

    expect($paidRenewalInvoice)->not->toBeNull()
        ->and($paidRenewalInvoice->total_minor)->toBe(40000)
        ->and($paidRenewalInvoice->lines)->toHaveCount(1)
        ->and($paidRenewalInvoice->lines->first()->line_type)->toBe(WorkspaceFeatureInvoiceLineType::IndustryBase)
        ->and($paidRenewalInvoice->lines->first()->business_type_price_id)->toBe($paidRenewalPrice->getKey())
        ->and($paidRenewalInvoice->lines->first()->amount_minor)->toBe(40000)
        ->and($account->fresh()->business_type_price_id)->toBe($paidRenewalPrice->getKey());
});

test('an overdue industry base is invoiced without add-ons and applies one group final price', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Industry Base Only Invoice');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $issueAt = CarbonImmutable::now('UTC')->startOfSecond();
    $trialStartedAt = $issueAt->subDays(14);
    $trialEndsAt = $issueAt->subSecond();

    $basePrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => $trialStartedAt->subMonth(),
    ]);

    $baseSnapshot = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
        $trialStartedAt,
    );

    $groupRule = BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Base-only founder offer',
        'configuration_key' => '*',
        'module_keys' => [],
        'rule_type' => BusinessTypePriceRuleType::FixedFinalPrice,
        'value_minor' => 45000,
        'percentage_basis_points' => null,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'application_scope' => 'both',
        'priority' => 100,
        'is_active' => true,
        'starts_at' => $issueAt->subDay(),
    ]);

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Trialing,
        'trial_ends_at' => $trialEndsAt,
        'billing_anchor_at' => $trialEndsAt,
        'current_period_start' => $trialStartedAt,
        'current_period_end' => $trialEndsAt,
        'next_invoice_at' => $trialEndsAt,
        'business_type_price_id' => $basePrice->getKey(),
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Trialing,
        'billing_period' => 'monthly',
        'base_price_snapshot' => $baseSnapshot,
    ]));

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, $issueAt);
    $lines = $invoice?->lines;

    expect($invoice)->toBeInstanceOf(WorkspaceFeatureInvoice::class)
        ->and($invoice->subtotal_minor)->toBe(50000)
        ->and($invoice->discount_minor)->toBe(5000)
        ->and($invoice->adjustment_minor)->toBe(0)
        ->and($invoice->total_minor)->toBe(45000)
        ->and(data_get($invoice->pricing_snapshot, 'matched_price_rule.id'))->toBe($groupRule->getKey())
        ->and($lines)->toHaveCount(1)
        ->and($lines->first()->line_type)->toBe(WorkspaceFeatureInvoiceLineType::IndustryBase)
        ->and($lines->first()->selection_id)->toBeNull()
        ->and($lines->first()->business_type_price_id)->toBe($basePrice->getKey())
        ->and($lines->first()->amount_minor)->toBe(50000)
        ->and($lines->first()->line_key)->toBe('industry-base:'.$basePrice->getKey().':'.$trialEndsAt->format('YmdHis'))
        ->and($account->fresh()->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::PastDue)
        ->and($account->fresh()->base_grace_ends_at->equalTo($invoice->due_at))->toBeTrue();

    $retry = app(GenerateWorkspaceFeatureInvoice::class)->handle($account->fresh(), $issueAt);

    expect($retry?->is($invoice))->toBeTrue()
        ->and(WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())
            ->count())->toBe(1);
});

test('invoice generation does not bill before the workspace trial ends', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Invoice Generation Trial');
    $futureTrialEnd = CarbonImmutable::now('UTC')->addDays(3)->startOfSecond();

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Trialing,
        'trial_ends_at' => $futureTrialEnd,
        'billing_anchor_at' => $futureTrialEnd,
        'current_period_start' => CarbonImmutable::now('UTC'),
        'current_period_end' => $futureTrialEnd,
        'next_invoice_at' => $futureTrialEnd,
    ]));

    workspaceInvoiceGenerationSelection(
        $tenant,
        $account,
        'inventory',
        25000,
        $futureTrialEnd,
    );

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, CarbonImmutable::now('UTC'));

    expect($invoice)->toBeNull();
    expect(WorkspaceFeatureInvoice::withoutGlobalScopes()->count())->toBe(0);
    expect($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::Trialing);
});

test('invoice generation excludes cancelled feature selections', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Invoice Generation Cancelled');
    [$account, $dueAt] = workspaceInvoiceGenerationAccount($tenant);

    workspaceInvoiceGenerationSelection(
        $tenant,
        $account,
        'inventory',
        25000,
        $dueAt,
        WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd->value,
    );

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, CarbonImmutable::now('UTC'));

    expect($invoice)->toBeNull();
    expect(WorkspaceFeatureInvoice::withoutGlobalScopes()->count())->toBe(0);
});

test('invoice generation refuses mixed billing periods instead of partially billing a workspace', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Invoice Generation Period Guard');
    [$account, $dueAt] = workspaceInvoiceGenerationAccount($tenant);
    workspaceInvoiceGenerationSelection($tenant, $account, 'inventory', 25000, $dueAt);
    $second = workspaceInvoiceGenerationSelection($tenant, $account, 'branches', 15000, $dueAt);

    $snapshot = $second->price_snapshot;
    data_set($snapshot, 'price.billing_period', 'yearly');

    app(CurrentTenant::class)->run(
        $tenant,
        function () use ($second, $snapshot): void {
            $second->forceFill([
                'billing_period' => 'yearly',
                'price_snapshot' => $snapshot,
            ]);

            $second->save();
        },
    );

    $generationAttempt = fn () => app(GenerateWorkspaceFeatureInvoice::class)->handle(
        $account,
        CarbonImmutable::now('UTC'),
    );

    expect($generationAttempt)->toThrow(LogicException::class);
    expect(WorkspaceFeatureInvoice::withoutGlobalScopes()->count())->toBe(0);
});

test('a due industry base subscription creates one invoice line even when the workspace has no add-ons', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Industry Base Only Invoice');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $dueAt = CarbonImmutable::now('UTC')->subMinute()->startOfSecond();

    $basePrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => $dueAt->subMonth(),
    ]);

    $baseSnapshot = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
        $dueAt->subDay(),
    );

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'trial_ends_at' => $dueAt,
        'billing_anchor_at' => $dueAt,
        'current_period_start' => $dueAt->subMonth(),
        'current_period_end' => $dueAt,
        'next_invoice_at' => $dueAt,
        'business_type_price_id' => $basePrice->getKey(),
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Trialing,
        'billing_period' => 'monthly',
        'base_price_snapshot' => $baseSnapshot,
    ]));

    $this->artisan('bookresa:generate-workspace-feature-invoices')
        ->assertExitCode(0);

    $invoice = app(CurrentTenant::class)->run(
        $tenant,
        fn () => WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->with('lines')
            ->where('billing_account_id', $account->getKey())
            ->firstOrFail(),
    );

    expect($invoice)->toBeInstanceOf(WorkspaceFeatureInvoice::class)
        ->and($invoice->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
        ->and($invoice->subtotal_minor)->toBe(50000)
        ->and($invoice->discount_minor)->toBe(0)
        ->and($invoice->adjustment_minor)->toBe(0)
        ->and($invoice->total_minor)->toBe(50000)
        ->and($invoice->lines)->toHaveCount(1)
        ->and($invoice->lines->first()->line_type)->toBe(WorkspaceFeatureInvoiceLineType::IndustryBase)
        ->and($invoice->lines->first()->selection_id)->toBeNull()
        ->and($invoice->lines->first()->business_type_price_id)->toBe($basePrice->getKey())
        ->and($invoice->lines->first()->amount_minor)->toBe(50000)
        ->and(data_get($invoice->lines->first()->price_snapshot, 'price.amount_minor'))->toBe(50000)
        ->and($account->fresh()->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::PastDue)
        ->and($account->fresh()->base_grace_ends_at)->not->toBeNull();
});

test('one industry invoice combines base and add-ons then applies the exact group final price once', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Industry Base And Add-on Group Invoice');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $dueAt = CarbonImmutable::now('UTC')->subMinute()->startOfSecond();

    $basePrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 50000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => $dueAt->subMonth(),
    ]);

    $moduleKeys = ['inventory'];
    $configurationKey = WorkspaceConfigurationPricingService::configurationKey($moduleKeys);

    BusinessTypePriceRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'name' => 'Clinic inventory final price',
        'configuration_key' => $configurationKey,
        'module_keys' => $moduleKeys,
        'rule_type' => BusinessTypePriceRuleType::FixedFinalPrice,
        'value_minor' => 50000,
        'percentage_basis_points' => null,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'application_scope' => 'both',
        'priority' => 100,
        'is_active' => true,
        'starts_at' => $dueAt->subMonth(),
    ]);

    $baseSnapshot = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
        $dueAt->subDay(),
    );

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'trial_ends_at' => $dueAt,
        'billing_anchor_at' => $dueAt,
        'current_period_start' => $dueAt->subMonth(),
        'current_period_end' => $dueAt,
        'next_invoice_at' => $dueAt,
        'business_type_price_id' => $basePrice->getKey(),
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Trialing,
        'billing_period' => 'monthly',
        'base_price_snapshot' => $baseSnapshot,
    ]));

    workspaceInvoiceGenerationSelection($tenant, $account, 'inventory', 10000, $dueAt);

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle(
        $account,
        CarbonImmutable::now('UTC'),
    );

    $lines = $invoice->lines->sortBy('line_type')->values();
    $baseLine = $lines->firstWhere('line_type', WorkspaceFeatureInvoiceLineType::IndustryBase);
    $addonLine = $lines->firstWhere('line_type', WorkspaceFeatureInvoiceLineType::ModuleAddon);

    expect($invoice)->not->toBeNull()
        ->and($invoice->subtotal_minor)->toBe(60000)
        ->and($invoice->discount_minor)->toBe(10000)
        ->and($invoice->adjustment_minor)->toBe(0)
        ->and($invoice->total_minor)->toBe(50000)
        ->and($lines)->toHaveCount(2)
        ->and($baseLine)->not->toBeNull()
        ->and($baseLine->amount_minor)->toBe(50000)
        ->and($baseLine->business_type_price_id)->toBe($basePrice->getKey())
        ->and($baseLine->business_type_module_price_id)->toBeNull()
        ->and($addonLine)->not->toBeNull()
        ->and($addonLine->amount_minor)->toBe(10000)
        ->and($addonLine->selection_id)->not->toBeNull()
        ->and($addonLine->business_type_price_id)->toBeNull()
        ->and($addonLine->business_type_module_price_id)->toBeNull()
        ->and(data_get($invoice->pricing_snapshot, 'matched_price_rule.rule_type'))->toBe('fixed_final_price');
});


test('industry invoice reprices paid add-ons from the effective renewal catalog', function (): void {
    [$tenant, $owner] = workspaceInvoiceGenerationTenant('Industry Add-on Renewal Repricing');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => true,
    ])->save();

    BusinessTypeModuleRule::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $module->getKey(),
        'availability' => BusinessTypeModuleAvailability::OptionalPaid,
        'display_order' => 10,
        'trial_access_enabled' => false,
    ]);

    $now = CarbonImmutable::now('UTC')->startOfSecond();
    $dueAt = $now->subMinute();
    $trialStartedAt = $dueAt->subDays(14);

    $basePrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 40000,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => $trialStartedAt->subDay(),
    ]);

    $newWorkspaceAddonPrice = BusinessTypeModulePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 9000,
        'application_scope' => 'new_workspaces',
        'is_active' => true,
        'starts_at' => $trialStartedAt->subDay(),
    ]);

    $renewalAddonPrice = BusinessTypeModulePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 13000,
        'application_scope' => 'renewals',
        'is_active' => true,
        'starts_at' => $dueAt->subDay(),
    ]);

    $baseSnapshot = app(WorkspaceConfigurationPricingService::class)->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
        $trialStartedAt,
    );

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'billing_anchor_at' => $dueAt,
        'current_period_start' => $dueAt->subMonth(),
        'current_period_end' => $dueAt,
        'next_invoice_at' => $dueAt,
        'business_type_price_id' => $basePrice->getKey(),
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Trialing,
        'billing_period' => 'monthly',
        'base_price_snapshot' => $baseSnapshot,
    ]));

    $selection = app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(WorkspaceFeatureSelectionService::class)->select(
            $tenant,
            $module,
            $newWorkspaceAddonPrice,
            $owner,
        ),
    );

    expect($selection->amount_minor)->toBe(9000)
        ->and($selection->business_type_module_price_id)->toBe($newWorkspaceAddonPrice->getKey());

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account->fresh(), $now);
    $invoiceSelection = $selection->fresh();
    $addonLine = $invoice?->lines->firstWhere('line_type', WorkspaceFeatureInvoiceLineType::ModuleAddon);
    $baseLine = $invoice?->lines->firstWhere('line_type', WorkspaceFeatureInvoiceLineType::IndustryBase);

    expect($invoice)->toBeInstanceOf(WorkspaceFeatureInvoice::class)
        ->and($invoice->subtotal_minor)->toBe(53000)
        ->and($invoice->total_minor)->toBe(53000)
        ->and($addonLine)->not->toBeNull()
        ->and($addonLine->amount_minor)->toBe(13000)
        ->and(data_get($addonLine->price_snapshot, 'price.source'))->toBe('industry_override')
        ->and(data_get($addonLine->price_snapshot, 'price.id'))->toBe($renewalAddonPrice->getKey())
        ->and($invoiceSelection->amount_minor)->toBe(13000)
        ->and($invoiceSelection->module_price_id)->toBeNull()
        ->and($invoiceSelection->business_type_module_price_id)->toBe($renewalAddonPrice->getKey())
        ->and(data_get($invoiceSelection->price_snapshot, 'renewal_pricing.catalog_price_id'))->toBe($renewalAddonPrice->getKey())
        ->and(data_get($invoiceSelection->metadata, 'renewal_price_history.0.previous.amount_minor'))->toBe(9000)
        ->and(data_get($invoiceSelection->metadata, 'renewal_price_history.0.current.amount_minor'))->toBe(13000)
        ->and($baseLine)->not->toBeNull()
        ->and($baseLine->amount_minor)->toBe(40000);
});

test('deactivating an industry blocks new quotes but preserves existing renewal quotes', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Existing Workspace Industry Renewal');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $now = CarbonImmutable::now('UTC')->startOfSecond();

    $renewalPrice = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 42000,
        'is_complimentary' => false,
        'application_scope' => 'renewals',
        'is_active' => true,
        'starts_at' => $now->subDay(),
    ]);

    $businessType->forceFill(['is_active' => false])->save();
    $businessType->refresh();

    $pricing = app(WorkspaceConfigurationPricingService::class);
    $renewalQuote = $pricing->quote(
        $businessType,
        [],
        'EGP',
        'monthly',
        $now,
        true,
    );

    expect($renewalQuote['base_price']['id'])->toBe($renewalPrice->getKey())
        ->and($renewalQuote['base_price']['amount_minor'])->toBe(42000)
        ->and(fn () => $pricing->quote($businessType, [], 'EGP', 'monthly', $now))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

