<?php

use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\GenerateWorkspaceFeatureInvoice;
use App\Domain\Billing\Services\MarkOverdueWorkspaceFeatureInvoices;
use App\Domain\Billing\Services\StartWorkspaceFeatureInvoicePayment;
use App\Domain\Billing\Services\SyncWorkspaceFeatureInvoicePaymentStatus;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\Fakes\FakePaymentGateway;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);

    config(['bookresa.payments.default_provider' => 'fake']);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

/** @return array{0: Tenant, 1: User} */
function workspaceInvoicePaymentTenant(string $name): array
{
    $owner = User::factory()->create(['name' => $name.' Owner']);
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => 'مساحة فوترة الميزات',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$tenant, $owner];
}

/** @return array{0: WorkspaceFeatureBillingAccount, 1: WorkspaceFeatureSelection, 2: WorkspaceFeatureInvoice, 3: Module} */
function workspaceInvoicePaymentFixture(Tenant $tenant, string $moduleKey = 'inventory', int $amountMinor = 25000): array
{
    $now = CarbonImmutable::now('UTC');
    $dueAt = $now->subDay()->startOfSecond();

    $account = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'billing_anchor_at' => $dueAt,
        'current_period_start' => $dueAt->subMonth(),
        'current_period_end' => $dueAt,
        'next_invoice_at' => $dueAt,
    ]));

    $module = Module::query()->where('key', $moduleKey)->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    $price = ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => $amountMinor,
        'is_active' => true,
        'starts_at' => $dueAt->subMonth(),
    ]);

    $selection = app(CurrentTenant::class)->run($tenant, fn () => WorkspaceFeatureSelection::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'module_id' => $module->getKey(),
        'module_price_id' => $price->getKey(),
        'reference' => 'WFS-'.Str::upper(Str::random(16)),
        'status' => WorkspaceFeatureSelectionStatus::PendingInvoice,
        'amount_minor' => $amountMinor,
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
                'amount_minor' => $amountMinor,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'billing_model' => 'consolidated_workspace_invoice',
        ],
        'selected_at' => $now->subDays(2),
        'next_invoice_at' => $dueAt,
    ]));

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle(
        $account,
        $now,
    );

    expect($invoice)->toBeInstanceOf(WorkspaceFeatureInvoice::class);

    return [$account, $selection, $invoice, $module];
}

/** @return array{0: WorkspaceFeatureBillingAccount, 1: WorkspaceFeatureInvoice, 2: BusinessTypePrice, 3: array<string, mixed>} */
function workspaceBaseInvoicePaymentFixture(Tenant $tenant, int $amountMinor = 50000): array
{
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $now = CarbonImmutable::now('UTC');
    $dueAt = $now->subHour()->startOfSecond();

    $price = BusinessTypePrice::query()->create([
        'business_type_id' => $businessType->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => $amountMinor,
        'is_complimentary' => false,
        'application_scope' => 'both',
        'is_active' => true,
        'starts_at' => $dueAt->subMonth(),
    ]);

    $snapshot = app(WorkspaceConfigurationPricingService::class)->quote(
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
        'business_type_price_id' => $price->getKey(),
        'base_subscription_status' => WorkspaceBaseSubscriptionStatus::Trialing,
        'billing_period' => 'monthly',
        'base_price_snapshot' => $snapshot,
    ]));

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle($account, $now);

    expect($invoice)->toBeInstanceOf(WorkspaceFeatureInvoice::class);

    return [$account, $invoice, $price, $snapshot];
}

