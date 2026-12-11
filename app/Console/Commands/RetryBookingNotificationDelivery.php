<?php

namespace App\Console\Commands;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Booking\Models\BookingNotificationDelivery;
use App\Domain\Booking\Models\BookingStatusHistory;
use App\Support\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RetryBookingNotificationDelivery extends Command
{
    protected $signature = 'bookresa:retry-booking-notification
        {deliveryId : Failed booking notification delivery ID}
        {--reason= : Required incident note explaining this manual retry}';

    protected $description = 'Safely requeue one failed booking notification delivery after operational review.';

    public function handle(AuditLogger $audit): int
    {
        $deliveryId = filter_var($this->argument('deliveryId'), FILTER_VALIDATE_INT);
        $reason = trim((string) $this->option('reason'));

        if ($deliveryId === false || $deliveryId < 1) {
            $this->error('A valid positive delivery ID is required.');

            return self::INVALID;
        }

        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            $this->error('A manual retry reason between 10 and 500 characters is required.');

            return self::INVALID;
        }

        $retried = DB::transaction(function () use ($deliveryId, $reason, $audit): bool {
            $delivery = BookingNotificationDelivery::query()
                ->whereKey($deliveryId)
                ->lockForUpdate()
                ->first();

            if (!$delivery instanceof BookingNotificationDelivery) {
                $this->error("Delivery #{$deliveryId} was not found.");

                return false;
            }

            if ($delivery->status !== 'failed') {
                $this->error("Delivery #{$deliveryId} is {$delivery->status}; only failed deliveries can be manually retried.");

                return false;
            }

            if (
                $delivery->kind !== 'reminder'
                || !in_array($delivery->channel, ['database', 'mail'], true)
            ) {
                $this->error('Only supported booking reminder deliveries can be manually retried.');

                return false;
            }

            $booking = Booking::withoutGlobalScopes()
                ->whereKey($delivery->booking_id)
                ->where('tenant_id', $delivery->tenant_id)
                ->lockForUpdate()
                ->first();

            if (!$booking instanceof Booking) {
                $delivery->forceFill([
                    'status' => 'skipped',
                    'claimed_at' => null,
                    'dispatch_token' => null,
                    'last_error' => 'Manual retry rejected because the booking no longer exists.',
                ])->save();

                $this->error('The booking no longer exists. The delivery was marked skipped.');

                return false;
            }

            $hasConfirmedHistory = $booking->status === BookingStatus::Rescheduled
                && BookingStatusHistory::withoutGlobalScopes()
                    ->where('tenant_id', $delivery->tenant_id)
                    ->where('booking_id', $delivery->booking_id)
                    ->where('to_status', BookingStatus::Confirmed->value)
                    ->exists();

            $stillEligible = $booking->starts_at->equalTo($delivery->starts_at)
                && $booking->starts_at->isAfter(now('UTC'))
                && (
                    $booking->status === BookingStatus::Confirmed
                    || ($booking->status === BookingStatus::Rescheduled && $hasConfirmedHistory)
                );

            if (!$stillEligible) {
                if (!$booking->starts_at->equalTo($delivery->starts_at)) {
                    $currentDeliveryKey = hash('sha256', $booking->starts_at->utc()->toIso8601String());
                    $currentReminderAlreadyStaged = BookingNotificationDelivery::withoutGlobalScopes()
                        ->where('booking_id', $delivery->booking_id)
                        ->where('kind', 'reminder')
                        ->where('delivery_key', $currentDeliveryKey)
                        ->exists();

                    if (!$currentReminderAlreadyStaged) {
                        DB::table('bookings')
                            ->where('id', $booking->getKey())
                            ->where('tenant_id', $delivery->tenant_id)
                            ->update(['reminder_sent_at' => null]);
                    }
                }

                $delivery->forceFill([
                    'status' => 'skipped',
                    'claimed_at' => null,
                    'dispatch_token' => null,
                    'last_error' => 'Manual retry rejected because the booking time has passed, changed, or is no longer eligible.',
                ])->save();

                $this->error('The booking time has passed, changed, or is no longer eligible. The delivery was marked skipped.');

                return false;
            }

            $attemptsBeforeRetry = (int) $delivery->attempts;
            $metadata = $delivery->metadata ?? [];
            $manualRetries = (array) ($metadata['manual_retries'] ?? []);
            $manualRetries[] = [
                'reason' => $reason,
                'retried_at' => now('UTC')->toIso8601String(),
            ];
            $metadata['manual_retries'] = array_slice($manualRetries, -20);

            $delivery->forceFill([
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now('UTC'),
                'dispatched_at' => null,
                'claimed_at' => null,
                'dispatch_token' => null,
                'sent_at' => null,
                'last_error' => null,
                'metadata' => $metadata,
            ])->save();

            DB::table('bookings')
                ->where('id', $booking->getKey())
                ->where('tenant_id', $delivery->tenant_id)
                ->where('starts_at', $delivery->starts_at)
                ->update(['reminder_sent_at' => null]);

            $audit->log('booking.notification_delivery_manually_requeued', $delivery, [
                'tenant_id' => (int) $delivery->tenant_id,
                'booking_id' => (int) $delivery->booking_id,
                'delivery_id' => (int) $delivery->getKey(),
                'channel' => $delivery->channel,
                'attempts_before_retry' => $attemptsBeforeRetry,
                'reason' => $reason,
            ]);

            return true;
        }, 3);

        if (!$retried) {
            return self::FAILURE;
        }

        $this->info("Delivery #{$deliveryId} was returned to the outbox. The next scheduled dispatcher can retry it.");

        return self::SUCCESS;
    }
}
