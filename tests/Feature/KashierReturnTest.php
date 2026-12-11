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
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Infrastructure\Payments\Kashier\KashierRedirectVerifier;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

test('signed Kashier return verifies the payment server-side and redirects to confirmation', function (): void {
    $tenant = Tenant::query()->create([
        'slug' => 'return-clinic',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => 'Return Clinic', 'ar' => 'Return Clinic'],
        'timezone' => 'Africa/Cairo',
    ]);

    $service = CreateService::class;
    $service = app($service)->handle([
        'name' => ['en' => 'Consultation'],
        'price_minor' => 20000,
        'currency' => 'EGP',
        'duration_minutes' => 30,
    ]);

    $customer = Customer::query()->create([
        'name' => 'Ahmed',
        'phone' => '01000000999',
        'normalized_phone' => '201000000999',
        'email' => 'ahmed@example.com',
    ]);

    $booking = Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'starts_at' => now()->addDay()->setTime(10, 0)->utc(),
        'ends_at' => now()->addDay()->setTime(10, 30)->utc(),
        'block_ends_at' => now()->addDay()->setTime(10, 30)->utc(),
        'status' => BookingStatus::Pending,
        'payment_status' => BookingPaymentStatus::Unpaid,
        'booking_reference' => 'BR-RETURN-001',
    ]);

    $payment = Payment::query()->create([
        'payable_type' => $booking->getMorphClass(),
        'payable_id' => $booking->id,
        'reference' => 'PAY-RETURN-001',
        'provider' => 'kashier',
        'provider_reference' => 'session-return-001',
        'amount_minor' => 20000,
        'currency' => 'EGP',
        'status' => PaymentStatus::Processing,
        'checkout_url' => 'https://payments.kashier.io/session/session-return-001?mode=test',
        'metadata' => [
            'connected_account_merchant_id' => 'MID-RETURN-CLINIC',
        ],
    ]);

    config([
        'bookresa.payments.kashier' => [
            'mode' => 'test',
            'base_url' => 'https://test-api.kashier.io',
            'merchant_id' => 'MID-RETURN-CLINIC',
            'api_key' => 'api-key',
            'secret_key' => 'secret-key',
            'merchant_redirect' => null,
            'server_webhook' => 'https://example.test/webhooks/kashier',
            'max_failure_attempts' => 3,
            'allowed_methods' => 'card,wallet',
            'display' => 'en',
            'expire_minutes' => 30,
            'enable_3ds' => true,
        ],
    ]);

    $query = [
        'paymentStatus' => 'SUCCESS',
        'cardDataToken' => 'token',
        'maskedCard' => '512345******2346',
        'merchantOrderId' => $payment->reference,
        'orderId' => 'order-return-001',
        'cardBrand' => 'Mastercard',
        'orderReference' => 'TEST-ORD-RETURN-001',
        'merchantId' => 'MID-RETURN-CLINIC',
        'transactionId' => 'TX-RETURN-001',
        'amount' => '200',
        'currency' => 'EGP',
        'mode' => 'test',
    ];

    $query['signature'] = app(KashierRedirectVerifier::class)->sign($query, 'api-key');

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-return-001/payment' => Http::response([
            'data' => [
                'sessionId' => 'session-return-001',
                'status' => 'PAID',
                'method' => 'card',
                'updatedAt' => '2026-09-21T01:00:00Z',
                'merchantOrderId' => $payment->reference,
                'merchantId' => 'MID-RETURN-CLINIC',
                'amount' => '200.00',
                'currency' => 'EGP',
                'orderId' => 'order-return-001',
            ],
        ]),
    ]);

    app(CurrentTenant::class)->clear();

    $response = $this->get(route('payments.kashier.return').'?'.http_build_query($query));

    $payment = Payment::withoutGlobalScopes()->findOrFail($payment->id);
    $booking = Booking::withoutGlobalScopes()->findOrFail($booking->id);

    $response->assertRedirect(URL::signedRoute('public.booking.canonical.confirmation', [
        'tenant' => $tenant->slug,
        'booking' => $booking->booking_reference,
    ]));

    expect($payment->status)->toBe(PaymentStatus::Paid)
        ->and($booking->payment_status)->toBe(BookingPaymentStatus::Paid);
});

