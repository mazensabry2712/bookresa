<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Enums\ModulePurchaseStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Module\Services\StartModulePurchase;
use App\Domain\Module\Services\SyncModulePurchasePaymentStatus;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Data\PaymentGatewayResult;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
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

function paidModuleWorkspace(string $slug, bool $withPlan = true): array
{
    $clinic = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);
    $tenant->forceFill(['business_type_id' => $clinic->id])->save();

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => $slug, 'ar' => $slug],
        'timezone' => 'Africa/Cairo',
        'email' => $slug.'@example.test',
    ]);

    $buyer = User::factory()->create([
        'email' => 'buyer-'.$slug.'@example.test',
    ]);

    if ($withPlan) {
        $plan = Plan::query()->create([
            'name' => ['en' => 'Starter', 'ar' => 'المبتدئ'],
            'description' => ['en' => 'Starter workspace plan'],
            'price_minor' => 0,
            'currency' => 'EGP',
            'billing_period' => PlanBillingPeriod::Monthly,
            'included_customer_limit' => 20,
            'additional_customer_price_minor' => 0,
            'trial_days' => 0,
            'is_active' => true,
        ]);

        $subscription = app(CreateSubscription::class)->handle($plan, CarbonImmutable::now('UTC'));

        expect($subscription->isUsable())->toBeTrue();
    }

    return [$tenant, $buyer];
}

/**
 * @return array{Module, ModulePrice}
 */
function paidModuleCatalogItem(Tenant $tenant, array $priceOverrides = []): array
{
    app(CurrentTenant::class)->set($tenant);

    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    $price = ModulePrice::query()->create(array_merge([
        'module_id' => $module->id,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly->value,
        'amount_minor' => 2500,
        'is_active' => true,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(30),
        'metadata' => ['test' => true],
    ], $priceOverrides));

    return [$module, $price];
}

function paidModuleCheckout(Tenant $tenant, User $buyer, Module $module, ModulePrice $price): Payment
{
    return app(StartModulePurchase::class)->handle($tenant, $module, (int) $price->getKey(), $buyer);
}

function confirmModulePurchasePayment(Payment $payment): Payment
{
    $updated = app(PaymentService::class)->applyResult($payment->fresh(), new PaymentGatewayResult(
        status: PaymentStatus::Paid,
        providerReference: $payment->provider_reference,
        method: 'card',
        metadata: ['verified' => true],
        paidAt: CarbonImmutable::now('UTC'),
    ));

    app(SyncModulePurchasePaymentStatus::class)->handle($updated, $updated->status);

    return $updated->fresh();
}

test('paid module checkout snapshots the active price and is idempotent while checkout is pending', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-idempotent');
    [$module, $price] = paidModuleCatalogItem($tenant);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    $first = paidModuleCheckout($tenant, $buyer, $module, $price);
    $second = paidModuleCheckout($tenant, $buyer, $module, $price);
    $purchase = ModulePurchase::query()->firstOrFail();

    expect($first->payable_type)->toBe($purchase->getMorphClass())
        ->and((int) $first->payable_id)->toBe((int) $purchase->getKey())
        ->and($first->status)->toBe(PaymentStatus::Processing)
        ->and($first->amount_minor)->toBe(2500)
        ->and($first->currency)->toBe('EGP')
        ->and($first->checkout_url)->toBe('https://payments.example.test/checkout/'.$first->reference)
        ->and($second->id)->toBe($first->id)
        ->and($gateway->createCalls)->toBe(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and($purchase->status)->toBe(ModulePurchaseStatus::Pending)
        ->and(data_get($purchase->price_snapshot, 'price.amount_minor'))->toBe(2500)
        ->and(data_get($purchase->price_snapshot, 'price.currency'))->toBe('EGP')
        ->and(data_get($purchase->price_snapshot, 'auto_renew'))->toBeFalse()
        ->and(str_starts_with($purchase->reference, 'MPU-'))->toBeTrue();
});

