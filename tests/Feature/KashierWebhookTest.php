<?php

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus as BookingPaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Enums\ModulePurchaseStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentWebhookEvent;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Infrastructure\Payments\Kashier\KashierWebhookVerifier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(ModuleSeeder::class);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

function webhookTenant(string $slug): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => $slug, 'ar' => $slug],
        'timezone' => 'Africa/Cairo',
    ]);

    return $tenant;
}

function webhookBooking(Tenant $tenant): Booking
{
    app(CurrentTenant::class)->set($tenant);

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Consultation', 'ar' => 'استشارة'],
        'price_minor' => 25000,
        'currency' => 'EGP',
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
    ]);

    $customer = Customer::query()->create([
        'name' => 'Webhook Customer',
        'phone' => '01000000777',
        'normalized_phone' => '201000000777',
    ]);

    $start = CarbonImmutable::parse('2026-09-28 10:00', 'Africa/Cairo');

    return Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'starts_at' => $start->utc(),
        'ends_at' => $start->addMinutes(30)->utc(),
        'block_ends_at' => $start->addMinutes(30)->utc(),
        'status' => BookingStatus::Pending,
        'payment_status' => BookingPaymentStatus::Unpaid,
        'booking_reference' => 'BR-WEBHOOK-001',
    ]);
}

function webhookPayment(Tenant $tenant, Booking $booking): Payment
{
    app(CurrentTenant::class)->set($tenant);

    return Payment::query()->create([
        'payable_type' => $booking->getMorphClass(),
        'payable_id' => $booking->id,
        'reference' => 'PAY-WEBHOOK-001',
        'provider' => 'kashier',
        'provider_reference' => 'KASHIER-SESSION-001',
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'status' => PaymentStatus::Processing,
        'metadata' => [
            'connected_account_merchant_id' => 'MID-WEBHOOK',
        ],
    ]);
}

/**
 * @return array<string, mixed>
 */
function webhookPayload(
    string $reference,
    string $transactionId = 'TX-WEBHOOK-001',
    string $status = 'SUCCESS',
    int $amount = 250,
    string $event = 'pay',
): array {
    return [
        'event' => $event,
        'data' => [
            'merchantOrderId' => $reference,
            'kashierOrderId' => 'KASHIER-ORDER-001',
            'orderReference' => 'TEST-ORD-WEBHOOK-001',
            'transactionId' => $transactionId,
            'status' => $status,
            'method' => 'card',
            'creationDate' => '2026-09-21T01:00:00Z',
            'amount' => $amount,
            'currency' => 'EGP',
            'transactionResponseCode' => $status === 'SUCCESS' ? '00' : 'DECLINED',
            'channel' => 'online | e-commerce',
            'signatureKeys' => [
                'amount',
                'channel',
                'currency',
                'kashierOrderId',
                'merchantOrderId',
                'method',
                'orderReference',
                'status',
                'transactionId',
                'transactionResponseCode',
            ],
        ],
    ];
}

/**
 * @param  array{transactionId: string, operation: string, status: string, amount: int}  $transaction
 * @return array<string, mixed>
 */
function webhookOrderResponse(
    Payment $payment,
    array $transaction,
    int $totalRefundedAmount = 0,
): array {
    return [
        'status' => 'SUCCESS',
        'message' => 'Orders retrieved successfully',
        'data' => [[
            'order' => [
                'amount' => 250,
                'currency' => 'EGP',
            ],
            'status' => $totalRefundedAmount >= 250 ? 'REFUNDED' : 'CAPTURED',
            'orderReference' => 'TEST-ORD-WEBHOOK-001',
            'orderId' => 'KASHIER-ORDER-001',
            'merchantOrderId' => $payment->reference,
            'totalRefundedAmount' => $totalRefundedAmount,
            'totalCapturedAmount' => 250,
            'method' => 'card',
            'transactions' => [[
                'reconcilation' => 'OK',
                'merchantWebhookReconciliation' => 'OK',
                'operation' => $transaction['operation'],
                'transactionId' => $transaction['transactionId'],
                'status' => $transaction['status'],
                'amount' => $transaction['amount'],
                'currency' => 'EGP',
                'requestDate' => '2026-09-21T01:00:00Z',
                'responseDate' => '2026-09-21T01:00:01Z',
                'transactionResponseCode' => $transaction['status'] === 'SUCCESS' ? '00' : 'DECLINED',
            ]],
        ]],
    ];
}

/**
 * @param  list<array{transactionId: string, operation: string, status: string, amount: int, totalRefundedAmount?: int}>  $transactions
 */
