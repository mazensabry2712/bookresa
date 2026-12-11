<?php

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Booking\Models\BookingNotificationDelivery;
use App\Domain\Booking\Models\BookingStatusHistory;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Jobs\DeliverBookingNotification;
use App\Notifications\BookingNotification;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $now = CarbonImmutable::parse('2026-10-18 12:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);
    Carbon::setTestNow($now);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
    app(CurrentTenant::class)->clear();
});

function reminderTestBooking(string $slug): Booking
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => 'Reminder Test', 'ar' => 'اختبار التذكير'],
        'timezone' => 'UTC',
    ]);

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Consultation', 'ar' => 'استشارة'],
        'price_minor' => 25000,
        'duration_minutes' => 30,
    ]);

    $customer = Customer::query()->create([
        'name' => 'Reminder Customer',
        'phone' => '01000000999',
        'normalized_phone' => '201000000999',
        'email' => 'reminder@example.com',
    ]);

    return Booking::query()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'staff_id' => null,
        'starts_at' => CarbonImmutable::now('UTC')->addHours(24),
        'ends_at' => CarbonImmutable::now('UTC')->addHours(24)->addMinutes(30),
        'block_ends_at' => CarbonImmutable::now('UTC')->addHours(24)->addMinutes(30),
        'status' => BookingStatus::Confirmed,
        'payment_status' => 'unpaid',
        'booking_reference' => 'BR-REMINDER-'.strtoupper(substr(sha1($slug), 0, 8)),
    ]);
}

test('booking reminders include previously confirmed reschedules and exclude unconfirmed reschedules', function (): void {
    Notification::fake();

    $confirmedReschedule = reminderTestBooking('reminder-rescheduled-confirmed');
    $unconfirmedReschedule = reminderTestBooking('reminder-rescheduled-unconfirmed');

    Booking::withoutGlobalScopes()->whereKey($confirmedReschedule->getKey())
        ->update(['status' => BookingStatus::Rescheduled->value]);
    Booking::withoutGlobalScopes()->whereKey($unconfirmedReschedule->getKey())
        ->update(['status' => BookingStatus::Rescheduled->value]);

    $confirmedTenant = Tenant::query()->findOrFail((int) $confirmedReschedule->tenant_id);

    app(CurrentTenant::class)->run(
        $confirmedTenant,
        fn () => BookingStatusHistory::query()->create([
            'tenant_id' => $confirmedReschedule->tenant_id,
            'booking_id' => $confirmedReschedule->getKey(),
            'from_status' => BookingStatus::Pending->value,
            'to_status' => BookingStatus::Confirmed->value,
            'reason' => 'Confirmed before a later reschedule.',
            'created_at' => now('UTC')->subHour(),
        ]),
    );

    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:send-booking-reminders')
        ->assertExitCode(0);

    $eligibleDeliveries = BookingNotificationDelivery::query()
        ->where('booking_id', $confirmedReschedule->getKey())
        ->where('kind', 'reminder')
        ->count();
    $ineligibleDeliveries = BookingNotificationDelivery::query()
        ->where('booking_id', $unconfirmedReschedule->getKey())
        ->where('kind', 'reminder')
        ->count();

    expect($eligibleDeliveries)->toBe(2)
        ->and($ineligibleDeliveries)->toBe(0)
        ->and(Booking::withoutGlobalScopes()->findOrFail($confirmedReschedule->getKey())->reminder_sent_at)->not->toBeNull()
        ->and(Booking::withoutGlobalScopes()->findOrFail($unconfirmedReschedule->getKey())->reminder_sent_at)->toBeNull();
});

