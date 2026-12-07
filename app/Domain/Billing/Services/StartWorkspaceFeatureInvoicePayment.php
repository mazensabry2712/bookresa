<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentService;
use App\Domain\Tenant\Services\CurrentTenant;
use LogicException;
use RuntimeException;

final class StartWorkspaceFeatureInvoicePayment
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PaymentService $payments,
        private readonly PaymentGateway $gateway,
    ) {
    }

    public function handle(WorkspaceFeatureInvoice $invoice): Payment
    {
        $tenantId = $this->currentTenant->idOrFail();

        if ((int) $invoice->tenant_id !== $tenantId) {
            throw new LogicException('Workspace feature invoice must belong to the current workspace.');
        }

        $invoice = WorkspaceFeatureInvoice::query()
            ->where('tenant_id', $tenantId)
            ->with(['tenant.profile'])
            ->whereKey($invoice->getKey())
            ->firstOrFail();

        if ($invoice->status === WorkspaceFeatureInvoiceStatus::Paid) {
            $paidPayment = $invoice->payments()
                ->where('status', PaymentStatus::Paid->value)
                ->latest('id')
                ->first();

            if ($paidPayment instanceof Payment) {
                return $paidPayment;
            }

            throw new RuntimeException('This workspace feature invoice is already paid.');
        }

        if (
            $invoice->status !== WorkspaceFeatureInvoiceStatus::Open
            || (int) $invoice->total_minor < 1
        ) {
            throw new RuntimeException('This workspace feature invoice is not payable.');
        }

        $profile = $invoice->tenant?->profile;

        if (! $profile instanceof BusinessProfile || blank($profile->email)) {
            throw new RuntimeException('Business email is required for workspace feature invoice payment.');
        }

        $provider = (string) config('bookresa.payments.default_provider', 'kashier');
        $metadata = [
            'payment_context' => 'workspace_feature_invoice',
            'workspace_feature_invoice_id' => (int) $invoice->getKey(),
            'invoice_reference' => $invoice->reference,
            'invoice_number' => $invoice->invoice_number,
            'customer_reference' => 'tenant-'.$tenantId,
            'customer_email' => $profile->email,
            'centralized_payment' => true,
            'merchant_redirect' => route('payments.kashier.return'),
        ];

        $latestPayment = $invoice->payments()
            ->where('provider', $provider)
            ->latest('id')
            ->first();

        if (
            $latestPayment instanceof Payment
            && (
                $latestPayment->status === PaymentStatus::Paid
                || (
                    in_array($latestPayment->status, [
                        PaymentStatus::Pending,
                        PaymentStatus::Processing,
                    ], true)
                    && filled($latestPayment->checkout_url)
                    && (
                        $latestPayment->expires_at === null
                        || $latestPayment->expires_at->isFuture()
                    )
                )
            )
        ) {
            return $latestPayment;
        }

        if (
            $latestPayment instanceof Payment
            && $latestPayment->status === PaymentStatus::Pending
            && $latestPayment->provider_reference === null
            && $latestPayment->idempotency_key !== null
            && filled(data_get($latestPayment->metadata, 'provider_creation_failed_at'))
        ) {
            return $this->payments->start(
                gateway: $this->gateway,
                payable: $invoice,
                amountMinor: (int) $invoice->total_minor,
                currency: (string) $invoice->currency,
                provider: $provider,
                description: 'BookResa feature invoice '.$invoice->invoice_number,
                metadata: $metadata,
                idempotencyKey: $latestPayment->idempotency_key,
            );
        }

        $attempt = $invoice->payments()->where('provider', $provider)->count() + 1;

        return $this->payments->start(
            gateway: $this->gateway,
            payable: $invoice,
            amountMinor: (int) $invoice->total_minor,
            currency: (string) $invoice->currency,
            provider: $provider,
            description: 'BookResa feature invoice '.$invoice->invoice_number,
            metadata: $metadata,
            idempotencyKey: 'workspace-feature-invoice-'.$invoice->getKey().'-'.$provider.'-attempt-'.$attempt,
        );
    }
}