function workspaceInvoicePaymentRecord(
    WorkspaceFeatureInvoice $invoice,
    PaymentStatus $status = PaymentStatus::Processing,
): Payment {
    $tenant = Tenant::query()->findOrFail((int) $invoice->tenant_id);

    return app(CurrentTenant::class)->run($tenant, fn () => Payment::query()->create([
        'tenant_id' => $invoice->tenant_id,
        'payable_type' => $invoice->getMorphClass(),
        'payable_id' => $invoice->getKey(),
        'reference' => 'PAY-'.Str::upper(Str::random(12)),
        'provider' => 'fake',
        'provider_reference' => 'FAKE-WFI-'.$invoice->getKey().'-'.Str::lower(Str::random(8)),
        'amount_minor' => $invoice->total_minor,
        'currency' => $invoice->currency,
        'status' => $status,
        'metadata' => [
            'payment_context' => 'workspace_feature_invoice',
            'centralized_payment' => true,
        ],
        'paid_at' => $status === PaymentStatus::Paid ? CarbonImmutable::now('UTC') : null,
    ]));
}

test('invoice checkout starts one centralized provider payment and reuses an active session', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Feature Invoice Checkout');
    [, , $invoice] = workspaceInvoicePaymentFixture($tenant);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    $currentTenant = app(CurrentTenant::class);
    $first = $currentTenant->run($tenant, fn () => app(StartWorkspaceFeatureInvoicePayment::class)->handle($invoice));
    $second = $currentTenant->run($tenant, fn () => app(StartWorkspaceFeatureInvoicePayment::class)->handle($invoice));

    expect($first->payable_type)->toBe($invoice->getMorphClass())
        ->and((int) $first->payable_id)->toBe((int) $invoice->getKey())
        ->and($first->amount_minor)->toBe(25000)
        ->and($first->currency)->toBe('EGP')
        ->and(data_get($first->metadata, 'payment_context'))->toBe('workspace_feature_invoice')
        ->and(data_get($first->metadata, 'centralized_payment'))->toBeTrue()
        ->and($first->checkout_url)->toBe('https://payments.example.test/checkout/'.$first->reference)
        ->and($second->is($first))->toBeTrue()
        ->and($gateway->createCalls)->toBe(1)
        ->and(Payment::withoutGlobalScopes()->where('payable_type', $invoice->getMorphClass())->where('payable_id', $invoice->getKey())->count())->toBe(1);
});

test('only verified paid invoice payment activates features and repeated settlement is idempotent', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Feature Invoice Paid');
    [$account, $selection, $invoice, $module] = workspaceInvoicePaymentFixture($tenant);
    $payment = app(CurrentTenant::class)->run($tenant, fn () => workspaceInvoicePaymentRecord($invoice));

    $currentTenant = app(CurrentTenant::class);
    $sync = app(SyncWorkspaceFeatureInvoicePaymentStatus::class);

    $currentTenant->run($tenant, fn () => $sync->handle($payment, PaymentStatus::Processing));

    expect(TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $module->getKey())
        ->count())->toBe(0);

    $paidAt = CarbonImmutable::now('UTC')->startOfSecond();
    app(CurrentTenant::class)->run($tenant, fn () => $payment->forceFill([
        'status' => PaymentStatus::Paid,
        'paid_at' => $paidAt,
    ])->save());

    $currentTenant->run($tenant, fn () => $sync->handle($payment->fresh(), PaymentStatus::Paid));
    $currentTenant->run($tenant, fn () => $sync->handle($payment->fresh(), PaymentStatus::Paid));

    $entitlements = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $module->getKey())
        ->where('source', ModuleEntitlementSource::PaidAddon->value)
        ->where('reference', 'workspace-feature-invoice:'.$invoice->getKey().':selection:'.$selection->getKey())
        ->get();

    expect($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Paid)
        ->and($entitlements)->toHaveCount(1)
        ->and($entitlements->first()->status)->toBe(ModuleEntitlementStatus::Active)
        ->and($entitlements->first()->starts_at->equalTo($paidAt))->toBeTrue()
        ->and($entitlements->first()->ends_at->equalTo($paidAt->addMonth()))->toBeTrue()
        ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::Active)
        ->and($account->fresh()->next_invoice_at->equalTo($paidAt->addMonth()))->toBeTrue()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module->fresh()))->toBeTrue();
});