test('malformed Kashier return amount is rejected with a validation response', function (): void {
    $tenant = Tenant::query()->create([
        'slug' => 'return-invalid-amount',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => 'Return Invalid Amount', 'ar' => 'Return Invalid Amount'],
        'timezone' => 'Africa/Cairo',
    ]);

    $booking = Booking::query()->create([
        'customer_id' => Customer::query()->create([
            'name' => 'Invalid Amount Customer',
            'phone' => '01000000123',
            'normalized_phone' => '201000001123',
        ])->id,
        'service_id' => app(CreateService::class)->handle([
            'name' => ['en' => 'Consultation'],
            'price_minor' => 20000,
            'currency' => 'EGP',
            'duration_minutes' => 30,
        ])->id,
        'starts_at' => now()->addDay()->setTime(10, 0)->utc(),
        'ends_at' => now()->addDay()->setTime(10, 30)->utc(),
        'block_ends_at' => now()->addDay()->setTime(10, 30)->utc(),
        'status' => BookingStatus::Pending,
        'payment_status' => BookingPaymentStatus::Unpaid,
        'booking_reference' => 'BR-RETURN-INVALID-AMOUNT',
    ]);

    $payment = Payment::query()->create([
        'payable_type' => $booking->getMorphClass(),
        'payable_id' => $booking->id,
        'reference' => 'PAY-RETURN-INVALID-AMOUNT',
        'provider' => 'kashier',
        'provider_reference' => null,
        'amount_minor' => 20000,
        'currency' => 'EGP',
        'status' => PaymentStatus::Processing,
    ]);

    config(['bookresa.payments.kashier.api_key' => 'api-key']);

    $query = [
        'paymentStatus' => 'SUCCESS',
        'merchantOrderId' => $payment->reference,
        'orderReference' => 'TEST-ORD-INVALID-AMOUNT',
        'transactionId' => 'TX-RETURN-INVALID-AMOUNT',
        'amount' => 'not-a-number',
        'currency' => 'EGP',
        'mode' => 'test',
    ];

    $query['signature'] = app(KashierRedirectVerifier::class)->sign($query, 'api-key');

    app(CurrentTenant::class)->clear();

    $this->get(route('payments.kashier.return').'?'.http_build_query($query))
        ->assertStatus(422);

    expect(Payment::withoutGlobalScopes()->findOrFail($payment->id)->status)
        ->toBe(PaymentStatus::Processing);
});

test('invalid Kashier return signature is rejected before payment lookup changes anything', function (): void {
    $tenant = Tenant::query()->create([
        'slug' => 'return-invalid-clinic',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => 'Return Invalid Clinic', 'ar' => 'Return Invalid Clinic'],
        'timezone' => 'Africa/Cairo',
    ]);

    config(['bookresa.payments.kashier.api_key' => 'api-key']);

    app(CurrentTenant::class)->clear();

    $this->get(route('payments.kashier.return').'?'.http_build_query([
        'merchantOrderId' => 'PAY-UNKNOWN',
        'orderReference' => 'TEST-ORD-UNKNOWN',
        'paymentStatus' => 'SUCCESS',
        'amount' => '200',
        'currency' => 'EGP',
        'signature' => 'invalid',
    ]))->assertUnauthorized();
});

