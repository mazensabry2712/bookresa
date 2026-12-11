# BookResa — Release Readiness Audit — 2026-12-11

**Repository:** `mazensabry2712/bookresa`  
**Candidate branch:** `codex/commercial-release-closure-2026-12-10`  
**Base:** `main` at `1f562bdfc91c6a0c062a58dc56eecf64a92b823b`  
**Latest application-code revision audited:** `262111df2ccbc92c0ec28f502045e2a5a789d8e0`  
**CI:** [run 48868128446](https://github.com/mazensabry2712/bookresa/actions/runs/48868128446) — **863 passed, 1 skipped, 5,460 assertions**. PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed. The skipped test is the opt-in Kashier Sandbox smoke test.

**Latest guarded test-harness revision:** `cc3a1b0e585906818df20334d28f092a5254eb99`; CI run [48685205654](https://github.com/mazensabry2712/bookresa/actions/runs/48685205654) passed **860 passed, 1 skipped, 5,442 assertions** in 40.93 seconds. This run used the normal SQLite configuration; MariaDB-specific assertions remain unexecuted.

**Latest MariaDB-harness candidate revision:** `08bdf58059cf707c4b56f013057391be305e5503`; CI run [48686845804](https://github.com/mazensabry2712/bookresa/actions/runs/48686845804) passed **860 passed, 1 skipped, 5,442 assertions** in 27.53 seconds. The run uses SQLite and does not exercise MariaDB-specific PDO checks or migrations.

This audit reviews the release-candidate source and the documentation that describes it. It does not claim that the candidate has been merged, deployed, migrated or verified against Hostinger production.

## 1. Defects found and corrected in this review

| Finding | Correction | Verification |
|---|---|---|
| A terminally failed reminder channel could be reopened by the hourly staging command after an operator manually retried its sibling channel. | Reminder staging now treats an existing `failed` delivery as terminal. Manual retry reopens only the specific delivery ID selected by the operator. | Regression test: `manual retry of one channel does not reopen another terminally failed channel`; included in CI run 48680274707. |
| Deactivating an industry to stop new signups also blocked pricing quotes for existing workspaces at renewal. | The quote service now blocks inactive industries for new-workspace quotes while allowing renewal quotes for existing customers, subject to an effective renewal-scope price. | Regression test: `deactivating an industry blocks new quotes but preserves existing renewal quotes`; included in CI run 48680274707. |
| The rollback and release status had become inconsistent across the implementation checklist, product documents, ERD, execution plan and release closure. | Updated the source-of-truth addenda, marked older checkpoints as historical, and aligned the legacy-write, publication/rollback and operational boundaries. | Documentation changes are linked from DOC/README and summarized in this audit. |
| A delayed reminder job or manual retry could send after the appointment had passed; moving a booking could also leave the previous reminder claim held. | Delivery and manual retry now require a future appointment. A stale moved-booking delivery releases the old claim only if no new-start reminder is already staged. The outbox dispatcher is the sole retry owner after channel failure. | Verified by CI run 48868128446 on `262111df2ccbc92c0ec28f502045e2a5a789d8e0`: 863 passed, 1 skipped, 5,460 assertions. Regression coverage includes late queue execution, expired manual retry, reschedule claim preservation and fresh-token dispatcher retry. |

The industry-catalog rollback workflow remains a new Draft, never a reactivation of old price rows. It still requires validation, renewal-impact replay, independent Maker–Checker approval and separate atomic publication.

## 2. P0 gates before production release

### A. MariaDB/InnoDB verification

**Not yet satisfied.** Current CI still uses an in-memory SQLite database (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`). On 2026-12-11, a read-only SSH metadata query confirmed the production engine is MariaDB Server `12.3.4-MariaDB-log`, with InnoDB, utf8mb4 and utf8mb4_unicode_ci server defaults. This does not verify the production tables' actual engines/collations, migration state, foreign keys, indexes, row locks, deadlocks or transaction behavior.

A guarded, opt-in local MariaDB harness is now present: `phpunit.mariadb.xml`, an explicit MariaDB branch in `tests/bootstrap.php`, `tests/Feature/MariaDbStorageEngineCompatibilityTest.php`, and the Herd PowerShell runner `scripts/testing/run-mariadb-tests.ps1`. The bootstrap blocks non-loopback hosts and requires a disposable local database and dedicated user named `bookresa_test_*`, with a non-empty local password; the default SQLite path is unchanged. See DOC/36.

**The new MariaDB harness has not yet been executed.** The P0 gate remains open until a local MariaDB 12.3.4 server passes the complete Unit/Feature suite and real multi-process tests exercise booking slot contention, duplicate invoice generation/settlement, outbox claims, catalog publish/rollback locks and deadlock recovery. This is separate from a successful SQLite CI run.

### B. Production migrations and schema

**Not yet satisfied.** The last documented read-only production audit was on 2026-12-08 and covered 77 migration files and 43 expected tables at that time. The current candidate includes later commercial-governance migrations and `2026_12_10_000001_create_booking_notification_deliveries_table.php`.

Required: take and verify a fresh backup, compare the exact candidate migration list with Hostinger `migrate:status`, inspect schema/index/FK state without writes, reconcile partial DDL, and only then schedule reviewed migrations in an approved window. Do not infer applied status from source or CI.

### C. Queue, scheduler and legacy backlog

**Not yet production-verified.** New reminders use the isolated `bookresa-live` lane. Hostinger must prove the one-minute Laravel scheduler invocation and the dedicated worker (when the queue driver is database/redis). The old `default` backlog recorded in the last production audit contained 16 jobs (8 `BookingNotification`, 6 `BusinessBookingNotification`, 2 `SupportReplyNotification`).

Required: classify each old job individually; record why it is safe to process, discard or leave untouched. Verify worker cadence, scheduler cadence, due-command results, failure alerts and outbox status counts. Do not blindly retry the 16 legacy jobs.

### D. Recovery

**Not yet evidenced.** Rehearse database and private-file restoration together on an isolated target, verify application boot, tenant isolation and file integrity. Never test restore by overwriting live production storage or the live database.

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
- **DOC/36:** guarded local MariaDB integration-test setup, execution instructions and evidence boundary added; it does not claim a MariaDB pass.
- **DOC/03:** the older ERD statement that publication/rollback were not wired is marked historical and superseded by the candidate source status.

## 6. Release decision

**Source/CI status: green for candidate revision `262111df2ccbc92c0ec28f502045e2a5a789d8e0` (863 passed, 1 skipped, 5,460 assertions). Production Go/No-Go: not approved yet.**

Do not merge or deploy until the guarded MariaDB suite has passed on a Hostinger-version-matched local server, real concurrency/deadlock tests are recorded, and the exact production schema audit, queue/scheduler proof, legacy-job disposition, isolated restore rehearsal, provider sandbox matrix and Finance/Product/Legal approvals above have recorded evidence. Keep DOC/17 as the authority for production observations; update it only after those observations actually occur.