test('a second successful payment for an already paid invoice is preserved for finance review without duplicate access', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Feature Invoice Duplicate Settlement');
    [$account, $selection, $invoice, $module] = workspaceInvoicePaymentFixture($tenant);
    $firstPayment = app(CurrentTenant::class)->run($tenant, fn () => workspaceInvoicePaymentRecord($invoice));
    $secondPayment = app(CurrentTenant::class)->run($tenant, fn () => workspaceInvoicePaymentRecord($invoice));

    $currentTenant = app(CurrentTenant::class);
    $sync = app(SyncWorkspaceFeatureInvoicePaymentStatus::class);
    $paidAt = CarbonImmutable::now('UTC')->startOfSecond();

    app(CurrentTenant::class)->run($tenant, fn () => $firstPayment->forceFill([
        'status' => PaymentStatus::Paid,
        'paid_at' => $paidAt,
    ])->save());

    $currentTenant->run($tenant, fn () => $sync->handle($firstPayment->fresh(), PaymentStatus::Paid));

    app(CurrentTenant::class)->run($tenant, fn () => $secondPayment->forceFill([
        'status' => PaymentStatus::Paid,
        'paid_at' => $paidAt->addSeconds(5),
    ])->save());

    $currentTenant->run($tenant, fn () => $sync->handle($secondPayment->fresh(), PaymentStatus::Paid));
    $currentTenant->run($tenant, fn () => $sync->handle($secondPayment->fresh(), PaymentStatus::Paid));

    $review = data_get($secondPayment->fresh()->metadata, 'workspace_feature_invoice_settlement_review');
    $invoiceReviewPayments = data_get($invoice->fresh()->metadata, 'settlement_review_payments', []);
    $entitlements = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $module->getKey())
        ->where('source', ModuleEntitlementSource::PaidAddon->value)
        ->get();

    expect($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Paid)
        ->and((int) data_get($invoice->fresh()->metadata, 'paid_payment_id'))->toBe((int) $firstPayment->getKey())
        ->and($secondPayment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($review['status'])->toBe('required')
        ->and($review['reason'])->toBe('invoice_already_paid_by_another_payment')
        ->and((int) $review['original_payment_id'])->toBe((int) $firstPayment->getKey())
        ->and($invoiceReviewPayments)->toHaveCount(1)
        ->and((int) $invoiceReviewPayments[0]['payment_id'])->toBe((int) $secondPayment->getKey())
        ->and($entitlements)->toHaveCount(1)
        ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::Active)
        ->and($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::Active);
});

test('invoice payment with a mismatched amount is rejected without granting access', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Feature Invoice Amount Guard');
    [, , $invoice, $module] = workspaceInvoicePaymentFixture($tenant);
    $payment = app(CurrentTenant::class)->run($tenant, fn () => workspaceInvoicePaymentRecord($invoice));
    $payment->forceFill(['amount_minor' => (int) $invoice->total_minor + 1]);

    expect(fn () => app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(SyncWorkspaceFeatureInvoicePaymentStatus::class)->handle($payment, PaymentStatus::Paid),
    ))->toThrow(LogicException::class);

    expect(TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $module->getKey())
        ->count())->toBe(0);
});

