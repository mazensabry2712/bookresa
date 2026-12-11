<?php

use App\Domain\Payment\Data\PaymentRequest;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Infrastructure\Payments\Kashier\KashierGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function kashierConfig(array $overrides = []): void
{
    config([
        'bookresa.payments.kashier' => array_merge([
            'mode' => 'test',
            'base_url' => 'https://test-api.kashier.io',
            'merchant_id' => 'MID-123',
            'api_key' => 'api-key',
            'secret_key' => 'secret-key',
            'merchant_redirect' => 'https://example.test/payment/return',
            'server_webhook' => 'https://example.test/kashier/webhook',
            'max_failure_attempts' => 3,
            'allowed_methods' => 'card,wallet',
            'display' => 'en',
            'expire_minutes' => 30,
            'enable_3ds' => true,
        ], $overrides),
    ]);
}

test('Kashier gateway creates a hosted payment session', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions' => Http::response([
            'status' => 'CREATED',
            '_id' => 'session-123',
            'sessionUrl' => 'https://payments.kashier.io/session/session-123?mode=test',
            'paymentParams' => ['order' => 'PAY-ABC1234567'],
        ], 200),
    ]);

    $result = app(KashierGateway::class)->createPayment(new PaymentRequest(
        merchantReference: 'PAY-ABC1234567',
        amountMinor: 25000,
        currency: 'EGP',
        description: 'Booking payment',
        metadata: [
            'merchant_redirect' => 'https://example.test/payment/return',
            'customer_email' => 'customer@example.com',
            'customer_reference' => 'customer-123',
        ],
    ));

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://test-api.kashier.io/v3/payment/sessions'
            && $request->header('api-key')[0] === 'api-key'
            && $request->header('Authorization')[0] === 'secret-key'
            && $request['amount'] === '250.00'
            && $request['currency'] === 'EGP'
            && $request['order'] === 'PAY-ABC1234567'
            && $request['merchantId'] === 'MID-123'
            && $request['merchantRedirect'] === 'https://example.test/payment/return'
            && $request['customer']['email'] === 'customer@example.com'
            && $request['customer']['reference'] === 'customer-123';
    });

    expect($result->status)->toBe(PaymentStatus::Processing)
        ->and($result->providerReference)->toBe('session-123')
        ->and($result->checkoutUrl)->toContain('session-123');
});

test('Kashier gateway verifies a payment session', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-123/payment' => Http::response([
            'data' => [
                'sessionId' => 'session-123',
                'status' => 'PAID',
                'method' => 'card',
                'updatedAt' => '2026-09-21T01:00:00Z',
                'merchantOrderId' => 'PAY-ABC1234567',
                'merchantId' => 'MID-123',
                'amount' => '250.00',
                'currency' => 'EGP',
            ],
        ]),
    ]);

    $result = app(KashierGateway::class)->verifyPayment('session-123');

    expect($result->status)->toBe(PaymentStatus::Paid)
        ->and($result->providerReference)->toBe('session-123')
        ->and($result->method)->toBe('card')
        ->and($result->metadata)->toMatchArray([
            'merchant_order_id' => 'PAY-ABC1234567',
            'merchant_id' => 'MID-123',
            'amount' => '250.00',
            'currency' => 'EGP',
        ])
        ->and($result->paidAt)->not->toBeNull();
});

test('Kashier authorization is not considered a captured payment', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-authorized/payment' => Http::response([
            'data' => [
                'sessionId' => 'session-authorized',
                'status' => 'AUTHORIZED',
                'method' => 'card',
                'updatedAt' => '2026-09-21T01:00:00Z',
                'merchantOrderId' => 'PAY-AUTHORIZED',
                'merchantId' => 'MID-123',
                'amount' => '250.00',
                'currency' => 'EGP',
            ],
        ]),
    ]);

    $result = app(KashierGateway::class)->verifyPayment('session-authorized');

    expect($result->status)->toBe(PaymentStatus::Processing)
        ->and($result->paidAt)->toBeNull();
});

test('Kashier gateway verify only requires the secret key', function (): void {
    kashierConfig([
        'merchant_id' => null,
        'api_key' => null,
    ]);

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-123/payment' => Http::response([
            'data' => [
                'sessionId' => 'session-123',
                'status' => 'PAID',
            ],
        ]),
    ]);

    expect(app(KashierGateway::class)->verifyPayment('session-123')->status)
        ->toBe(PaymentStatus::Paid);
});

