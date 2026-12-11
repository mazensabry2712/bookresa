# Booking Notification Outbox — Operations Runbook

**Scope:** booking reminders delivered through the \`database\` and \`mail\` channels.  
**Queue lane:** \`bookresa-live\`.  
**Storage:** \`booking_notification_deliveries\` (durable per-channel outbox).

## Delivery model

1. \`bookresa:send-booking-reminders\` finds confirmed bookings due within the configured window. A rescheduled booking is eligible only when its status history contains a previous \`confirmed\` transition.
2. The command atomically claims the booking by setting \`bookings.reminder_sent_at\`, then creates one outbox row per supported channel. The unique key is booking + kind + channel + the SHA-256 key of the booking start time.
3. \`bookresa:dispatch-booking-notification-outbox\` claims eligible rows with a random dispatch token and dispatches \`DeliverBookingNotification\` to \`bookresa-live\`.
4. The job reloads the booking in its tenant context and rechecks the current booking status, unchanged start time and that the appointment is still in the future before sending. Delayed jobs for past appointments are marked \`skipped\`. If the booking was moved, the stale delivery is skipped and the old reminder claim is released only when no delivery for the new start time has already been staged.
5. Each channel has an independent row and retry state. A failed mail channel does not requeue a successful database channel, and a failed database channel is not reopened when mail is manually retried.
6. The queue job performs one delivery attempt. A channel/provider exception is reported and the row returns to `pending`; the durable Outbox Dispatcher is the sole retry loop and issues a fresh dispatch token on the next eligible pass. This avoids retrying a stale Laravel queue payload after its token has been cleared. After ten outbox dispatch attempts, the row becomes `failed` and the booking reminder claim remains held. The hourly reminder scan must not reopen an existing terminally failed channel row, even when its sibling is manually retried. Only the audited `bookresa:retry-booking-notification` operation reopens the selected delivery ID after checking that the appointment has not passed.

The outbox is **at-least-once**, not an exactly-once guarantee for external mail delivery. A process can stop after a remote mail provider accepts a message but before the local row is marked sent. Such a message may be retried after its lease expires. Provider-side idempotency is not available for ordinary SMTP delivery.

## Queue isolation

New booking reminder jobs are sent only to \`bookresa-live\`. Do not add \`default\` to this worker's queue list and do not retry the historic \`default\` queue backlog as part of this rollout. Those older jobs may be unrelated or stale and must be classified separately.

When \`QUEUE_CONNECTION\` is \`database\` or \`redis\`, run a worker for the new lane. A Hostinger Cron example, using the production PHP binary and project root, is:

\`\`\`cron
* * * * * cd ~/domains/bookresa.com/public_html && /opt/alt/php84/usr/bin/php artisan queue:work --queue=bookresa-live --stop-when-empty --max-time=50 --timeout=45 --tries=1 --sleep=1 >/dev/null 2>&1
\`\`\`

The \`--max-time=50\` limit is intended to let the worker exit before the next one-minute cron tick. Use the application's configured default queue connection. If the configured queue driver is \`sync\`, jobs execute inline and a separate worker is not needed.

The Laravel scheduler must also be invoked every minute. A typical Hostinger Cron entry is:

\`\`\`cron
* * * * * cd ~/domains/bookresa.com/public_html && /opt/alt/php84/usr/bin/php artisan schedule:run >/dev/null 2>&1
\`\`\`

The application schedule stages reminders hourly and dispatches the outbox every minute. Confirm both cron entries are enabled in Hostinger after deployment; they are not activated by a code commit.

## Operator commands

Preview eligible outbox rows without dispatching:

\`\`\`bash
php artisan bookresa:dispatch-booking-notification-outbox --dry-run
\`\`\`

Dispatch up to 200 rows (the scheduled default):

\`\`\`bash
php artisan bookresa:dispatch-booking-notification-outbox --limit=200
\`\`\`

Review Laravel failed jobs without retrying them indiscriminately:

\`\`\`bash
php artisan queue:failed
\`\`\`

Inspect delivery status counts:

\`\`\`sql
SELECT status, channel, COUNT(*) AS deliveries,
       MIN(available_at) AS oldest_available_at
FROM booking_notification_deliveries
GROUP BY status, channel
ORDER BY status, channel;
\`\`\`

Inspect the latest failed deliveries before taking action:

\`\`\`sql
SELECT id, tenant_id, booking_id, kind, channel, attempts,
       starts_at, available_at, last_error, updated_at
FROM booking_notification_deliveries
WHERE status = 'failed'
ORDER BY updated_at DESC, id DESC
LIMIT 100;
\`\`\`

A manual retry requires a specific delivery ID and an incident note:

\`\`\`bash
php artisan bookresa:retry-booking-notification 123 --reason="Mail transport recovered; provider logs checked."
\`\`\`

The command accepts only \`failed\` reminder deliveries on supported channels. It locks the outbox row and booking, then rechecks the unchanged start time, that the appointment is still in the future and current eligibility. A passed appointment is marked \`skipped\` without reopening the claim. If the appointment moved, the old delivery is marked \`skipped\`; the old claim is released only if no outbox row for the new start time already exists. This preserves a newer reminder claim during concurrent operations. Successful manual retries are audit logged.

## Deployment gate

The outbox migration is \`2026_12_10_000001_create_booking_notification_deliveries_table.php\`. Before applying it to production:

1. Take and verify a current database backup.
2. Record \`php artisan migrate:status\` and compare it with the release's pending migrations.
3. Confirm there is no partial DDL for \`booking_notification_deliveries\`.
4. Apply the migration only in the approved deployment window.
5. Confirm the migration is \`Ran\`, confirm both cron entries, and use \`--dry-run\` before allowing the dispatcher to send.
6. Confirm the worker listens to \`bookresa-live\` only.

Do not execute \`migrate --force\`, retry the legacy \`default\` backlog, or change production Cron settings as part of this source-code change without a separately approved production operation.

## Recovery boundary

This runbook does not certify a database/file restore. A restore must be rehearsed against an isolated target, with the database and private storage restored to the same backup point and the application booted against that isolated copy. Do not test restore by overwriting the live database or live \`storage\` directory.
