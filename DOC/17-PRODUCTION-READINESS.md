# BookResa — Production Readiness Runbook

**Snapshot date:** 2026-11-30  
**Reviewed source commit:** 09060f8497da787c770a53400e28c76e57a3ba8e

This file is the production release gate. A green repository build does not prove a production deployment, migration, payment, backup or infrastructure setting.

## Latest verified CI gate

GitHub Actions [run 46516127124](https://github.com/mazensabry2712/bookresa/actions/runs/46516127124) completed successfully on commit 09060f8497da787c770a53400e28c76e57a3ba8e on 2026-11-30:

- **445 passed**
- **1 skipped**
- **2,156 assertions**
- PHPStan static analysis passed.
- PHP syntax scan passed.
- Changed-file Pint check passed.
- npm audit with high-severity threshold passed.
- Vite production build passed.

The workflow uses PHP 8.4 and Node 24. Pint is run against changed PHP files for the commit; this is not a whole-repository formatting certification.

**What this proves:** the checked-in commit passed the configured automated CI workflow.

**What this does not prove:** production is running this SHA; any migration has run on the live database; Redis, OPcache, queues or scheduler are healthy; a real Kashier payment/refund succeeded; or backups can be restored.

## Current source-code status

- Monthly booking allocation is per workspace/calendar month and is assigned on a booking's first transition to confirmed. The allocation stores timezone, ordinal, allowance, enabled flag, rate and booking amount/currency snapshot.
- Default policy values in code: 1,000 free qualifying bookings per workspace/month and 10% commission rate. The commission feature has an independent enable switch and is off by default.
- Cash and online bookings participate in the booking-count allocation. Online payment/refund attempts reconcile against the same booking allocation without exceeding its commission snapshot.
- Workspace cash collections/refunds use booking_cash_movements. Cash commission due is based on net cash retained. Platform Finance records manual cash commission remittances/refunds in booking_commission_remittances.
- Workspace payout reservation and cash commission remittance are separate ledgers. Neither executes a bank/provider transfer.
- Self-service TOTP 2FA for platform administrators is implemented. It requires recent password confirmation for management and is not mandatory for every admin. Passkeys are disabled.

These are repository-level facts, not deployment confirmation. Treat production schema as unknown until deployed SHA and database migration state are inspected.

## Production environment requirements

Use PHP 8.4 for both CLI and web runtime. On shared hosting with multiple PHP installations, locate and verify the exact PHP binary before running Composer or Artisan:

    /path/to/php84 -v
    /path/to/php84 artisan --version

Set and verify at least:

    APP_ENV=production
    APP_DEBUG=false
    APP_URL=https://your-domain.example
    SESSION_SECURE_COOKIE=true
    SESSION_HTTP_ONLY=true
    SESSION_SAME_SITE=lax

Select cache/queue drivers only after confirming host support. Redis is recommended when supported, but the values are not a claim that Redis is configured. Keep cache, queue and lock infrastructure private and authenticated. Use the host-supported driver if Redis is unavailable. Never commit real secrets. Protect APP_KEY, database credentials and encrypted platform payment settings.

## Preflight — mandatory before deployment

1. Record the deployed commit SHA and working-tree status.
2. Confirm document root, PHP-FPM/web PHP and PHP 8.4 CLI binary.
3. Confirm MySQL version, database name, required extensions and storage permissions.
4. Review the full release diff and every pending migration. Identify destructive changes, locks, backfills and compatibility impact.
5. Make a database backup and verify the archive/file is readable. Include uploads and application-specific persistent files in the backup plan.
6. Store a recoverable copy away from the application document root and preferably off-server.
7. Confirm APP_KEY continuity and payment integration configuration without printing secrets.
8. Confirm webhook URL, HTTPS, mail transport, queue driver, scheduler and log access.
9. Define rollback and recovery steps before migration. Do not assume every migration can be safely rolled back after new writes.
10. Do not run general seeders on production.

A green CI run is necessary but does not replace this gate.

## Release sequence

Use the reviewed deployment method for the actual host. Typical application commands:

    composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
    npm ci
    npm run build

    # Only after backup + migration review + approval:
    php artisan migrate --force

    php artisan storage:link
    php artisan optimize:clear
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
    php artisan optimize

Use the explicitly verified PHP 8.4 CLI binary in place of php if the default shell binary is different. If the host does not build Node assets, build in the release environment and deploy the output while preserving host-specific files such as .htaccess.

Do not run migrations simply because a new commit is available. Confirm the deployed code and the schema transition are compatible.

## Queues and scheduler

Run queue workers under the host's supervisor/process manager and restart workers after deployment:

    php artisan queue:work --sleep=1 --tries=3 --timeout=120

Run Laravel Scheduler every minute:

    php artisan schedule:run

Verify actual execution timestamps and inspect logs/failed jobs. The code defines an hourly bookresa:expire-pending-booking-payments task with overlap protection; a configured schedule alone is not evidence that it ran successfully.

## Cache and OPcache

Redis is recommended for shared cache/queue/locks when supported by the selected host. Do not claim it is active without checking the runtime.

Verify OPcache through the web runtime, not only CLI. If timestamp validation is disabled, restart PHP-FPM or the app runtime after every deployment. Tune memory and accelerated-file limits using actual metrics.

## Backups and restore drill

Back up the database and persistent files before risky releases. Example logical MySQL backup:

    mysqldump --single-transaction --routines --triggers --events
      -h "$DB_HOST" -P "$DB_PORT"
      -u "$DB_USERNAME" -p "$DB_DATABASE"
      > "bookresa-YYYYMMDD-HHMMSS.sql"

Restore to a separate staging database, not over production. Validate authentication, tenant resolution, bookings, payments, subscription records, cash movements, commissions and notifications. Record the restore result/date and clean up the temporary database after verification.

**Current status:** a production backup/restore drill has not been evidenced by the CI run. Keep this gate open until it is performed.

## Payment release gate

Before enabling real customer charges:

- Complete a real Kashier sandbox checkout and verify signed merchant return.
- Verify signed webhook delivery, the HTTP acknowledgement contract, duplicate delivery and operation/status mapping.
- Confirm merchant, provider order reference, transaction, amount and currency match the saved session/payment.
- Verify booking and subscription payment synchronization independently.
- Test partial/full refund and repeat notifications with actual provider payloads.
- Confirm live merchant methods and account permissions with the provider.
- Verify the production webhook URL, HTTPS and logs.
- Obtain provider and legal/commercial approval for the centralized funds flow across independent businesses.

The online public booking path charges the full service-price snapshot. Deposit checkout is not implemented. Do not present the cash ledger or manual payout/remittance records as automated settlement.

## Booking commission and cash ledger release gate

The code includes monthly per-workspace booking allocation, online commission reconciliation and a separate cash ledger. The monthly commission switch defaults off. Before enabling it or using it to collect real funds:

- inspect the actual production deployed SHA and migration table;
- review and apply new migrations only after backup;
- test allocation, cash collection/refund and remittance on a production-like MySQL database;
- verify per-currency balances and reconciliation;
- approve the provider/funds model and contractual/legal role;
- test reversals/refunds after external remittance/payout;
- verify an auditable monthly statement/reconciliation process.

The cash ledger records manual receipts and transfers; it is not double-entry accounting and does not send money.

## Security release gate

- HTTPS and secure cookie behavior verified.
- APP_DEBUG=false; secrets excluded from Git and logs.
- Password reset/email verification flows tested.
- Platform Admin permissions checked, including unmapped-route denial.
- TOTP setup/login/recovery tested for platform administrators; global mandatory 2FA remains a separate policy decision.
- File uploads and storage access tested.
- Rate limits, error handling and audit logs reviewed.
- Backups and access to logs/failed jobs verified.

## Post-deployment smoke test

1. Confirm the deployed SHA and expected release directory.
2. Check home, login, password confirmation and workspace resolution.
3. Verify a workspace member cannot access another workspace's IDs/routes.
4. Create a test booking on staging/sandbox and inspect status/history.
5. Confirm queue notifications and scheduler execution.
6. Run a sandbox payment/refund through the real provider test account.
7. Inspect Laravel, web server, PHP and provider webhook logs.
8. Confirm database backup and monitoring timestamps.

Do not mark an item complete because a config file, route or migration exists. Record evidence from the actual deployed environment.
