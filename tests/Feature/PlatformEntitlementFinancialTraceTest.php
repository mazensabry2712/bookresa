<?php

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureInvoiceLine;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePurchaseStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

function platformEntitlementFinancialTraceAdmin(): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
        'role' => 'super_admin',
        'permissions' => [],
    ]);

    return $user;
}

function platformEntitlementFinancialTraceTenant(string $name): Tenant
{
    $owner = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    return app(CreateBusiness::class)->handle($owner, $type, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => $name.' عربي',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);
}

function platformEntitlementFinancialTracePayment(
    Tenant $tenant,
    WorkspaceFeatureInvoice|ModulePurchase $payable,
    string $reference,
    PaymentStatus $status,
    CarbonImmutable $now,
): Payment {
    return app(CurrentTenant::class)->run($tenant, function () use (
        $tenant,
        $payable,
        $reference,
        $status,
        $now,
    ): Payment {
        return Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'payable_type' => $payable->getMorphClass(),
            'payable_id' => $payable->getKey(),
            'reference' => $reference,
            'provider' => 'kashier',
            'provider_reference' => 'provider-'.$reference,
            'amount_minor' => 25000,
            'refunded_amount_minor' => 0,
            'currency' => 'EGP',
            'status' => $status,
            'method' => 'card',
            'paid_at' => $status === PaymentStatus::Paid ? $now : null,
            'metadata' => [],
        ]);
    });
}

test('platform entitlement trace shows the invoice selection and every tenant-owned provider attempt', function (): void {
    $admin = platformEntitlementFinancialTraceAdmin();
    $owner = User::factory()->create(['name' => 'Feature Selection Owner']);
    $tenant = platformEntitlementFinancialTraceTenant('Financial Trace Clinic');
    $otherTenant = platformEntitlementFinancialTraceTenant('Unrelated Financial Trace Clinic');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $now = CarbonImmutable::now('UTC');

    [$account, $invoice, $selection] = app(CurrentTenant::class)->run($tenant, function () use (
        $tenant,
        $owner,
        $module,
        $now,
    ): array {
        $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'currency' => 'EGP',
            'status' => WorkspaceFeatureBillingAccountStatus::Active,
            'billing_anchor_at' => $now,
            'current_period_start' => $now->subMonth(),
            'current_period_end' => $now,
            'next_invoice_at' => $now->addMonth(),
        ]);

        $selection = WorkspaceFeatureSelection::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'billing_account_id' => $account->getKey(),
            'module_id' => $module->getKey(),
            'module_price_id' => null,
            'selected_by_user_id' => $owner->getKey(),
            'reference' => 'WFS-FINANCIAL-TRACE-001',
            'status' => WorkspaceFeatureSelectionStatus::Active,
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'price_snapshot' => [
                'module' => ['key' => $module->key, 'name' => $module->name],
                'price' => ['amount_minor' => 25000, 'currency' => 'EGP', 'billing_period' => 'monthly'],
            ],
            'selected_at' => $now->subDays(8),
            'activated_at' => $now->subDays(3),
            'current_period_start' => $now->subDays(3),
            'current_period_end' => $now->addDays(27),
            'next_invoice_at' => $now->addDays(27),
        ]);

        $invoice = WorkspaceFeatureInvoice::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'billing_account_id' => $account->getKey(),
            'reference' => 'WFI-FINANCIAL-TRACE-001',
            'invoice_number' => 'BRF-FINANCIAL-TRACE-001',
            'idempotency_key' => 'financial-trace-invoice-001',
            'status' => WorkspaceFeatureInvoiceStatus::Paid,
            'currency' => 'EGP',
            'period_start' => $now->subDays(3),
            'period_end' => $now->addDays(27),
            'issued_at' => $now->subDays(4),
            'due_at' => $now->addDays(3),
            'paid_at' => $now->subDays(2),
            'subtotal_minor' => 25000,
            'discount_minor' => 0,
            'tax_minor' => 0,
            'total_minor' => 25000,
            'refunded_minor' => 0,
            'pricing_snapshot' => ['billing_model' => 'consolidated_workspace_invoice'],
            'metadata' => [],
        ]);

        WorkspaceFeatureInvoiceLine::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'invoice_id' => $invoice->getKey(),
            'selection_id' => $selection->getKey(),
            'module_id' => $module->getKey(),
            'module_key' => $module->key,
            'module_name' => $module->name,
            'description' => 'Inventory feature — monthly access',
            'quantity' => 1,
            'unit_amount_minor' => 25000,
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'period_start' => $now->subDays(3),
            'period_end' => $now->addDays(27),
            'price_snapshot' => [
                'module' => ['key' => $module->key],
                'price' => ['amount_minor' => 25000, 'currency' => 'EGP', 'billing_period' => 'monthly'],
            ],
        ]);

        return [$account, $invoice, $selection];
    });

    platformEntitlementFinancialTracePayment(
        $tenant,
        $invoice,
        'PAY-FINANCIAL-FAILED-001',
        PaymentStatus::Failed,
        $now,
    );

    $fulfillmentPayment = platformEntitlementFinancialTracePayment(
        $tenant,
        $invoice,
        'PAY-FINANCIAL-PAID-001',
        PaymentStatus::Paid,
        $now,
    );

    app(CurrentTenant::class)->run($otherTenant, function () use ($otherTenant, $invoice, $now): void {
        Payment::query()->create([
            'tenant_id' => $otherTenant->getKey(),
            'payable_type' => $invoice->getMorphClass(),
            'payable_id' => $invoice->getKey(),
            'reference' => 'PAY-FINANCIAL-CROSS-TENANT-001',
            'provider' => 'kashier',
            'provider_reference' => 'provider-cross-tenant-001',
            'amount_minor' => 25000,
            'refunded_amount_minor' => 0,
            'currency' => 'EGP',
            'status' => PaymentStatus::Paid,
            'method' => 'card',
            'paid_at' => $now,
        ]);
    });

    app(CurrentTenant::class)->run($tenant, function () use (
        $tenant,
        $module,
        $owner,
        $invoice,
        $selection,
        $fulfillmentPayment,
        $now,
    ): void {
        TenantModuleEntitlement::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
            'source' => ModuleEntitlementSource::PaidAddon,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => $now->subDay(),
            'ends_at' => $now->addMonth(),
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'price_snapshot' => ['amount_minor' => 25000, 'currency' => 'EGP'],
            'reference' => sprintf('workspace-feature-invoice:%d:selection:%d', $invoice->getKey(), $selection->getKey()),
            'created_by_user_id' => $owner->getKey(),
            'reason' => 'Paid feature access.',
            'metadata' => [
                'access_context' => 'workspace_feature_billing',
                'workspace_feature_invoice_id' => $invoice->getKey(),
                'payment_id' => $fulfillmentPayment->getKey(),
            ],
        ]);
    });

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index'))
        ->assertOk()
        ->assertSee('BRF-FINANCIAL-TRACE-001')
        ->assertSee('WFS-FINANCIAL-TRACE-001')
        ->assertSee('Feature Selection Owner')
        ->assertSee(__('app.platform_entitlement_ledger_ui.selection_history'))
        ->assertSee('PAY-FINANCIAL-FAILED-001')
        ->assertSee('PAY-FINANCIAL-PAID-001')
        ->assertSee(__('app.platform_entitlement_ledger_ui.fulfillment_payment'))
        ->assertDontSee('PAY-FINANCIAL-CROSS-TENANT-001');
});

