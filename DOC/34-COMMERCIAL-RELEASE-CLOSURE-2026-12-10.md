> **Superseding checkpoint — 2026-12-12:** Use [DOC/37](37-CURRENT-RELEASE-CHECKPOINT-2026-12-12.md) for current source/CI status and the release decision. Exact CI-verified source SHA: `793ef20d00ed3039420d14ed5a018908dcfe81fb`; [run 48915509313](https://github.com/mazensabry2712/bookresa/actions/runs/48915509313) passed **867 tests, 1 skipped, 5,476 assertions**. GitHub Actions is SQLite-only; the MariaDB job was removed. The guarded local MariaDB harness remains opt-in and unrun. Earlier checkpoints below are historical and do not describe the current workflow.


> **Superseding release checkpoint — 2026-12-11:** Candidate branch `codex/commercial-release-closure-2026-12-10` is at code SHA `d140b4471a82eac6c1ab041a4afbd32d1c150aa5`, based on production/main `1f562bdfc91c6a0c062a58dc56eecf64a92b823b` (**224 commits ahead, 0 behind** at this checkpoint). No merge, deployment or production migration has occurred. Latest GitHub Actions [run 3789](https://github.com/mazensabry2712/bookresa/actions/runs/48886639623): SQLite job **867 passed, 1 skipped, 5,473 assertions**, with PHPStan, syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build all successful. The MariaDB 12.3.4 full suite is still running; the multi-process booking/invoice/Outbox/deadlock job is pending and is not yet accepted. Current source also normalizes Kashier verification transport errors and has a regression test ensuring a 504 returns the customer to pending verification without marking the payment paid. Do not infer provider Sandbox success from simulated tests.

### Live Hostinger evidence — read-only audit, 2026-12-11

- Production checkout remains `1f562bdfc91c6a0c062a58dc56eecf64a92b823b`, detached HEAD and clean. Production runtime is PHP 8.4.28 / Laravel 13.32.0; database is MariaDB `12.3.4-MariaDB-log`, InnoDB, `utf8mb4_unicode_ci`.
- The live database has 91 InnoDB tables, 153 FK columns across 67 tables, 579 index entries, 92 migration-history rows (latest batch 16) and zero failed jobs. The eight currently pending production migrations are the four 2026-12-08 commercial migrations and four 2026-12-09 catalog/publication migrations; the Candidate adds the ninth migration, `2026_12_10_000001_create_booking_notification_deliveries_table.php`. The required `bookings(id, tenant_id)` unique parent key exists. No production migration was executed.
- `tenants=7`, `business_types=12`, `modules=10`, `bookings=14`. Workspace feature billing accounts, selections, invoices and invoice lines each contain zero rows. New commercial price/catalog/publication tables and the Outbox table are absent. Applying schema migrations will not populate or approve the industry price book.
- The production `default` queue contains 16 untouched jobs from 2026-12-04: 8 `BookingNotification`, 6 `BusinessBookingNotification`, 2 `SupportReplyNotification`. Failed jobs = 0. Do not run a default-queue worker or bulk retry/delete these jobs until every payload is individually classified.
- Scheduler and dedicated worker launcher logs showed minute-level invocations in the inspected 20:37–20:54 UTC window; invoice generation completed at 20:50 UTC and the `bookresa-live` worker reported `Queue empty`. No matching user crontab entries were found; the hPanel scheduled-task configuration and long-term alerting were not independently inspected.

### Recovery evidence

- Encrypted backup `bookresa-prod-20261211T210128Z` was created at 21:03 UTC on Hostinger. Database archive: 64 KB, 91 `CREATE TABLE` statements, SHA-256 `2ce064ff30d07621a098f5a15886ef6432fb8cc95ced46a0c8440fa6872d4990`. File archive: 2.7 MB covering `.env` and `storage/app`, SHA-256 `5788d6914699e47cb9e8d300f1c9a0c4a882db957e5b3a21ca7cb0ce7d69a2b4`. Decryption, GZIP and TAR integrity checks passed.
- The backup remains on the same Hostinger account and has not been restored. Its passphrase was exposed in the conversation; **do not rely on it as the final recovery copy**. Create a replacement with a fresh private passphrase and store a copy outside Hostinger before the isolated DB/files restore drill.

### Remaining release gates

1. Run 3782 must complete the default suite and MariaDB 12.3.4 suite, then pass the multi-process same-slot booking, concurrent invoice idempotency, Outbox claim and real InnoDB deadlock recovery checks.
2. Restore a fresh encrypted database and files backup into a dedicated isolated target; verify database objects/data and application boot without touching live production.
3. Complete exact column/index/FK diff for all nine pending migrations against the restored schema, then approve a maintenance-window migration plan. No `migrate --force` before this gate.
4. Classify the 16 legacy queue payloads; inspect hPanel cron configuration and establish sustained scheduler/worker/failure-alert evidence. Align production worker flags with the Outbox retry design only during controlled deployment.
5. Run the Kashier Sandbox success/decline/timeout/duplicate/late-settlement/full/partial-refund matrix. The existing smoke test is opt-in and its skipped CI status is not a provider transaction.
6. Obtain explicit Finance/Product/Legal approval for industry/module price-book values, commission, VAT/invoice wording, cancellation/refund/proration/chargeback/dunning policy. `tax_calculation=not_configured` and `tax_minor=0` are not evidence that tax is calculated. Automatic off-session card charging is not implemented.
7. Complete browser-based desktop/mobile, Arabic RTL/English LTR, keyboard/accessibility review, customer journey acceptance and broader load/security checks. These have not been claimed as complete.

**Release decision: NO-GO.** Candidate source and CI progress are not production deployment or approval.

# Commercial Release Closure — 2026-12-11

**Release candidate:** `codex/commercial-release-closure-2026-12-10`  
**Base main:** `1f562bdfc91c6a0c062a58dc56eecf64a92b823b`  
**Latest candidate code revision:** `262111df2ccbc92c0ec28f502045e2a5a789d8e0`. GitHub Actions [run 48868128446](https://github.com/mazensabry2712/bookresa/actions/runs/48868128446) passed: **863 passed, 1 skipped, 5,460 assertions**. PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed. The skipped test is the opt-in Kashier Sandbox smoke test; no provider transaction is claimed.

**Database acceptance boundary:** Run 48868128446 used the normal SQLite configuration. The guarded MariaDB 12.3.4 integration suite and real multi-process concurrency/deadlock tests have not run. The production MariaDB server version was verified by a read-only SSH metadata query only; this is not a production schema or migration audit.

**Earlier CI checkpoints:** application revision `949d0076658908c868716ce7ce7282a4c0a8644a` (run 48680274707), test-harness revision `cc3a1b0e585906818df20334d28f092a5254eb99` (run 48685205654), and MariaDB-harness revision `08bdf58059cf707c4b56f013057391be305e5503` (run 48686845804) each passed their regular SQLite CI suite. These are historical checkpoints superseded by the latest run above.

This document separates implemented code from commercial decisions, provider tests and production evidence.

## 1. Candidate implementation

| Area | Source status | Acceptance still required |
|---|---|---|
| Public commercial onboarding | Server-side quote and renewal estimate, 30-minute session fingerprint, revalidation under industry/module locks, explicit terms acceptance, 14-day trial and immutable snapshots | CI passed; production schema review, approved prices, hosted browser journey and Finance/legal approval remain |
| Industry Price Book | Versioned base prices, module rules, industry add-on prices and group rules with validation, Maker–Checker review, renewal-impact replay and publication; rollback-as-new-version captures a new Draft from a checksummed historical publication, restores price rows with new identities, and never reactivates history | Source/CI verified on run 48676566614; Finance/Product must still approve actual amounts, currency, period, effective dates, complimentary reasons, discounts and renewal treatment. No prices are invented; rollback monitoring and production verification remain |
| Legacy pricing writes | Direct legacy industry-price writes reject; old Plan edits redirect to governance; global module metadata editor cannot alter commercial state; direct global-price writes reject | CI route checks passed; deployed UI smoke test remains |
| Feature Invoice commission | Observer skips Feature Invoice payables; invoice settlement records commission only after confirming that exact payment owns the invoice; commission service independently verifies ownership | CI passed; signed global and representative commission policy approval remains |
| Duplicate settlement | Second successful payment is preserved and flagged on Payment/invoice, audit logged and shown in platform Payments; no duplicate entitlement or commission | CI passed; Finance/provider reconciliation and manual refund/correction decision remain; no automatic refund |
| Booking notifications | Durable per-channel outbox, `bookresa-live` isolation, future-appointment revalidation, moved-booking claim protection, fresh-token outbox retries and audited manual retry | CI run 48868128446 passed (863 passed, 1 skipped, 5,460 assertions); local MariaDB schema/multi-process verification, production migration, Cron/worker proof and legacy-job disposition remain |
| Invoice reconciliation | A failed invoice/account operation is reported without blocking later accounts | CI passed; production command verification and log/alert ownership remain |
| Kashier | Existing signed webhook/return and amount/currency/merchant/order reconciliation remain | Sandbox success/decline/timeout/duplicate/late-settlement/partial/full-refund matrix and funds-flow sign-off |
| Recovery | No production restore action performed | Isolated database **and** private-file restore rehearsal |

## 2. Public onboarding boundary

Customers choose an industry and optional modules, review a server-calculated current offer and estimated first post-trial invoice, then accept the current terms version and quote fingerprint. The acceptance transaction locks the selected industry and modules, recalculates both quotes and rejects changed pricing. Selected price rows are rechecked before feature selections are saved.

Signup creates the Workspace and 14-day trial; it does not collect payment. The customer initiates payment after the trial when an invoice becomes due. An industry with no effective approved base price is unavailable for self-service onboarding.

## 3. Commercial approvals required

Finance/product must approve, per sellable industry/currency/period: mandatory base amount; included/free/paid/unavailable modules; each add-on amount; effective dates; group discounts and scope; renewal treatment; cancellation, credit, proration, dunning, refund and chargeback rules; and applicable tax/VAT and invoice wording.

The invoice engine currently records \`tax_minor = 0\` and \`tax_calculation = not_configured\`. This is not a tax determination, exemption or legal approval. Tax handling is not production-complete until policy is approved and implemented.

No commission rate is approved by this branch. Do not silently enable the existing config defaults (25% acquisition / 10% renewal) or the discussed 10% acquisition / 0% renewal proposal. Finance must approve rates, enabled sources, attribution and renewal windows, representative overrides, payout timing and refund treatment.

## 4. Queue and migration boundary

**Database-engine verification gap:** current CI still uses in-memory SQLite (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`). A read-only Hostinger SSH query confirmed MariaDB Server 12.3.4, InnoDB and `utf8mb4_unicode_ci` server defaults. A guarded local harness using Laravel's `mariadb` driver is available through `phpunit.mariadb.xml` and `scripts/testing/run-mariadb-tests.ps1`; see DOC/36. It performs PDO version/engine/database/collation checks before any test migration and has not yet been executed. Pass the suite on local MariaDB 12.3.4, add real multi-process concurrency coverage, then perform the separate read-only production schema audit before migration.


New booking reminder jobs are sent only to \`bookresa-live\`; do not share this worker with the legacy \`default\` backlog. The previous production evidence recorded 16 legacy jobs: 8 \`BookingNotification\`, 6 \`BusinessBookingNotification\`, 2 \`SupportReplyNotification\`. They were not retried or deleted. Re-inspect and classify each before acting.

The candidate adds \`2026_12_10_000001_create_booking_notification_deliveries_table.php\`. The last known read-only production audit, before this migration was added, reported eight commercial-governance migrations pending. Assuming no intervening production deployment, the candidate adds one more pending migration. Re-run \`migrate:status\` and inspect the exact schema before any migration operation.

See DOC/33 for worker configuration, scheduler cadence, SQL diagnostics and manual retry. Source schedule declarations do not prove that Hostinger invokes Cron.

## 5. Required production acceptance sequence

1. Freeze the candidate SHA and compare it with the deployed Hostinger checkout. The latest CI-verified application-code revision is `262111df2ccbc92c0ec28f502045e2a5a789d8e0`; re-run CI whenever candidate source changes.
2. Take and verify a current database backup; include private uploads/storage.
3. Run a fresh read-only migration/status and schema audit for the exact candidate; confirm no partial DDL.
4. Restore the database and private files to an isolated target; verify integrity, application boot and tenant files.
5. Preserve successful CI evidence for implementation revision `949d0076658908c868716ce7ce7282a4c0a8644a` (run 48680274707: 860 passed, 1 skipped, 5,442 assertions). Re-run CI whenever candidate source changes before merge or deployment.
6. Complete Kashier sandbox and funds-flow reconciliation with the provider and Finance.
7. Configure only Finance-approved price-book versions; independently approve, publish and verify publication events.
8. Approve the commission agreement and payout controls.
9. Apply reviewed migrations in an approved window; verify schema and migration status.
10. Confirm Hostinger scheduler and dedicated queue worker; keep old queue jobs untouched until classified.
11. Smoke-test onboarding, invoice, checkout, settlement, duplicate settlement, refund and entitlement behavior in a controlled tenant.
12. Record the exact deployed SHA, route results, logs, payment references, scheduler cadence and restore result in DOC/17 only after they are observed.

## 6. Truth boundary

- **Implemented in source:** the workstreams in Section 1 exist on this release-candidate branch, including industry catalog rollback-as-new-version.
- **Latest code CI verified:** revision `262111df2ccbc92c0ec28f502045e2a5a789d8e0`, run [48868128446](https://github.com/mazensabry2712/bookresa/actions/runs/48868128446): **863 passed, 1 skipped, 5,460 assertions**. The run is SQLite-only; it is not evidence of MariaDB execution. The one skipped test is the opt-in Kashier Sandbox smoke test; no real provider request or payment is claimed.
- **Production verified:** not yet; no merge, deployment, migration, queue/Cron change, rollback publication on production, restore drill or live provider transaction was performed by this work.
- **Commercial/legal approval:** actual price book, commission policy and tax treatment remain pending.
- **Recovery evidence:** no database/private-file restore drill is claimed.

Use DOC/15 for implementation inventory, DOC/17 for dated production evidence, DOC/29 for execution order and DOC/33 for notification operations.
