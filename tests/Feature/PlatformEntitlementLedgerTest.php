<?php

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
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

function platformEntitlementLedgerAdmin(string $role = 'super_admin'): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
        'role' => $role,
        'permissions' => [],
    ]);

    return $user;
}

function platformEntitlementLedgerTenant(string $name): Tenant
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

/**
 * @param  array<string, mixed>  $overrides
 */
function platformEntitlementLedgerRecord(
    Tenant $tenant,
    User $actor,
    string $moduleKey,
    ModuleEntitlementSource $source,
    ModuleEntitlementStatus $status,
    array $overrides = [],
): TenantModuleEntitlement {
    $module = Module::query()->where('key', $moduleKey)->firstOrFail();
    $now = CarbonImmutable::now('UTC');

    return app(CurrentTenant::class)->run($tenant, function () use (
        $tenant,
        $actor,
        $module,
        $source,
        $status,
        $overrides,
        $now,
    ): TenantModuleEntitlement {
        return TenantModuleEntitlement::withoutGlobalScopes()->create(array_merge([
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
            'source' => $source,
            'status' => $status,
            'starts_at' => $now->subDay(),
            'ends_at' => null,
            'amount_minor' => null,
            'currency' => null,
            'billing_period' => null,
            'price_snapshot' => null,
            'reference' => 'ENT-'.str()->random(14),
            'created_by_user_id' => $actor->getKey(),
            'reason' => 'Access granted for platform ledger regression coverage.',
            'metadata' => [],
        ], $overrides));
    });
}

test('platform entitlement ledger combines every source across workspaces and shows effective lifecycle states', function (): void {
    $admin = platformEntitlementLedgerAdmin();
    $operator = User::factory()->create();
    $cedar = platformEntitlementLedgerTenant('Cedar Entitlement Clinic');
    $nile = platformEntitlementLedgerTenant('Nile Entitlement Dental');

    platformEntitlementLedgerRecord(
        $cedar,
        $operator,
        'inventory',
        ModuleEntitlementSource::FreeCatalog,
        ModuleEntitlementStatus::Active,
        ['reference' => 'ENT-FREE-CEDAR'],
    );

    platformEntitlementLedgerRecord(
        $cedar,
        $operator,
        'branches',
        ModuleEntitlementSource::TrialAddon,
        ModuleEntitlementStatus::Pending,
        [
            'reference' => 'ENT-TRIAL-CEDAR',
            'starts_at' => CarbonImmutable::now('UTC')->addDays(3),
            'ends_at' => CarbonImmutable::now('UTC')->addDays(10),
            'amount_minor' => 12000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
        ],
    );

    platformEntitlementLedgerRecord(
        $nile,
        $operator,
        'payments',
        ModuleEntitlementSource::PaidAddon,
        ModuleEntitlementStatus::Expired,
        [
            'reference' => 'ENT-PAID-NILE',
            'ends_at' => CarbonImmutable::now('UTC')->subDay(),
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
        ],
    );

    platformEntitlementLedgerRecord(
        $nile,
        $operator,
        'notifications',
        ModuleEntitlementSource::AdminGrant,
        ModuleEntitlementStatus::Revoked,
        [
            'reference' => 'ENT-ADMIN-NILE',
            'revoked_at' => CarbonImmutable::now('UTC')->subHours(2),
            'revoked_by_user_id' => $admin->getKey(),
            'metadata' => ['revocation_reason' => 'The temporary support grant has ended.'],
        ],
    );

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index'))
        ->assertOk()
        ->assertSee('Cedar Entitlement Clinic')
        ->assertSee('Nile Entitlement Dental')
        ->assertSee('ENT-FREE-CEDAR')
        ->assertSee('ENT-TRIAL-CEDAR')
        ->assertSee('ENT-PAID-NILE')
        ->assertSee('ENT-ADMIN-NILE')
        ->assertSee(__('app.platform_entitlement_ledger_ui.source.free_catalog'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.source.paid_addon'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.source.trial_addon'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.source.admin_grant'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.state.active'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.state.scheduled'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.state.expired'))
        ->assertSee(__('app.platform_entitlement_ledger_ui.state.revoked'))
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === 4
            && $stats['active'] === 1
            && $stats['scheduled'] === 1
            && $stats['expired'] === 1
            && $stats['revoked'] === 1
            && $stats['suspended'] === 0);
});

