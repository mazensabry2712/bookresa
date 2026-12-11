<?php

namespace App\Infrastructure\Payments\Kashier;

use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Data\PaymentGatewayResult;
use App\Domain\Payment\Data\PaymentRequest;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Support\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class KashierGateway implements PaymentGateway
{
    public function __construct(
        private readonly PlatformSettings $platformSettings,
    ) {
    }

    public function createPayment(PaymentRequest $request): PaymentGatewayResult
    {
        $config = $this->platformSettings->kashierConfig();
        $this->assertConfigured($config, ['merchant_id', 'api_key', 'secret_key']);

        $merchantRedirect = $request->metadata['merchant_redirect'] ?? $config['merchant_redirect'];
        $customerEmail = $request->metadata['customer_email'] ?? null;
        $customerReference = $request->metadata['customer_reference'] ?? null;

        if (blank($merchantRedirect)) {
            throw new RuntimeException('Kashier merchant redirect URL is required.');
        }

        if (blank($customerEmail) || blank($customerReference)) {
            throw new RuntimeException('Kashier customer email and reference are required.');
        }

        $expiresAt = CarbonImmutable::now('UTC')
            ->addMinutes((int) $config['expire_minutes']);

        $payload = [
            'expireAt' => $expiresAt->toIso8601String(),
            'maxFailureAttempts' => (int) $config['max_failure_attempts'],
            'paymentType' => 'credit',
            'amount' => number_format($request->amountMinor / 100, 2, '.', ''),
            'currency' => $request->currency,
            'order' => $request->merchantReference,
            'merchantId' => $config['merchant_id'],
            'merchantRedirect' => $merchantRedirect,
            'customer' => [
                'email' => $customerEmail,
                'reference' => $customerReference,
            ],
            'display' => $config['display'],
            'type' => 'one-time',
            'allowedMethods' => $config['allowed_methods'],
            'failureRedirect' => false,
            'description' => $request->description,
            'interactionSource' => 'ECOMMERCE',
            'enable3DS' => (bool) $config['enable_3ds'],
        ];

        if ($config['server_webhook']) {
            $payload['serverWebhook'] = $config['server_webhook'];
        }

        if ($request->metadata !== []) {
            $payload['metaData'] = $request->metadata;
        }

        $response = $this->client()
            ->withHeaders([
                'Authorization' => $config['secret_key'],
                'api-key' => $config['api_key'],
            ])
            ->post('/v3/payment/sessions', $payload);

        if ($response->failed()) {
            report(new RuntimeException(
                'Kashier payment session creation failed.',
            ));

            throw new RuntimeException('Unable to start payment checkout.');
        }

        $data = $response->json();

        if (!is_array($data) || !isset($data['sessionUrl'], $data['_id'])) {
            throw new RuntimeException('Kashier returned an invalid payment session response.');
        }

        return new PaymentGatewayResult(
            status: PaymentStatus::Processing,
            providerReference: (string) $data['_id'],
            checkoutUrl: (string) $data['sessionUrl'],
            metadata: [
                'session_id' => (string) $data['_id'],
                'merchant_order' => data_get($data, 'paymentParams.order'),
                'merchant_id' => $config['merchant_id'],
            ],
            expiresAt: $expiresAt,
        );
    }

    /**
     * Reconcile an incoming webhook transaction against Kashier's server-side order record.
     *
     * The top-level webhook event is not part of the HMAC signature, so it is only
     * accepted after the provider's transaction record confirms the operation.
     *
     * @param  array<string, mixed>  $webhookData
     */
    public function reconcileWebhookTransaction(
        array $webhookData,
        string $event,
        string $expectedMerchantId,
        string $expectedSessionId,
    ): PaymentGatewayResult {
        $merchantOrderId = trim((string) ($webhookData['merchantOrderId'] ?? ''));
        $transactionId = trim((string) ($webhookData['transactionId'] ?? ''));
        $orderReference = trim((string) ($webhookData['orderReference'] ?? ''));
        $eventStatus = strtoupper(trim((string) ($webhookData['status'] ?? '')));
        $eventAmountMinor = $this->amountToMinor($webhookData['amount'] ?? null);
        $eventCurrency = strtoupper(trim((string) ($webhookData['currency'] ?? '')));

        if (
            $merchantOrderId === ''
            || $transactionId === ''
            || $orderReference === ''
            || !in_array($eventStatus, ['SUCCESS', 'FAILURE', 'PENDING'], true)
            || !preg_match('/^[A-Z]{3}$/', $eventCurrency)
        ) {
            throw new RuntimeException('Kashier webhook transaction identity is invalid.');
        }

        $session = $this->verifyPayment($expectedSessionId);
        $sessionMetadata = $session->metadata;
        $sessionId = trim((string) data_get($sessionMetadata, 'session_id'));
        $sessionOrderId = trim((string) data_get($sessionMetadata, 'kashier_order_id'));
        $merchantId = trim((string) data_get($sessionMetadata, 'merchant_id'));
        $sessionMerchantOrderId = trim((string) data_get($sessionMetadata, 'merchant_order_id'));
        $sessionAmountMinor = $this->amountToMinor(data_get($sessionMetadata, 'amount'));
        $sessionCurrency = strtoupper(trim((string) data_get($sessionMetadata, 'currency')));
        $webhookOrderId = trim((string) ($webhookData['kashierOrderId'] ?? ''));

        if (
            $expectedSessionId === ''
            || $sessionId !== $expectedSessionId
            || $sessionOrderId === ''
            || strtoupper($sessionOrderId) === 'NA'
            || $webhookOrderId !== $sessionOrderId
            || $expectedMerchantId === ''
            || $merchantId !== trim($expectedMerchantId)
            || $sessionMerchantOrderId !== $merchantOrderId
            || $sessionCurrency !== $eventCurrency
        ) {
            throw new RuntimeException('Kashier payment session does not match the signed webhook identity.');
        }

        $config = $this->platformSettings->kashierConfig();
        $response = $this->client()
            ->withHeaders(['Authorization' => $config['secret_key']])
            ->get('/v3/payment/orders', [
                'search' => $merchantOrderId,
                'limit' => 100,
            ]);

        if ($response->failed()) {
            report(new RuntimeException('Kashier order reconciliation lookup failed.'));
            throw new RuntimeException('Payment webhook could not be reconciled with Kashier.');
        }

        $orders = $response->json('data');

        if (!is_array($orders) || !array_is_list($orders)) {
            throw new RuntimeException('Kashier returned an invalid order reconciliation response.');
        }

        $order = null;

        foreach ($orders as $candidate) {
            if (
                is_array($candidate)
                && trim((string) ($candidate['merchantOrderId'] ?? '')) === $merchantOrderId
            ) {
                $order = $candidate;

                break;
            }
        }

        if ($order === null) {
            throw new RuntimeException('Kashier order reconciliation did not find the merchant order.');
        }

        $reconciledOrderId = trim((string) ($order['orderId'] ?? ''));

        if (
            $reconciledOrderId === ''
            || $reconciledOrderId !== $sessionOrderId
            || trim((string) ($order['orderReference'] ?? '')) !== $orderReference
        ) {
            throw new RuntimeException('Kashier reconciled order does not match the verified payment session.');
        }

        $orderCurrency = strtoupper(trim((string) data_get($order, 'order.currency', '')));
        $orderAmountMinor = $this->amountToMinor(data_get($order, 'order.amount'));

        if ($orderCurrency !== $eventCurrency || $orderAmountMinor !== $sessionAmountMinor) {
            throw new RuntimeException('Kashier reconciled order amount or currency does not match the payment session.');
        }

        $transactions = $order['transactions'] ?? null;

        if (!is_array($transactions) || !array_is_list($transactions)) {
            throw new RuntimeException('Kashier order reconciliation did not include transactions.');
        }

        $transaction = null;

        foreach ($transactions as $candidate) {
            if (
                is_array($candidate)
                && trim((string) ($candidate['transactionId'] ?? '')) === $transactionId
            ) {
                $transaction = $candidate;

                break;
            }
        }

        if ($transaction === null) {
            throw new RuntimeException('Kashier transaction was not found in the reconciled order.');
        }

        $operation = strtolower(trim((string) ($transaction['operation'] ?? '')));
        $transactionStatus = strtoupper(trim((string) ($transaction['status'] ?? '')));
        $transactionCurrency = strtoupper(trim((string) ($transaction['currency'] ?? '')));
        $transactionAmountMinor = $this->amountToMinor($transaction['amount'] ?? null);

        if (
            $operation !== strtolower(trim($event))
            || $transactionStatus !== $eventStatus
            || $transactionAmountMinor !== $eventAmountMinor
            || $transactionCurrency !== $eventCurrency
        ) {
            throw new RuntimeException('Kashier webhook details do not match the provider transaction record.');
        }

        $totalRefundedAmountMinor = $this->amountToMinor($order['totalRefundedAmount'] ?? 0);

        if ($totalRefundedAmountMinor > $orderAmountMinor) {
            throw new RuntimeException('Kashier reported refunds above the original order amount.');
        }

        $transactionSucceeded = [
            'SUCCESS' => true,
            'FAILURE' => false,
            'PENDING' => false,
        ][$transactionStatus];

        if (
            in_array($operation, ['refund', 'partial_refund'], true)
            && $transactionSucceeded
            && !array_key_exists('totalRefundedAmount', $order)
        ) {
            throw new RuntimeException('Kashier did not return the cumulative refunded amount.');
        }

        $refundedAmountMinor = $operation === 'reversal' && $transactionSucceeded
            ? $orderAmountMinor
            : $totalRefundedAmountMinor;

        $successfulOperationStatuses = [
            'pay' => $refundedAmountMinor >= $orderAmountMinor
                ? PaymentStatus::Refunded
                : PaymentStatus::Paid,
            'capture' => $refundedAmountMinor >= $orderAmountMinor
                ? PaymentStatus::Refunded
                : PaymentStatus::Paid,
            'authorize' => PaymentStatus::Processing,
            'refund' => PaymentStatus::Refunded,
            'partial_refund' => $refundedAmountMinor >= $orderAmountMinor
                ? PaymentStatus::Refunded
                : PaymentStatus::Paid,
            'reversal' => PaymentStatus::Refunded,
            'void' => PaymentStatus::Cancelled,
            'reject' => PaymentStatus::Failed,
        ];

        $mappedStatusByProviderStatus = [
            'PENDING' => PaymentStatus::Processing,
            'FAILURE' => PaymentStatus::Failed,
            'SUCCESS' => $successfulOperationStatuses[$operation] ?? PaymentStatus::Processing,
        ];

        $mappedStatus = $mappedStatusByProviderStatus[$transactionStatus];

        return new PaymentGatewayResult(
            status: $mappedStatus,
            providerReference: $expectedSessionId,
            method: isset($transaction['method'])
                ? (string) $transaction['method']
                : (isset($order['method']) ? (string) $order['method'] : null),
            metadata: [
                'kashier_event' => $operation,
                'kashier_transaction_id' => $transactionId,
                'kashier_merchant_order_id' => $merchantOrderId,
                'kashier_order_reference' => $orderReference,
                'kashier_status' => $transactionStatus,
                'merchant_id' => $merchantId,
                'merchant_order_id' => $merchantOrderId,
                'amount' => data_get($order, 'order.amount'),
                'currency' => $orderCurrency,
                'order_amount_minor' => $orderAmountMinor,
                'order_currency' => $orderCurrency,
                'transaction_amount_minor' => $transactionAmountMinor,
                'refunded_amount_minor' => $refundedAmountMinor,
                'kashier_refund_status' => in_array($operation, ['refund', 'partial_refund'], true)
                    ? $transactionStatus
                    : null,
                'transaction_response_code' => $transaction['transactionResponseCode'] ?? null,
            ],
            paidAt: in_array($operation, ['pay', 'capture'], true) && $transactionStatus === 'SUCCESS'
                ? $this->parseDate($transaction['responseDate'] ?? $transaction['requestDate'] ?? null)
                : null,
        );
    }

    public function verifyPayment(string $providerReference): PaymentGatewayResult
    {
        $config = $this->platformSettings->kashierConfig();
        $this->assertConfigured($config, ['secret_key']);

        try {
            $response = $this->client()
                ->withHeaders(['Authorization' => $config['secret_key']])
                ->get('/v3/payment/sessions/'.rawurlencode($providerReference).'/payment');
        } catch (\Throwable $exception) {
            report($exception);

            throw new RuntimeException(
                'Payment verification is temporarily unavailable.',
                previous: $exception,
            );
        }

        if ($response->failed()) {
            report(new RuntimeException(
                'Kashier payment verification failed.',
            ));

            throw new RuntimeException('Payment verification failed.');
        }

        $body = $response->json();
        $data = $response->json('data');

        if (!is_array($data)) {
            $data = is_array($body) ? $body : [];
        }

        if ($data === []) {
            throw new RuntimeException('Kashier returned an invalid payment verification response.');
        }

        $status = match (strtoupper((string) ($data['status'] ?? 'PENDING'))) {
            'PAID' => PaymentStatus::Paid,
            'AUTHORIZED' => PaymentStatus::Processing,
            'FAILED', 'EXPIRED', 'ABANDONED', 'REJECTED', 'VOIDED', 'REVERSED' => PaymentStatus::Failed,
            'REFUNDED' => PaymentStatus::Refunded,
            default => PaymentStatus::Processing,
        };

        return new PaymentGatewayResult(
            status: $status,
            providerReference: $providerReference,
            method: isset($data['method']) ? (string) $data['method'] : null,
            metadata: [
                'kashier_status' => $data['status'] ?? null,
                'merchant_order_id' => $data['merchantOrderId'] ?? null,
                'merchant_id' => $data['merchantId'] ?? null,
                'amount' => $data['amount'] ?? null,
                'currency' => $data['currency'] ?? null,
                'kashier_order_id' => $data['orderId'] ?? null,
                'session_id' => $data['sessionId'] ?? $providerReference,
            ],
            paidAt: $status === PaymentStatus::Paid
                ? $this->parseDate($data['updatedAt'] ?? null)
                : null,
        );
    }

    public function refundPayment(string $providerReference, int $amountMinor): PaymentGatewayResult
    {
        if ($amountMinor <= 0) {
            throw new RuntimeException('Refund amount must be greater than zero.');
        }

        $config = $this->platformSettings->kashierConfig();
        $this->assertConfigured($config, ['secret_key']);

        $lookup = $this->client()
            ->withHeaders(['Authorization' => $config['secret_key']])
            ->get('/v3/payment/sessions/'.rawurlencode($providerReference).'/payment');

        if ($lookup->failed()) {
            report(new RuntimeException(
                'Kashier payment lookup before refund failed.',
            ));

            throw new RuntimeException('Payment refund could not be prepared.');
        }

        $data = $lookup->json('data', []);

        if (!is_array($data)) {
            throw new RuntimeException('Kashier returned an invalid payment lookup response.');
        }

        $orderId = trim((string) ($data['orderId'] ?? ''));

        if ($orderId === '' || strtoupper($orderId) === 'NA') {
            throw new RuntimeException('Kashier order identifier is missing for refund.');
        }

        $merchantOrderId = trim((string) ($data['merchantOrderId'] ?? ''));
        $merchantId = trim((string) ($data['merchantId'] ?? ''));
        $sessionAmountMinor = $this->amountToMinor($data['amount'] ?? null);
        $sessionCurrency = strtoupper(trim((string) ($data['currency'] ?? '')));

        if (
            $merchantOrderId === ''
            || $merchantId === ''
            || !preg_match('/^[A-Z]{3}$/', $sessionCurrency)
            || $sessionAmountMinor <= 0
        ) {
            throw new RuntimeException('Kashier payment identity is incomplete for refund.');
        }

        $orderBeforeRefund = $this->findReconciledOrder($merchantOrderId);
        $this->assertRefundOrderMatchesSession(
            $orderBeforeRefund,
            $orderId,
            $merchantOrderId,
            $sessionAmountMinor,
            $sessionCurrency,
        );

        $orderAmountMinor = $this->amountToMinor(data_get($orderBeforeRefund, 'order.amount'));
        $previouslyRefundedMinor = $this->amountToMinor($orderBeforeRefund['totalRefundedAmount'] ?? 0);

        if ($previouslyRefundedMinor > $orderAmountMinor) {
            throw new RuntimeException('Kashier reported refunds above the original order amount.');
        }

        $expectedRefundedMinor = $previouslyRefundedMinor + $amountMinor;

        if ($expectedRefundedMinor > $orderAmountMinor) {
            throw new RuntimeException('Refund amount exceeds the remaining Kashier order balance.');
        }

        $response = $this->refundClient($config)
            ->withHeaders(['Authorization' => $config['secret_key']])
            ->put('/v3/orders/'.rawurlencode($orderId), [
                'apiOperation' => 'REFUND',
                'transaction' => [
                    'amount' => number_format($amountMinor / 100, 2, '.', ''),
                ],
            ]);

        if ($response->failed()) {
            report(new RuntimeException('Kashier refund failed.'));
            throw new RuntimeException('Payment refund failed.');
        }

        $status = strtoupper(trim((string) ($response->json('status') ?? '')));

        if ($status !== 'SUCCESS') {
            throw new RuntimeException(
                $status === 'PENDING'
                    ? 'Kashier refund is pending confirmation.'
                    : 'Kashier did not confirm the payment refund.',
            );
        }

        $orderAfterRefund = $this->findReconciledOrder($merchantOrderId);
        $this->assertRefundOrderMatchesSession(
            $orderAfterRefund,
            $orderId,
            $merchantOrderId,
            $sessionAmountMinor,
            $sessionCurrency,
        );

        $refundedAmountMinor = $this->amountToMinor($orderAfterRefund['totalRefundedAmount'] ?? 0);

        if ($refundedAmountMinor !== $expectedRefundedMinor) {
            throw new RuntimeException('Kashier refund was accepted but its cumulative amount could not be reconciled.');
        }

        $isFullyRefunded = $refundedAmountMinor === $orderAmountMinor;

        return new PaymentGatewayResult(
            status: $isFullyRefunded ? PaymentStatus::Refunded : PaymentStatus::Paid,
            providerReference: $providerReference,
            metadata: [
                'kashier_refund_status' => $status,
                'merchant_id' => $merchantId,
                'merchant_order_id' => $merchantOrderId,
                'order_amount_minor' => $orderAmountMinor,
                'order_currency' => $sessionCurrency,
                'refund_operation_amount_minor' => $amountMinor,
                'refunded_amount_minor' => $refundedAmountMinor,
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function findReconciledOrder(string $merchantOrderId): array
    {
        $config = $this->platformSettings->kashierConfig();

        $response = $this->client()
            ->withHeaders(['Authorization' => $config['secret_key']])
            ->get('/v3/payment/orders', [
                'search' => $merchantOrderId,
                'limit' => 100,
            ]);

        if ($response->failed()) {
            report(new RuntimeException('Kashier order reconciliation lookup failed.'));
            throw new RuntimeException('Payment could not be reconciled with Kashier.');
        }

        $orders = $response->json('data');

        if (!is_array($orders) || !array_is_list($orders)) {
            throw new RuntimeException('Kashier returned an invalid order reconciliation response.');
        }

        foreach ($orders as $order) {
            if (
                is_array($order)
                && trim((string) ($order['merchantOrderId'] ?? '')) === $merchantOrderId
            ) {
                return $order;
            }
        }

        throw new RuntimeException('Kashier order reconciliation did not find the merchant order.');
    }

    /**
     * @param  array<string, mixed>  $order
     */
    private function assertRefundOrderMatchesSession(
        array $order,
        string $orderId,
        string $merchantOrderId,
        int $sessionAmountMinor,
        string $sessionCurrency,
    ): void {
        $reconciledOrderId = trim((string) ($order['orderId'] ?? ''));
        $orderReference = trim((string) ($order['merchantOrderId'] ?? ''));
        $orderAmountMinor = $this->amountToMinor(data_get($order, 'order.amount'));
        $orderCurrency = strtoupper(trim((string) data_get($order, 'order.currency')));

        if (
            $reconciledOrderId !== $orderId
            || $orderReference !== $merchantOrderId
            || $orderAmountMinor !== $sessionAmountMinor
            || $orderCurrency !== $sessionCurrency
        ) {
            throw new RuntimeException('Kashier reconciled refund order does not match the original payment session.');
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function refundClient(array $config): PendingRequest
    {
        $mode = strtolower(trim((string) ($config['mode'] ?? 'live')));
        $baseUrl = $mode === 'test'
            ? 'https://test-fep.kashier.io'
            : 'https://fep.kashier.io';

        return Http::baseUrl($baseUrl)
            ->acceptJson()
            ->timeout(15)
            ->retry(2, 250);
    }

    private function amountToMinor(mixed $amount): int
    {
        if (!is_scalar($amount)) {
            throw new RuntimeException('Kashier returned an invalid monetary amount.');
        }

        $value = trim((string) $amount);

        if (!preg_match('/^\\d+(?:\\.\\d{1,2})?$/', $value)) {
            throw new RuntimeException('Kashier returned an invalid monetary amount.');
        }

        [$major, $minor] = array_pad(explode('.', $value, 2), 2, '');

        return ((int) $major * 100) + (int) str_pad(substr($minor.'00', 0, 2), 2, '0');
    }

    private function client(): PendingRequest
    {
        $config = $this->platformSettings->kashierConfig();

        return Http::baseUrl(rtrim((string) $config['base_url'], '/'))
            ->acceptJson()
            ->timeout(15)
            ->retry(2, 250);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $required
     */
    private function assertConfigured(array $config, array $required): void
    {
        foreach ($required as $key) {
            if (blank($config[$key] ?? null)) {
                throw new RuntimeException('Kashier is not configured: '.$key.'.');
            }
        }
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
