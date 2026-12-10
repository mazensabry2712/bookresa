<?php

namespace App\Console\Commands;

use App\Domain\Booking\Models\BookingNotificationDelivery;
use App\Jobs\DeliverBookingNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class DispatchBookingNotificationOutbox extends Command
{
    protected $signature = 'bookresa:dispatch-booking-notification-outbox
        {--limit=200 : Maximum deliveries to dispatch in one pass}
        {--lease-minutes=15 : Lease before an undispatched job can be recovered}
        {--dry-run : Report eligible rows without dispatching jobs}';

    protected $description = 'Dispatch durable per-channel booking notification deliveries.';

    public function handle(): int
    {
        $limit = min(max((int) $this->option('limit'), 1), 1000);
        $leaseMinutes = min(max((int) $this->option('lease-minutes'), 5), 120);
        $staleBefore = now('UTC')->subMinutes($leaseMinutes);

        $eligible = BookingNotificationDelivery::query()
            ->where(function ($query) use ($staleBefore): void {
                $query->where(function ($pending): void {
                    $pending->where('status', 'pending')
                        ->where('available_at', '<=', now('UTC'));
                })->orWhere(function ($queued) use ($staleBefore): void {
                    $queued->whereIn('status', ['queued', 'processing'])
                        ->whereRaw('COALESCE(claimed_at, dispatched_at) <= ?', [$staleBefore]);
                });
            })
            ->orderBy('available_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id']);

        if ($this->option('dry-run')) {
            $this->info("{$eligible->count()} booking notification delivery row(s) are eligible; no jobs were dispatched.");

            return self::SUCCESS;
        }

        $dispatched = 0;
        $failed = 0;
        $exhausted = 0;

        foreach ($eligible as $candidate) {
            $token = (string) Str::uuid();

            $delivery = DB::transaction(function () use ($candidate, $token, &$exhausted, $staleBefore): ?BookingNotificationDelivery {
                $locked = BookingNotificationDelivery::query()
                    ->whereKey($candidate->getKey())
                    ->lockForUpdate()
                    ->first();

                if (!$locked instanceof BookingNotificationDelivery) {
                    return null;
                }

                $now = now('UTC');
                $isPending = $locked->status === 'pending' && $locked->available_at->lessThanOrEqualTo($now);
                $leaseStartedAt = $locked->claimed_at ?? $locked->dispatched_at;
                $isStale = in_array($locked->status, ['queued', 'processing'], true)
                    && $leaseStartedAt !== null
                    && $leaseStartedAt->lessThanOrEqualTo($staleBefore);

                if (!$isPending && !$isStale) {
                    return null;
                }

                $attempts = (int) $locked->attempts + 1;

                if ($attempts > 10) {
                    $locked->forceFill([
                        'status' => 'failed',
                        'dispatch_token' => null,
                        'claimed_at' => null,
                        'last_error' => 'Automatic outbox retry limit reached. Review and retry this delivery from operations.',
                    ])->save();

                    if ($locked->kind === 'reminder') {
                        \App\Domain\Booking\Models\Booking::withoutGlobalScopes()
                            ->whereKey($locked->booking_id)
                            ->where('tenant_id', $locked->tenant_id)
                            ->where('starts_at', $locked->starts_at)
                            ->update(['reminder_sent_at' => null]);
                    }

                    $exhausted++;

                    return null;
                }

                $locked->forceFill([
                    'status' => 'queued',
                    'attempts' => $attempts,
                    'dispatch_token' => $token,
                    'dispatched_at' => $now,
                    'claimed_at' => null,
                    'last_error' => null,
                ])->save();

                return $locked;
            }, 3);

            if (!$delivery instanceof BookingNotificationDelivery) {
                continue;
            }

            try {
                DeliverBookingNotification::dispatch((int) $delivery->getKey(), $token)
                    ->onQueue('bookresa-live');
                $dispatched++;
            } catch (Throwable $exception) {
                BookingNotificationDelivery::query()
                    ->whereKey($delivery->getKey())
                    ->where('dispatch_token', $token)
                    ->update([
                        'status' => 'pending',
                        'available_at' => now('UTC')->addMinutes(5),
                        'dispatch_token' => null,
                        'claimed_at' => null,
                        'last_error' => mb_substr($exception->getMessage(), 0, 4000),
                        'updated_at' => now('UTC'),
                    ]);
                report($exception);
                $failed++;
            }
        }

        $this->info("Dispatched {$dispatched} booking notification job(s); {$failed} dispatch failure(s) returned to the outbox; {$exhausted} delivery row(s) reached the retry limit.");

        return $failed === 0 && $exhausted === 0 ? self::SUCCESS : self::FAILURE;
    }
}
