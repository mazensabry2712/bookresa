<?php

namespace App\Domain\Payment\Services;

use App\Domain\Booking\Models\Booking;
use App\Domain\Payment\Models\BookingCommissionAllocation;
use Illuminate\Support\Facades\DB;

final class BookingCashCommissionLedger
{
    public function netCollectedForBooking(Booking $booking): int
    {
        $totals = DB::table('booking_cash_movements')
            ->where('tenant_id', $booking->tenant_id)
            ->where('booking_id', $booking->getKey())
            ->selectRaw("SUM(CASE WHEN type = 'collection' THEN amount_minor ELSE 0 END) as collected_minor")
            ->selectRaw("SUM(CASE WHEN type = 'refund' THEN amount_minor ELSE 0 END) as refunded_minor")
            ->first();

        return max(0, (int) ($totals->collected_minor ?? 0) - (int) ($totals->refunded_minor ?? 0));
    }

    public function commissionDue(BookingCommissionAllocation $allocation, int $netCollectedMinor): int
    {
        if (!$allocation->eligible || $allocation->rate_basis_points <= 0) {
            return 0;
        }

        $bookingAmountMinor = max(0, (int) $allocation->booking_amount_minor_snapshot);
        $netCollectedMinor = min($bookingAmountMinor, max(0, $netCollectedMinor));

        if ($bookingAmountMinor === 0 || $netCollectedMinor === 0) {
            return 0;
        }

        $calculated = intdiv(
            ($netCollectedMinor * (int) $allocation->rate_basis_points) + 5000,
            10000,
        );

        return min((int) $allocation->commission_amount_minor_snapshot, $calculated);
    }

    public function netRemitted(BookingCommissionAllocation $allocation): int
    {
        $totals = DB::table('booking_commission_remittances')
            ->where('tenant_id', $allocation->tenant_id)
            ->where('booking_commission_allocation_id', $allocation->getKey())
            ->selectRaw("SUM(CASE WHEN type = 'received' THEN amount_minor ELSE 0 END) as received_minor")
            ->selectRaw("SUM(CASE WHEN type = 'refunded' THEN amount_minor ELSE 0 END) as refunded_minor")
            ->first();

        return max(0, (int) ($totals->received_minor ?? 0) - (int) ($totals->refunded_minor ?? 0));
    }

    /**
     * @return array{collected_minor:int,commission_due_minor:int,remitted_minor:int,outstanding_minor:int}
     */
    public function balance(BookingCommissionAllocation $allocation): array
    {
        $booking = $allocation->booking()->withoutGlobalScopes()->firstOrFail();
        $collected = $this->netCollectedForBooking($booking);
        $due = $this->commissionDue($allocation, $collected);
        $remitted = $this->netRemitted($allocation);

        return [
            'collected_minor' => $collected,
            'commission_due_minor' => $due,
            'remitted_minor' => $remitted,
            'outstanding_minor' => $due - $remitted,
        ];
    }
}
