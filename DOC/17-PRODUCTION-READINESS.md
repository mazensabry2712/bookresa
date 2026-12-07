# BookResa — Production Readiness Runbook

**Snapshot date:** 2026-12-07
**Latest reviewed application-code baseline:** `4d59fe85dd0840e0473462cdc2bc0fa3235255f5`  
**Latest verified production application commit:** `222762a002aa5902254d2c9a99eeb76b36a50f3c`  
**Production evidence last checked:** 2026-12-06

This file is the production release gate. A green repository build does not prove a production deployment, migration, payment, backup or infrastructure setting.

## Latest production verification checkpoint — 2026-12-07

This section supersedes the older modular release-gate statements later in this document wherever they conflict with the evidence below.

- **Production checkout:** `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9`, detached HEAD, clean working tree, matching `origin/main`. The deployed application-code baseline is `d0d7ebcf7ba46f00c3cc916192db48c00c910618`; the deployed head is a documentation-only descendant.
- **Runtime:** Laravel `13.32.0`, PHP `8.4.28`, production environment, Debug OFF, maintenance mode OFF, URL `bookresa.com`.
- **Database:** entitlement migration `2026_12_06_212442_create_modular_entitlement_tables` Ran in batch 12. Purchase migration `2026_12_07_000001_create_module_purchases_table` Ran in batch 13. The `module_purchases` table and all 18 columns were verified.
- **Pre-migration backup:** `~/backups/bookresa-pre-module-purchases-20261207T012354Z.sql.gz`, 82 KB, outside `public_html`; 74 table definitions and 40 INSERT statements; gzip integrity, dump completion marker and SHA-256 verification passed. A restore drill remains outstanding.
- **Routes:** 12 routes were returned by `route:list --path=modules`. The Workspace purchase route has `auth`, `verified`, `tenant`, `demo.readonly`, `permission:subscription.manage` and `throttle:5,1`; admin catalog routes have `platform` middleware.
- **Scheduler:** Laravel lists `modules:expire-entitlements` hourly. Manual `schedule:run` invocation succeeded but found no due command at that moment. No matching user-crontab entry was found; hPanel Cron Jobs have not been inspected. Automatic scheduler execution is **unverified**.
- **Commercial boundary:** no real Kashier sandbox end-to-end transaction/refund has been verified. Actual production module modes, price rows and business-type mapping policy have not been audited/approved. Do not announce or enable live add-on sales until sandbox, pricing, refund/chargeback and commercial release gates pass.

## Latest verified CI gate