function fakeWebhookOrderReconciliation(Payment $payment, array $transactions): void
{
    $sequence = Http::sequence();

    foreach ($transactions as $transaction) {
        $totalRefundedAmount = (int) ($transaction['totalRefundedAmount'] ?? 0);
        unset($transaction['totalRefundedAmount']);

        $sequence->push(webhookOrderResponse($payment, $transaction, $totalRefundedAmount));
    }

    $sessionId = (string) $payment->provider_reference;

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/'.rawurlencode($sessionId).'/payment' => Http::response([
            'data' => [
                'sessionId' => $sessionId,
                'status' => 'PENDING',
                'merchantId' => 'MID-WEBHOOK',
                'merchantOrderId' => $payment->reference,
                'amount' => number_format($payment->amount_minor / 100, 2, '.', ''),
                'currency' => $payment->currency,
                'orderId' => 'KASHIER-ORDER-001',
            ],
        ]),
        'https://test-api.kashier.io/v3/payment/orders*' => $sequence,
    ]);
}

function configureWebhookGateway(): void
{
    config([
        'bookresa.payments.kashier.api_key' => 'api-key',
        'bookresa.payments.kashier.secret_key' => 'secret-key',
        'bookresa.payments.kashier.base_url' => 'https://test-api.kashier.io',
        'bookresa.payments.kashier.merchant_id' => 'MID-WEBHOOK',
    ]);
}

function signWebhook(array $payload): string
{
    return app(KashierWebhookVerifier::class)->sign($payload['data'], 'api-key');
}

test('signed Kashier success webhook accepts the official payload and reconciles payment and booking', function (): void {
    $tenant = webhookTenant('webhook-success');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference);
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-001',
        'operation' => 'pay',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertOk();

    app(CurrentTenant::class)->set($tenant);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::Paid)
        ->and(PaymentWebhookEvent::query()->count())->toBe(1);

    Http::assertSent(fn ($request): bool => $request->url() === 'https://test-api.kashier.io/v3/payment/orders?search=PAY-WEBHOOK-001&limit=100'
        && $request->header('Authorization')[0] === 'secret-key'
    );
});

test('successful authorization webhook does not mark the payment as paid before capture', function (): void {
    $tenant = webhookTenant('webhook-authorization');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference, event: 'authorize');
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-001',
        'operation' => 'authorize',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertOk();

    app(CurrentTenant::class)->set($tenant);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($payment->fresh()->paid_at)->toBeNull()
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::Unpaid);
});

test('successful reversal webhook reconciles an already-paid payment as refunded', function (): void {
    $tenant = webhookTenant('webhook-reversal');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    $payment->forceFill(['status' => PaymentStatus::Paid])->save();
    $booking->forceFill(['payment_status' => BookingPaymentStatus::Paid])->save();
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference, 'TX-WEBHOOK-REVERSAL', event: 'reversal');
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-REVERSAL',
        'operation' => 'reversal',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertOk();

    app(CurrentTenant::class)->set($tenant);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($payment->fresh()->refunded_amount_minor)->toBe(25000)
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::Refunded);
});

test('successful void webhook never marks an uncompleted payment as paid', function (): void {
    $tenant = webhookTenant('webhook-void');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference, 'TX-WEBHOOK-VOID', event: 'void');
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-VOID',
        'operation' => 'void',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertOk();

    app(CurrentTenant::class)->set($tenant);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Cancelled)
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::Unpaid);
});

test('different Kashier operations remain distinct when transaction ID and status match', function (): void {
    $tenant = webhookTenant('webhook-distinct-operations');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $pay = webhookPayload($payment->reference, 'TX-SHARED-OPERATION');
    $capture = webhookPayload($payment->reference, 'TX-SHARED-OPERATION', event: 'capture');

    fakeWebhookOrderReconciliation($payment, [
        [
            'transactionId' => 'TX-SHARED-OPERATION',
            'operation' => 'pay',
            'status' => 'SUCCESS',
            'amount' => 250,
        ],
        [
            'transactionId' => 'TX-SHARED-OPERATION',
            'operation' => 'capture',
            'status' => 'SUCCESS',
            'amount' => 250,
        ],
    ]);

    $this->postJson(route('webhooks.kashier'), $pay, [
        'x-kashier-signature' => signWebhook($pay),
    ])->assertOk();

    $this->postJson(route('webhooks.kashier'), $capture, [
        'x-kashier-signature' => signWebhook($capture),
    ])->assertOk();

    $this->postJson(route('webhooks.kashier'), $capture, [
        'x-kashier-signature' => signWebhook($capture),
    ])->assertStatus(409);

    app(CurrentTenant::class)->set($tenant);

    expect(PaymentWebhookEvent::query()->count())->toBe(2)
        ->and(PaymentWebhookEvent::query()->orderBy('event')->pluck('event')->all())->toBe(['capture', 'pay'])
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Paid);
});

