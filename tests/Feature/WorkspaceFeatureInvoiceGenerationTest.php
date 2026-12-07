<?php

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\GenerateWorkspaceFeatureInvoice;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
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

    expect($invoice)->toBeInstanceOf(WorkspaceFeatureInvoice::class)
        ->and($invoice->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
        ->and($invoice->currency)->toBe('EGP')
        ->and($invoice->subtotal_minor)->toBe(40000)
        ->and($invoice->total_minor)->toBe(40000)
        ->and($invoice->lines)->toHaveCount(2)
        ->and($invoice->lines->pluck('selection_id')->map(fn ($id) => (int) $id)->all())
            ->toBe([(int) $first->getKey(), (int) $second->getKey()])
        ->and($invoice->lines->first()->unit_amount_minor)->toBe(25000)
        ->and(data_get($invoice->lines->first()->price_snapshot, 'price.amount_minor'))->toBe(25000)
        ->and(data_get($invoice->lines->first()->module_name, 'en'))->toBe('Stored feature name')
        ->and(data_get($invoice->lines->last()->module_name, 'en'))->toBe('Historical branch feature')
        ->and($invoice->period_start->equalTo($dueAt))->toBeTrue()
        ->and($invoice->period_end->equalTo($dueAt->addMonth()))->toBeTrue()
        ->and($invoice->idempotency_key)->not->toBeEmpty();
});

test('invoice generation is idempotent and returns the existing open invoice', function (): void {
    [$tenant] = workspaceInvoiceGenerationTenant('Invoice Generation Idempotency');
    [$account, $dueAt] = workspaceInvoiceGenerationAccount($tenant);
    workspaceInvoiceGenerationSelection($tenant, $account, 'inventory', 25000, $dueAt);

    $service = app(GenerateWorkspaceFeatureInvoice::class);
    $first = $service->handle($account, CarbonImmutable::now('UTC'));
    $second = $service->handle($account, CarbonImmutable::now('UTC'));

    expect($first)->not->toBeNull()
        ->and($second)->not->toBeNull()
        ->and($second->is($first))->toBeTrue()
        ->and(WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())->count())->toBe(1);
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

    expect($invoice)->toBeNull()
        ->and(WorkspaceFeatureInvoice::withoutGlobalScopes()->count())->toBe(0)
        ->and($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::Trialing);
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

    expect($invoice)->toBeNull()
        ->and(WorkspaceFeatureInvoice::withoutGlobalScopes()->count())->toBe(0);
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

    expect(fn () => app(GenerateWorkspaceFeatureInvoice::class)->handle($account, CarbonImmutable::now('UTC')))
        ->toThrow(LogicException::class);

    expect(WorkspaceFeatureInvoice::withoutGlobalScopes()->count())->toBe(0);
});