test('booking reminders create one durable row per channel and dispatch idempotently', function (): void {
    Notification::fake();
    Queue::fake();

    $booking = reminderTestBooking('reminder-command-success');
    $customer = $booking->customer;

    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:send-booking-reminders')
        ->assertExitCode(0);

    expect(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->not->toBeNull()
        ->and(BookingNotificationDelivery::query()->where('booking_id', $booking->getKey())->where('kind', 'reminder')->count())->toBe(2)
        ->and(BookingNotificationDelivery::query()->where('booking_id', $booking->getKey())->where('status', 'pending')->count())->toBe(2);

    Notification::assertNothingSent();

    $this->artisan('bookresa:dispatch-booking-notification-outbox')
        ->assertExitCode(0);

    Queue::assertPushed(DeliverBookingNotification::class, 2);

    foreach (BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('status', 'queued')
        ->get() as $delivery) {
        (new DeliverBookingNotification(
            (int) $delivery->getKey(),
            (string) $delivery->dispatch_token,
        ))->handle(app(CurrentTenant::class));
    }

    expect(BookingNotificationDelivery::query()->where('booking_id', $booking->getKey())->where('status', 'sent')->count())->toBe(2);

    Notification::assertSentToTimes($customer, BookingNotification::class, 2);

    $this->artisan('bookresa:send-booking-reminders')
        ->assertExitCode(0);

    $this->artisan('bookresa:dispatch-booking-notification-outbox')
        ->assertExitCode(0);

    expect(BookingNotificationDelivery::query()->where('booking_id', $booking->getKey())->count())->toBe(2);
    Notification::assertSentToTimes($customer, BookingNotification::class, 2);
});

test('booking notification outbox keeps channel successes separate when dispatching another channel fails', function (): void {
    Notification::fake();
    config(['queue.default' => 'sync']);

    $booking = reminderTestBooking('reminder-command-channel-isolation');
    $customer = $booking->customer;

    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:send-booking-reminders')->assertExitCode(0);

    $databaseDelivery = BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('channel', 'database')
        ->firstOrFail();
    $mailDelivery = BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('channel', 'mail')
        ->firstOrFail();

    $databaseDelivery->forceFill([
        'status' => 'sent',
        'sent_at' => now('UTC'),
        'dispatch_token' => null,
    ])->save();

    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('dispatch')
        ->once()
        ->andThrow(new RuntimeException('Queue backend temporarily unavailable.'));
    $this->app->instance(Dispatcher::class, $dispatcher);

    $this->artisan('bookresa:dispatch-booking-notification-outbox')
        ->assertExitCode(1);

    expect($databaseDelivery->fresh()->status)->toBe('sent')
        ->and($mailDelivery->fresh()->status)->toBe('pending')
        ->and($mailDelivery->fresh()->last_error)->toContain('Queue backend temporarily unavailable.')
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->not->toBeNull();

    Notification::assertNothingSent();
});

test('notification channel failure returns only that channel to the outbox retry loop', function (): void {
    Queue::fake();

    $booking = reminderTestBooking('reminder-command-channel-send-failure');
    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:send-booking-reminders')->assertExitCode(0);

    $delivery = BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('channel', 'database')
        ->firstOrFail();
    $token = (string) Str::uuid();

    $delivery->forceFill([
        'status' => 'queued',
        'attempts' => 1,
        'dispatch_token' => $token,
        'dispatched_at' => now('UTC'),
    ])->save();

    $mailDelivery = BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('channel', 'mail')
        ->firstOrFail();
    $mailDelivery->forceFill([
        'status' => 'sent',
        'sent_at' => now('UTC'),
        'dispatch_token' => null,
    ])->save();

    Notification::shouldReceive('sendNow')
        ->once()
        ->andThrow(new RuntimeException('Database notification storage unavailable.'));

    $job = app(DeliverBookingNotification::class, [
        'deliveryId' => (int) $delivery->getKey(),
        'dispatchToken' => $token,
    ]);

    $job->handle(app(CurrentTenant::class));

    expect($delivery->fresh()->status)->toBe('pending')
        ->and($delivery->fresh()->dispatch_token)->toBeNull()
        ->and($delivery->fresh()->last_error)->toContain('Database notification storage unavailable.')
        ->and($delivery->fresh()->available_at->greaterThan(now('UTC')))->toBeTrue()
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->not->toBeNull();

    $retryTime = CarbonImmutable::now('UTC')->addMinutes(3);
    CarbonImmutable::setTestNow($retryTime);
    Carbon::setTestNow($retryTime);

    $this->artisan('bookresa:dispatch-booking-notification-outbox')
        ->assertExitCode(0);

    expect($delivery->fresh()->status)->toBe('queued')
        ->and($delivery->fresh()->attempts)->toBe(2)
        ->and($delivery->fresh()->dispatch_token)->not->toBeNull();

    Queue::assertPushed(DeliverBookingNotification::class, 1);
});

test('stale booking reminder delivery is skipped after the booking time changes', function (): void {
    Notification::fake();

    $booking = reminderTestBooking('reminder-command-stale-booking');
    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:send-booking-reminders')->assertExitCode(0);

    $delivery = BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('channel', 'database')
        ->firstOrFail();

    $token = (string) Str::uuid();
    $delivery->forceFill([
        'status' => 'queued',
        'dispatch_token' => $token,
        'dispatched_at' => now('UTC'),
    ])->save();

    Booking::withoutGlobalScopes()->whereKey($booking->getKey())->update([
        'starts_at' => CarbonImmutable::now('UTC')->addHours(48),
    ]);

    app(DeliverBookingNotification::class, [
        'deliveryId' => (int) $delivery->getKey(),
        'dispatchToken' => $token,
    ])->handle(app(CurrentTenant::class));

    expect($delivery->fresh()->status)->toBe('skipped')
        ->and($delivery->fresh()->last_error)->toContain('no longer eligible')
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->toBeNull();

    Notification::assertNothingSent();
});

test('booking reminder delivery is skipped when queue processing starts after the appointment', function (): void {
    Notification::fake();

    $booking = reminderTestBooking('reminder-command-appointment-already-passed');
    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:send-booking-reminders')->assertExitCode(0);

    $delivery = BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('channel', 'database')
        ->firstOrFail();
    $token = (string) Str::uuid();

    $delivery->forceFill([
        'status' => 'queued',
        'dispatch_token' => $token,
        'dispatched_at' => now('UTC'),
    ])->save();

    $lateProcessingTime = CarbonImmutable::now('UTC')->addHours(25);
    CarbonImmutable::setTestNow($lateProcessingTime);
    Carbon::setTestNow($lateProcessingTime);

    app(DeliverBookingNotification::class, [
        'deliveryId' => (int) $delivery->getKey(),
        'dispatchToken' => $token,
    ])->handle(app(CurrentTenant::class));

    expect($delivery->fresh()->status)->toBe('skipped')
        ->and($delivery->fresh()->last_error)->toContain('no longer eligible')
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->not->toBeNull();

    Notification::assertNothingSent();
});

test('manual retry reopens one failed reminder only when its booking remains eligible', function (): void {
    $booking = reminderTestBooking('reminder-command-manual-retry');
    $delivery = BookingNotificationDelivery::query()->create([
        'tenant_id' => $booking->tenant_id,
        'booking_id' => $booking->getKey(),
        'kind' => 'reminder',
        'channel' => 'database',
        'delivery_key' => hash('sha256', $booking->starts_at->toIso8601String()),
        'status' => 'failed',
        'attempts' => 10,
        'starts_at' => $booking->starts_at,
        'available_at' => now('UTC')->subHour(),
        'dispatched_at' => now('UTC')->subHour(),
        'last_error' => 'Automatic retry limit reached.',
    ]);

    app(CurrentTenant::class)->run($booking->tenant, fn () => $booking->forceFill([
        'reminder_sent_at' => now('UTC')->subHour(),
    ])->save());

    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:retry-booking-notification', [
        'deliveryId' => $delivery->getKey(),
        '--reason' => 'Support confirmed the queue worker recovered.',
    ])->assertExitCode(0);

    expect($delivery->fresh()->status)->toBe('pending')
        ->and($delivery->fresh()->attempts)->toBe(0)
        ->and($delivery->fresh()->dispatch_token)->toBeNull()
        ->and(data_get($delivery->fresh()->metadata, 'manual_retries.0.reason'))->toBe('Support confirmed the queue worker recovered.')
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->toBeNull();
});

