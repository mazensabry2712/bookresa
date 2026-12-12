<?php

namespace App\Jobs;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Booking\Models\BookingNotificationDelivery;
use App\Domain\Customer\Models\Customer;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Notifications\BookingNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Multitenancy\Jobs\NotTenantAware;
use Throwable;

final class DeliverBookingNotification implements ShouldQueue, NotTenantAware
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // The durable outbox owns delivery retries; each queue job handles one attempt.
    public int $tries = 1;

    public function __construct(
        public readonly int $deliveryId,
        public readonly string $dispatchToken,
    ) {
        $this->afterCommit();
    }

    public function handle(CurrentTenant $currentTenant): void
    {
        $delivery = DB::transaction(function (): ?BookingNotificationDelivery {
            $delivery = BookingNotificationDelivery::query()
                ->whereKey($this->deliveryId)
                ->lockForUpdate()
                ->first();

            if (
                !$delivery instanceof BookingNotificationDelivery
                || $delivery->status !== 'queued'
                || !hash_equals((string) $delivery->dispatch_token, $this->dispatchToken)
            ) {
                return null;
            }

            $delivery->forceFill([
                'status' => 'processing',
                'claimed_at' => now('UTC'),
            ])->save();

            return $delivery;
        }, 3);

        if (!$delivery instanceof BookingNotificationDelivery) {
            return;
        }

        $tenant = Tenant::query()->find((int) $delivery->tenant_id);

        if (!$tenant instanceof Tenant) {
            $this->markSkipped('Workspace no longer exists.');

            return;
        }

        $currentTenant->run($tenant, function () use ($delivery): void {
            $booking = Booking::withoutGlobalScopes()
                ->whereKey($delivery->booking_id)
                ->where('tenant_id', $delivery->tenant_id)
                ->with(['customer', 'service', 'statusHistory'])
                ->first();

            if (!$booking instanceof Booking || !$this->bookingIsStillReminderEligible($booking, $delivery)) {
                if ($booking instanceof Booking && !$booking->starts_at->equalTo($delivery->starts_at)) {
                    $this->releaseBookingReminderClaim($delivery);
                }

                $this->markSkipped('Booking was cancelled, changed, or is no longer eligible.');

                return;
            }

            $customer = $booking->customer;

            if (!$customer instanceof Customer) {
                $this->markSkipped('Booking customer no longer exists.');

                return;
            }

            if ($delivery->channel === 'mail' && blank($customer->email)) {
                $this->markSkipped('Customer has no email address for the mail channel.');

                return;
            }

            if (!in_array($delivery->channel, ['database', 'mail'], true)) {
                $this->markSkipped('Unsupported notification channel.');

                return;
            }

            try {
                Notification::sendNow(
                    $customer,
                    new BookingNotification($booking, $delivery->kind),
                    [$delivery->channel],
                );

                BookingNotificationDelivery::query()
                    ->whereKey($delivery->getKey())
                    ->where('status', 'processing')
                    ->where('dispatch_token', $this->dispatchToken)
                    ->update([
                        'status' => 'sent',
                        'sent_at' => now('UTC'),
                        'claimed_at' => null,
                        'dispatch_token' => null,
                        'last_error' => null,
                        'updated_at' => now('UTC'),
                    ]);
            } catch (Throwable $exception) {
                BookingNotificationDelivery::query()
                    ->whereKey($delivery->getKey())
                    ->where('status', 'processing')
                    ->where('dispatch_token', $this->dispatchToken)
                    ->update([
                        'status' => 'pending',
                        'available_at' => now('UTC')->addMinutes(2),
                        'claimed_at' => null,
                        'dispatch_token' => null,
                        'last_error' => mb_substr($exception->getMessage(), 0, 4000),
                        'updated_at' => now('UTC'),
                    ]);

                // Return control to the outbox dispatcher instead of retrying this stale
                // queue payload with a dispatch token that has already been cleared.
                report($exception);
            }
        });
    }

    public function failed(Throwable $exception): void
    {
        $delivery = BookingNotificationDelivery::query()
            ->whereKey($this->deliveryId)
            ->where('dispatch_token', $this->dispatchToken)
            ->first();

        if (!$delivery instanceof BookingNotificationDelivery) {
            return;
        }

        $attempts = (int) $delivery->attempts;
        $exhausted = $attempts >= 10;

        $delivery->forceFill([
            'status' => $exhausted ? 'failed' : 'pending',
            'available_at' => now('UTC')->addMinutes($exhausted ? 60 : min(2 ** max($attempts, 1), 30)),
            'claimed_at' => null,
            'dispatch_token' => null,
            'last_error' => mb_substr($exception->getMessage(), 0, 4000),
        ])->save();

    }

    private function bookingIsStillReminderEligible(
        Booking $booking,
        BookingNotificationDelivery $delivery,
    ): bool {
        if (
            !$booking->starts_at->equalTo($delivery->starts_at)
            || !$booking->starts_at->isAfter(now('UTC'))
        ) {
            return false;
        }

        if ($booking->status === BookingStatus::Confirmed) {
            return true;
        }

        if ($booking->status !== BookingStatus::Rescheduled) {
            return false;
        }

        return $booking->statusHistory->contains(
            static fn ($history): bool => $history->to_status === BookingStatus::Confirmed->value,
        );
    }

    private function releaseBookingReminderClaim(BookingNotificationDelivery $delivery): void
    {
        DB::transaction(function () use ($delivery): void {
            $booking = Booking::withoutGlobalScopes()
                ->whereKey($delivery->booking_id)
                ->where('tenant_id', $delivery->tenant_id)
                ->lockForUpdate()
                ->first();

            if (!$booking instanceof Booking || $booking->starts_at->equalTo($delivery->starts_at)) {
                return;
            }

            $currentDeliveryKey = hash('sha256', $booking->starts_at->utc()->toIso8601String());
            $currentReminderAlreadyStaged = BookingNotificationDelivery::withoutGlobalScopes()
                ->where('booking_id', $delivery->booking_id)
                ->where('kind', 'reminder')
                ->where('delivery_key', $currentDeliveryKey)
                ->exists();

            if ($currentReminderAlreadyStaged) {
                return;
            }

            $booking->forceFill(['reminder_sent_at' => null])->save();
        }, 3);
    }

    private function markSkipped(string $reason): void
    {
        BookingNotificationDelivery::query()
            ->whereKey($this->deliveryId)
            ->where('dispatch_token', $this->dispatchToken)
            ->update([
                'status' => 'skipped',
                'claimed_at' => null,
                'dispatch_token' => null,
                'last_error' => mb_substr($reason, 0, 4000),
                'updated_at' => now('UTC'),
            ]);
    }
}
