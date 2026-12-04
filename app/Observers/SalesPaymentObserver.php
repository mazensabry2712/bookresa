<?php

namespace App\Observers;

use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Services\RecordSalesCommission;

final class SalesPaymentObserver
{
    public function created(Payment $payment): void
    {
        if ($payment->status === PaymentStatus::Paid && $payment->paid_at !== null) {
            app(RecordSalesCommission::class)->sync($payment);
        }
    }

    public function updated(Payment $payment): void
    {
        if (
            ! $payment->wasChanged(['status', 'refunded_amount_minor', 'paid_at'])
            || ! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)
        ) {
            return;
        }

        app(RecordSalesCommission::class)->sync($payment);
    }
}