test('a complimentary admin grant preserves an issued invoice but prevents the next paid renewal', function (): void {
    [$tenant, $owner] = workspaceInvoicePaymentTenant('Feature Invoice Admin Grant');
    [$account, $selection, $invoice, $module] = workspaceInvoicePaymentFixture($tenant);

    $grant = app(ModuleEntitlementService::class)->grantAdminAccess(
        $tenant,
        $module,
        $owner,
        'Complimentary access approved by platform support.',
    );

    expect($grant->source)->toBe(ModuleEntitlementSource::AdminGrant)
        ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd)
        ->and($selection->fresh()->cancel_at_period_end)->toBeTrue()
        ->and($selection->fresh()->current_period_end->equalTo($invoice->period_end))->toBeTrue()
        ->and($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
        ->and($account->fresh()->next_invoice_at)->toBeNull();

    $payment = app(CurrentTenant::class)->run($tenant, fn () => workspaceInvoicePaymentRecord($invoice));
    $paidAt = CarbonImmutable::now('UTC')->startOfSecond();
    app(CurrentTenant::class)->run($tenant, fn () => $payment->forceFill([
        'status' => PaymentStatus::Paid,
        'paid_at' => $paidAt,
    ])->save());

    app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(SyncWorkspaceFeatureInvoicePaymentStatus::class)->handle($payment->fresh(), PaymentStatus::Paid),
    );

    $settledSelection = $selection->fresh();

    expect($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Paid);
    expect($settledSelection->status)->toBe(WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd);
    expect($settledSelection->cancel_at_period_end)->toBeTrue();
    expect($settledSelection->next_invoice_at->equalTo($settledSelection->current_period_end))->toBeTrue();
    expect($account->fresh()->next_invoice_at)->toBeNull();
    expect(app(ModuleEntitlementService::class)->allows($tenant, $module->fresh()))->toBeTrue();
});

test('full invoice refund revokes only its feature entitlements and cancels renewal', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Feature Invoice Refund');
    [$account, $selection, $invoice, $module] = workspaceInvoicePaymentFixture($tenant);
    $payment = app(CurrentTenant::class)->run($tenant, fn () => workspaceInvoicePaymentRecord($invoice, PaymentStatus::Paid));

    $currentTenant = app(CurrentTenant::class);
    $sync = app(SyncWorkspaceFeatureInvoicePaymentStatus::class);

    $currentTenant->run($tenant, fn () => $sync->handle($payment, PaymentStatus::Paid));

    app(CurrentTenant::class)->run($tenant, fn () => $payment->forceFill([
        'status' => PaymentStatus::Refunded,
        'refunded_amount_minor' => $invoice->total_minor,
    ])->save());

    $currentTenant->run($tenant, fn () => $sync->handle($payment->fresh(), PaymentStatus::Refunded));

    $entitlement = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $module->getKey())
        ->where('source', ModuleEntitlementSource::PaidAddon->value)
        ->firstOrFail();

    expect($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Refunded)
        ->and($invoice->fresh()->refunded_minor)->toBe($invoice->total_minor)
        ->and($entitlement->status)->toBe(ModuleEntitlementStatus::Revoked)
        ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::Cancelled)
        ->and($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::Active)
        ->and($account->fresh()->next_invoice_at)->toBeNull()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module->fresh()))->toBeFalse();
});

test('a fully refunded attempt before invoice settlement leaves the invoice payable and grants no access', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Feature Invoice Reversed Attempt');
    [, , $invoice, $module] = workspaceInvoicePaymentFixture($tenant);
    $payment = app(CurrentTenant::class)->run($tenant, fn () => workspaceInvoicePaymentRecord($invoice, PaymentStatus::Refunded));
    app(CurrentTenant::class)->run($tenant, fn () => $payment->forceFill(['refunded_amount_minor' => $invoice->total_minor])->save());

    app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(SyncWorkspaceFeatureInvoicePaymentStatus::class)->handle($payment, PaymentStatus::Refunded),
    );

    expect($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
        ->and(data_get($invoice->fresh()->metadata, 'last_refunded_payment_id'))->toBe($payment->getKey())
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->count())->toBe(0);
});

test('scheduled invoice reconciliation marks an unpaid overdue invoice and its selections past due', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Feature Invoice Overdue');
    [$account, $selection, $invoice] = workspaceInvoicePaymentFixture($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => $invoice->forceFill(['due_at' => CarbonImmutable::now('UTC')->subMinute()])->save());

    $marked = app(MarkOverdueWorkspaceFeatureInvoices::class)->handle(
        CarbonImmutable::now('UTC'),
    );

    expect($marked)->toBe(1)
        ->and($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
        ->and(data_get($invoice->fresh()->metadata, 'past_due_marked_at'))->not->toBeNull()
        ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::PastDue)
        ->and($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::PastDue)
        ->and(app(MarkOverdueWorkspaceFeatureInvoices::class)->handle(CarbonImmutable::now('UTC')))->toBe(0);
});

