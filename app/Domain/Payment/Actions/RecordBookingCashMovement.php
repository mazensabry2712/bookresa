<?php

namespace App\Domain\Payment\Actions;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus as BookingPaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Payment\Models\BookingCashMovement;
use App\Domain\Payment\Services\BookingCashCommissionLedger;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

final class RecordBookingCashMovement
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly BookingCashCommissionLedger $ledger,
        private readonly AuditLogger $audit,
    ) {
    }

    public function handle(
        Booking $booking,
        string $type,
        int $amountMinor,
        ?string $externalReference = null,
        ?string $notes = null,
    ): BookingCashMovement {
        $tenantId = $this->currentTenant->idOrFail();

        if ((int) $booking->tenant_id !== $tenantId) {
            throw new LogicException('Cash movement must belong to the current workspace.');
        }

        if (!in_array($type, ['collection', 'refund'], true)) {
            throw new LogicException('Unsupported cash movement type.');
        }

        if ($amountMinor <= 0) {
            throw new RuntimeException('Cash movement amount must be greater than zero.');
        }

        return DB::transaction(function () use ($booking, $tenantId, $type, $amountMinor, $externalReference, $notes): BookingCashMovement {
            $lockedBooking = Booking::query()
                ->whereKey($booking->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBooking->payment_method !== 'cash') {
                throw new LogicException('Cash movements can only be recorded for cash bookings.');
            }

            $bookingAmountMinor = max(0, (int) $lockedBooking->service_price_minor_snapshot);

            if ($bookingAmountMinor <= 0) {
                throw new LogicException('The booking has no valid cash amount snapshot.');
            }

            $currency = strtoupper(trim((string) $lockedBooking->service_currency_snapshot));

            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                throw new LogicException('The booking currency snapshot is invalid.');
            }

            $netCollectedMinor = $this->ledger->netCollectedForBooking($lockedBooking);
            $externalReference = trim((string) $externalReference);

            if ($externalReference !== '' && DB::table('booking_cash_movements')
                ->where('tenant_id', $tenantId)
                ->where('external_reference', $externalReference)
                ->exists()
            ) {
                throw new RuntimeException('This external cash reference has already been recorded in this workspace.');
            }

            if ($type === 'collection') {
                if (!in_array($lockedBooking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)) {
                    throw new LogicException('Cash can only be collected for a confirmed or completed booking.');
                }

                if ($amountMinor > ($bookingAmountMinor - $netCollectedMinor)) {
                    throw new RuntimeException('Cash collection exceeds the remaining booking balance.');
                }
            } else {
                if ($amountMinor > $netCollectedMinor) {
                    throw new RuntimeException('Cash refund exceeds the amount actually collected.');
                }
            }

            $movement = BookingCashMovement::query()->create([
                'tenant_id' => $tenantId,
                'booking_id' => (int) $lockedBooking->getKey(),
                'reference' => 'CASH-'.Str::upper(Str::random(16)),
                'type' => $type,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'external_reference' => $externalReference !== '' ? $externalReference : null,
                'recorded_by' => auth()->id(),
                'recorded_at' => now(),
                'notes' => $notes !== null ? trim($notes) : null,
                'metadata' => ['source' => 'workspace_cash_ledger'],
            ]);

            $netAfterMovement = $this->ledger->netCollectedForBooking($lockedBooking);
            $hasRefunds = DB::table('booking_cash_movements')
                ->where('tenant_id', $tenantId)
                ->where('booking_id', $lockedBooking->getKey())
                ->where('type', 'refund')
                ->exists();

            $paymentStatus = match (true) {
                $netAfterMovement >= $bookingAmountMinor => BookingPaymentStatus::Paid,
                $netAfterMovement > 0 => BookingPaymentStatus::PartiallyPaid,
                $hasRefunds => BookingPaymentStatus::Refunded,
                default => BookingPaymentStatus::Unpaid,
            };

            $lockedBooking->forceFill(['payment_status' => $paymentStatus])->save();

            $this->audit->log(
                $type === 'collection' ? 'booking.cash_collected' : 'booking.cash_refunded',
                $movement,
                [
                    'tenant_id' => $tenantId,
                    'booking_id' => (int) $lockedBooking->getKey(),
                    'cash_movement_id' => (int) $movement->getKey(),
                    'type' => $type,
                    'amount_minor' => $amountMinor,
                    'currency' => $currency,
                    'external_reference' => $movement->external_reference,
                    'booking_payment_status' => $paymentStatus->value,
                ],
            );

            return $movement->fresh();
        }, 3);
    }
}