test('duplicate Kashier webhook is acknowledged without double processing', function (): void {
    $tenant = webhookTenant('webhook-duplicate');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference);
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-001',
        'operation' => 'pay',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $headers = ['x-kashier-signature' => signWebhook($payload)];

    $this->postJson(route('webhooks.kashier'), $payload, $headers)->assertOk();
    $this->postJson(route('webhooks.kashier'), $payload, $headers)->assertStatus(409);

    app(CurrentTenant::class)->set($tenant);

    expect(PaymentWebhookEvent::query()->count())->toBe(1)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Paid);
});

test('invalid Kashier webhook signature is rejected', function (): void {
    $tenant = webhookTenant('webhook-invalid');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $this->postJson(route('webhooks.kashier'), webhookPayload($payment->reference), [
        'x-kashier-signature' => 'invalid-signature',
    ])->assertUnauthorized();

    app(CurrentTenant::class)->set($tenant);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and(PaymentWebhookEvent::query()->count())->toBe(0);
});

test('required payment identity fields must be included in the signed webhook fields', function (): void {
    $tenant = webhookTenant('webhook-unsigned-identity');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference);
    $payload['data']['signatureKeys'] = array_values(array_diff(
        $payload['data']['signatureKeys'],
        ['merchantOrderId'],
    ));

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertUnprocessable();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and(PaymentWebhookEvent::query()->count())->toBe(0);
});

test('an unsigned event name cannot change a payment operation', function (): void {
    $tenant = webhookTenant('webhook-tampered-event');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference, event: 'refund');
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-001',
        'operation' => 'pay',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertUnprocessable();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and(PaymentWebhookEvent::query()->count())->toBe(0);
});

test('Kashier webhook amount mismatch is rejected against the reconciled transaction', function (): void {
    $tenant = webhookTenant('webhook-amount');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference, amount: 999);
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-001',
        'operation' => 'pay',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertUnprocessable();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and(PaymentWebhookEvent::query()->count())->toBe(0);
});

test('failed Kashier refund does not regress a paid payment', function (): void {
    $tenant = webhookTenant('webhook-refund-failure');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    $payment->forceFill(['status' => PaymentStatus::Paid])->save();
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference, 'TX-REFUND-FAILURE', 'FAILURE', 250, 'refund');
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-REFUND-FAILURE',
        'operation' => 'refund',
        'status' => 'FAILURE',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertOk();

    app(CurrentTenant::class)->set($tenant);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->fresh()->metadata)->toMatchArray([
            'kashier_refund_status' => 'FAILURE',
        ]);
});

test('successful Kashier partial refunds use the cumulative provider refund amount', function (): void {
    $tenant = webhookTenant('webhook-partial-refund');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    $payment->forceFill(['status' => PaymentStatus::Paid])->save();
    $booking->forceFill(['payment_status' => BookingPaymentStatus::Paid])->save();
    configureWebhookGateway();

    $partial = webhookPayload($payment->reference, 'TX-PARTIAL-REFUND-001', 'SUCCESS', 50, 'partial_refund');
    $second = webhookPayload($payment->reference, 'TX-PARTIAL-REFUND-002', 'SUCCESS', 200, 'partial_refund');
    fakeWebhookOrderReconciliation($payment, [
        [
            'transactionId' => 'TX-PARTIAL-REFUND-001',
            'operation' => 'partial_refund',
            'status' => 'SUCCESS',
            'amount' => 50,
            'totalRefundedAmount' => 50,
        ],
        [
            'transactionId' => 'TX-PARTIAL-REFUND-002',
            'operation' => 'partial_refund',
            'status' => 'SUCCESS',
            'amount' => 200,
            'totalRefundedAmount' => 250,
        ],
    ]);

    $this->postJson(route('webhooks.kashier'), $partial, [
        'x-kashier-signature' => signWebhook($partial),
    ])->assertOk();

    app(CurrentTenant::class)->set($tenant);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->fresh()->refunded_amount_minor)->toBe(5000)
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::PartiallyPaid);

    $this->postJson(route('webhooks.kashier'), $second, [
        'x-kashier-signature' => signWebhook($second),
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($payment->fresh()->refunded_amount_minor)->toBe(25000)
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::Refunded);
});

