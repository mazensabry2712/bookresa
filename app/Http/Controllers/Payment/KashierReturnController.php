<?php

namespace App\Http\Controllers\Payment;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Services\SyncWorkspaceFeatureInvoicePaymentStatus;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Services\SyncModulePurchasePaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentService;
use App\Domain\Payment\Services\SyncBookingPaymentStatus;
use App\Domain\Payment\Services\SyncSubscriptionPaymentStatus;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Infrastructure\Payments\Kashier\KashierGateway;
use App\Infrastructure\Payments\Kashier\KashierRedirectVerifier;
use App\Support\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use RuntimeException;

final class KashierReturnController
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        KashierRedirectVerifier $verifier,
        KashierGateway $gateway,
        PaymentService $payments,
        SyncBookingPaymentStatus $bookingPaymentSync,
        SyncSubscriptionPaymentStatus $subscriptionPaymentSync,
        SyncModulePurchasePaymentStatus $modulePurchasePaymentSync,
        SyncWorkspaceFeatureInvoicePaymentStatus $workspaceFeatureInvoicePaymentSync,
        PlatformSettings $platformSettings,
    ): RedirectResponse|JsonResponse {
        $query = $request->all();
        $kashierConfig = $platformSettings->kashierConfig();
        $apiKey = (string) ($kashierConfig['api_key'] ?? '');

        if (!$verifier->verify($query, $apiKey)) {
            return response()->json(['message' => 'Invalid Kashier redirect signature.'], 401);
        }

        $reference = trim((string) ($query['merchantOrderId'] ?? ''));

        if ($reference === '') {
            return response()->json(['message' => 'Kashier payment reference is missing.'], 422);
        }

        $payment = Payment::withoutGlobalScopes()
            ->where('provider', 'kashier')
            ->where('reference', $reference)
            ->first();

        if ($payment === null) {
            return response()->json(['message' => 'Payment was not found.'], 404);
        }

        try {
            $amountMinor = $this->amountToMinor($query['amount'] ?? null);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Payment amount is invalid.'], 422);
        }

        if ($amountMinor !== (int) $payment->amount_minor) {
            return response()->json(['message' => 'Payment amount does not match.'], 422);
        }

        if (strtoupper((string) ($query['currency'] ?? '')) !== strtoupper((string) $payment->currency)) {
            return response()->json(['message' => 'Payment currency does not match.'], 422);
        }

        $tenant = $payment->tenant;

        if ($tenant === null) {
            return response()->json(['message' => 'Payment tenant was not found.'], 404);
        }

        return $currentTenant->run($tenant, function () use ($payment, $gateway, $payments, $bookingPaymentSync, $subscriptionPaymentSync, $modulePurchasePaymentSync, $workspaceFeatureInvoicePaymentSync, $tenant, $kashierConfig): RedirectResponse {
            $notice = 'Payment is being verified.';

            if ($payment->provider_reference !== null) {
                try {
                    $result = $gateway->verifyPayment($payment->provider_reference);
                } catch (RuntimeException) {
                    $result = null;
                }

                if ($result !== null) {
                    $usesCentralPlatformMerchant = $payment->payable_type === Subscription::class
                        || filter_var(data_get($payment->metadata, 'centralized_payment', false), FILTER_VALIDATE_BOOL);
                    $expectedMerchantId = $usesCentralPlatformMerchant
                        ? (string) ($kashierConfig['merchant_id'] ?? '')
                        : trim((string) data_get($payment->metadata, 'connected_account_merchant_id'));

                    $returnedMerchantId = trim((string) data_get($result->metadata, 'merchant_id'));
                    $returnedOrderReference = trim((string) data_get($result->metadata, 'merchant_order_id'));
                    $returnedCurrency = strtoupper(trim((string) data_get($result->metadata, 'currency')));

                    try {
                        $verifiedAmountMinor = $this->amountToMinor(data_get($result->metadata, 'amount'));
                    } catch (RuntimeException) {
                        $verifiedAmountMinor = null;
                    }

                    $verificationMatches = $returnedMerchantId !== ''
                        && $expectedMerchantId !== ''
                        && $returnedMerchantId === $expectedMerchantId
                        && $returnedOrderReference === $payment->reference
                        && $verifiedAmountMinor === (int) $payment->amount_minor
                        && $returnedCurrency === strtoupper((string) $payment->currency);

                    if (!$verificationMatches) {
                        report(new RuntimeException('Kashier verified session details do not match the local payment.'));
                        $notice = 'Payment could not be verified. Please contact the business.';
                    } else {
                        $updated = $payments->applyResult($payment->fresh(), $result);
                        $bookingPaymentSync->handle($updated, $updated->status);
                        $subscriptionPaymentSync->handle($updated, $updated->status);
                        $modulePurchasePaymentSync->handle($updated, $updated->status);
                        $workspaceFeatureInvoicePaymentSync->handle($updated, $updated->status);

                        $notice = match ($updated->status->value) {
                            'paid' => 'Payment completed successfully.',
                            'failed' => 'Payment was not completed.',
                            default => 'Payment is being verified.',
                        };
                    }
                }
            }

            $payable = $payment->payable;

            if ($payable instanceof WorkspaceFeatureInvoice) {
                return redirect()
                    ->route('business.modules.index', ['tenant' => $tenant->slug])
                    ->with('payment_notice', $notice);
            }

            if ($payable instanceof ModulePurchase) {
                return redirect()
                    ->route('business.modules.index', ['tenant' => $tenant->slug])
                    ->with('payment_notice', $notice);
            }

            if ($payable instanceof Subscription) {
                return redirect()
                    ->route('billing.subscription', ['tenant' => $tenant->slug])
                    ->with('payment_notice', $notice);
            }

            if ($payable instanceof Booking && filled($payable->booking_reference)) {
                return redirect()
                    ->to(URL::signedRoute('public.booking.canonical.confirmation', [
                        'tenant' => $tenant->slug,
                        'booking' => $payable->booking_reference,
                    ]))
                    ->with('payment_notice', $notice);
            }

            return redirect()->route('home')->with('status', $notice);
        });
    }

    private function amountToMinor(mixed $amount): int
    {
        $value = trim((string) $amount);

        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw new RuntimeException('Kashier redirect amount is invalid.');
        }

        [$major, $minor] = array_pad(explode('.', $value, 2), 2, '');

        return ((int) $major) * 100 + (int) str_pad(substr($minor.'00', 0, 2), 2, '0');
    }
}