test('signed Kashier return verifies a module purchase server-side before granting the paid add-on', function (): void {
    $this->seed(ModuleSeeder::class);

    $tenant = Tenant::query()->create([
        'slug' => 'return-paid-addon',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => 'Return Paid Add-on', 'ar' => 'إضافة مدفوعة'],
        'timezone' => 'Africa/Cairo',
        'email' => 'billing@return-paid-addon.example.test',
    ]);

    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill([
        'pricing_mode' => ModulePricingMode::Paid,
        'business_type_restricted' => false,
    ])->save();

    $purchase = ModulePurchase::query()->create([
        'tenant_id' => $tenant->id,
        'module_id' => $module->id,
        'reference' => 'MPU-RETURN-PAID-ADDON-001',
        'status' => ModulePurchaseStatus::Pending,
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => ['id' => $module->id, 'key' => 'inventory'],
            'price' => [
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'auto_renew' => false,
        ],
        'metadata' => [
            'payment_context' => 'module_addon',
            'fulfillment_status' => 'awaiting_payment',
        ],
    ]);

    $payment = Payment::query()->create([
        'payable_type' => $purchase->getMorphClass(),
        'payable_id' => $purchase->id,
        'reference' => 'PAY-RETURN-PAID-ADDON-001',
        'provider' => 'kashier',
        'provider_reference' => 'session-return-paid-addon-001',
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'status' => PaymentStatus::Processing,
        'checkout_url' => 'https://payments.kashier.io/session/session-return-paid-addon-001?mode=test',
        'metadata' => [
            'centralized_payment' => true,
            'payment_context' => 'module_addon',
        ],
    ]);

    config([
        'bookresa.payments.kashier' => [
            'mode' => 'test',
            'base_url' => 'https://test-api.kashier.io',
            'merchant_id' => 'MID-RETURN-PAID-ADDON',
            'api_key' => 'api-key',
            'secret_key' => 'secret-key',
            'merchant_redirect' => null,
            'server_webhook' => 'https://example.test/webhooks/kashier',
            'max_failure_attempts' => 3,
            'allowed_methods' => 'card,wallet',
            'display' => 'en',
            'expire_minutes' => 30,
            'enable_3ds' => true,
        ],
    ]);

    $query = [
        'paymentStatus' => 'SUCCESS',
        'merchantOrderId' => $payment->reference,
        'orderReference' => 'TEST-ORD-RETURN-PAID-ADDON',
        'merchantId' => 'MID-RETURN-PAID-ADDON',
        'transactionId' => 'TX-RETURN-PAID-ADDON',
        'amount' => '250',
        'currency' => 'EGP',
        'mode' => 'test',
    ];

    $query['signature'] = app(KashierRedirectVerifier::class)->sign($query, 'api-key');

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-return-paid-addon-001/payment' => Http::response([
            'data' => [
                'sessionId' => 'session-return-paid-addon-001',
                'status' => 'PAID',
                'method' => 'card',
                'updatedAt' => '2026-12-07T00:00:00Z',
                'merchantOrderId' => $payment->reference,
                'merchantId' => 'MID-RETURN-PAID-ADDON',
                'amount' => '250.00',
                'currency' => 'EGP',
                'orderId' => 'KASHIER-ORDER-RETURN-PAID-ADDON',
            ],
        ]),
    ]);

    app(CurrentTenant::class)->clear();

    $response = $this->get(route('payments.kashier.return').'?'.http_build_query($query));

    $response->assertRedirect(route('business.modules.index', ['tenant' => $tenant->slug]));

    $freshPayment = Payment::withoutGlobalScopes()->findOrFail($payment->id);
    $freshPurchase = ModulePurchase::withoutGlobalScopes()->findOrFail($purchase->id);
    $entitlements = TenantModuleEntitlement::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->where('module_id', $module->id)
        ->where('source', ModuleEntitlementSource::PaidAddon->value)
        ->where('reference', $purchase->reference)
        ->get();

    expect($freshPayment->status)->toBe(PaymentStatus::Paid)
        ->and($freshPurchase->status)->toBe(ModulePurchaseStatus::Paid)
        ->and(data_get($freshPurchase->metadata, 'fulfillment_status'))->toBe('fulfilled')
        ->and($entitlements)->toHaveCount(1)
        ->and($entitlements->first()->status)->toBe(ModuleEntitlementStatus::Active);

    Http::assertSent(fn ($request): bool => $request->url() === 'https://test-api.kashier.io/v3/payment/sessions/session-return-paid-addon-001/payment'
        && $request->header('Authorization')[0] === 'secret-key');
});

