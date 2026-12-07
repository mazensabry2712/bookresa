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
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Payment\Enums\PaymentStatus;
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

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

/** @return array{0: User, 1: Tenant} */
function workspaceFeatureBillingFoundationTenant(string $name): array
{
    $owner = User::factory()->create([
        'name' => $name.' Owner',
    ]);

    $businessType = BusinessType::query()
        ->where('slug', 'clinic')
        ->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => 'مساحة فوترة اختبارية',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$owner, $tenant];
}

test('workspace feature billing records preserve tenant, selection and invoice snapshots', function (): void {
    [$owner, $tenant] = workspaceFeatureBillingFoundationTenant('Feature Billing Foundation');

    $module = Module::query()->where('key', 'inventory')->firstOrFail();

    $price = ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 25000,
        'is_active' => true,
        'starts_at' => CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($owner, $tenant, $module, $price): void {
        $periodStart = CarbonImmutable::parse('2026-12-21 00:00:00', 'UTC');
        $periodEnd = CarbonImmutable::parse('2027-01-21 00:00:00', 'UTC');

        $account = WorkspaceFeatureBillingAccount::query()->create([
            'tenant_id' => $tenant->getKey(),
            'currency' => 'EGP',
            'status' => WorkspaceFeatureBillingAccountStatus::Trialing,
            'trial_ends_at' => $periodStart,
            'billing_anchor_at' => $periodStart,
            'metadata' => ['origin' => 'workspace_feature_catalog'],
        ]);

        $selection = WorkspaceFeatureSelection::query()->create([
            'tenant_id' => $tenant->getKey(),
            'billing_account_id' => $account->getKey(),
            'module_id' => $module->getKey(),
            'module_price_id' => $price->getKey(),
            'selected_by_user_id' => $owner->getKey(),
            'reference' => 'WFS-feature-billing-test',
            'status' => WorkspaceFeatureSelectionStatus::PendingInvoice,
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'price_snapshot' => [
                'module_key' => $module->key,
                'module_name' => $module->name,
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'selected_at' => $periodStart->subDay(),
            'next_invoice_at' => $periodStart,
        ]);

        $invoice = WorkspaceFeatureInvoice::query()->create([
            'tenant_id' => $tenant->getKey(),
            'billing_account_id' => $account->getKey(),
            'reference' => 'WFI-feature-billing-test',
            'invoice_number' => 'BRF-TEST-000001',
            'idempotency_key' => 'feature-invoice-test-202612',
            'status' => WorkspaceFeatureInvoiceStatus::Open,
            'currency' => 'EGP',
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'issued_at' => $periodStart,
            'due_at' => $periodStart->addDays(7),
            'subtotal_minor' => 25000,
            'discount_minor' => 0,
            'tax_minor' => 0,
            'total_minor' => 25000,
            'refunded_minor' => 0,
            'pricing_snapshot' => ['currency' => 'EGP', 'line_count' => 1],
        ]);

        $line = WorkspaceFeatureInvoiceLine::query()->create([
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
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'price_snapshot' => ['amount_minor' => 25000, 'currency' => 'EGP'],
        ]);

        $payment = $invoice->payments()->create([
            'tenant_id' => $tenant->getKey(),
            'reference' => 'WFI-PAY-000001',
            'provider' => 'kashier',
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'status' => PaymentStatus::Pending,
            'metadata' => ['payment_context' => 'workspace_feature_invoice'],
        ]);

        $price->forceFill(['amount_minor' => 35000])->save();

        $loadedInvoice = $invoice->fresh(['billingAccount', 'lines.selection', 'payments']);

        expect($account->fresh()->status)->toBe(WorkspaceFeatureBillingAccountStatus::Trialing)
            ->and($selection->fresh()->status)->toBe(WorkspaceFeatureSelectionStatus::PendingInvoice)
            ->and($loadedInvoice->status)->toBe(WorkspaceFeatureInvoiceStatus::Open)
            ->and($loadedInvoice->lines)->toHaveCount(1)
            ->and($loadedInvoice->lines->first()->is($line))->toBeTrue()
            ->and($loadedInvoice->lines->first()->amount_minor)->toBe(25000)
            ->and($loadedInvoice->lines->first()->price_snapshot['amount_minor'])->toBe(25000)
            ->and($loadedInvoice->payments)->toHaveCount(1)
            ->and($loadedInvoice->payments->first()->is($payment))->toBeTrue()
            ->and($loadedInvoice->billingAccount->is($account))->toBeTrue();
    });
});
