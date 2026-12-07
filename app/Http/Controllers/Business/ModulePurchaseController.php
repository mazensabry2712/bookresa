<?php

namespace App\Http\Controllers\Business;

use App\Domain\Module\Models\Module;
use App\Domain\Module\Services\StartModulePurchase;
use App\Domain\Module\Services\SyncModulePurchasePaymentStatus;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use LogicException;
use RuntimeException;

final class ModulePurchaseController
{
    public function store(
        Request $request,
        Tenant $tenant,
        Module $module,
        CurrentTenant $currentTenant,
        StartModulePurchase $purchases,
        SyncModulePurchasePaymentStatus $purchasePayments,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);

        $validated = $request->validate([
            'module_price_id' => ['required', 'integer'],
        ]);

        try {
            $payment = $purchases->handle(
                $tenant,
                $module,
                (int) $validated['module_price_id'],
                $request->user(),
            );
        } catch (LogicException|RuntimeException $exception) {
            report($exception);

            return back()->withErrors([
                'module_purchase' => __('app.module_ui.checkout_unavailable'),
            ]);
        }

        $purchasePayments->handle($payment, $payment->status);

        if ($payment->status === PaymentStatus::Paid) {

            return redirect()
                ->route('business.modules.index', ['tenant' => $tenant->slug])
                ->with('status', __('app.module_ui.purchase_already_paid'));
        }

        if (in_array($payment->status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
            return back()->withErrors([
                'module_purchase' => __('app.module_ui.checkout_unavailable'),
            ]);
        }

        if (blank($payment->checkout_url)) {
            return back()->withErrors([
                'module_purchase' => __('app.module_ui.checkout_unavailable'),
            ]);
        }

        return redirect()->away($payment->checkout_url);
    }
}