test('verified paid module payment creates one paid entitlement and enables the module idempotently', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-fulfillment');
    [$module, $price] = paidModuleCatalogItem($tenant);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    $payment = paidModuleCheckout($tenant, $buyer, $module, $price);
    confirmModulePurchasePayment($payment);
    confirmModulePurchasePayment($payment);

    $purchase = ModulePurchase::query()->firstOrFail();
    $entitlements = TenantModuleEntitlement::query()
        ->where('source', ModuleEntitlementSource::PaidAddon->value)
        ->where('reference', $purchase->reference)
        ->get();

    expect($purchase->status)->toBe(ModulePurchaseStatus::Paid)
        ->and(data_get($purchase->metadata, 'fulfillment_status'))->toBe('fulfilled')
        ->and($entitlements)->toHaveCount(1)
        ->and($entitlements->first()->status)->toBe(ModuleEntitlementStatus::Active)
        ->and($entitlements->first()->amount_minor)->toBe(2500)
        ->and($entitlements->first()->currency)->toBe('EGP')
        ->and(TenantModule::query()->where('module_id', $module->id)->value('enabled'))->toBeTrue()
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module->fresh()))->toBeTrue();
});

test('a new paid module purchase extends the active term and a full refund revokes only its own entitlement', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-renewal');
    [$module, $price] = paidModuleCatalogItem($tenant);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    $firstPayment = paidModuleCheckout($tenant, $buyer, $module, $price);
    confirmModulePurchasePayment($firstPayment);

    $firstPurchase = ModulePurchase::query()->whereKey($firstPayment->payable_id)->firstOrFail();
    $firstEntitlement = TenantModuleEntitlement::query()
        ->where('reference', $firstPurchase->reference)
        ->firstOrFail();
    $firstEnd = $firstEntitlement->ends_at;

    $secondPayment = paidModuleCheckout($tenant, $buyer, $module, $price);
    confirmModulePurchasePayment($secondPayment);

    $secondPurchase = ModulePurchase::query()->whereKey($secondPayment->payable_id)->firstOrFail();
    $secondEntitlement = TenantModuleEntitlement::query()
        ->where('reference', $secondPurchase->reference)
        ->firstOrFail();

    expect($secondEntitlement->starts_at->equalTo($firstEnd))->toBeTrue()
        ->and($secondEntitlement->ends_at->greaterThan($firstEnd))->toBeTrue()
        ->and($firstEntitlement->fresh()->status)->toBe(ModuleEntitlementStatus::Active);

    $refunded = app(PaymentService::class)->applyResult($secondPayment->fresh(), new PaymentGatewayResult(
        status: PaymentStatus::Refunded,
        providerReference: $secondPayment->provider_reference,
        metadata: ['refunded_amount_minor' => 2500],
    ));
    app(SyncModulePurchasePaymentStatus::class)->handle($refunded, $refunded->status);

    expect($secondPurchase->fresh()->status)->toBe(ModulePurchaseStatus::Refunded)
        ->and($secondEntitlement->fresh()->status)->toBe(ModuleEntitlementStatus::Revoked)
        ->and($firstEntitlement->fresh()->status)->toBe(ModuleEntitlementStatus::Active)
        ->and(app(ModuleEntitlementService::class)->allows($tenant, $module->fresh()))->toBeTrue();
});

test('paid module checkout rejects a price that is not effective and does not create a purchase', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-stale-price');
    [$module, $price] = paidModuleCatalogItem($tenant, [
        'starts_at' => now()->addDay(),
    ]);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    expect(fn () => paidModuleCheckout($tenant, $buyer, $module, $price))
        ->toThrow(ValidationException::class);

    expect(ModulePurchase::query()->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0)
        ->and($gateway->createCalls)->toBe(0);
});