test('failed payment marks an overdue invoice and its selections past due without creating entitlements', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Feature Invoice Past Due');
    [$account, $selection, $invoice, $module] = workspaceInvoicePaymentFixture($tenant);
    app(CurrentTenant::class)->run($tenant, fn () => $invoice->forceFill(['due_at' => CarbonImmutable::now('UTC')->subMinute()])->save());
    $payment = app(CurrentTenant::class)->run($tenant, fn () => workspaceInvoicePaymentRecord($invoice, PaymentStatus::Failed));

    app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(SyncWorkspaceFeatureInvoicePaymentStatus::class)->handle($payment, PaymentStatus::Failed),
    );

    expect($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::PastDue)
        ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::PastDue)
        ->and($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
        ->and(TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $module->getKey())
            ->count())->toBe(0);
});

test('a full refund of an industry base invoice revokes its paid and grace entitlements', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Industry Base Invoice Refund');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $dueAt = CarbonImmutable::now('UTC')->subHour()->startOfSecond();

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

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle(
        $account,
        CarbonImmutable::now('UTC'),
    );

    expect($invoice)->not->toBeNull();

    $includedModuleId = (int) $baseSnapshot['included_modules'][0]['id'];
    $module = Module::query()->findOrFail($includedModuleId);
    $payment = app(CurrentTenant::class)->run(
        $tenant,
        fn () => workspaceInvoicePaymentRecord($invoice),
    );

    $paidAt = CarbonImmutable::now('UTC')->startOfSecond();
    app(CurrentTenant::class)->run($tenant, fn () => $payment->forceFill([
        'status' => PaymentStatus::Paid,
        'paid_at' => $paidAt,
    ])->save());

    $currentTenant = app(CurrentTenant::class);
    $sync = app(SyncWorkspaceFeatureInvoicePaymentStatus::class);
    $currentTenant->run($tenant, fn () => $sync->handle($payment->fresh(), PaymentStatus::Paid));

    $entitlement = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $module->getKey())
        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
        ->where('reference', 'industry-base-invoice:'.$invoice->getKey().':module:'.$module->getKey())
        ->firstOrFail();

    expect($entitlement->ends_at->equalTo($paidAt->addMonth()))->toBeTrue()
        ->and($entitlement->metadata['payment_id'])->toBe($payment->getKey());

    app(CurrentTenant::class)->run($tenant, fn () => $payment->forceFill([
        'status' => PaymentStatus::Refunded,
        'refunded_amount_minor' => $invoice->total_minor,
    ])->save());

    $currentTenant->run($tenant, fn () => $sync->handle($payment->fresh(), PaymentStatus::Refunded));

    $entitlements = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
        ->where('reference', 'like', 'industry-base-invoice:'.$invoice->getKey().':%')
        ->get();

    expect($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Refunded)
        ->and($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::Suspended)
        ->and($account->fresh()->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Suspended)
        ->and($account->fresh()->base_grace_ends_at)->toBeNull()
        ->and($account->fresh()->next_invoice_at)->toBeNull()
        ->and($entitlements)->not->toBeEmpty()
        ->and($entitlements->every(fn ($item): bool => $item->status === ModuleEntitlementStatus::Revoked))->toBeTrue()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module->fresh()))->toBeFalse();
});