test('platform entitlement trace shows all attempts for retained legacy module purchases', function (): void {
    $admin = platformEntitlementFinancialTraceAdmin();
    $owner = User::factory()->create();
    $tenant = platformEntitlementFinancialTraceTenant('Legacy Purchase Trace Clinic');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $now = CarbonImmutable::now('UTC');

    $purchase = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $owner, $module, $now): ModulePurchase {
        return ModulePurchase::query()->create([
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
            'created_by_user_id' => $owner->getKey(),
            'reference' => 'MPU-FINANCIAL-TRACE-001',
            'status' => ModulePurchaseStatus::Paid,
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'price_snapshot' => ['module' => ['key' => $module->key], 'price' => ['amount_minor' => 25000]],
            'starts_at' => $now->subDay(),
            'ends_at' => $now->addMonth(),
            'paid_at' => $now->subDay(),
            'metadata' => ['fulfillment_status' => 'fulfilled'],
        ]);
    });

    platformEntitlementFinancialTracePayment($tenant, $purchase, 'PAY-LEGACY-FAILED-001', PaymentStatus::Failed, $now);
    $paidPayment = platformEntitlementFinancialTracePayment($tenant, $purchase, 'PAY-LEGACY-PAID-001', PaymentStatus::Paid, $now);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $owner, $module, $purchase, $paidPayment, $now): void {
        TenantModuleEntitlement::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
            'source' => ModuleEntitlementSource::PaidAddon,
            'status' => ModuleEntitlementStatus::Active,
            'starts_at' => $now->subDay(),
            'ends_at' => $now->addMonth(),
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'price_snapshot' => ['amount_minor' => 25000, 'currency' => 'EGP'],
            'reference' => $purchase->reference,
            'created_by_user_id' => $owner->getKey(),
            'reason' => 'Historical purchase access.',
            'metadata' => [
                'module_purchase_id' => $purchase->getKey(),
                'payment_id' => $paidPayment->getKey(),
            ],
        ]);
    });

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index'))
        ->assertOk()
        ->assertSee('MPU-FINANCIAL-TRACE-001')
        ->assertSee('PAY-LEGACY-FAILED-001')
        ->assertSee('PAY-LEGACY-PAID-001')
        ->assertSee(__('app.platform_entitlement_ledger_ui.fulfillment_payment'));
});
