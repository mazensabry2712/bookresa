<?php

namespace App\Console\Commands;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Booking\Models\BookingNotificationDelivery;
use App\Domain\Customer\Models\Customer;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SendBookingReminders extends Command
{
    protected $signature = 'bookresa:send-booking-reminders {--hours=24 : Hours before the booking to notify} {--window=30 : Matching window in minutes}';

    protected $description = 'Create durable per-channel notification deliveries for upcoming bookings.';

    public function handle(CurrentTenant $currentTenant): int
    {
        $hours = max((int) $this->option('hours'), 1);
        $window = max((int) $this->option('window'), 1);
        $now = CarbonImmutable::now('UTC');

        $from = $now->addHours($hours)->subMinutes($window);
        $to = $now->addHours($hours)->addMinutes($window);
        $staged = 0;
        $failed = 0;

        Booking::withoutGlobalScopes()
            ->where(function ($query): void {
                $query->where('status', BookingStatus::Confirmed->value)
                    ->orWhere(function ($rescheduled): void {
                        $rescheduled
                            ->where('status', BookingStatus::Rescheduled->value)
                            ->whereExists(function ($history): void {
                                $history->selectRaw('1')
                                    ->from('booking_status_history')
                                    ->whereColumn('booking_status_history.booking_id', 'bookings.id')
                                    ->whereColumn('booking_status_history.tenant_id', 'bookings.tenant_id')
                                    ->where('booking_status_history.to_status', BookingStatus::Confirmed->value);
                            });
                    });
            })
            ->whereBetween('starts_at', [$from, $to])
            ->whereNull('reminder_sent_at')
            ->orderBy('id')
            ->chunkById(100, function (Collection $bookings) use ($currentTenant, $from, $to, &$staged, &$failed): void {
                /** @var Collection<int, Booking> $bookings */
                foreach ($bookings as $booking) {
                    $tenant = Tenant::query()->find((int) $booking->tenant_id);

                    if (!$tenant instanceof Tenant) {
                        continue;
                    }

                    $currentTenant->set($tenant);
                    $claimedAt = now('UTC');

                    try {
                        $created = DB::transaction(function () use ($booking, $tenant, $claimedAt, $from, $to): bool {
                            $claimed = Booking::withoutGlobalScopes()
                                ->whereKey($booking->getKey())
                                ->where('tenant_id', $tenant->getKey())
                                ->where(function ($eligible): void {
                                    $eligible->where('status', BookingStatus::Confirmed->value)
                                        ->orWhere(function ($rescheduled): void {
                                            $rescheduled
                                                ->where('status', BookingStatus::Rescheduled->value)
                                                ->whereExists(function ($history): void {
                                                    $history->selectRaw('1')
                                                        ->from('booking_status_history')
                                                        ->whereColumn('booking_status_history.booking_id', 'bookings.id')
                                                        ->whereColumn('booking_status_history.tenant_id', 'bookings.tenant_id')
                                                        ->where('booking_status_history.to_status', BookingStatus::Confirmed->value);
                                                });
                                        });
                                })
                                ->whereBetween('starts_at', [$from, $to])
                                ->whereNull('reminder_sent_at')
                                ->update(['reminder_sent_at' => $claimedAt]);

                            if ($claimed !== 1) {
                                return false;
                            }

                            $fresh = Booking::query()
                                ->with(['customer', 'service', 'statusHistory'])
                                ->find($booking->getKey());
                            $customer = $fresh?->customer;

                            if (!$fresh instanceof Booking || !$customer instanceof Customer) {
                                $this->releaseClaim($booking, $tenant, $claimedAt);

                                return false;
                            }

                            $channels = ['database'];

                            if (filled($customer->email)) {
                                $channels[] = 'mail';
                            }

                            $startsAt = $fresh->starts_at->utc();
                            $deliveryKey = hash('sha256', $startsAt->toIso8601String());

                            foreach ($channels as $channel) {
                                $delivery = BookingNotificationDelivery::query()->firstOrNew([
                                    'booking_id' => (int) $fresh->getKey(),
                                    'kind' => 'reminder',
                                    'channel' => $channel,
                                    'delivery_key' => $deliveryKey,
                                ]);

                                if ($delivery->exists && in_array($delivery->status, ['sent', 'skipped', 'pending', 'queued', 'processing', 'failed'], true)) {
                                    continue;
                                }

                                $delivery->forceFill([
                                    'tenant_id' => (int) $tenant->getKey(),
                                    'booking_id' => (int) $fresh->getKey(),
                                    'kind' => 'reminder',
                                    'channel' => $channel,
                                    'delivery_key' => $deliveryKey,
                                    'status' => 'pending',
                                    'attempts' => 0,
                                    'starts_at' => $startsAt,
                                    'available_at' => now('UTC'),
                                    'dispatched_at' => null,
                                    'claimed_at' => null,
                                    'sent_at' => null,
                                    'dispatch_token' => null,
                                    'last_error' => null,
                                ])->save();
                            }

                            return true;
                        }, 3);

                        if ($created) {
                            $staged++;
                        }
                    } catch (Throwable $exception) {
                        $this->releaseClaim($booking, $tenant, $claimedAt);
                        report($exception);
                        $failed++;
                    }
                }
            });

        $currentTenant->clear();

        $this->info("Staged {$staged} durable booking reminder(s); {$failed} failed reminder staging attempt(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function releaseClaim(Booking $booking, Tenant $tenant, \DateTimeInterface $claimedAt): void
    {
        Booking::withoutGlobalScopes()
            ->whereKey($booking->getKey())
            ->where('tenant_id', $tenant->getKey())
            ->where('reminder_sent_at', $claimedAt)
            ->update(['reminder_sent_at' => null]);
    }
}
