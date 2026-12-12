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

# BookResa — Release Readiness Audit — 2026-12-11

**Repository:** `mazensabry2712/bookresa`  
**Candidate branch:** `codex/commercial-release-closure-2026-12-10`  
**Base:** `main` at `1f562bdfc91c6a0c062a58dc56eecf64a92b823b`  
**Latest candidate revision audited:** `7af487352e347d8904b2c3b035f0e4ead57e65cd`  
**CI:** [run 48878596134](https://github.com/mazensabry2712/bookresa/actions/runs/48878596134) — **864 passed, 1 skipped, 5,464 assertions in 44.93 seconds**. PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed. The single skipped test is the opt-in real Kashier Sandbox smoke test.

**Latest guarded test-harness revision:** `cc3a1b0e585906818df20334d28f092a5254eb99`; CI run [48685205654](https://github.com/mazensabry2712/bookresa/actions/runs/48685205654) passed **860 passed, 1 skipped, 5,442 assertions** in 40.93 seconds. This run used the normal SQLite configuration; MariaDB-specific assertions remain unexecuted.

**Latest MariaDB-harness candidate revision:** `08bdf58059cf707c4b56f013057391be305e5503`; CI run [48686845804](https://github.com/mazensabry2712/bookresa/actions/runs/48686845804) passed **860 passed, 1 skipped, 5,442 assertions** in 27.53 seconds. The run uses SQLite and does not exercise MariaDB-specific PDO checks or migrations.

This audit reviews the release-candidate source and the documentation that describes it. It does not claim that the candidate has been merged, deployed, migrated or verified against Hostinger production.

## 1. Defects found and corrected in this review

| Finding | Correction | Verification |
|---|---|---|
| A terminally failed reminder channel could be reopened by the hourly staging command after an operator manually retried its sibling channel. | Reminder staging now treats an existing `failed` delivery as terminal. Manual retry reopens only the specific delivery ID selected by the operator. | Regression test: `manual retry of one channel does not reopen another terminally failed channel`; included in CI run 48680274707. |
| Deactivating an industry to stop new signups also blocked pricing quotes for existing workspaces at renewal. | The quote service now blocks inactive industries for new-workspace quotes while allowing renewal quotes for existing customers, subject to an effective renewal-scope price. | Regression test: `deactivating an industry blocks new quotes but preserves existing renewal quotes`; included in CI run 48680274707. |
| The rollback and release status had become inconsistent across the implementation checklist, product documents, ERD, execution plan and release closure. | Updated the source-of-truth addenda, marked older checkpoints as historical, and aligned the legacy-write, publication/rollback and operational boundaries. | Documentation changes are linked from DOC/README and summarized in this audit. |
| A delayed reminder job or manual retry could send after the appointment had passed; moving a booking could also leave the previous reminder claim held. | Delivery and manual retry now require a future appointment. A stale moved-booking delivery releases the old claim only if no new-start reminder is already staged. The outbox dispatcher is the sole retry owner after channel failure. | Verified by CI run 48878596134 on `7af487352e347d8904b2c3b035f0e4ead57e65cd`: 864 passed, 1 skipped, 5,464 assertions. Regression coverage includes late queue execution, expired manual retry, reschedule claim preservation and fresh-token dispatcher retry. |

The industry-catalog rollback workflow remains a new Draft, never a reactivation of old price rows. It still requires validation, renewal-impact replay, independent Maker–Checker approval and separate atomic publication.

## 2. P0 gates before production release

### A. MariaDB/InnoDB verification

**Not yet satisfied.** CI uses the normal in-memory SQLite configuration; the opt-in MariaDB suite has not been executed. The fresh read-only Hostinger audit on 2026-12-11 confirmed MariaDB `12.3.4-MariaDB-log`, InnoDB and `utf8mb4_unicode_ci`; all 91 observed base tables were InnoDB with `utf8mb4_unicode_ci`. The audit counted 153 foreign-key columns across 67 tables and 579 index entries across 91 indexed tables. This production schema inspection does not test MariaDB row-lock contention, deadlocks or concurrent transaction outcomes.

A guarded, opt-in local MariaDB harness is now present: `phpunit.mariadb.xml`, an explicit MariaDB branch in `tests/bootstrap.php`, `tests/Feature/MariaDbStorageEngineCompatibilityTest.php`, and the Herd PowerShell runner `scripts/testing/run-mariadb-tests.ps1`. The bootstrap blocks non-loopback hosts and requires a disposable local database and dedicated user named `bookresa_test_*`, with a non-empty local password; the default SQLite path is unchanged. See DOC/36.

**The new MariaDB harness has not yet been executed.** The P0 gate remains open until a local MariaDB 12.3.4 server passes the complete Unit/Feature suite and real multi-process tests exercise booking slot contention, duplicate invoice generation/settlement, outbox claims, catalog publish/rollback locks and deadlock recovery. This is separate from a successful SQLite CI run.

### B. Production migrations and schema

**Static/schema review improved; execution remains pending.** The 2026-12-11 Hostinger `migrate:status` showed 92 migration-history rows (latest batch 16), with eight candidate commercial migrations pending; the Candidate adds the ninth pending migration `2026_12_10_000001_create_booking_notification_deliveries_table.php`. Production has 7 tenants, 12 business types, 10 modules and 14 bookings. The four workspace feature-billing tables exist but contain zero rows; the four new industry pricing tables, both publication-history/version structures, and booking notification outbox are absent. Existing `bookings(id, tenant_id)` unique key and invoice-line selection FK/unique key were verified. The eight commercial migrations plus the ninth outbox migration were statically inspected against these facts; no partial DDL was observed in their target tables.

Required: take and verify a fresh backup, compare the exact candidate migration list with Hostinger `migrate:status`, inspect schema/index/FK state without writes, reconcile partial DDL, and only then schedule reviewed migrations in an approved window. Do not infer applied status from source or CI.

### C. Queue, scheduler and legacy backlog

**Short-window cadence evidenced; long-term alerting/legacy disposition remain open.** Hostinger logs recorded scheduler and `bookresa-live` worker invocations approximately once per minute from 20:37–20:54 UTC on 2026-12-11. The scheduler successfully ran `bookresa:generate-workspace-feature-invoices` at 20:50 UTC. The worker used `--stop-when-empty` and reported an empty queue. `failed_jobs` was zero. Sixteen jobs remain isolated in `default`: 8 `BookingNotification`, 6 `BusinessBookingNotification`, 2 `SupportReplyNotification`; they were not retried or deleted. Longer-term monitoring and confirmation of the hPanel scheduling source remain open. The live queue script's flags need alignment with the Candidate runbook during deployment.

Required: classify each old job individually; record why it is safe to process, discard or leave untouched. Verify worker cadence, scheduler cadence, due-command results, failure alerts and outbox status counts. Do not blindly retry the 16 legacy jobs.

### D. Recovery

**Backup archive created; restore not yet evidenced.** Encrypted database and `.env`/`storage/app` archives were created on 2026-12-11 as `bookresa-prod-20261211T210128Z`; the database archive contained 91 CREATE TABLE statements and both archives passed decryption plus gzip/tar integrity checks. The backup remains on the same Hostinger account and no isolated restore has been performed. Its passphrase was exposed in this conversation and must be rotated before relying on this copy; create a fresh encrypted backup and download it off-host before the restore drill. Never restore over live production.

### E. Kashier and funds flow

**Not yet end-to-end verified.** The opt-in Kashier Sandbox smoke test is the one skipped test in CI. No provider transaction is claimed.

Required: sandbox success, decline, timeout, duplicate, late settlement, retry, full/partial refund and chargeback scenarios, with signature, merchant, amount, currency and invoice ownership checks; reconcile provider records to internal Payment/Invoice/entitlement state with Finance.

### F. Commercial approval

**Not yet approved.** Finance/Product/Legal must approve real industry base prices, optional module prices, currencies, billing periods, effective dates, complimentary policies, group discounts, renewal treatment, tax/VAT, invoice wording, cancellation, proration, dunning, refund and chargeback policy. No live prices should be invented or activated by default.

Commission policy also requires explicit approval: rates, eligible sources, acquisition/renewal attribution windows, overrides, payout timing and refund treatment. Do not turn on existing config defaults simply because they exist.

### G. Customer journey

**Source exists; production journey remains unverified.** Signup accepts a server-calculated quote and terms and creates a 14-day trial; it does not charge the customer at signup. When the first post-trial invoice becomes due, the customer must initiate payment. The full Arabic/English and RTL/LTR browser journey through onboarding, trial, invoice, hosted payment, settlement, duplicate settlement and refund must be smoke-tested against a controlled tenant before paid launch.

## 3. P1 product and policy decisions

- **Industry deactivation:** current source now prevents new workspaces from quoting an inactive industry while existing workspaces can renew using effective renewal prices. Product/Finance must still define a sunset and migration process when renewal prices are removed or a whole industry is retired.
- **Global module deactivation:** define how existing customers using a globally disabled module are migrated, grandfathered or sunset. A global disable cannot silently strand paid entitlements or financial history.
- **Automatic charging:** off-session automatic card charging is not implemented by this release. The current workflow requires the customer to initiate invoice payment; do not market automatic renewal charging until implemented and provider-tested.
- **Billing lifecycle:** mid-cycle proration, cancellation timing, price-change notice, grace/dunning, partial refund and chargeback rules require explicit policy and implementation/acceptance.
- **Vertical completeness:** a registered module key is not proof of a finished specialist workflow. Validate clinics, dental, salons, barbers, gyms and training centers against their actual service, staff/resource, billing, customer and operational requirements.

## 4. P2 roadmap — do not market as shipped

Smart Configuration Recipes, CRM-linked Custom Offers and redemption, module dependency/conflict graph, bundles, trusted usage/capacity metering, safe industry switching and read-only pricing intelligence remain roadmap capabilities. WhatsApp Business/AI also needs completed Meta Tech Provider onboarding and real-number inbound-to-booking E2E before it can be represented as activated.

## 5. Documentation corrections made

- **DOC/README:** current code/CI checkpoint updated; 2026-12-09 snapshot relabelled historical.
- **DOC/15:** current candidate and CI evidence updated; SQLite-only CI vs MariaDB/InnoDB verification gap made explicit.
- **DOC/29:** rollback/publication status and legacy direct-write controls corrected; launch roadmap aligned to source vs production proof.
- **DOC/30 and DOC/31:** current addenda added/updated; older 2026-12-09 checkpoints clearly marked historical rather than silently deleted.
- **DOC/32:** delivery ledger updated with the per-channel retry and inactive-industry renewal fixes.
- **DOC/33:** the independent-channel retry rule now explicitly states that retrying one channel never reopens a failed sibling.
- **DOC/34:** latest CI SHA/count and the MariaDB verification gap recorded.
- **DOC/36:** guarded local MariaDB integration-test setup, execution instructions, updated production schema evidence and current CI checkpoint recorded; it does not claim a local MariaDB pass.
- **DOC/03:** the older ERD statement that publication/rollback were not wired is marked historical and superseded by the candidate source status.

## 6. Release decision

**Source/CI status: green for candidate revision `7af487352e347d8904b2c3b035f0e4ead57e65cd` (864 passed, 1 skipped, 5,464 assertions). Production Go/No-Go: not approved yet.**

Do not merge or deploy until the guarded MariaDB suite has passed on a Hostinger-version-matched local server, real concurrency/deadlock tests are recorded, and the exact production schema audit, queue/scheduler proof, legacy-job disposition, isolated restore rehearsal, provider sandbox matrix and Finance/Product/Legal approvals above have recorded evidence. Keep DOC/17 as the authority for production observations; update it only after those observations actually occur.
