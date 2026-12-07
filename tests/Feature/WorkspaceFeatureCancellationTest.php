<?php

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\FinalizeWorkspaceFeatureSelectionCancellations;
use App\Domain\Billing\Services\GenerateWorkspaceFeatureInvoice;
use App\Domain\Billing\Services\ScheduleWorkspaceFeatureSelectionCancellation;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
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
use Illuminate\Support\Str;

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

/** @return array{0: Tenant, 1: User, 2: Module} */
function workspaceFeatureCancellationTenant(string $name): array
{
    $owner = User::factory()->create(['name' => $name.' Owner']);
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => 'مساحة إلغاء الميزات',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    return [$tenant, $owner, $module];
}

/** @return array{0: WorkspaceFeatureBillingAccount, 1: WorkspaceFeatureSelection, 2: ModulePrice} */
function workspaceFeatureCancellationSelection(
    Tenant $tenant,
    Module $module,
    WorkspaceFeatureSelectionStatus $status,
    ?CarbonImmutable $periodEnd = null,
): array {
    $now = CarbonImmutable::now('UTC');
    $nextInvoiceAt = $periodEnd ?? $now->addDays(5)->startOfSecond();

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'current_period_start' => $now->subDays(5),
        'current_period_end' => $nextInvoiceAt,
        'next_invoice_at' => $nextInvoiceAt,
    ]));

    $price = ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 25000,
        'is_active' => true,
        'starts_at' => $now->subDay(),
    ]);

    $selection = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureSelection::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'module_id' => $module->getKey(),
        'module_price_id' => $price->getKey(),
        'reference' => 'WFS-'.Str::upper(Str::random(14)),
        'status' => $status,
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => [
                'id' => (int) $module->getKey(),
                'key' => $module->key,
                'name' => $module->name,
            ],
            'price' => [
                'id' => (int) $price->getKey(),
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'billing_model' => 'consolidated_workspace_invoice',
        ],
        'selected_at' => $now,
        'activated_at' => $status === WorkspaceFeatureSelectionStatus::Active ? $now : null,
        'current_period_start' => $status === WorkspaceFeatureSelectionStatus::Active ? $now : null,
        'current_period_end' => $periodEnd,
        'next_invoice_at' => $nextInvoiceAt,
    ]));

    return [$account, $selection, $price];
}

test('active feature cancellation remains effective through the paid period and then expires its entitlement', function (): void {
    [$tenant, $owner, $module] = workspaceFeatureCancellationTenant('Feature Cancellation Period');
    $periodEnd = CarbonImmutable::now('UTC')->addDays(10)->startOfSecond();
    [$account, $selection] = workspaceFeatureCancellationSelection(
        $tenant,
        $module,
        WorkspaceFeatureSelectionStatus::Active,
        $periodEnd,
    );

    $trialEntitlement = app(CurrentTenant::class)->run($tenant, fn () => app(ModuleEntitlementService::class)->grantTrialAddonAccess(
        $tenant,
        $module,
        'feature-trial:'.$selection->reference,
        25000,
        'EGP',
        'monthly',
        $selection->price_snapshot,
        CarbonImmutable::now('UTC'),
        $periodEnd,
    ));

    $cancelled = app(CurrentTenant::class)->run($tenant, fn () => app(ScheduleWorkspaceFeatureSelectionCancellation::class)->handle($tenant, $module, $owner));

    expect($cancelled->status)->toBe(WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd)
        ->and($cancelled->cancel_at_period_end)->toBeTrue()
        ->and($cancelled->current_period_end->equalTo($periodEnd))->toBeTrue()
        ->and($trialEntitlement->fresh()->status)->toBe(ModuleEntitlementStatus::Active)
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module))->toBeTrue();

    $finalized = app(FinalizeWorkspaceFeatureSelectionCancellations::class)->handle($periodEnd);

    expect($finalized)->toBe(1)
        ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::Cancelled)
        ->and($selection->fresh()->cancel_at_period_end)->toBeFalse()
        ->and($selection->fresh()->cancelled_at->equalTo($periodEnd))->toBeTrue()
        ->and($trialEntitlement->fresh()->status)->toBe(ModuleEntitlementStatus::Expired)
        ->and($account->fresh()->next_invoice_at)->toBeNull()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module))->toBeFalse()
        ->and(app(FinalizeWorkspaceFeatureSelectionCancellations::class)->handle($periodEnd))->toBe(0);
});

test('a selected feature that has no issued invoice or access can be cancelled immediately', function (): void {
    [$tenant, $owner, $module] = workspaceFeatureCancellationTenant('Feature Cancellation Pending');
    [$account, $selection] = workspaceFeatureCancellationSelection(
        $tenant,
        $module,
        WorkspaceFeatureSelectionStatus::PendingInvoice,
    );

    $cancelled = app(CurrentTenant::class)->run($tenant, fn () => app(ScheduleWorkspaceFeatureSelectionCancellation::class)->handle($tenant, $module, $owner));

    expect($cancelled->status)->toBe(WorkspaceFeatureSelectionStatus::Cancelled)
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($account->fresh()->next_invoice_at)->toBeNull()
        ->and($selection->fresh()->cancel_at_period_end)->toBeFalse();
});

test('a feature already listed on an open invoice cannot be silently cancelled', function (): void {
    [$tenant, $owner, $module] = workspaceFeatureCancellationTenant('Feature Cancellation Open Invoice');
    [$account, $selection] = workspaceFeatureCancellationSelection(
        $tenant,
        $module,
        WorkspaceFeatureSelectionStatus::PendingInvoice,
        CarbonImmutable::now('UTC')->subDay()->startOfSecond(),
    );

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, CarbonImmutable::now('UTC'));

    expect($invoice)->not->toBeNull()
        ->and(fn () => app(CurrentTenant::class)->run($tenant, fn () => app(ScheduleWorkspaceFeatureSelectionCancellation::class)->handle($tenant, $module, $owner)))
        ->toThrow(ValidationException::class);

    expect($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::PendingInvoice);
});
