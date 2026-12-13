# BookResa — Production Readiness Runbook

## Main-source industry registry update — not deployed (2026-12-12)

GitHub `main` now contains application source commit `56fa58d6b167093287971bd9778c6a677f0b8649`, which expands `BusinessTypeSeeder` to 18 business-type entries. Its CI run [49031131591](https://github.com/mazensabry2712/bookresa/actions/runs/49031131591) passed with **861 passed, 1 skipped, 5,398 assertions**; PHPStan, syntax, changed-file Pint, npm audit and Vite build passed. This is source/CI evidence only. The latest verified Hostinger checkout remains `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, which predates this change. Do not claim the six new entries are present in production, and do not run `BusinessTypeSeeder` there without a read-only audit and approved rollout. No production migration or seeder was run for this source change. See DOC/36.

## Inventory workspace refactor on main — not deployed (2026-12-12)

The latest inventory page-separation source is included in application commit `68e7aa389fc9a5d905d0f41a22cff337b807d186`. GitHub Actions [49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791) passed: **861 passed, 1 skipped, 5,408 assertions**; PHPStan, PHP syntax, changed-file Pint, npm audit (0 vulnerabilities), Vite build and artifact upload passed. The refactor adds independent Inventory pages and route/permission gates while reusing the existing inventory schema and stock movement action. It requires **no database migration**.

This source change has not been deployed. The latest verified Hostinger checkout remains `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`. Do not treat the new pages as live on production until a separate deployment is approved. No production inventory records, balances or movement history were changed. See DOC/37.

## Latest production release checkpoint — 2026-12-12

- **Deployed branch / commit:** `main` / `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` (`0a1fb9f`). Production checkout was verified clean and exactly matched `origin/main` at deployment.
- **CI:** [run 48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) completed successfully on this exact application commit: **858 passed, 1 skipped, 5,340 assertions**. PHPStan, PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities), Vite production build and artifact upload all passed.
- **Production runtime:** Hostinger, PHP CLI 8.4.28, MariaDB 12.3.4; application root `~/domains/bookresa.com/public_html`.
- **Database migrations:** nine pending migrations completed successfully; production migration-history row count moved from 92 to **101**. See DOC/33 for the exact migration names and preserved legacy-history note.
- **Post-migration schema:** industry pricing, trial-rule, catalog-version/publication-history and global-pricing-version/publication-history tables were present; the sales-commission ledger repair migration completed.
- **Preserved data:** pre/post deployment spot checks showed users **14**, tenants **7**, bookings **14**. No production seeding or reset was performed.
- **Release operations:** maintenance mode was exited; `optimize:clear`, `config:cache` and `view:cache` completed; a queue restart signal was sent.
- **HTTP smoke:** `https://bookresa.com/` returned **HTTP 200** after deployment.

**Evidence boundary:** this proves the stated commit, CI run, migration execution, schema checks, data spot checks and homepage response only. It does **not** prove authenticated workspace E2E, new booking, real Kashier payment/refund, catalog publication with approved prices, WhatsApp activation, worker/scheduler cadence or database/file restore.

**Pre-deploy database backup:** `~/backups/bookresa/bookresa-pre-deploy-20261212-040749.sql.gz` (65 KB); `gzip -t` passed; SHA-256 `250ba03554f4041d8cf74633e340358fe59507894be06b674a8f43058f863ef8`. It has not yet passed a restore drill.

## Operations still requiring fresh verification

- The 16 legacy `default` queue jobs were last observed on 2026-12-08. No post-deployment queue count/disposition is claimed. Inspect read-only and classify each job before any targeted retry; never start an unrestricted default-queue worker or run `queue:retry all`.
- hPanel Cron/worker cadence was previously observed with gaps. No new scheduler execution proof was collected during the 2026-12-12 deployment.
- The database backup passed checksum and gzip integrity checks, but neither a separate-database restore nor uploaded/private-file restore has been completed.
- Real Kashier sandbox success/decline/timeout/duplicate/late-settlement/refund E2E remains open. Live prices and Finance/legal approval remain separate gates.
- The last user-provided Meta onboarding state (2026-12-11) was incomplete at 0/2; re-check before claiming WhatsApp activation. Local Ollama/Qwen experimentation and a system prompt are not proof of production LLM integration.