test('Kashier gateway rejects verification without a secret key', function (): void {
    kashierConfig([
        'merchant_id' => null,
        'api_key' => null,
        'secret_key' => null,
    ]);

    expect(fn () => app(KashierGateway::class)->verifyPayment('session-123'))
        ->toThrow(RuntimeException::class);
});

test('Kashier gateway marks a refund only after explicit provider success', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-refund-success/payment' => Http::response([
            'data' => [
                'merchantOrderId' => 'PAY-REFUND-SUCCESS',
                'merchantId' => 'MID-123',
                'amount' => '125.00',
                'currency' => 'EGP',
                'orderId' => 'KASHIER-ORDER-REFUND-SUCCESS',
            ],
        ]),
        'https://test-fep.kashier.io/v3/orders/KASHIER-ORDER-REFUND-SUCCESS' => Http::response([
            'status' => 'SUCCESS',
        ]),
        'https://test-api.kashier.io/v3/payment/orders*' => Http::sequence()
            ->push([
                'status' => 'SUCCESS',
                'data' => [[
                    'order' => ['amount' => 125, 'currency' => 'EGP'],
                    'orderId' => 'KASHIER-ORDER-REFUND-SUCCESS',
                    'merchantOrderId' => 'PAY-REFUND-SUCCESS',
                    'totalRefundedAmount' => 0,
                ]],
            ])
            ->push([
                'status' => 'SUCCESS',
                'data' => [[
                    'order' => ['amount' => 125, 'currency' => 'EGP'],
                    'orderId' => 'KASHIER-ORDER-REFUND-SUCCESS',
                    'merchantOrderId' => 'PAY-REFUND-SUCCESS',
                    'totalRefundedAmount' => 125,
                ]],
            ]),
    ]);

    $result = app(KashierGateway::class)->refundPayment('session-refund-success', 12500);

    expect($result->status)->toBe(PaymentStatus::Refunded)
        ->and($result->metadata['refunded_amount_minor'])->toBe(12500)
        ->and($result->metadata['order_amount_minor'])->toBe(12500)
        ->and($result->metadata['merchant_order_id'])->toBe('PAY-REFUND-SUCCESS');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://test-fep.kashier.io/v3/orders/KASHIER-ORDER-REFUND-SUCCESS'
        && $request['apiOperation'] === 'REFUND'
        && $request['transaction']['amount'] === '125.00'
    );
});

test('Kashier gateway does not treat a pending refund as complete', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-refund-pending/payment' => Http::response([
            'data' => [
                'merchantOrderId' => 'PAY-REFUND-PENDING',
                'merchantId' => 'MID-123',
                'amount' => '125.00',
                'currency' => 'EGP',
                'orderId' => 'KASHIER-ORDER-REFUND-PENDING',
            ],
        ]),
        'https://test-api.kashier.io/v3/payment/orders*' => Http::response([
            'status' => 'SUCCESS',
            'data' => [[
                'order' => ['amount' => 125, 'currency' => 'EGP'],
                'orderId' => 'KASHIER-ORDER-REFUND-PENDING',
                'merchantOrderId' => 'PAY-REFUND-PENDING',
                'totalRefundedAmount' => 0,
            ]],
        ]),
        'https://test-fep.kashier.io/v3/orders/KASHIER-ORDER-REFUND-PENDING' => Http::response([
            'status' => 'PENDING',
        ]),
    ]);

    expect(fn () => app(KashierGateway::class)->refundPayment('session-refund-pending', 12500))
        ->toThrow(RuntimeException::class, 'pending confirmation');
});

test('Kashier refund never substitutes the local merchant reference for its order ID', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-refund-without-order/payment' => Http::response([
            'data' => [
                'merchantOrderId' => 'PAY-REFUND-WITHOUT-ORDER',
                'merchantId' => 'MID-123',
                'amount' => '125.00',
                'currency' => 'EGP',
                'orderId' => 'NA',
            ],
        ]),
    ]);

    expect(fn () => app(KashierGateway::class)->refundPayment('session-refund-without-order', 12500))
        ->toThrow(RuntimeException::class, 'order identifier is missing');

    Http::assertSentCount(1);
});

