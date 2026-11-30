<?php

namespace App\Domain\Payment\Actions;

use App\Domain\Payment\Models\BookingCommissionAllocation;
use App\Domain\Payment\Models\BookingCommissionRemittance;
use App\Domain\Payment\Services\BookingCashCommissionLedger;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

final class RecordBookingCommissionRemittance
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly BookingCashCommissionLedger $ledger,
        private readonly AuditLogger $audit,
    ) {
    }

    public function handle(
        int $allocationId,
        string $type,
        int $amountMinor,
        string $externalReference,
        ?string $notes = null,
    ): BookingCommissionRemittance {
        if (!in_array($type, ['received', 'refunded'], true)) {
            throw new LogicException('Unsupported commission remittance type.');
        }

        if ($amountMinor <= 0 || trim($externalReference) === '') {
            throw new RuntimeException('A positive amount and external transfer reference are required.');
        }

        return DB::transaction(function () use ($allocationId, $type, $amountMinor, $externalReference, $notes): BookingCommissionRemittance {
            $allocation = BookingCommissionAllocation::withoutGlobalScopes()
                ->whereKey($allocationId)
                ->lockForUpdate()
                ->firstOrFail();

            $tenant = Tenant::withoutGlobalScopes()->findOrFail($allocation->tenant_id);
            $booking = $allocation->booking()->withoutGlobalScopes()->firstOrFail();

            if ($booking->payment_method !== 'cash') {
                throw new LogicException('Cash commission remittances require a cash booking.');
            }

            $balance = $this->ledger->balance($allocation);
            $externalReference = trim($externalReference);

            if (DB::table('booking_commission_remittances')
                ->where('tenant_id', $allocation->tenant_id)
                ->where('external_reference', $externalReference)
                ->exists()
            ) {
                throw new RuntimeException('This external transfer reference has already been recorded for the workspace.');
            }

            if ($type === 'received' && $amountMinor > max(0, $balance['outstanding_minor'])) {
                throw new RuntimeException('Remittance exceeds the outstanding cash commission receivable.');
            }

            if ($type === 'refunded' && $amountMinor > $balance['remitted_minor']) {
                throw new RuntimeException('Remittance refund exceeds the amount previously received.');
            }

            return $this->currentTenant->run($tenant, function () use ($allocation, $tenant, $booking, $type, $amountMinor, $externalReference, $notes): BookingCommissionRemittance {
                $remittance = BookingCommissionRemittance::query()->create([
                    'tenant_id' => (int) $tenant->getKey(),
                    'booking_commission_allocation_id' => (int) $allocation->getKey(),
                    'reference' => 'CMR-'.Str::upper(Str::random(16)),
                    'type' => $type,
                    'amount_minor' => $amountMinor,
                    'currency' => $allocation->currency,
                    'external_reference' => trim($externalReference),
                    'recorded_by' => auth()->id(),
                    'recorded_at' => now(),
                    'notes' => $notes !== null ? trim($notes) : null,
                    'metadata' => ['source' => 'manual_external_transfer_confirmation'],
                ]);

                $this->audit->log(
                    $type === 'received'
                        ? 'platform.booking_commission_remittance_received'
                        : 'platform.booking_commission_remittance_refunded',
                    $remittance,
                    [
                        'tenant_id' => (int) $tenant->getKey(),
                        'allocation_id' => (int) $allocation->getKey(),
                        'booking_id' => (int) $booking->getKey(),
                        'remittance_id' => (int) $remittance->getKey(),
                        'type' => $type,
                        'amount_minor' => $amountMinor,
                        'currency' => $allocation->currency,
                        'external_reference' => $remittance->external_reference,
                    ],
                );

                return $remittance->fresh();
            });
        }, 3);
    }
}