test('paid industry base invoice grants included modules and schedules the next renewal idempotently', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Industry Base Invoice Payment');
    $businessType = BusinessType::query()->findOrFail($tenant->business_type_id);
    $dueAt = CarbonImmutable::now('UTC')->subHour()->startOfSecond();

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

    $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle(
        $account,
        CarbonImmutable::now('UTC'),
    );

    expect($invoice)->not->toBeNull()
        ->and($invoice->total_minor)->toBe(50000)
        ->and($invoice->lines)->toHaveCount(1);

    $payment = app(CurrentTenant::class)->run(
        $tenant,
        fn () => workspaceInvoicePaymentRecord($invoice),
    );

    $paidAt = CarbonImmutable::now('UTC')->startOfSecond();
    app(CurrentTenant::class)->run($tenant, fn () => $payment->forceFill([
        'status' => PaymentStatus::Paid,
        'paid_at' => $paidAt,
    ])->save());

    $sync = app(SyncWorkspaceFeatureInvoicePaymentStatus::class);
    $currentTenant = app(CurrentTenant::class);

    $currentTenant->run($tenant, fn () => $sync->handle($payment->fresh(), PaymentStatus::Paid));
    $currentTenant->run($tenant, fn () => $sync->handle($payment->fresh(), PaymentStatus::Paid));

    $freshAccount = $account->fresh();
    $baseEntitlements = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
        ->where('status', ModuleEntitlementStatus::Active->value)
        ->get();

    expect($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Paid)
        ->and($freshAccount->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Active)
        ->and($freshAccount->base_grace_ends_at)->toBeNull()
        ->and($freshAccount->next_invoice_at->equalTo($paidAt->addMonth()))->toBeTrue()
        ->and($baseEntitlements)->not->toBeEmpty()
        ->and($baseEntitlements->pluck('module_id')->unique())->toHaveCount(count($baseSnapshot['included_modules']))
        ->and($baseEntitlements->every(fn ($entitlement): bool => $entitlement->metadata['payment_id'] === $payment->getKey()))->toBeTrue();
});

test('full refund of an industry base invoice revokes included-module entitlements and suspends the base subscription', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Industry Base Refund');
    [$account, $invoice, $basePrice, $snapshot] = workspaceBaseInvoicePaymentFixture($tenant);

    $payment = app(CurrentTenant::class)->run(
        $tenant,
        fn () => workspaceInvoicePaymentRecord($invoice, PaymentStatus::Paid),
    );

    $currentTenant = app(CurrentTenant::class);
    $sync = app(SyncWorkspaceFeatureInvoicePaymentStatus::class);
    $currentTenant->run($tenant, fn () => $sync->handle($payment, PaymentStatus::Paid));

    $paidEntitlements = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
        ->where('reference', 'industry-base-invoice:'.$invoice->getKey().':module:'.Module::query()->where('key', 'appointments')->value('id'))
        ->get();

    expect($paidEntitlements)->not->toBeEmpty();

    app(CurrentTenant::class)->run($tenant, fn () => $payment->forceFill([
        'status' => PaymentStatus::Refunded,
        'refunded_amount_minor' => $invoice->total_minor,
    ])->save());

    $currentTenant->run($tenant, fn () => $sync->handle($payment->fresh(), PaymentStatus::Refunded));

    $baseEntitlements = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
        ->get();

    expect($invoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Refunded)
        ->and($invoice->fresh()->refunded_minor)->toBe($invoice->total_minor)
        ->and($account->fresh()->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Suspended)
        ->and($account->fresh()->next_invoice_at)->toBeNull()
        ->and($baseEntitlements)->not->toBeEmpty()
        ->and($baseEntitlements->every(fn ($entitlement): bool => $entitlement->status === ModuleEntitlementStatus::Revoked))->toBeTrue()
        ->and($basePrice->amount_minor)->toBe(50000)
        ->and($snapshot['base_price']['amount_minor'])->toBe(50000);
});