test('manual retry of one channel does not reopen another terminally failed channel', function (): void {
    $booking = reminderTestBooking('reminder-command-independent-channel-retry');
    $deliveryKey = hash('sha256', $booking->starts_at->toIso8601String());

    $databaseDelivery = BookingNotificationDelivery::query()->create([
        'tenant_id' => $booking->tenant_id,
        'booking_id' => $booking->getKey(),
        'kind' => 'reminder',
        'channel' => 'database',
        'delivery_key' => $deliveryKey,
        'status' => 'failed',
        'attempts' => 10,
        'starts_at' => $booking->starts_at,
        'available_at' => now('UTC')->subHour(),
        'dispatched_at' => now('UTC')->subHour(),
        'last_error' => 'Database channel exhausted its automatic retries.',
    ]);
    $mailDelivery = BookingNotificationDelivery::query()->create([
        'tenant_id' => $booking->tenant_id,
        'booking_id' => $booking->getKey(),
        'kind' => 'reminder',
        'channel' => 'mail',
        'delivery_key' => $deliveryKey,
        'status' => 'failed',
        'attempts' => 10,
        'starts_at' => $booking->starts_at,
        'available_at' => now('UTC')->subHour(),
        'dispatched_at' => now('UTC')->subHour(),
        'last_error' => 'Mail channel exhausted its automatic retries.',
    ]);

    app(CurrentTenant::class)->run($booking->tenant, fn () => $booking->forceFill([
        'reminder_sent_at' => now('UTC')->subHour(),
    ])->save());
    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:retry-booking-notification', [
        'deliveryId' => $mailDelivery->getKey(),
        '--reason' => 'Support verified the mail transport recovered.',
    ])->assertExitCode(0);

    expect($mailDelivery->fresh()->status)->toBe('pending')
        ->and($mailDelivery->fresh()->attempts)->toBe(0)
        ->and($databaseDelivery->fresh()->status)->toBe('failed')
        ->and($databaseDelivery->fresh()->attempts)->toBe(10);

    $this->artisan('bookresa:send-booking-reminders')->assertExitCode(0);

    expect($mailDelivery->fresh()->status)->toBe('pending')
        ->and($databaseDelivery->fresh()->status)->toBe('failed')
        ->and($databaseDelivery->fresh()->attempts)->toBe(10)
        ->and(BookingNotificationDelivery::query()
            ->where('booking_id', $booking->getKey())
            ->count())->toBe(2);
});

