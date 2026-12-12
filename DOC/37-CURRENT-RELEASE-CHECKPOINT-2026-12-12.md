# BookResa — Current Release Checkpoint — 2026-12-12

**Status:** Candidate source/CI is green. Production release is **NO-GO** until the external acceptance gates below are evidenced and approved.

## Verified source and CI

| Item | Verified result |
|---|---|
| Candidate branch | `codex/commercial-release-closure-2026-12-10` |
| Exact CI-verified SHA | `41d181bedb5de00eabce4cf6690daebd28a24ef2` |
| GitHub Actions | [Run 48917787419](https://github.com/mazensabry2712/bookresa/actions/runs/48917012079) — completed successfully |
| Test totals | **867 passed, 1 skipped, 5,476 assertions** |
| Static analysis | PHPStan passed |
| PHP syntax | `app/`, `scripts/testing/` and `tests/` syntax scan passed |
| Formatting | Pint changed-file check passed |
| Dependency/build checks | Composer validation/install, npm audit and Vite production build passed |
| CI database | SQLite in-memory only; one `test` job |
| MariaDB CI | Removed from the workflow by design; no MariaDB service/job remains |

The last CI run verifies the exact source SHA above. The test report contains one skipped test; this checkpoint does not infer that it exercised a real Kashier transaction. CI success is not a production or database-engine certification.

## Branch and repository boundary

- GitHub comparison on 2026-12-12: candidate is **287 commits ahead and 0 behind** `main`.
- GitHub `main` remains `1f562bdfc91c6a0c062a58dc56eecf64a92b823b`; it was not changed by this work.
- No pull request exists for this candidate branch as of this checkpoint.
- Candidate changes remain on the release-candidate branch. No merge, production deployment, production migration, queue retry, Cron change, provider transaction or price publication was performed.
- The workflow contains only the SQLite `test` job and still runs on pushes to `main` and this candidate branch, plus pull requests targeting `main`.

## Database-engine verification

Production was last independently inspected read-only on **2026-12-11**. That audit observed Hostinger MariaDB `12.3.4-MariaDB-log`, InnoDB and `utf8mb4_unicode_ci`. This is evidence about the inspected production server/schema at that time, not a transaction/concurrency test.

The developer's local phpMyAdmin output on 2026-12-12 identifies **MySQL Community Server 8.0.46**, InnoDB, server charset `utf8mb4`, server collation `utf8mb4_0900_ai_ci`. This is a different database engine from production MariaDB and must not be called a MariaDB match.

A separate guarded secondary MySQL 8.0.46 path has now been added:

- `phpunit.mysql.xml` and a MySQL-specific branch in `tests/bootstrap.php`;
- `scripts/testing/run-mysql-tests.ps1` using Windows PowerShell 5.1 and Herd;
- `tests/Feature/MySqlStorageEngineCompatibilityTest.php`, which checks the MySQL identity, InnoDB, utf8mb4, database/table collation, foreign keys and unique constraints;
- [DOC/38](38-MYSQL-8.0.46-SECONDARY-COMPATIBILITY-TESTS.md) with safe setup instructions.

The MySQL bootstrap allows only loopback connections and a dedicated empty `bookresa_test_*` database/user, and verifies exact server identity/version/collation before migrations. It explicitly rejects `edubook_db`, remote hosts and non-empty schemas. The test database is configured with `utf8mb4_unicode_ci` to align with production's database collation even though the MySQL server default is `utf8mb4_0900_ai_ci`.

**MySQL 8.0.46 suite acceptance: not run.** The new files passed the current SQLite CI syntax/format/test checks, but no local MySQL test database has been created and no MySQL Unit/Feature suite has run. This is supplementary compatibility evidence only; it does not replace MariaDB 12.3.4 or its independent-process concurrency/deadlock checks.

The candidate still contains a guarded, opt-in local MariaDB 12.3.4 harness. The Windows Herd runner `scripts/testing/run-mariadb-tests.ps1` now performs both stages in one invocation: the complete Unit/Feature suite, then the independent-process concurrency harness. CI syntax-checks the PHP concurrency script, but the Windows runner itself has not yet been executed on the user's local MariaDB instance. The harness files are:

- `phpunit.mariadb.xml` and the explicit guarded branch in `tests/bootstrap.php`;
- `scripts/testing/run-mariadb-tests.ps1` for Windows PowerShell 5.1 and Herd;
- `scripts/testing/run-mariadb-concurrency.php` for independent-process booking, invoice, outbox and deadlock checks;
- `tests/Feature/MariaDbStorageEngineCompatibilityTest.php` for server/schema assertions.

**Acceptance status: not run / not accepted.** The local harness is not part of GitHub CI. It must use a dedicated, empty, disposable local database and a dedicated `bookresa_test_*` user on a loopback address. The bootstrap checks the MariaDB server/version/database/collation before allowing Laravel migrations. Never point it at Hostinger or an existing application database. Follow DOC/36 exactly and record the local server metadata, exact candidate SHA and full test totals.

SQLite is retained for fast continuous CI; it is not represented as a substitute for MariaDB/InnoDB verification.

## Production evidence boundary

The latest detailed Hostinger read-only audit available to this checkpoint is dated **2026-12-11** (see DOC/17 and DOC/35). It must not be presented as a fresh 2026-12-12 production verification.

That audit recorded:
- Hostinger checkout at `1f562bdfc91c6a0c062a58dc56eecf64a92b823b`, detached and clean at audit time;
- nine candidate migrations not yet applied at audit time: four commercial migrations dated 2026-12-08, four catalog/publication migrations dated 2026-12-09 and the booking-notification outbox migration dated 2026-12-10;
- sixteen legacy jobs in the `default` queue (8 `BookingNotification`, 6 `BusinessBookingNotification`, 2 `SupportReplyNotification`) which were intentionally left untouched;
- a backup created on the same Hostinger account whose passphrase was exposed in conversation and which had not been restore-tested.

Re-check live checkout, `migrate:status`, schema/index/FK state, queue counts and Cron configuration before any production operation. Do not assume those 2026-12-11 observations are unchanged.

## Remaining release gates — ordered

### P0 — Database and recovery
1. Create only the dedicated local `bookresa_test_local` database/user described in DOC/38, then run the MySQL 8.0.46 secondary Unit/Feature suite. Never use `edubook_db`.
2. Run the guarded full Unit/Feature suite on local MariaDB 12.3.4 against a freshly recreated, empty `bookresa_test_*` database.
3. Run the MariaDB multi-process booking-slot, duplicate invoice, Outbox claim and real InnoDB deadlock checks; preserve the complete output.
4. Create a fresh encrypted production backup with a new private passphrase, copy it off-host and restore both database and private files to an isolated target. Verify database objects/data, private assets and application boot without touching live production.
5. Re-audit the exact nine candidate migrations against the restored/current production schema and migration table. Review all column/index/FK changes and any partial DDL before scheduling an approved migration window. Never run `migrate --force` as a diagnostic.

### P0 — Payments and commercial authorization
5. Complete the real Kashier Sandbox matrix: success, decline, timeout, duplicate notification, late settlement, full/partial refund and reconciliation. Confirm signature, merchant/order ownership, amount and currency against the saved payable. A test double or skipped smoke test is not provider evidence.
6. Obtain written Finance/Product/Legal approval for industry prices, module prices, currencies, billing periods, discounts, renewal treatment, commission rates/attribution/payout controls, tax/VAT, invoice wording, cancellation, proration, grace/dunning, refunds and chargebacks.
7. Keep paid catalog publication and commission switches off until their policy and production controls are approved. The current `tax_calculation=not_configured` / zero-tax snapshot is not tax compliance. Off-session automatic card charging is not implemented.

### P0 — Production operations
8. Re-inspect and classify each legacy `default` queue payload individually. Do not blindly retry or delete the sixteen jobs recorded in the 2026-12-11 audit.
9. Verify Hostinger hPanel scheduler entries, dedicated `bookresa-live` worker cadence, due-command outcomes, failed-job handling and alerts over a sustained window. Source schedule declarations alone are not runtime proof.
10. Run controlled production-browser acceptance after a separately approved release: Arabic RTL / English LTR, mobile and desktop, keyboard/accessibility, onboarding, trial, invoice, hosted checkout, settlement, duplicate settlement, refund and entitlement outcomes.

### P1 — Launch readiness
11. Reconcile the actual vertical workflows for clinics, dental, salons, barbers, gyms and training centers; a registered module key alone does not prove specialist workflow completeness.
12. Complete Meta Tech Provider onboarding and real-number inbound-to-booking tests before describing the WhatsApp receptionist as activated.
13. Record exact release SHA, migration status, payment references, queue/Cron evidence, browser results, approvals and restore result in DOC/17 only after observing them.

## Release decision

**NO-GO for merge/deployment at this checkpoint.** Source and SQLite CI are green; the local MySQL 8.0.46 suite and exact MariaDB 12.3.4/concurrency acceptance remain open, along with recovery, live provider, commercial/legal approval, production operations and browser acceptance.

## Source-of-truth rules

- DOC/37: latest source/CI and ordered release gates.
- DOC/34–DOC/35: implementation and audit history, with this checkpoint superseding their older CI counts.
- DOC/36: local MariaDB 12.3.4 runner and safety instructions.
- DOC/38: secondary local MySQL 8.0.46 compatibility runner and safety instructions.
- DOC/17: production observations only; update only after fresh production evidence.
- DOC/33: notification outbox and worker operations.