test('pending Kashier partial refund does not change the payment balance', function (): void {
    $tenant = webhookTenant('webhook-partial-refund-pending');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    $payment->forceFill(['status' => PaymentStatus::Paid])->save();
    $booking->forceFill(['payment_status' => BookingPaymentStatus::Paid])->save();
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference, 'TX-PARTIAL-REFUND-PENDING', 'PENDING', 50, 'partial_refund');
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-PARTIAL-REFUND-PENDING',
        'operation' => 'partial_refund',
        'status' => 'PENDING',
        'amount' => 50,
        'totalRefundedAmount' => 0,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertOk();

    app(CurrentTenant::class)->set($tenant);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->fresh()->refunded_amount_minor)->toBe(0)
        ->and($payment->fresh()->metadata)->toMatchArray(['kashier_refund_status' => 'PENDING'])
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::Paid);
});

test('Kashier webhook rejects a provider order linked to a different local session', function (): void {
    $tenant = webhookTenant('webhook-session-mismatch');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference);
    $payload['data']['kashierOrderId'] = 'OTHER-KASHIER-SESSION';
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-001',
        'operation' => 'pay',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertUnprocessable();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and(PaymentWebhookEvent::query()->count())->toBe(0);
});

test('Kashier webhook order ID must match the verified payment session', function (): void {
    $tenant = webhookTenant('webhook-order-id-mismatch');
    $booking = webhookBooking($tenant);
    $payment = webhookPayment($tenant, $booking);
    configureWebhookGateway();

    $payload = webhookPayload($payment->reference);
    $payload['data']['kashierOrderId'] = 'KASHIER-ORDER-OTHER';

    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-001',
        'operation' => 'pay',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $this->postJson(route('webhooks.kashier'), $payload, [
        'x-kashier-signature' => signWebhook($payload),
    ])->assertUnprocessable();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and(PaymentWebhookEvent::query()->count())->toBe(0);
});

test('signed Kashier webhook fulfills a centralized paid module purchase once after order reconciliation', function (): void {
    $this->seed(ModuleSeeder::class);

    $tenant = webhookTenant('webhook-module-addon');
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    $purchase = ModulePurchase::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'created_by_user_id' => User::factory()->create()->id,
        'reference' => 'MPU-WEBHOOK-ADDON-001',
        'status' => ModulePurchaseStatus::Pending,
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => ['key' => 'inventory'],
            'price' => [
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'auto_renew' => false,
        ],
        'metadata' => ['payment_context' => 'module_addon'],
    ]);

    $payment = Payment::query()->create([
        'payable_type' => $purchase->getMorphClass(),
        'payable_id' => $purchase->id,
        'reference' => 'PAY-WEBHOOK-MODULE-ADDON-001',
        'provider' => 'kashier',
        'provider_reference' => 'KASHIER-SESSION-MODULE-ADDON-001',
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'status' => PaymentStatus::Processing,
        'metadata' => [
            'centralized_payment' => true,
            'payment_context' => 'module_addon',
            'module_purchase_id' => $purchase->id,
        ],
    ]);

    configureWebhookGateway();

    $payload = webhookPayload($payment->reference, 'TX-WEBHOOK-MODULE-ADDON-001');
    fakeWebhookOrderReconciliation($payment, [[
        'transactionId' => 'TX-WEBHOOK-MODULE-ADDON-001',
        'operation' => 'pay',
        'status' => 'SUCCESS',
        'amount' => 250,
    ]]);

    $headers = ['x-kashier-signature' => signWebhook($payload)];

    $this->postJson(route('webhooks.kashier'), $payload, $headers)->assertOk();
    $this->postJson(route('webhooks.kashier'), $payload, $headers)->assertStatus(409);

    app(CurrentTenant::class)->set($tenant);

    $purchase->refresh();
    $payment->refresh();

    $entitlements = TenantModuleEntitlement::query()
        ->where('source', ModuleEntitlementSource::PaidAddon->value)
        ->where('reference', $purchase->reference)
        ->get();

    expect($payment->status)->toBe(PaymentStatus::Paid)
        ->and($purchase->status)->toBe(ModulePurchaseStatus::Paid)
        ->and(data_get($purchase->metadata, 'fulfillment_status'))->toBe('fulfilled')
        ->and($entitlements)->toHaveCount(1)
        ->and($entitlements->first()->status)->toBe(ModuleEntitlementStatus::Active)
        ->and(TenantModule::query()->where('module_id', $module->id)->value('enabled'))->toBeTrue()
        ->and(PaymentWebhookEvent::query()->count())->toBe(1);
});