test('manual retry refuses a failed reminder after the booking has been moved', function (): void {
    $booking = reminderTestBooking('reminder-command-manual-retry-stale');
    $delivery = BookingNotificationDelivery::query()->create([
        'tenant_id' => $booking->tenant_id,
        'booking_id' => $booking->getKey(),
        'kind' => 'reminder',
        'channel' => 'database',
        'delivery_key' => hash('sha256', $booking->starts_at->toIso8601String()),
        'status' => 'failed',
        'attempts' => 10,
        'starts_at' => $booking->starts_at,
        'available_at' => now('UTC'),
    ]);

    Booking::withoutGlobalScopes()->whereKey($booking->getKey())->update([
        'starts_at' => CarbonImmutable::now('UTC')->addHours(48),
        'reminder_sent_at' => now('UTC'),
    ]);

    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:retry-booking-notification', [
        'deliveryId' => $delivery->getKey(),
        '--reason' => 'Do not send an obsolete reminder.',
    ])->assertExitCode(1);

    expect($delivery->fresh()->status)->toBe('skipped')
        ->and($delivery->fresh()->last_error)->toContain('no longer eligible')
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->toBeNull();
});

test('manual retry of an old delivery does not release a newly staged appointment reminder claim', function (): void {
    $booking = reminderTestBooking('reminder-command-manual-retry-preserves-new-claim');
    $oldStart = $booking->starts_at;
    $oldDelivery = BookingNotificationDelivery::query()->create([
        'tenant_id' => $booking->tenant_id,
        'booking_id' => $booking->getKey(),
        'kind' => 'reminder',
        'channel' => 'database',
        'delivery_key' => hash('sha256', $oldStart->toIso8601String()),
        'status' => 'failed',
        'attempts' => 10,
        'starts_at' => $oldStart,
        'available_at' => now('UTC')->subHour(),
        'dispatched_at' => now('UTC')->subHour(),
        'last_error' => 'The original reminder failed.',
    ]);

    $newStart = CarbonImmutable::now('UTC')->addHours(48);
    Booking::withoutGlobalScopes()->whereKey($booking->getKey())->update([
        'starts_at' => $newStart,
        'reminder_sent_at' => now('UTC'),
    ]);

    $newDelivery = BookingNotificationDelivery::query()->create([
        'tenant_id' => $booking->tenant_id,
        'booking_id' => $booking->getKey(),
        'kind' => 'reminder',
        'channel' => 'database',
        'delivery_key' => hash('sha256', $newStart->toIso8601String()),
        'status' => 'pending',
        'attempts' => 0,
        'starts_at' => $newStart,
        'available_at' => now('UTC'),
    ]);

    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:retry-booking-notification', [
        'deliveryId' => $oldDelivery->getKey(),
        '--reason' => 'The booking moved and the new reminder is already staged.',
    ])->assertExitCode(1);

    expect($oldDelivery->fresh()->status)->toBe('skipped')
        ->and($newDelivery->fresh()->status)->toBe('pending')
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->not->toBeNull();
});