GitHub Actions [run 47848151771](https://github.com/mazensabry2712/bookresa/actions/runs/47848151771) completed successfully on documentation commit `eab8ba82aec05733e30b3c17659adf04e1b2d656` on 2026-12-07. The application-code baseline tested is `4d59fe85dd0840e0473462cdc2bc0fa3235255f5`:

- **702 passed**
- **1 skipped**
- **4,019 assertions**
- PHPStan static analysis passed.
- Full PHP syntax scan passed.
- Changed-file Pint check passed.
- npm audit passed with **0 vulnerabilities**.
- Vite production build passed and the build artifact was uploaded.

This CI run verifies the current Feature Catalog, workspace selections, consolidated invoice/payment lifecycle, Admin Grant renewal override, Demo provisioning and legacy route retirement in the source tree. It does not prove production deployment, migration application, real Kashier sandbox processing, scheduler execution or authenticated production browser QA.

**Source and production are intentionally separate:** reviewed application-code baseline is `d0d7ebcf7ba46f00c3cc916192db48c00c910618`; the latest signed-return test verification is `7e078be18d2af73839d06125995572e49b1bc045`; GitHub `main` includes that test-verification commit plus subsequent documentation-only updates. The latest verified Production application commit remains `222762a002aa5902254d2c9a99eeb76b36a50f3c`. Paid checkout and its purchase migration are not live on `bookresa.com`.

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


## Current workspace Feature Billing release gate — 2026-12-07

**Current GitHub main source:** application-code baseline `4d59fe85dd0840e0473462cdc2bc0fa3235255f5`; latest documentation-only main commit `eab8ba82aec05733e30b3c17659adf04e1b2d656`. CI run [47848151771](https://github.com/mazensabry2712/bookresa/actions/runs/47848151771) passed with **702 passed, 1 skipped and 4,019 assertions**. PHPStan, full PHP syntax, Pint, npm audit and Vite production build passed.

**Production status:** the verified Hostinger application release remains `222762a002aa5902254d2c9a99eeb76b36a50f3c` (see the production checkpoint above). The current Feature Catalog and consolidated invoice application changes are not confirmed as deployed. Migration `2026_12_07_120000_create_workspace_feature_billing_tables.php` is a new pending production migration; do not run it until this release gate is reviewed and approved.

### New schema and data impact

The migration creates:
- `workspace_feature_billing_accounts` — one billing account per tenant;
- `workspace_feature_selections` — individual feature selections with immutable price snapshots and cancellation/renewal dates;
- `workspace_feature_invoices` — one consolidated invoice per workspace billing account and cycle;
- `workspace_feature_invoice_lines` — immutable per-feature lines on each invoice.

It does not drop or destructively alter historical Plan, Subscription, ModulePurchase or Payment records. Those tables and payable contexts are intentionally retained. The old customer-facing plan mutation and standalone ModulePurchase checkout routes redirect to Features & Billing; signed returns/webhooks still synchronize payments already initiated against a legacy payable.

### Mandatory pre-release steps

1. Read-only inspect Hostinger checkout branch/HEAD/remotes/worktree. Preserve detached-HEAD and server-side changes; never reset or overwrite them.
2. Create a fresh database backup outside the web root and verify SHA-256 plus gzip integrity. Record file size and checksum. Restore it to a separate staging database before closing the restore-drill gate.
3. Review the exact diff and SQL for `2026_12_07_120000_create_workspace_feature_billing_tables.php`. Confirm only the expected feature-billing migration is pending; inspect foreign keys, indexes and unique keys.
4. Confirm deployed application source includes the new models/services/controllers/commands before applying the migration. Do not expose Feature Billing routes against a database missing these tables.
5. Deploy through the approved Hostinger release procedure, with an explicit maintenance-mode recovery step. Never use force reset or unreviewed branch switching.
6. Run the migration only after backup and release approval. Confirm all four tables, expected indexes/unique keys and the migration batch with read-only SQL checks.
7. Smoke-test Arabic and English Feature Catalog, free activation, paid selection, Admin Grant, Demo read-only behavior, invoice history and invoice checkout against test/sandbox credentials.
8. Verify invoice settlement via both signed Kashier webhook and signed return, including merchant/order/amount/currency validation, duplicate notification, late settlement, decline and refund. A redirect alone must never activate a feature.
9. Verify the Scheduler in `schedule:list` and confirm Hostinger/hPanel runs `php artisan schedule:run` every minute. The new commands are:
   - `bookresa:generate-workspace-feature-invoices` — hourly at minute 25; also marks overdue feature invoices.
   - `bookresa:finalize-workspace-feature-cancellations` — hourly at minute 35.
10. Verify actual command execution in logs/last-run timestamps. A scheduled command in source is not proof that Hostinger executed it.
11. Reconcile invoice totals, lines, payments and entitlements; verify one currency and one billing period per workspace account and no duplicate invoice per cycle.
12. Record deployed SHA, migration batch, backup checksum, restore-drill evidence, sandbox results, scheduler evidence and smoke-test outcomes in this runbook.

### Commercial and finance restrictions

- The 14-day trial remains free; the first consolidated invoice must not be issued before the trial boundary.
- New customer purchases use WorkspaceFeatureSelection + WorkspaceFeatureInvoice. The standalone ModulePurchase path is historical only.
- Invoice generation is scheduled, but off-session automatic card charging is not implemented; the Workspace Owner initiates hosted checkout for an Open invoice.
- Admin Grants provide free access and stop future paid renewal for the same feature. Existing open invoices/current paid periods are preserved and must not be deleted or silently rewritten.
- Tax calculation and legal invoice numbering/PDF requirements, grace/dunning, partial refunds, chargebacks and cross-source revenue reporting remain open release decisions.
- Do not enable real-money paid feature sales until backup/restore, migration, production scheduler, Kashier sandbox and legal/commercial approval gates are evidenced.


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


## Modular entitlement production boundary — updated 2026-12-07

**Verified deployed:** the entitlement foundation schema and code-level access foundation in release `222762a002aa5902254d2c9a99eeb76b36a50f3c`. Migration `2026_12_06_212442_create_modular_entitlement_tables` is recorded as Ran in batch 12.

**Implemented in GitHub source, not yet production-deployed:** current Super Admin catalog controls, Free/Paid Workspace catalog, per-workspace Admin Grants, scheduled expiry, and paid module checkout/payment fulfillment. The paid flow now includes a `ModulePurchase` payable, immutable amount/term snapshot, server-verified Kashier webhook/return synchronization, idempotent entitlement activation, one-time term extension, and full-refund revocation.

**New production migration pending:** `2026_12_07_000001_create_module_purchases_table`. It has not been run on Hostinger. The database currently must not be assumed to contain `module_purchases`.

Do not enable live module sales yet. The actual prices/business-type catalog policy is not seeded, real Kashier sandbox E2E evidence is outstanding, and cross-source purchase history/add-on financial reports plus partial-refund/chargeback operations need further work. Current add-ons are fixed-term one-time payments with `auto_renew=false`.

The previous deployment preflight stopped at the branch check because Hostinger did not report branch `main`. The script exited before fetch/pull, maintenance mode, migration or cache operations. Production was not changed by that attempt. Inspect the actual Hostinger branch/HEAD/worktree before planning the next deployment; do not reset or overwrite detached-HEAD/server changes.

The production database backup archive was integrity-checked before the earlier entitlement migration, but no restore to a separate database has been evidenced. Create a fresh backup and keep the restore-drill gate open before running the new purchase migration.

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

This was the release gate at the time of the initial catalog-only source change. The current source now includes server-verified one-time paid checkout, webhook/return fulfillment and full-refund revocation. Production must still keep Paid add-on sales disabled until the new purchase migration is deployed, the real Kashier sandbox matrix passes, actual pricing/business-type policy is approved, and remaining refund/chargeback/reporting operations are signed off.

## Scheduled module entitlement expiry release gate — 2026-12-07

The scheduled \`modules:expire-entitlements\` command is included in current source baseline \`d0d7ebcf7ba46f00c3cc916192db48c00c910618\`. It processes tenants in current-tenant context, locks and rechecks due entitlement rows before changing \`active\` to \`expired\`, records expiry metadata and writes an audit event. It is scheduled hourly with overlap protection.

The latest CI run [47725519952](https://github.com/mazensabry2712/bookresa/actions/runs/47725519952) passed with **674 passed, 1 skipped, 3,826 assertions**. Production execution of the updated command has not yet been verified; the new source remains undeployed.

## Historical ModulePurchase release record — superseded for new customer purchases

The legacy `module_purchases` schema and `ModulePurchase` payment synchronization were previously released and verified as historical production work. The table is retained because records and payments initiated under that flow must remain auditable and reconcilable.

The standalone purchase route no longer starts new purchases. New customer paid feature selections use `WorkspaceFeatureSelection` and the consolidated `WorkspaceFeatureInvoice` payable. The old signed Kashier webhook/return path remains able to settle a legacy ModulePurchase payment already initiated before route retirement.

Do not treat the old one-time fixed-term ModulePurchase lifecycle as the current customer billing model. See DOC/23 and the current Feature Billing release gate above.