test('Kashier gateway stores cumulative partial refunds and keeps the payment paid', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-partial-refund/payment' => Http::response([
            'data' => [
                'merchantOrderId' => 'PAY-PARTIAL-REFUND',
                'merchantId' => 'MID-123',
                'amount' => '250.00',
                'currency' => 'EGP',
                'orderId' => 'KASHIER-ORDER-PARTIAL-REFUND',
            ],
        ]),
        'https://test-api.kashier.io/v3/payment/orders*' => Http::sequence()
            ->push([
                'status' => 'SUCCESS',
                'data' => [[
                    'order' => ['amount' => 250, 'currency' => 'EGP'],
                    'orderId' => 'KASHIER-ORDER-PARTIAL-REFUND',
                    'merchantOrderId' => 'PAY-PARTIAL-REFUND',
                    'totalRefundedAmount' => 0,
                ]],
            ])
            ->push([
                'status' => 'SUCCESS',
                'data' => [[
                    'order' => ['amount' => 250, 'currency' => 'EGP'],
                    'orderId' => 'KASHIER-ORDER-PARTIAL-REFUND',
                    'merchantOrderId' => 'PAY-PARTIAL-REFUND',
                    'totalRefundedAmount' => 50,
                ]],
            ]),
        'https://test-fep.kashier.io/v3/orders/KASHIER-ORDER-PARTIAL-REFUND' => Http::response([
            'status' => 'SUCCESS',
        ]),
    ]);

    $result = app(KashierGateway::class)->refundPayment('session-partial-refund', 5000);

    expect($result->status)->toBe(PaymentStatus::Paid)
        ->and($result->metadata['refund_operation_amount_minor'])->toBe(5000)
        ->and($result->metadata['refunded_amount_minor'])->toBe(5000)
        ->and($result->metadata['order_amount_minor'])->toBe(25000);
});

test('Kashier gateway refuses to record a refund until the cumulative amount reconciles', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-unreconciled-refund/payment' => Http::response([
            'data' => [
                'merchantOrderId' => 'PAY-UNRECONCILED-REFUND',
                'merchantId' => 'MID-123',
                'amount' => '250.00',
                'currency' => 'EGP',
                'orderId' => 'KASHIER-ORDER-UNRECONCILED-REFUND',
            ],
        ]),
        'https://test-fep.kashier.io/v3/orders/KASHIER-ORDER-UNRECONCILED-REFUND' => Http::response([
            'status' => 'SUCCESS',
        ]),
        'https://test-api.kashier.io/v3/payment/orders*' => Http::sequence()
            ->push([
                'status' => 'SUCCESS',
                'data' => [[
                    'order' => ['amount' => 250, 'currency' => 'EGP'],
                    'orderId' => 'KASHIER-ORDER-UNRECONCILED-REFUND',
                    'merchantOrderId' => 'PAY-UNRECONCILED-REFUND',
                    'totalRefundedAmount' => 0,
                ]],
            ])
            ->push([
                'status' => 'SUCCESS',
                'data' => [[
                    'order' => ['amount' => 250, 'currency' => 'EGP'],
                    'orderId' => 'KASHIER-ORDER-UNRECONCILED-REFUND',
                    'merchantOrderId' => 'PAY-UNRECONCILED-REFUND',
                    'totalRefundedAmount' => 50,
                ]],
            ]),
    ]);

    expect(fn () => app(KashierGateway::class)->refundPayment('session-unreconciled-refund', 12500))
        ->toThrow(RuntimeException::class, 'cumulative amount could not be reconciled');
});

test('Kashier gateway maps a declined payment session to failed', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-declined/payment' => Http::response([
            'data' => [
                'sessionId' => 'session-declined',
                'status' => 'FAILED',
            ],
        ], 200),
    ]);

    $result = app(KashierGateway::class)->verifyPayment('session-declined');

    expect($result->status)->toBe(PaymentStatus::Failed)
        ->and($result->paidAt)->toBeNull();
});

test('Kashier gateway fails closed when payment verification returns a provider timeout', function (): void {
    kashierConfig();

    Http::fake([
        'https://test-api.kashier.io/v3/payment/sessions/session-timeout/payment' => Http::response([
            'message' => 'Upstream gateway timeout',
        ], 504),
    ]);

    expect(fn () => app(KashierGateway::class)->verifyPayment('session-timeout'))
        ->toThrow(RuntimeException::class, 'Payment verification is temporarily unavailable.');
});