test('temporary Kashier verification outage leaves payment processing and returns the customer to booking confirmation', function (): void {
    $tenant = Tenant::query()->create([
        'slug' => 'return-timeout-clinic',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => 'Return Timeout Clinic', 'ar' => 'عيادة تعذر التحقق'],
        'timezone' => 'Africa/Cairo',
    ]);

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Consultation', 'ar' => 'استشارة'],
        'price_minor' => 20000,
        'currency' => 'EGP',
        'duration_minutes' => 30,
    ]);

    $customer = Customer::query()->create([
        'name' => 'Timeout Customer',
        'phone' => '01000000876',
        'normalized_phone' => '20100000876',
        'email' => 'timeout@example.test',
    ]);

    $booking = Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'starts_at' => now()->addDay()->setTime(10, 0)->utc(),
        'ends_at' => now()->addDay()->setTime(10, 30)->utc(),
        'block_ends_at' => now()->addDay()->setTime(10, 30)->utc(),
        'status' => BookingStatus::Pending,
        'payment_status' => BookingPaymentStatus::Unpaid,
        'booking_reference' => 'BR-RETURN-TIMEOUT-001',
    ]);

    $payment = Payment::query()->create([
        'payable_type' => $booking->getMorphClass(),
        'payable_id' => $booking->id,
        'reference' => 'PAY-RETURN-TIMEOUT-001',
        'provider' => 'kashier',
        'provider_reference' => 'session-return-timeout-001',
        'amount_minor' => 20000,
        'currency' => 'EGP',
        'status' => PaymentStatus::Processing,
        'checkout_url' => 'https://payments.kashier.io/session/session-return-timeout-001?mode=test',
        'metadata' => [
            'connected_account_merchant_id' => 'MID-RETURN-TIMEOUT',
        ],
    ]);

    config([
        'bookresa.payments.kashier' => [
            'mode' => 'test',
            'base_url' => 'https://test-api.kashier.io',
            'merchant_id' => 'MID-RETURN-TIMEOUT',
            'api_key' => 'api-key',
            'secret_key' => 'secret-key',
            'merchant_redirect' => null,
            'server_webhook' => 'https://example.test/webhooks/kashier',
            'max_failure_attempts' => 3,
            'allowed_methods' => 'card,wallet',
            'display' => 'en',
            'expire_minutes' => 30,
            'enable_3ds' => true,
        ],
    ]);

    $query = [
        'paymentStatus' => 'SUCCESS',
        'merchantOrderId' => $payment->reference,
        'orderReference' => 'TEST-ORD-RETURN-TIMEOUT-001',
        'orderId' => 'order-return-timeout-001',
        'merchantId' => 'MID-RETURN-TIMEOUT',
        'transactionId' => 'TX-RETURN-TIMEOUT-001',
        'amount' => '200',
        'currency' => 'EGP',
        'mode' => 'test',
    ];

    $query['signature'] = app(KashierRedirectVerifier::class)->sign($query, 'api-key');

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-return-timeout-001/payment' => Http::response([
            'message' => 'Upstream gateway timeout',
        ], 504),
    ]);

    app(CurrentTenant::class)->clear();

    $response = $this->get(route('payments.kashier.return').'?'.http_build_query($query));

    $freshPayment = Payment::withoutGlobalScopes()->findOrFail($payment->id);
    $freshBooking = Booking::withoutGlobalScopes()->findOrFail($booking->id);

    $response
        ->assertRedirect(URL::signedRoute('public.booking.canonical.confirmation', [
            'tenant' => $tenant->slug,
            'booking' => $booking->booking_reference,
        ]))
        ->assertSessionHas('payment_notice', 'Payment is being verified.');

    expect($freshPayment->status)->toBe(PaymentStatus::Processing)
        ->and($freshBooking->payment_status)->toBe(BookingPaymentStatus::Unpaid);
});