test('platform entitlement ledger filters by source, module and effective status', function (): void {
    $admin = platformEntitlementLedgerAdmin();
    $actor = User::factory()->create();
    $tenant = platformEntitlementLedgerTenant('Filterable Entitlement Workspace');

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'inventory',
        ModuleEntitlementSource::AdminGrant,
        ModuleEntitlementStatus::Revoked,
        [
            'reference' => 'ENT-FILTER-REVOKED',
            'revoked_at' => CarbonImmutable::now('UTC')->subHour(),
            'revoked_by_user_id' => $admin->getKey(),
        ],
    );

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'branches',
        ModuleEntitlementSource::PaidAddon,
        ModuleEntitlementStatus::Expired,
        [
            'reference' => 'ENT-FILTER-EXPIRED',
            'ends_at' => CarbonImmutable::now('UTC')->subDay(),
        ],
    );

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'payments',
        ModuleEntitlementSource::FreeCatalog,
        ModuleEntitlementStatus::Active,
        ['reference' => 'ENT-FILTER-ACTIVE'],
    );

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index', [
            'source' => ModuleEntitlementSource::AdminGrant->value,
            'status' => 'revoked',
            'module' => Module::query()->where('key', 'inventory')->value('id'),
        ]))
        ->assertOk()
        ->assertSee('ENT-FILTER-REVOKED')
        ->assertDontSee('ENT-FILTER-EXPIRED')
        ->assertDontSee('ENT-FILTER-ACTIVE')
        ->assertViewHas('entitlements', fn ($records): bool => $records->total() === 1);

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index', ['status' => 'expired']))
        ->assertOk()
        ->assertSee('ENT-FILTER-EXPIRED')
        ->assertDontSee('ENT-FILTER-REVOKED')
        ->assertDontSee('ENT-FILTER-ACTIVE');
});

test('platform entitlement ledger search matches the workspace, module, reference, reason and administrator', function (): void {
    $admin = platformEntitlementLedgerAdmin();
    $actor = User::factory()->create(['name' => 'Ledger Operator']);
    $tenant = platformEntitlementLedgerTenant('Searchable Dental Workspace');

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'inventory',
        ModuleEntitlementSource::AdminGrant,
        ModuleEntitlementStatus::Active,
        [
            'reference' => 'ENT-SEARCH-001',
            'reason' => 'Customer success approved temporary inventory access.',
        ],
    );

    foreach (['ENT-SEARCH-001', 'Searchable Dental Workspace', 'inventory', 'Customer success', 'Ledger Operator'] as $term) {
        $this->actingAs($admin)
            ->get(route('admin.entitlements.index', ['search' => $term]))
            ->assertOk()
            ->assertSee('ENT-SEARCH-001')
            ->assertViewHas('entitlements', fn ($records): bool => $records->total() === 1);
    }
});

test('platform entitlement ledger requires workspace module visibility permission', function (): void {
    $viewer = platformEntitlementLedgerAdmin('viewer');

    $this->actingAs($viewer)
        ->get(route('admin.entitlements.index'))
        ->assertForbidden();
});

test('platform entitlement ledger links consolidated feature entitlements to their tenant invoice and matching payment', function (): void {
    $admin = platformEntitlementLedgerAdmin();
    $actor = User::factory()->create();
    $tenant = platformEntitlementLedgerTenant('Invoice Trace Workspace');
    $now = CarbonImmutable::now('UTC');

    [$account, $invoice] = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $now): array {
        $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'currency' => 'EGP',
            'status' => WorkspaceFeatureBillingAccountStatus::Active,
            'billing_anchor_at' => $now,
            'current_period_start' => $now->subMonth(),
            'current_period_end' => $now,
            'next_invoice_at' => $now->addMonth(),
        ]);

        $invoice = WorkspaceFeatureInvoice::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->getKey(),
            'billing_account_id' => $account->getKey(),
            'reference' => 'WFI-TRACE-202612',
            'invoice_number' => 'BRF-TRACE-202612',
            'idempotency_key' => 'trace-ledger-202612',
            'status' => WorkspaceFeatureInvoiceStatus::Paid,
            'currency' => 'EGP',
            'period_start' => $now->subMonth(),
            'period_end' => $now,
            'issued_at' => $now->subDays(5),
            'due_at' => $now->subDays(2),
            'paid_at' => $now->subDay(),
            'subtotal_minor' => 25000,
            'discount_minor' => 0,
            'tax_minor' => 0,
            'total_minor' => 25000,
            'refunded_minor' => 0,
            'pricing_snapshot' => ['billing_model' => 'consolidated_workspace_invoice'],
        ]);

        return [$account, $invoice];
    });

    $payment = app(CurrentTenant::class)->run($tenant, function () use ($invoice, $tenant, $now): Payment {
        return Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'payable_type' => $invoice->getMorphClass(),
            'payable_id' => $invoice->getKey(),
            'reference' => 'PAY-TRACE-INVOICE-001',
            'provider' => 'kashier',
            'provider_reference' => 'provider-trace-invoice-001',
            'amount_minor' => 25000,
            'refunded_amount_minor' => 0,
            'currency' => 'EGP',
            'status' => PaymentStatus::Paid,
            'method' => 'card',
            'paid_at' => $now->subDay(),
            'metadata' => ['payment_context' => 'workspace_feature_invoice'],
        ]);
    });

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'inventory',
        ModuleEntitlementSource::PaidAddon,
        ModuleEntitlementStatus::Active,
        [
            'reference' => 'workspace-feature-invoice:'.$invoice->getKey().':selection:9001',
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'metadata' => [
                'access_context' => 'workspace_feature_billing',
                'workspace_feature_invoice_id' => $invoice->getKey(),
                'payment_id' => $payment->getKey(),
            ],
        ],
    );

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index'))
        ->assertOk()
        ->assertSee('BRF-TRACE-202612')
        ->assertSee('PAY-TRACE-INVOICE-001')
        ->assertSee(route('admin.feature-invoices.index', ['search' => 'BRF-TRACE-202612']), false)
        ->assertSee(route('admin.payments.show', $payment->getKey()), false);
});

