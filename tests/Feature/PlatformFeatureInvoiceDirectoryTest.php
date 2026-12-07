<?php

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function platformFeatureInvoiceDirectoryAdmin(): User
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

function platformFeatureInvoiceDirectoryTenant(string $slug, string $name, string $email): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($name, $email): void {
        BusinessProfile::query()->create([
            'name' => ['en' => $name, 'ar' => $name.' عربي'],
            'email' => $email,
            'phone' => '01012345678',
            'timezone' => 'Africa/Cairo',
        ]);
    });

    return $tenant;
}

function platformFeatureInvoiceDirectoryRecord(
    Tenant $tenant,
    string $invoiceNumber,
    WorkspaceFeatureInvoiceStatus $status,
    ?CarbonImmutable $dueAt = null,
): WorkspaceFeatureInvoice {
    return app(CurrentTenant::class)->run($tenant, function () use (
        $tenant,
        $invoiceNumber,
        $status,
        $dueAt,
    ): WorkspaceFeatureInvoice {
        $now = CarbonImmutable::now('UTC');

        $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenant->getKey()],
            [
                'currency' => 'EGP',
                'status' => WorkspaceFeatureBillingAccountStatus::Active,
                'billing_anchor_at' => $now,
                'current_period_start' => $now->subMonth(),
                'current_period_end' => $now,
                'next_invoice_at' => $now->addMonth(),
            ],
        );

        $periodOffset = WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())
            ->count();
        $periodStart = $now->subMonths($periodOffset + 1);
        $periodEnd = $periodStart->addMonth();

        return WorkspaceFeatureInvoice::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'billing_account_id' => $account->getKey(),
            'reference' => 'WFI-'.strtoupper(str_replace(['BRF-', '-'], '', $invoiceNumber)),
            'invoice_number' => $invoiceNumber,
            'idempotency_key' => 'test-'.$invoiceNumber,
            'status' => $status,
            'currency' => 'EGP',
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'issued_at' => $now->subDays(5),
            'due_at' => $dueAt,
            'paid_at' => $status === WorkspaceFeatureInvoiceStatus::Paid ? $now->subDay() : null,
            'subtotal_minor' => 25000,
            'discount_minor' => 0,
            'tax_minor' => 0,
            'total_minor' => 25000,
            'refunded_minor' => $status === WorkspaceFeatureInvoiceStatus::Refunded ? 25000 : 0,
            'pricing_snapshot' => [
                'schema_version' => 1,
                'billing_model' => 'consolidated_workspace_invoice',
                'currency' => 'EGP',
                'billing_period' => 'monthly',
                'total_minor' => 25000,
            ],
        ]);
    });
}

test('platform administrators can review consolidated feature invoices across every workspace', function (): void {
    $admin = platformFeatureInvoiceDirectoryAdmin();
    $cedar = platformFeatureInvoiceDirectoryTenant('cedar-feature-billing', 'Cedar Medical', 'finance@cedar.example');
    $nile = platformFeatureInvoiceDirectoryTenant('nile-feature-billing', 'Nile Clinic', 'accounts@nile.example');

    platformFeatureInvoiceDirectoryRecord(
        $cedar,
        'BRF-CEDAR-OPEN',
        WorkspaceFeatureInvoiceStatus::Open,
        CarbonImmutable::now('UTC')->subDay(),
    );
    $paidInvoice = platformFeatureInvoiceDirectoryRecord(
        $nile,
        'BRF-NILE-PAID',
        WorkspaceFeatureInvoiceStatus::Paid,
        CarbonImmutable::now('UTC')->subDays(3),
    );

    app(CurrentTenant::class)->run($nile, function () use ($paidInvoice, $nile): void {
        Payment::query()->create([
            'tenant_id' => $nile->getKey(),
            'payable_type' => $paidInvoice->getMorphClass(),
            'payable_id' => $paidInvoice->getKey(),
            'reference' => 'PAY-FEATURE-INVOICE-LEDGER-001',
            'provider' => 'kashier',
            'provider_reference' => 'provider-feature-invoice-ledger-001',
            'amount_minor' => 25000,
            'refunded_amount_minor' => 0,
            'currency' => 'EGP',
            'status' => PaymentStatus::Paid,
            'method' => 'card',
            'paid_at' => now(),
            'metadata' => ['centralized_payment' => true],
        ]);
    });

    platformFeatureInvoiceDirectoryRecord(
        $nile,
        'BRF-NILE-VOID',
        WorkspaceFeatureInvoiceStatus::Void,
    );

    $this->actingAs($admin)
        ->get(route('admin.feature-invoices.index'))
        ->assertOk()
        ->assertSee('br-payments-grid', false)
        ->assertSee('Cedar Medical')
        ->assertSee('Nile Clinic')
        ->assertSee('BRF-CEDAR-OPEN')
        ->assertSee('BRF-NILE-PAID')
        ->assertSee('PAY-FEATURE-INVOICE-LEDGER-001')
        ->assertSee(route('admin.payments.show', Payment::withoutGlobalScopes()->where('reference', 'PAY-FEATURE-INVOICE-LEDGER-001')->value('id')), false)
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === 3
            && $stats['open'] === 1
            && $stats['paid'] === 1
            && $stats['overdue'] === 1);
});

test('platform feature invoice search and status filters are tenant-wide and stable', function (): void {
    $admin = platformFeatureInvoiceDirectoryAdmin();
    $cedar = platformFeatureInvoiceDirectoryTenant('cedar-feature-search', 'Cedar Dental', 'billing@cedar.example');
    $palm = platformFeatureInvoiceDirectoryTenant('palm-feature-search', 'Palm Salon', 'accounts@palm.example');

    platformFeatureInvoiceDirectoryRecord($cedar, 'BRF-CEDAR-SEARCH', WorkspaceFeatureInvoiceStatus::Open);
    platformFeatureInvoiceDirectoryRecord($palm, 'BRF-PALM-SEARCH', WorkspaceFeatureInvoiceStatus::Paid);

    $this->actingAs($admin)
        ->get(route('admin.feature-invoices.index', ['search' => 'BRF-CEDAR-SEARCH']))
        ->assertOk()
        ->assertSee('BRF-CEDAR-SEARCH')
        ->assertDontSee('BRF-PALM-SEARCH')
        ->assertViewHas('invoices', fn ($invoices): bool => $invoices->total() === 1);

    $this->actingAs($admin)
        ->get(route('admin.feature-invoices.index', ['status' => WorkspaceFeatureInvoiceStatus::Paid->value]))
        ->assertOk()
        ->assertSee('BRF-PALM-SEARCH')
        ->assertDontSee('BRF-CEDAR-SEARCH')
        ->assertViewHas('activeStatus', WorkspaceFeatureInvoiceStatus::Paid->value);

    $this->actingAs($admin)
        ->get(route('admin.feature-invoices.index', ['status' => 'not-a-status']))
        ->assertOk()
        ->assertSee('BRF-CEDAR-SEARCH')
        ->assertSee('BRF-PALM-SEARCH')
        ->assertViewHas('activeStatus', '');
});