**Production evidence snapshot:** 2026-12-12 (Hostinger deployment, migrations, backup and homepage smoke)  
**Deployed application commit:** `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`  
**CI for the deployed application release:** [run 48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) — 858 passed, 1 skipped, 5,340 assertions; PHPStan, PHP syntax, changed-file Pint, npm audit (0 vulnerabilities) and Vite production build passed. The newer main-source registry update and its CI are recorded above; it is not deployed.  
**Production runtime:** PHP 8.4.28 CLI; MariaDB 12.3.4.  
**Production evidence last checked:** 2026-12-12. See the dated checkpoint below for the exact evidence boundary.

This file is the production release gate. A green repository build does not prove a production deployment, migration, payment, backup or infrastructure setting.

## Demo showcase source update — not yet production-deployed (2026-12-12)

The Demo enrichment implementation was introduced in application source commit `b5b4379e6875628a37f8899a22b8f605629469ff`. CI [48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) passed with **859 passed, 1 skipped, 5,387 assertions**. The code was included in production checkout `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, and the separate Demo data-enrichment command was subsequently confirmed successful by the user; authenticated screen-by-screen acceptance remains open. The later 18-industry registry update is a separate source-only change documented above.

The release contains no database migration. After deploying the source, back up the current database, run the command once against the existing reserved public demo tenant, and verify the expected dataset/read-only screens using DOC/34. Do not run `bookresa:demo-provision` on an existing demo tenant and do not treat simulated payment/cash/inventory rows as real money or business transactions.


## Historical checkpoint warning

All production-state statements below that refer to 2026-12-06 through 2026-12-09 are preserved as dated evidence. Their “pending migration”, detached-HEAD and “not deployed” wording describes those earlier checkpoints only. The current deployment and applied migration state is the 2026-12-12 checkpoint at the top of this file and DOC/33. Never run a migration or queue action solely because an older section says it was pending.


## Historical source-code checkpoint — 2026-12-09 (pre-release)

The repository advanced after the last verified Hostinger checkpoint. Application-code commit `7fe60cca48c987fb0c69b7fe5904dea5a3fc01c1` passed CI run 3508 (833 passed, 1 skipped, 5,110 assertions). The changes after that application-code commit through the previously inspected `main` head were documentation-only; the source-to-main comparison listed only DOC/15 and DOC/31.

The 2026-12-09 source includes versioned catalog snapshots, canonical checksums, snapshot validation, Draft-only industry base/module/group pricing edits, read-only renewal impact replay and independent Maker–Checker approval. **These are source/CI results, not a production release.** No controlled catalog publication, rollback, global module-price governance, new production migration application, live prices, live entitlement activation or Kashier collection is claimed.

Before any release of this source:
- Review the exact new migration set against the current Hostinger checkout and production schema.
- Re-run a read-only `migrate:status` and schema audit against the exact candidate commit; the 2026-12-08 77/77 result covers the files present at that earlier audit, not later migrations.
- Verify backups and restore capability, review the release diff, and use a separately approved deployment/rollback plan.
- Keep live catalog prices, public signup checkout and paid-feature activation disabled until publishing, Finance/legal, payment-provider and production acceptance gates are complete.

## Historical production verification checkpoint — 2026-12-08

This was the latest verified Hostinger production checkpoint as of 2026-12-08. It is historical and is superseded for current deployment and migration state by the 2026-12-12 checkpoint at the top of this document.

- **Production checkout:** `main`, clean working tree at the last verified checkpoint, commit `59a43cc95fdc9e421a4a485904842283d6b8d8a8`, a documentation-only descendant of application-code commit `ed3e6826eb428197ed4a522cced17a98b81f3f06`. The checkout matched `origin/main` at that checkpoint. Later documentation commits were made on GitHub after this production checkpoint and have not been claimed as deployed.
- **Runtime:** Laravel 13.32.0 and PHP 8.4.28 were observed on Hostinger.
- **Application CI:** GitHub Actions run [48084802999](https://github.com/mazensabry2712/bookresa/actions/runs/48084802999) passed on application-code commit `ed3e6826eb428197ed4a522cced17a98b81f3f06`: 743 passed, 1 skipped, 4,411 assertions; PHPStan, PHP syntax scan, changed-file Pint, npm audit and Vite production build passed. Documentation-only follow-up run [48085539595](https://github.com/mazensabry2712/bookresa/actions/runs/48085539595) also passed.
- **Customer Portal migration:** `2026_12_08_000001_create_customer_account_tables.php` was run explicitly using `--path` and recorded in batch 16. The tables `customer_accounts`, `customer_account_password_reset_tokens` and `customer_account_customers` were verified.
- **Production routes and auth smoke:** `route:list --name=customer.portal` returned 12 routes. `/customer-portal` returned HTTP 302 to the dedicated customer login, `/customer-portal/login` returned HTTP 200, and workspace `/login` returned HTTP 200. The public slash-terminated route may be normalized by Hostinger to a `/public` path; the canonical no-trailing-slash route was verified directly.
- **Booking E2E:** public booking `BR-277993` (booking ID 12) was created for demo tenant 6, service 3 Signature Haircut, staff 3, on 2026-12-09 at 10:00 `Africa/Cairo`, price 250 EGP, cash. Database state was `pending` / `unpaid`; no payment was collected.
- **Queued notifications and delivery:** four jobs were observed on `bookresa-live` immediately after the booking. A later read-only check found the live queue empty, two database notifications (customer `BookingNotification` and owner `BusinessBookingNotification`), and zero failed jobs. The user confirmed receipt of both the customer booking email and workspace-owner notification email.
- **Signed claim and account:** the customer received and opened the signed 72-hour booking-email claim link. Account creation and automatic customer-guard login succeeded. A read-only DB check verified exactly one `customer_account_customers` link for the booking's customer, matching tenant 6; the linked account was active and email-verified.
- **Portal UI and auth lifecycle:** the customer dashboard displayed the linked Luna Beauty Lounge profile and booking `BR-277993`. The user confirmed logout/login, password-reset email receipt, password change and successful login using the new password.
- **Claim security probes:** a newly generated expired signed claim URL returned HTTP 403. Replaying a claim for the already-linked profile while unauthenticated returned HTTP 409. Automated CI additionally covers a different account being unable to claim a profile, cross-tenant dashboard isolation and second-workspace profile linking; those additional cases were not manually exercised on production.
- **Legacy queue:** 16 old jobs remain on `default` (previously classified as 8 `BookingNotification`, 6 `BusinessBookingNotification` and 2 `SupportReplyNotification`). They were not processed, retried or deleted during the E2E. Never start a default-queue worker or run `queue:retry all`.
- **hPanel Cron and scheduler:** two every-minute entries were previously saved for `~/bin/bookresa-scheduler.sh` and `~/bin/bookresa-live-queue.sh`. Automatic invocations were observed, but timestamps contain gaps. Continue monitoring cadence and verify each due command's actual effect in logs; an invocation reporting “No scheduled commands are ready to run” only means none was due at that instant.
- **Database migration audit — 2026-12-08:** the production `migrate:status` output contained 92 migration-history rows; all 77 migration files present in the current source tree were recorded as **Ran**, with zero pending current source migrations. Fifteen historical names remain in the production migration table but no longer have matching files in the current source tree. Preserve those records; do not delete migration history or infer that their original schema effects are absent. Their provenance is listed below for deliberate reconciliation.
- **Schema and integrity audit:** all 43 expected current application tables were present; the reviewed schema exposed 133 foreign-key column mappings and 124 FK constraints. The checked tenant/product/category and related reference integrity queries returned zero orphan rows in the inspected relationships. This is a schema/integrity review, not a restore drill.
- **Workspace feature-billing schema:** `workspace_feature_billing_accounts`, `workspace_feature_selections`, `workspace_feature_invoices` and `workspace_feature_invoice_lines` all exist and each contained zero rows. All ten module records were `included_only`; `module_prices`, `tenant_module_entitlements` and `module_purchases` contained zero records at the audit. Schema existence does not prove live checkout, settlement, scheduler or commercial readiness.
- **Legacy pricing exposure at the 2026-12-08 production audit:** four legacy Plan records existed. Plan 1 was the 14-day system trial and the two observed subscriptions used it. Plans 2–4 had no linked subscriptions in the audited data, but the exact production public-pricing query returned them because they were active/selectable. Preserve those records and audit history; do not delete them as a shortcut. **Source-only follow-up, 2026-12-09:** DOC/15 records that the source pricing route no longer receives legacy Plan records and stays noindex until an approved industry catalog is published. This source correction has not been confirmed deployed or smoke-tested on Hostinger; until it is, the 2026-12-08 production observation remains the last verified live state.
- **Backup and recovery:** the pre-Customer-Portal backup `~/backups/bookresa-pre-customer-portal-20261208T055046Z.sql.gz` (approximately 85 KB, SHA-256 `d4b770f76c4b8b96d4c473029ab5ce22ed02392635ff03b8e3cc21fb33cae4cc`) passed archive checksum, gzip integrity and representative table-definition checks. A restore drill to a separate database and uploaded/private-file restore are still outstanding.
- **Other release gates:** real Kashier sandbox E2E, legal/funds-flow approval, paid Feature Billing, full browser/accessibility QA, load/concurrency testing, WhatsApp Meta activation and commercial pilot remain open.

The core Customer Portal production E2E acceptance is complete for the controlled demo journey. Do not overstate the result as complete platform launch readiness; see DOC/29 for remaining ordered phases.

See DOC/29 for the ordered execution plan and acceptance criteria. The prior 2026-12-07 checkpoint below is retained as historical evidence.

The following 15 names were recorded in the production migration history but had no matching file in the current source tree at the audit. Keep them for provenance; do not delete the rows or drop related tables as part of this documentation/release work.

- `2026_10_20_120000_create_categories_table`
- `2026_10_20_120001_create_quote_requests_table`
- `2026_10_20_120002_create_seo_settings_table`
- `2026_10_20_120003_add_site_contact_and_robots_settings`
- `2026_10_20_120004_create_contact_messages_table`
- `2026_10_20_120005_add_page_metadata_to_seo_settings`
- `2026_10_22_120000_add_product_specifications_to_categories`
- `2026_10_22_120001_add_social_profiles_and_business_hours_to_seo_settings`
- `2026_10_22_120002_add_product_page_controls_to_categories`
- `2026_10_24_235959_retire_dashboard_mango_photos`
- `2026_10_28_000001_create_companies_table`
- `2026_10_29_000001_create_company_products_table`
- `2026_10_29_000002_add_page_content_to_seo_settings`
- `2026_10_29_000003_add_product_placements_and_company_links`
- `2026_10_29_000004_restore_hadaeq_al_shamal_company_profile`

## Historical production verification checkpoint — 2026-12-07

This section supersedes the older modular release-gate statements later in this document wherever they conflict with the evidence below.

- **Production checkout:** `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9`, detached HEAD, clean working tree, matching `origin/main`. The deployed application-code baseline is `d0d7ebcf7ba46f00c3cc916192db48c00c910618`; the deployed head is a documentation-only descendant.
- **Runtime:** Laravel `13.32.0`, PHP `8.4.28`, production environment, Debug OFF, maintenance mode OFF, URL `bookresa.com`.
- **Database:** entitlement migration `2026_12_06_212442_create_modular_entitlement_tables` Ran in batch 12. Purchase migration `2026_12_07_000001_create_module_purchases_table` Ran in batch 13. The `module_purchases` table and all 18 columns were verified.
- **Pre-migration backup:** `~/backups/bookresa-pre-module-purchases-20261207T012354Z.sql.gz`, 82 KB, outside `public_html`; 74 table definitions and 40 INSERT statements; gzip integrity, dump completion marker and SHA-256 verification passed. A restore drill remains outstanding.
- **Routes:** 12 routes were returned by `route:list --path=modules`. The Workspace purchase route has `auth`, `verified`, `tenant`, `demo.readonly`, `permission:subscription.manage` and `throttle:5,1`; admin catalog routes have `platform` middleware.
- **Scheduler:** Laravel lists `modules:expire-entitlements` hourly. Manual `schedule:run` invocation succeeded but found no due command at that moment. No matching user-crontab entry was found; hPanel Cron Jobs have not been inspected. Automatic scheduler execution is **unverified**.
- **Commercial boundary:** no real Kashier sandbox end-to-end transaction/refund has been verified. Actual production module modes, price rows and business-type mapping policy have not been audited/approved. Do not announce or enable live add-on sales until sandbox, pricing, refund/chargeback and commercial release gates pass.

## Historical verified CI gate — 2026-12-07

GitHub Actions [run 47860743191](https://github.com/mazensabry2712/bookresa/actions/runs/47860743191) completed successfully on application-code commit `7fb57cd1578f5cfeaf50b7a597068957434114d9`. The documentation follow-up at `318908fd48cfd4ffcfc0e4a88b9e231a6938b7ee` was also verified by [run 47861251209](https://github.com/mazensabry2712/bookresa/actions/runs/47861251209). The verified application-code baseline is:

- **714 passed**
- **1 skipped**
- **4,116 assertions**
- PHPStan static analysis passed.
- Full PHP syntax scan passed.
- Changed-file Pint check passed.
- npm audit passed with **0 vulnerabilities**.
- Vite production build passed and the build artifact was uploaded.

The verified source includes the Free/Paid Feature Catalog, workspace feature selections, consolidated invoice/payment lifecycle, Admin Grant renewal override, entitlement finance traceability, Demo provisioning and legacy route retirement. CI success does not prove production deployment, migration application, real Kashier sandbox processing, scheduler execution, restore readiness or authenticated production browser QA.

Focused local verification reported from the Windows development checkout at `318908fd48cfd4ffcfc0e4a88b9e231a6938b7ee`: **21 passed, 159 assertions** across the Entitlement Ledger, Financial Traceability, Feature Billing Foundation, Feature Invoice Payment and Feature Cancellation suites. This is local test evidence, not production evidence.

**Historical source/production boundary as of 2026-12-07:** the reviewed application baseline was `7fb57cd1578f5cfeaf50b7a597068957434114d9` and the then-deployed production checkout was `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9`. This was superseded by the 2026-12-12 deployment of `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`, which applied the pending migration set and recorded 101 migration-history rows. Current unverified items are listed in the release checkpoint above; they are no longer pending-schema deployment.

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

## Historical source-code status — before 2026-12-12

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


## Historical workspace Feature Billing release gate — 2026-12-07 (superseded by 2026-12-12 deployment)

**Current GitHub main source:** application-code baseline `7fb57cd1578f5cfeaf50b7a597068957434114d9`; documentation/source head `318908fd48cfd4ffcfc0e4a88b9e231a6938b7ee`. CI run [47860743191](https://github.com/mazensabry2712/bookresa/actions/runs/47860743191) passed with **714 passed, 1 skipped and 4,116 assertions**; documentation follow-up CI [47861251209](https://github.com/mazensabry2712/bookresa/actions/runs/47861251209) also passed. PHPStan, full PHP syntax, Pint, npm audit (**0 vulnerabilities**) and Vite production build passed. The focused local billing/ledger suites reported **21 passed and 159 assertions** at the current documentation/source head.

**Production status as of 2026-12-07 (historical):** the then-verified Hostinger checkout was `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9`. This statement is superseded by the 2026-12-12 production release at `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`. Do not treat the old pending-migration statements in this section as current instructions; see DOC/33 for the nine migrations applied on 2026-12-12 and the current migration count of 101.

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


## Historical modular entitlement production boundary — 2026-12-07

**Verified deployed entitlement foundation and legacy purchase schema:** production records migration `2026_12_06_212442_create_modular_entitlement_tables` as Ran in batch 12 and migration `2026_12_07_000001_create_module_purchases_table` as Ran in batch 13. The `module_purchases` table and its 18 columns were verified on the 2026-12-07 production checkpoint. This migration is not the current pending release migration.

**Source state recorded on 2026-12-07 (historical):** the Super Admin catalog controls, Free/Paid Workspace Feature Catalog, per-workspace Admin Grants, expiry processing, consolidated feature billing, entitlement financial traceability and feature invoice payment workflow were implemented in source at that checkpoint. New customer feature purchases use `WorkspaceFeatureSelection` + `WorkspaceFeatureInvoice`; the legacy `ModulePurchase` payable remains for historical records and payments initiated before its customer route was retired.

**Historical pending-migration note from 2026-12-07:** `2026_12_07_120000_create_workspace_feature_billing_tables.php` was listed as pending at that checkpoint. The production schema was subsequently audited and the remaining release migrations were applied on 2026-12-12. Use the current migration status and DOC/33; do not run or retry this old migration based on the historical note.

Do not enable live paid feature sales yet. The Feature Billing application and schema are now deployed, but real Kashier Sandbox E2E, approved production base/module prices and business-type policy, tax/legal invoice, grace/dunning, partial-refund/chargeback and add-on revenue reporting decisions remain open.

At the 2026-12-07 checkpoint the production checkout was detached at `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9`. This is historical; the 2026-12-12 deployment verified a clean `main` checkout at `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`.

The earlier backup was integrity-checked but not restored. A newer pre-deploy backup was created on 2026-12-12 and passed gzip/checksum validation; it still requires a separate-database restore drill (DOC/33).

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

This section records the initial catalog-only release gate and is retained for historical context. Its old production SHA/migration statements are superseded by DOC/33. The current customer billing model uses `WorkspaceFeatureSelection` and consolidated `WorkspaceFeatureInvoice` billing; standalone `ModulePurchase` is retained only for historical payment reconciliation. The current application and relevant schema are deployed, but paid feature sales remain gated on real Kashier Sandbox E2E, approved prices/business-type policy, public checkout and Finance/legal approval.

## Scheduled module entitlement expiry release gate — 2026-12-07

The scheduled \`modules:expire-entitlements\` command is included in current source baseline \`d0d7ebcf7ba46f00c3cc916192db48c00c910618\`. It processes tenants in current-tenant context, locks and rechecks due entitlement rows before changing \`active\` to \`expired\`, records expiry metadata and writes an audit event. It is scheduled hourly with overlap protection.

The entitlement-expiry implementation remains part of the current application source and is included in the passing CI baseline [47860743191](https://github.com/mazensabry2712/bookresa/actions/runs/47860743191), which completed with **714 passed, 1 skipped and 4,116 assertions**. Production execution of the current source command and the separate Feature Billing scheduler tasks has not yet been evidenced; do not infer operational scheduling from source registration alone.

## Historical ModulePurchase release record — superseded for new customer purchases

The legacy `module_purchases` schema and `ModulePurchase` payment synchronization were previously released and verified as historical production work. The table is retained because records and payments initiated under that flow must remain auditable and reconcilable.

The standalone purchase route no longer starts new purchases. New customer paid feature selections use `WorkspaceFeatureSelection` and the consolidated `WorkspaceFeatureInvoice` payable. The old signed Kashier webhook/return path remains able to settle a legacy ModulePurchase payment already initiated before route retirement.

Do not treat the old one-time fixed-term ModulePurchase lifecycle as the current customer billing model. See DOC/23 and the current Feature Billing release gate above.

## Focused local Feature Billing verification — 2026-12-07

The following focused suites were run successfully from the Windows development checkout at documentation/source head `318908fd48cfd4ffcfc0e4a88b9e231a6938b7ee`:

- `PlatformEntitlementLedgerTest`: 7 passed, 54 assertions.
- `PlatformEntitlementFinancialTraceTest`: 2 passed, 14 assertions.
- `WorkspaceFeatureBillingFoundationTest`: 1 passed, 10 assertions.
- `WorkspaceFeatureInvoicePaymentTest`: 8 passed, 61 assertions.
- `WorkspaceFeatureCancellationTest`: 3 passed, 20 assertions.

Total: **21 passed, 159 assertions**. The local Git working tree was clean after these runs.

This validates the focused application test paths only. It does not replace the real Kashier Sandbox runbook below or the production release gate above.

## Sales commission policy and payout ledger release gate — 2026-12-07

**Source implementation:** current main adds effective-dated global commission policy versions, optional per-representative acquisition/renewal rate overrides, policy snapshots on each newly earned commission, subscription and feature-invoice payment-source eligibility switches, polymorphic payable references, and a Finance payout ledger with partial allocations and payout history.

**Historical pre-release migration list — captured 2026-12-07; superseded by the 2026-12-12 migration run:**
- `2026_12_08_000001_create_sales_commission_policies_and_payouts.php` extends `sales_commissions`, adds effective-dated policy and payout ledger tables, and migrates previously-paid commission rows into legacy payout records.
- `2026_12_08_000002_add_sales_representative_portal_access.php` adds an optional verified-user binding and an administrator-controlled portal-access switch to sales representatives.
- `2026_12_08_000003_create_sales_representative_payables.php` adds approved positive manual payable entries and their full/partial Finance settlement allocations.

At the time of this 2026-12-07 note, these migrations were listed as pending. The 2026-12-12 release subsequently applied the nine then-pending application migrations and recorded all current source migrations as Ran (101 migration-history rows including 15 preserved legacy names). Do not run or retry this historical list without a fresh read-only `migrate:status` and schema audit.

**Historical CI status as of 2026-12-07 (superseded):** the first full run exposed a migration boot failure caused by a redundant global `RuntimeException` import; it was removed in commit `f7b2fb2d856ff669ab93656e082c22e710e7d916`. The later workflow attempt for `2f1c64795e4128d9c25da9ced90b6541c34ec78b` ended with `startup_failure` before any job ran, and the latest source commit `28aee094074f956439e7927adfb75691988d1b20` has no completed CI result (commit status pending). **This release is not CI-verified.** Run the full suite, PHPStan, Pint, syntax checks and build on the exact release SHA, and obtain a green CI run before deploying any of the three migrations.

Before production migration/deploy:
1. Pull the exact reviewed main SHA locally and run the complete test suite, PHPStan, PHP syntax scan and Pint; obtain a green CI run for the exact commit.
2. Take and verify a fresh production database backup; complete a restore drill to a separate database.
3. Confirm the existing production sales tables, foreign keys, paid commission rows, payout references and representative records. Reconcile a sample against payment records before migration.
4. **Historical migration step — completed for the 2026-12-12 release:** the applicable sales policy/portal/payable/payout schema migrations are included in the production migration history; all current source migrations are recorded as Ran (101 total history rows). Do not rerun these migration files. For future releases, verify each newly pending migration against the exact current production schema before applying it.
5. Verify commission policy UI, per-representative overrides, policy snapshots, subscription payment accrual, feature invoice accrual while explicitly enabled, refund reconciliation, partial payout, final settlement, duplicate payout rejection, and Finance-vs-Sales permissions.
6. Keep feature invoice commissions disabled until Feature Billing itself is released and the commercial commission terms are approved. Keep all payouts as manually executed external transfers recorded by Finance; no bank/wallet API transfer is implemented by this ledger.
7. Verify `/admin/sales` and `/sales/portal` in Arabic and English, including first verified-email linking, mismatched-email rejection, disabled/inactive revocation, per-representative data isolation, manual payable creation, partial settlement, final settlement and overpayment rejection. Record the exact deployed SHA and update this document only with observed production evidence.

**Important boundaries:** the representative portal is a read-only sales workspace, not platform administration or workspace/customer access. Portal access must be explicitly enabled by a sales administrator and is linked only after the representative signs up and verifies the exact email stored on their representative record. Disabling portal access or deactivating the representative blocks subsequent portal requests. Finance may create positive manual payables (bonus, reimbursement, performance reward or another approved item) and record full/partial external settlements with a reference. This is separate from earned commissions and cannot rewrite historical commission rules. Neither ledger executes transfers, handles payroll or supports negative clawbacks/deductions; manual items require a clear reason and documented approval.


## Sales commission completion tranche — 2026-12-08

The source adds representative-specific, effective-dated commission policies and a controlled historical accrual command.

- Historical pending item from 2026-12-08: `2026_12_08_000004_create_sales_representative_commission_policies.php` is part of the applied application migration set as of the 2026-12-12 release (see DOC/33 and production `migrate:status`).
- Each representative can have a versioned policy for acquisition/renewal percentages, renewal cap/window, referral attribution window, subscription eligibility and Feature Invoice eligibility.
- New commissions snapshot both the effective global policy and the representative-specific policy. Existing earned commission rows are not rewritten.
- Referral-cookie lifetime and manual workspace attribution use the representative's active attribution window, falling back to the global policy when no individual version applies.
- `php artisan bookresa:backfill-sales-commissions --from=YYYY-MM-DD --to=YYYY-MM-DD` is a dry run and creates nothing.
- Historical accrual requires an explicit `--execute` flag and an explicit `--from` date. It is idempotent by payment and uses the same eligibility/refund/policy service as live accrual.
- The command only considers collected subscription and Workspace Feature Invoice payments attached to non-lost sales leads. It does not fabricate missing attribution or reopen a lost lead. Inactive representatives are currently skipped by the accrual service; review inactive/terminated representative agreements before running historical accrual.

The schema migration is included in the applied production migration set as of 2026-12-12; this does not mean a historical commission backfill has been run. Before any backfill, complete the restore drill, dry-run a small date range, export candidate counts, reconcile sample payments to lead attribution and approved agreements, and obtain written approval. Never enable Feature Invoice commissions merely to backfill: their historical effective policy must explicitly allow them.


## Consolidated Finance payout review — source implementation update (2026-12-08)

Historical pending migration from 2026-12-08, applied in the 2026-12-12 production migration set: `2026_12_08_000005_add_sales_payout_review_and_proof.php`. The deployment does not itself prove Finance UI smoke tests or an actual external transfer.

The Finance payout composer now accepts selected earned commissions and positive manual representative payables in the same payout, provided all selected items belong to the same representative and currency. Partial allocations are supported. Rows are locked during request creation and active pending/review/processing allocations are reserved so a second request cannot overbook the same balance.

Manual external-transfer workflow:
1. Finance performs the bank/mobile-wallet/cash transfer using the approved external channel.
2. Finance submits one batch with the actual external transfer reference, method, transfer date/time, item allocations, notes and a PDF/JPG/PNG proof file.
3. The file is stored on the private local disk; downloads require Finance payout-management/review permission and are never exposed through a public storage URL.
4. A different Finance user reviews the evidence. The payout creator cannot approve or reject their own request.
5. Only approval updates paid amounts on commission and manual payable rows. Rejection changes the payout to `requires_correction` and keeps the allocation reserved; the original submitter must replace the proof and resubmit. This prevents accidental duplicate payments while an already-executed external transfer is being reconciled.
6. Every submit, review, rejection and proof resubmission is audited.

Legacy direct-payout endpoints have been removed from the Sales controller/routes so a Finance user cannot mark items paid through the old single-item path without the proof/review workflow. Historical payout rows are retained with status `transferred`.

This is an auditable manual payout workflow, not an automated bank transfer. Do not treat a proof upload as a provider confirmation. Kashier payout API credentials, Transfer permission, outbound IP allow-list, webhook endpoint configuration and sandbox evidence are separate gates. Production migration and manual Finance smoke tests are still required.


## Inventory Supplier Master Data source boundary — 2026-12-13

The Supplier Master Data implementation is present on source `main` at `67c3cde0db9db6174ebdcf308e4caa30cf615f8b`; CI run [49036728308](https://github.com/mazensabry2712/bookresa/actions/runs/49036728308) passed with 869 tests, 1 skipped and 5,513 assertions. The additive migration `2026_12_13_000001_create_inventory_supplier_tables` is committed but has not been run on production as part of this work. No production supplier data, stock balances or inventory ledger rows were changed. Production rollout requires a separate reviewed release and migration verification. See DOC/38.

## Inventory Purchase Orders and Partial Receiving source boundary — 2026-12-13

Purchase Orders and Partial Receiving are present on source `main` through `cb82dffcbf9e140ed9fda7dc87d631a4355fbd7a`; CI [run 49038745816](https://github.com/mazensabry2712/bookresa/actions/runs/49038745816) passed with 874 tests, 1 skipped and 5,582 assertions. Migration `2026_12_13_000002_create_inventory_purchase_order_tables` is committed but has not been run on production, and the source has not been deployed. No production purchase orders, receipts or stock balances were created or changed. A reviewed release, backup, migration verification and authenticated acceptance are required before the feature is used on the live site. See DOC/39.

## Inventory Multiple Warehouses and Locations source boundary — 2026-12-13

Multiple Warehouses and Locations are present on source `main` through `641f2cae6ed78f6d298d7873b499b59eed0078b4`; CI [run 49042244578](https://github.com/mazensabry2712/bookresa/actions/runs/49042244578) passed with 879 tests, 1 skipped and 5,645 assertions. Migration `2026_12_13_000003_create_inventory_warehouse_tables` is committed but has not been run on production, and the source has not been deployed. No production warehouse records, balance backfills or stock movements were created or changed. A reviewed release, verified backup, migration reconciliation and authenticated acceptance are required before warehouse functionality is used on the live site. See DOC/40.

## Inventory Inter-Warehouse Transfers and unit integrity source boundary — 2026-12-13

Inter-Warehouse Transfers and the follow-up stock-unit integrity fixes are present on source `main` at application commit `c0c028c59a5ac8f785e2ed4124feef79fbcced66`. CI [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) passed with **887 passed, 1 skipped and 5,758 assertions**; PHPStan, PHP syntax, changed-file Pint, npm audit (0 vulnerabilities) and Vite production build passed. The release adds cancellation/idempotency regression coverage, unit-aware transfer totals and a model-level guard against changing a product's measurement unit after stock activity or supplier-price, purchase-order-line or transfer-line history exists.

Migration `2026_12_13_000004_create_inventory_stock_transfer_tables` is committed but has **not** been executed in production; the transfer screens and the unit-integrity source changes have not been deployed. Supplier, purchase-order and warehouse migrations `000001`–`000003` are prerequisite inventory phases and remain part of the separately reviewed rollout. No production transfer, warehouse, product balance, unit or stock-movement data was changed by this source work. The latest verified production checkout remains `7de02d3043b0a4ccb9175f16bc7fad0309b75a17` unless a newer deployment is independently evidenced.

Before release, review the migration chain against a fresh read-only production schema audit, verify backup and recovery, test tenant constraints and ledger invariants on a production-like MySQL 8.x / InnoDB database, and complete authenticated Owner/Manager/Receiver acceptance. Arabic RTL, English LTR, mobile/tablet/desktop, dark-mode and role-permission visual checks remain open. Do not treat CI as proof of production deployment or migration.

## Database engine direction — 2026-12-13

All upcoming database CI service tests, migration rehearsals, FK/index checks, transaction and concurrency testing for BookResa must target **MySQL 8.x with InnoDB only**. Do not add MariaDB as a test target or substitute it for MySQL in the release plan. phpMyAdmin is the database administration interface; it does not identify or change the database server engine.

The dated Hostinger production evidence above/below records MariaDB 12.3.4 as the observed engine on 2026-12-12. Preserve that historical observation rather than rewriting it. Before any inventory rollout, perform a fresh read-only check of the actual Hostinger server engine and reconcile it with the MySQL 8.x target. If the live server is still MariaDB and production is required to run MySQL, that is a separate hosting/database migration decision with backup, restore and compatibility validation—not a phpMyAdmin setting change. Do not apply the inventory migrations until this engine discrepancy is explicitly resolved.
