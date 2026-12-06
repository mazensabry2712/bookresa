# BookResa — Production Readiness Runbook

**Snapshot date:** 2026-12-06  
**Latest reviewed application-code baseline:** `93ae1d03ea4fef213b5f4c3895be09d9ca5f751f`  \n**Latest verified production application commit:** `222762a002aa5902254d2c9a99eeb76b36a50f3c`  
**Production evidence last checked:** 2026-12-06

This file is the production release gate. A green repository build does not prove a production deployment, migration, payment, backup or infrastructure setting.

## Latest verified CI gate

GitHub Actions [run 47711965123](https://github.com/mazensabry2712/bookresa/actions/runs/47711965123) completed successfully on source commit `93ae1d03ea4fef213b5f4c3895be09d9ca5f751f` on 2026-12-06:

- **657 passed**
- **1 skipped**
- **3,683 assertions**
- PHPStan static analysis passed.
- Full PHP syntax scan passed.
- Changed-file Pint check passed.
- npm audit with high-severity threshold passed with **0 vulnerabilities**.
- Vite production build passed and the build artifact was uploaded.

This CI run verifies the Super Admin module catalog implementation and entitlement static-analysis fixes in the source tree. It does not prove that the changes are deployed to Hostinger or that production admin screens have passed authenticated browser QA.

**Source and production are intentionally separate:** GitHub `main` is at `93ae1d03ea4fef213b5f4c3895be09d9ca5f751f`; the latest verified Production application commit is still `222762a002aa5902254d2c9a99eeb76b36a50f3c`. The Super Admin catalog enhancements are not yet live on `bookresa.com`.

## Verified production deployment checkpoint — 2026-12-06

The following state was verified from the Hostinger SSH command output supplied for the 2026-12-06 release:

- Application URL: [https://bookresa.com/](https://bookresa.com/)
- Deployed application commit at release time: `222762a002aa5902254d2c9a99eeb76b36a50f3c` (`Add modular workspace entitlements`).
- GitHub `main`, `origin/main`, and production `HEAD` all pointed to this release commit during deployment.
- Hostinger checkout was detached at the release commit; the Git working tree was clean after deployment.
- CLI: PHP 8.4.28; Laravel Framework 13.32.0.
- Pre-migration target status: Pending.
- Database backup: `bookresa_before_modular_entitlements_20261206_214843.sql.gz`, 46 KB, stored outside the web root. SHA-256: `3b2805ff80bb8ba875cb17ff953ce76782e7b31af984a759f9744e7be2b28309`. The archive passed `sha256sum -c` and `gzip -t`; this is archive-integrity evidence, **not** a restore-drill result.
- Migration dry run reviewed the SQL for `2026_12_06_212442_create_modular_entitlement_tables`.
- Target migration completed successfully in approximately 820 ms and was recorded as `Ran`, batch 12.
- Verified tables: `module_prices`, `module_business_types`, `tenant_module_entitlements`.
- Verified columns: `modules.pricing_mode`, `modules.business_type_restricted`.
- Laravel maintenance mode was cleared successfully.
- Final homepage check: HTTP 200.

This checkpoint verifies the application release and entitlement schema migration only. It does not verify the module marketplace, paid add-on checkout, actual Kashier sandbox transactions, mail, queue/scheduler, restore procedure or finance operations.

A later documentation-only commit may advance GitHub `main` without changing this deployed application-code baseline. Inspect changed files and the deployed SHA before the next application deployment.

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

    mysqldump --single-transaction --routines --triggers --events -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p "$DB_DATABASE" > "bookresa-YYYYMMDD-HHMMSS.sql"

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


## Modular entitlement production boundary — 2026-12-06

**Verified deployed:** the entitlement schema migration and code-level access foundation described in DOC/23.

**Not production-enabled as a commercial product:** no Super Admin add-on price editor, per-business-type catalog editor, workspace store, paid module checkout, Kashier webhook-to-entitlement activation, renewal/dunning/refund/cancellation scheduler or add-on financial reporting exists at this baseline.

Do not advertise paid modules as purchasable, change catalog modes to Paid, or manually create PaidAddon entitlement records until the purchase verification, support, refund and renewal lifecycle are implemented and tested.

The production database backup archive was integrity-checked before the migration, but no restore to a separate database has been evidenced. Keep the restore-drill gate open.


## Super Admin module catalog release gate — 2026-12-06

The source implementation adds catalog metadata, non-paid pricing modes, business-type restrictions/mappings, versioned price creation/deactivation, validation and audit logging. It requires no new database migration beyond the entitlement schema migration already applied in batch 12.

Before promoting source commit `93ae1d03ea4fef213b5f4c3895be09d9ca5f751f`:
1. Confirm Hostinger is at the expected source commit and has a clean working tree; inspect the detached-HEAD deployment setup before pulling.
2. Confirm no unexpected migration is pending; do not run a migration merely because this release includes code.
3. Back up the production database according to the release procedure, even when no schema change is expected.
4. Deploy with the normal maintenance/cache procedure and a guaranteed maintenance-mode recovery path.
5. Verify the Super Admin `/admin/modules` screen with a platform admin account in Arabic and English, and verify forbidden access for a normal user.
6. Smoke-test module settings save, business-type mapping, add/deactivate price history, audit records and existing plan-based module access.
7. Verify `https://bookresa.com/` and authenticated admin routes return expected responses, then record the deployed SHA.

Paid mode must remain locked and no module add-on sales may be enabled until the server-verified purchase/webhook lifecycle and its refund/renewal rules are complete.

## Scheduled module entitlement expiry release gate — 2026-12-07

Source commit \`b56e0d7d2633e03a6c1e8387d327843f03316c0d\` adds the \`modules:expire-entitlements\` command and an hourly Laravel schedule with overlap protection. The command processes tenants in their normal current-tenant context, locks and rechecks each due entitlement before changing \`active\` to \`expired\`, stores expiry metadata and writes an audit event.

GitHub Actions [run 47716413964](https://github.com/mazensabry2712/bookresa/actions/runs/47716413964) passed: **663 passed, 1 skipped, 3,740 assertions**. PHPStan, PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities) and Vite production build also passed.

This source slice adds **no database migration**. It is on GitHub \`main\` and is **not production-deployed**; the recorded production application SHA remains \`222762a002aa5902254d2c9a99eeb76b36a50f3c\`.

Before promotion:
1. Confirm the production checkout/branch, deployed SHA and clean/dirty state; preserve existing server-side changes.
2. Back up the production database and verify the archive even though this release adds no migration.
3. Confirm there are no unrelated pending migrations.
4. Deploy the code and ensure the host invokes Laravel Scheduler every minute using \`php artisan schedule:run\`.
5. Verify \`php artisan schedule:list\` includes \`modules:expire-entitlements\` on the hourly cadence.
6. On a controlled test/staging workspace, create a time-limited grant, run \`php artisan modules:expire-entitlements\` after its end time, and verify status \`expired\`, expiry metadata, and the \`module.entitlement_expired\` audit event.
7. Verify future, unbounded and already-revoked entitlements remain unchanged, and confirm home/admin HTTP responses plus deployed SHA.

The command updates persisted lifecycle status and audit history. Access control continues to enforce \`ends_at\` directly, so an overdue entitlement is denied even before the next scheduled run. Paid module checkout and renewal/refund workflows remain separate and are not enabled by this change.