test('manual retry refuses to send a reminder after the appointment has passed', function (): void {
    $booking = reminderTestBooking('reminder-command-manual-retry-expired');
    $delivery = BookingNotificationDelivery::query()->create([
        'tenant_id' => $booking->tenant_id,
        'booking_id' => $booking->getKey(),
        'kind' => 'reminder',
        'channel' => 'database',
        'delivery_key' => hash('sha256', $booking->starts_at->toIso8601String()),
        'status' => 'failed',
        'attempts' => 10,
        'starts_at' => $booking->starts_at,
        'available_at' => now('UTC')->subHour(),
        'dispatched_at' => now('UTC')->subHour(),
        'last_error' => 'Automatic retry limit reached.',
    ]);

    Booking::withoutGlobalScopes()->whereKey($booking->getKey())->update([
        'reminder_sent_at' => now('UTC')->subHour(),
    ]);

    app(CurrentTenant::class)->clear();

    $lateRetryTime = CarbonImmutable::now('UTC')->addHours(25);
    CarbonImmutable::setTestNow($lateRetryTime);
    Carbon::setTestNow($lateRetryTime);

    $this->artisan('bookresa:retry-booking-notification', [
        'deliveryId' => $delivery->getKey(),
        '--reason' => 'Appointment is already over; keep the old reminder closed.',
    ])->assertExitCode(1);

    expect($delivery->fresh()->status)->toBe('skipped')
        ->and($delivery->fresh()->last_error)->toContain('time has passed')
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->not->toBeNull();
});

test('outbox dispatch retry exhaustion does not automatically reopen the reminder claim', function (): void {
    $booking = reminderTestBooking('reminder-command-outbox-exhausted');
    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:send-booking-reminders')->assertExitCode(0);

    $delivery = BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('channel', 'database')
        ->firstOrFail();
    $delivery->forceFill([
        'status' => 'queued',
        'attempts' => 10,
        'dispatch_token' => (string) Str::uuid(),
        'dispatched_at' => now('UTC')->subMinutes(20),
    ])->save();

    $this->artisan('bookresa:dispatch-booking-notification-outbox')
        ->assertExitCode(1);

    expect($delivery->fresh()->status)->toBe('failed')
        ->and($delivery->fresh()->attempts)->toBe(10)
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->not->toBeNull();

    $this->artisan('bookresa:send-booking-reminders')->assertExitCode(0);

    expect($delivery->fresh()->status)->toBe('failed')
        ->and(BookingNotificationDelivery::query()
            ->where('booking_id', $booking->getKey())
            ->where('channel', 'database')
            ->count())->toBe(1);
});

test('failed reminder job remains terminal until an audited manual retry', function (): void {
    $booking = reminderTestBooking('reminder-command-failure');
    app(CurrentTenant::class)->clear();

    $this->artisan('bookresa:send-booking-reminders')
        ->assertExitCode(0);

    $delivery = BookingNotificationDelivery::query()
        ->where('booking_id', $booking->getKey())
        ->where('channel', 'database')
        ->firstOrFail();

    $token = (string) Str::uuid();
    $delivery->forceFill([
        'status' => 'processing',
        'dispatch_token' => $token,
        'attempts' => 10,
    ])->save();

    $job = app(DeliverBookingNotification::class, [
        'deliveryId' => (int) $delivery->getKey(),
        'dispatchToken' => $token,
    ]);

    $job->failed(new RuntimeException('Queue is temporarily unavailable.'));

    expect($delivery->fresh()->status)->toBe('failed')
        ->and($delivery->fresh()->last_error)->toContain('Queue is temporarily unavailable.')
        ->and(Booking::withoutGlobalScopes()->findOrFail($booking->getKey())->reminder_sent_at)->not->toBeNull();

    // A later reminder scan must not silently reopen a terminal failure.
    $this->artisan('bookresa:send-booking-reminders')
        ->assertExitCode(0);

    expect($delivery->fresh()->status)->toBe('failed')
        ->and($delivery->fresh()->attempts)->toBe(10)
        ->and(BookingNotificationDelivery::query()
            ->where('booking_id', $booking->getKey())
            ->where('channel', 'database')
            ->count())->toBe(1);
});