test('an overdue industry base invoice suspends base access after its due date', function (): void {
    [$tenant] = workspaceInvoicePaymentTenant('Industry Base Overdue');
    [$account, $invoice] = workspaceBaseInvoicePaymentFixture($tenant);

    $appointments = Module::query()->where('key', 'appointments')->firstOrFail();
    $accessBeforeDueExpiry = app(ModuleEntitlementService::class)->allows(
        $tenant,
        $appointments,
        CarbonImmutable::now('UTC'),
    );

    $overdueAt = $invoice->due_at->addSecond();
    $marked = app(MarkOverdueWorkspaceFeatureInvoices::class)->handle($overdueAt);

    $baseEntitlement = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('module_id', $appointments->getKey())
        ->where('source', ModuleEntitlementSource::BaseSubscription->value)
        ->firstOrFail();

    expect($accessBeforeDueExpiry)->toBeTrue()
        ->and($marked)->toBe(1)
        ->and($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::PastDue)
        ->and($account->fresh()->base_subscription_status)->toBe(WorkspaceBaseSubscriptionStatus::Suspended)
        ->and($account->fresh()->base_grace_ends_at->equalTo($invoice->due_at))->toBeTrue()
        ->and($baseEntitlement->ends_at->equalTo($invoice->due_at))->toBeTrue()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $appointments, $overdueAt))->toBeFalse()
        ->and(app(MarkOverdueWorkspaceFeatureInvoices::class)->handle($overdueAt))->toBe(0);
});


test('overdue invoice reconciliation isolates one failed invoice and continues with later workspaces', function (): void {
    [$firstTenant] = workspaceInvoicePaymentTenant('Feature Invoice Overdue Failure One');
    [$firstAccount, $firstSelection, $firstInvoice] = workspaceInvoicePaymentFixture($firstTenant);

    [$secondTenant] = workspaceInvoicePaymentTenant('Feature Invoice Overdue Failure Two');
    [$secondAccount, $secondSelection, $secondInvoice] = workspaceInvoicePaymentFixture($secondTenant);

    $now = CarbonImmutable::now('UTC')->startOfSecond();
    app(CurrentTenant::class)->run($firstTenant, fn () => $firstInvoice->forceFill(['due_at' => $now->subMinute()])->save());
    app(CurrentTenant::class)->run($secondTenant, fn () => $secondInvoice->forceFill(['due_at' => $now->subMinute()])->save());

    // Trigger a genuine persistence failure for the first invoice's audit row.
    // The domain transaction for that invoice must roll back while processing continues.
    $triggerSql = match (DB::connection()->getDriverName()) {
        'sqlite' => sprintf(
            "CREATE TRIGGER fail_first_overdue_audit BEFORE INSERT ON activity_log
             WHEN NEW.subject_id = %d AND NEW.description = 'workspace.feature_invoice_past_due'
             BEGIN SELECT RAISE(ABORT, 'Simulated audit storage failure for one invoice.'); END",
            (int) $firstInvoice->getKey(),
        ),
        'mysql', 'mariadb' => sprintf(
            "CREATE TRIGGER fail_first_overdue_audit BEFORE INSERT ON activity_log
             FOR EACH ROW
             BEGIN
                 IF NEW.subject_id = %d AND NEW.description = 'workspace.feature_invoice_past_due' THEN
                     SIGNAL SQLSTATE '45000'
                         SET MESSAGE_TEXT = 'Simulated audit storage failure for one invoice.';
                 END IF;
             END",
            (int) $firstInvoice->getKey(),
        ),
        default => throw new LogicException('The audit failure test requires SQLite, MySQL or MariaDB.'),
    };

    DB::unprepared($triggerSql);

    try {
        $failed = 0;
        $marked = app(MarkOverdueWorkspaceFeatureInvoices::class)->handle($now, $failed);

        expect($marked)->toBe(1)
            ->and($failed)->toBe(1)
            ->and($firstInvoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
            ->and($firstSelection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::PendingInvoice)
            ->and($firstAccount->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::Active)
            ->and(data_get($firstInvoice->fresh()->metadata, 'past_due_marked_at'))->toBeNull()
            ->and($secondInvoice->fresh()->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
            ->and(data_get($secondInvoice->fresh()->metadata, 'past_due_marked_at'))->not->toBeNull()
            ->and($secondSelection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::PastDue)
            ->and($secondAccount->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::PastDue);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS fail_first_overdue_audit');
    }
});
