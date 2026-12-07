<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Services\StartWorkspaceFeatureInvoicePayment;
use App\Domain\Billing\Services\SyncWorkspaceFeatureInvoicePaymentStatus;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use LogicException;
use RuntimeException;

final class WorkspaceFeatureInvoiceController
{
    public function checkout(
        Tenant $tenant,
        WorkspaceFeatureInvoice $invoice,
        CurrentTenant $currentTenant,
        StartWorkspaceFeatureInvoicePayment $startPayment,
        SyncWorkspaceFeatureInvoicePaymentStatus $paymentSync,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        abort_unless((int) $invoice->tenant_id === (int) $tenant->getKey(), 404);

        try {
            $payment = $startPayment->handle($invoice);
            $paymentSync->handle($payment, $payment->status);
        } catch (LogicException|RuntimeException $exception) {
            report($exception);

            return back()->withErrors([
                'feature_invoice' => __('app.module_ui.checkout_unavailable'),
            ]);
        }

        if ($payment->status === PaymentStatus::Paid) {
            return to_route('business.modules.index', ['tenant' => $tenant->slug])
                ->with('status', __('app.billing_ui.payment_already_completed'));
        }

        if (in_array($payment->status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
            return back()->withErrors([
                'feature_invoice' => __('app.module_ui.checkout_unavailable'),
            ]);
        }

        if (blank($payment->checkout_url)) {
            return back()->withErrors([
                'feature_invoice' => __('app.module_ui.checkout_unavailable'),
            ]);
        }

        return redirect()->away($payment->checkout_url);
    }
}