test('platform entitlement ledger links legacy module purchases to their own matching payments', function (): void {
    $admin = platformEntitlementLedgerAdmin();
    $actor = User::factory()->create();
    $tenant = platformEntitlementLedgerTenant('Legacy Purchase Trace Workspace');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $now = CarbonImmutable::now('UTC');

    $purchase = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $module, $actor, $now): ModulePurchase {
        return ModulePurchase::query()->create([
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
            'created_by_user_id' => $actor->getKey(),
            'reference' => 'MPU-TRACE-LEGACY-001',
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

    $payment = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $purchase, $now): Payment {
        return Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'payable_type' => $purchase->getMorphClass(),
            'payable_id' => $purchase->getKey(),
            'reference' => 'PAY-TRACE-LEGACY-001',
            'provider' => 'kashier',
            'provider_reference' => 'provider-trace-legacy-001',
            'amount_minor' => 25000,
            'refunded_amount_minor' => 0,
            'currency' => 'EGP',
            'status' => PaymentStatus::Paid,
            'method' => 'card',
            'paid_at' => $now->subDay(),
            'metadata' => [],
        ]);
    });

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'inventory',
        ModuleEntitlementSource::PaidAddon,
        ModuleEntitlementStatus::Active,
        [
            'reference' => $purchase->reference,
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'metadata' => [
                'module_purchase_id' => $purchase->getKey(),
                'payment_id' => $payment->getKey(),
            ],
        ],
    );

    $this->actingAs($admin)
        ->get(route('admin.entitlements.index'))
        ->assertOk()
        ->assertSee('MPU-TRACE-LEGACY-001')
        ->assertSee('PAY-TRACE-LEGACY-001')
        ->assertSee(route('admin.payments.show', $payment->getKey()), false);
});

test('workspace module operators without finance permission cannot see entitlement payment links', function (): void {
    $operator = platformEntitlementLedgerAdmin('operations_admin');
    $actor = User::factory()->create();
    $tenant = platformEntitlementLedgerTenant('Operations Finance Boundary Workspace');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $now = CarbonImmutable::now('UTC');

    $purchase = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $module, $actor, $now): ModulePurchase {
        return ModulePurchase::query()->create([
            'tenant_id' => $tenant->getKey(),
            'module_id' => $module->getKey(),
            'created_by_user_id' => $actor->getKey(),
            'reference' => 'MPU-OPS-BOUNDARY-001',
            'status' => ModulePurchaseStatus::Paid,
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'price_snapshot' => ['module' => ['key' => $module->key]],
            'starts_at' => $now->subDay(),
            'ends_at' => $now->addMonth(),
            'paid_at' => $now->subDay(),
        ]);
    });

    $payment = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $purchase): Payment {
        return Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'payable_type' => $purchase->getMorphClass(),
            'payable_id' => $purchase->getKey(),
            'reference' => 'PAY-OPS-PRIVATE-001',
            'provider' => 'kashier',
            'provider_reference' => 'provider-ops-private-001',
            'amount_minor' => 25000,
            'refunded_amount_minor' => 0,
            'currency' => 'EGP',
            'status' => PaymentStatus::Paid,
            'method' => 'card',
        ]);
    });

    platformEntitlementLedgerRecord(
        $tenant,
        $actor,
        'inventory',
        ModuleEntitlementSource::PaidAddon,
        ModuleEntitlementStatus::Active,
        [
            'reference' => $purchase->reference,
            'metadata' => [
                'module_purchase_id' => $purchase->getKey(),
                'payment_id' => $payment->getKey(),
            ],
        ],
    );

    $this->actingAs($operator)
        ->get(route('admin.entitlements.index'))
        ->assertOk()
        ->assertDontSee('PAY-OPS-PRIVATE-001')
        ->assertDontSee(route('admin.payments.show', $payment->getKey()), false)
        ->assertDontSee('Financial traceability');
});
