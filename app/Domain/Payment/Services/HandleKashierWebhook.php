<?php

namespace App\Domain\Payment\Services;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\SyncWorkspaceFeatureInvoicePaymentStatus;
use App\Domain\Module\Services\SyncModulePurchasePaymentStatus;
use App\Domain\Payment\Data\PaymentGatewayResult;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Infrastructure\Payments\Kashier\KashierGateway;
use App\Infrastructure\Payments\Kashier\KashierWebhookVerifier;
use App\Support\PlatformSettings;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

final class HandleKashierWebhook
{
    private const REQUIRED_SIGNED_FIELDS = [
        'amount',
        'currency',
        'kashierOrderId',
        'merchantOrderId',
        'orderReference',
        'status',
        'transactionId',
    ];

    private const SUPPORTED_EVENTS = [
        'pay',
        'authorize',
        'capture',
        'refund',
        'partial_refund',
        'void',
        'reject',
        'reversal',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly KashierWebhookVerifier $verifier,
        private readonly KashierGateway $gateway,
        private readonly PaymentService $payments,
        private readonly SyncBookingPaymentStatus $bookingPaymentSync,
        private readonly SyncSubscriptionPaymentStatus $subscriptionPaymentSync,
        private readonly SyncModulePurchasePaymentStatus $modulePurchasePaymentSync,
        private readonly SyncWorkspaceFeatureInvoicePaymentStatus $workspaceFeatureInvoicePaymentSync,
        private readonly PlatformSettings $platformSettings,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload, string $signature): bool
    {
        $data = $payload['data'] ?? null;

        if (!is_array($data)) {
            throw new RuntimeException('Invalid Kashier webhook payload.');
        }

        $signatureKeys = $data['signatureKeys'] ?? null;

        if (
            !is_array($signatureKeys)
            || !array_is_list($signatureKeys)
            || array_filter($signatureKeys, static fn ($key): bool => !is_string($key)) !== []
            || count($signatureKeys) !== count(array_unique($signatureKeys))
        ) {
            throw new RuntimeException('Kashier webhook signature keys are invalid.');
        }

        if (array_diff(self::REQUIRED_SIGNED_FIELDS, $signatureKeys) !== []) {
            throw new RuntimeException('Kashier webhook signature is missing required payment fields.');
        }

        $event = strtolower(trim((string) ($payload['event'] ?? '')));
        $transactionId = trim((string) ($data['transactionId'] ?? ''));
        $merchantOrderId = trim((string) ($data['merchantOrderId'] ?? ''));
        $status = strtoupper(trim((string) ($data['status'] ?? '')));

        if (
            !in_array($event, self::SUPPORTED_EVENTS, true)
            || $transactionId === ''
            || $merchantOrderId === ''
            || trim((string) ($data['kashierOrderId'] ?? '')) === ''
            || !in_array($status, ['SUCCESS', 'FAILURE', 'PENDING'], true)
        ) {
            throw new RuntimeException('Kashier webhook payload is missing required fields.');
        }

        $kashierConfig = $this->platformSettings->kashierConfig();
        $apiKey = (string) ($kashierConfig['api_key'] ?? '');

        if (!$this->verifier->verify($data, $signature, $apiKey)) {
            throw new LogicException('Invalid Kashier webhook signature.');
        }

        $payment = Payment::withoutGlobalScopes()
            ->where('provider', 'kashier')
            ->where('reference', $merchantOrderId)
            ->first();

        if ($payment === null) {
            throw new RuntimeException('Payment for Kashier merchant order ID was not found.');
        }

        if (
            DB::table('payment_webhook_events')
                ->where('tenant_id', $payment->tenant_id)
                ->where('provider', 'kashier')
                ->where('transaction_id', $transactionId)
                ->where('event', $event)
                ->where('status', $status)
                ->exists()
        ) {
            return false;
        }

        $usesCentralPlatformMerchant = $payment->payable_type === (new Subscription)->getMorphClass()
            || filter_var(data_get($payment->metadata, 'centralized_payment', false), FILTER_VALIDATE_BOOL);
        $expectedMerchantId = $usesCentralPlatformMerchant
            ? trim((string) ($kashierConfig['merchant_id'] ?? ''))
            : trim((string) data_get($payment->metadata, 'connected_account_merchant_id'));

        $reconciled = $this->gateway->reconcileWebhookTransaction(
            $data,
            $event,
            $expectedMerchantId,
            trim((string) $payment->provider_reference),
        );

        if (
            trim((string) $reconciled->providerReference) === ''
            || $reconciled->providerReference !== $payment->provider_reference
            || (int) data_get($reconciled->metadata, 'order_amount_minor', -1) !== (int) $payment->amount_minor
            || strtoupper(trim((string) data_get($reconciled->metadata, 'order_currency'))) !== strtoupper((string) $payment->currency)
        ) {
            throw new RuntimeException('Kashier reconciled payment does not match the stored payment.');
        }

        $tenant = $payment->tenant;

        if ($tenant === null) {
            throw new RuntimeException('Payment tenant was not found.');
        }

        return $this->currentTenant->run(
            $tenant,
            function () use ($payment, $payload, $event, $transactionId, $status, $reconciled): bool {
                return DB::transaction(function () use ($payment, $payload, $event, $transactionId, $status, $reconciled): bool {
                    $inserted = DB::table('payment_webhook_events')->insertOrIgnore([
                        'tenant_id' => $payment->tenant_id,
                        'provider' => 'kashier',
                        'transaction_id' => $transactionId,
                        'status' => $status,
                        'event' => $event,
                        'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                        'processed_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if ($inserted === 0) {
                        return false;
                    }

                    $lockedPayment = Payment::withoutGlobalScopes()
                        ->whereKey($payment->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $operation = (string) data_get($reconciled->metadata, 'kashier_event');
                    $providerStatus = (string) data_get($reconciled->metadata, 'kashier_status');
                    $targetStatus = $reconciled->status;
                    $refundedAmountMinor = (int) data_get(
                        $reconciled->metadata,
                        'refunded_amount_minor',
                        $lockedPayment->refunded_amount_minor,
                    );

                    if (
                        in_array($operation, ['refund', 'partial_refund'], true)
                        && $providerStatus !== 'SUCCESS'
                    ) {
                        $targetStatus = $lockedPayment->status;
                        $refundedAmountMinor = (int) $lockedPayment->refunded_amount_minor;
                    }

                    if (
                        in_array($lockedPayment->status, [
                            PaymentStatus::Cancelled,
                            PaymentStatus::Refunded,
                        ], true)
                        || (
                            $lockedPayment->status === PaymentStatus::Paid
                            && !in_array($targetStatus, [PaymentStatus::Paid, PaymentStatus::Refunded], true)
                        )
                    ) {
                        $targetStatus = $lockedPayment->status;
                    }

                    $result = new PaymentGatewayResult(
                        status: $targetStatus,
                        providerReference: $reconciled->providerReference,
                        method: $reconciled->method,
                        metadata: array_merge($reconciled->metadata, [
                            'refunded_amount_minor' => $refundedAmountMinor,
                        ]),
                        paidAt: $reconciled->paidAt,
                        expiresAt: $reconciled->expiresAt,
                    );

                    if (
                        $targetStatus === PaymentStatus::Refunded
                        && in_array($lockedPayment->status, [
                            PaymentStatus::Pending,
                            PaymentStatus::Processing,
                            PaymentStatus::Failed,
                        ], true)
                    ) {
                        $paidResult = new PaymentGatewayResult(
                            status: PaymentStatus::Paid,
                            providerReference: $reconciled->providerReference,
                            method: $reconciled->method,
                            metadata: $result->metadata,
                            paidAt: $reconciled->paidAt,
                        );

                        $lockedPayment = $this->payments->applyResult($lockedPayment, $paidResult);
                    }

                    $updated = $this->payments->applyResult($lockedPayment, $result);
                    $this->bookingPaymentSync->handle($updated, $updated->status);
                    $this->subscriptionPaymentSync->handle($updated, $updated->status);
                    $this->modulePurchasePaymentSync->handle($updated, $updated->status);
                    $this->workspaceFeatureInvoicePaymentSync->handle($updated, $updated->status);

                    return true;
                });
            },
        );
    }
}