test('paid module checkout requires an active workspace subscription', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-no-plan', withPlan: false);
    [$module, $price] = paidModuleCatalogItem($tenant);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    expect(fn () => paidModuleCheckout($tenant, $buyer, $module, $price))
        ->toThrow(ValidationException::class);

    expect(ModulePurchase::query()->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0)
        ->and($gateway->createCalls)->toBe(0);
});

test('paid module checkout rejects a module outside the workspace business type', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-ineligible');
    [$module, $price] = paidModuleCatalogItem($tenant);
    $salon = BusinessType::query()->where('slug', 'beauty-salon')->firstOrFail();

    $module->forceFill(['business_type_restricted' => true])->save();
    $module->businessTypes()->sync([$salon->id]);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    expect(fn () => paidModuleCheckout($tenant, $buyer, $module->fresh(), $price))
        ->toThrow(ValidationException::class);

    expect(ModulePurchase::query()->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0)
        ->and($gateway->createCalls)->toBe(0);
});


test('an expired but unresolved provider session blocks a second checkout attempt', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-expired-session');
    [$module, $price] = paidModuleCatalogItem($tenant);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    $firstPayment = paidModuleCheckout($tenant, $buyer, $module, $price);
    $firstPayment->forceFill([
        'expires_at' => now()->subMinute(),
    ])->save();

    expect(fn () => paidModuleCheckout($tenant, $buyer, $module, $price))
        ->toThrow(ValidationException::class);

    expect(ModulePurchase::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and($gateway->createCalls)->toBe(1)
        ->and(ModulePurchase::query()->firstOrFail()->status)->toBe(ModulePurchaseStatus::Pending);
});

test('a permanent paid entitlement blocks a new paid checkout before charging', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-permanent-entitlement');
    [$module, $price] = paidModuleCatalogItem($tenant);

    TenantModuleEntitlement::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'source' => ModuleEntitlementSource::PaidAddon,
        'status' => ModuleEntitlementStatus::Active,
        'starts_at' => now()->subDay(),
        'reference' => 'paid-addon:permanent-access',
        'amount_minor' => 2500,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Yearly->value,
        'reason' => 'Permanent paid entitlement for checkout guard test.',
    ]);

    $gateway = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $gateway);

    expect(fn () => paidModuleCheckout($tenant, $buyer, $module, $price))
        ->toThrow(ValidationException::class);

    expect(ModulePurchase::query()->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0)
        ->and($gateway->createCalls)->toBe(0);
});

test('provider checkout runs after the purchase transaction commits and failed initialization retries the same payment', function (): void {
    [$tenant, $buyer] = paidModuleWorkspace('module-purchase-provider-retry');
    [$module, $price] = paidModuleCatalogItem($tenant);

    $gateway = new FakePaymentGateway;
    $gateway->createException = new RuntimeException('Temporary provider failure.');
    $this->app->instance(PaymentGateway::class, $gateway);

    $transactionLevel = DB::transactionLevel();

    expect(fn () => paidModuleCheckout($tenant, $buyer, $module, $price))
        ->toThrow(RuntimeException::class);

    $purchase = ModulePurchase::query()->firstOrFail();
    $firstPayment = Payment::query()->firstOrFail();

    expect($gateway->transactionLevelOnCreate)->toBe($transactionLevel)
        ->and($purchase->status)->toBe(ModulePurchaseStatus::Pending)
        ->and(data_get($firstPayment->metadata, 'provider_creation_failed_at'))->not->toBeNull()
        ->and($firstPayment->status)->toBe(PaymentStatus::Pending);

    $retriedPayment = paidModuleCheckout($tenant, $buyer, $module, $price);

    expect($retriedPayment->id)->toBe($firstPayment->id)
        ->and($retriedPayment->status)->toBe(PaymentStatus::Processing)
        ->and($retriedPayment->checkout_url)->toBe('https://payments.example.test/checkout/'.$firstPayment->reference)
        ->and($gateway->createCalls)->toBe(2)
        ->and(ModulePurchase::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(1);
});
