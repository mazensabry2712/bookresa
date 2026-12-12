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

### CI additions

The GitHub Actions workflow now creates an isolated MariaDB 12.3.4 service with `utf8mb4_unicode_ci`, runs the complete Pest Unit/Feature suite using `phpunit.mariadb.xml`, then runs `scripts/testing/run-mariadb-concurrency.php`. That script uses independent PHP processes and synchronizes races for same-slot booking creation, duplicate invoice generation, Outbox dispatch claims, and a controlled InnoDB deadlock. These are implemented test gates; none is considered accepted until the latest run 3782 completes successfully.

The workflow also uses a per-branch concurrency group with `cancel-in-progress: true` to avoid running superseded candidate CI executions simultaneously.

# BookResa — MariaDB 12.3.4 Integration Tests

**Created:** 2026-12-11  
**Production database observed over SSH:** MariaDB Server 12.3.4, InnoDB, utf8mb4, utf8mb4_unicode_ci.  
**Scope:** local MariaDB integration testing from Windows PowerShell 5.1 using Laravel Herd.  
**Acceptance status:** Hostinger's server version was read-only verified over SSH; the local MariaDB 12.3.4 test suite has not yet been executed.  
**Safety:** this runbook is for a disposable local test database only. It is not a production migration or Hostinger runbook.

## 1. What this adds

- `phpunit.mariadb.xml` is a separate opt-in PHPUnit/Pest configuration. The default `phpunit.xml` continues to force SQLite in-memory.
- `tests/bootstrap.php` selects MariaDB only when `BOOKRESA_TEST_DB_DRIVER=mariadb` is explicitly supplied.
- Before Laravel boots or runs migrations, the bootstrap opens a direct PDO preflight connection and validates MariaDB 12.3.4, MariaDB server flavor, InnoDB, database identity, utf8mb4 and utf8mb4_unicode_ci. A mismatch stops before `RefreshDatabase` can touch tables.
- The bootstrap accepts only loopback IPs (`127.0.0.1` or `::1`), requires both database and dedicated user names to match `bookresa_test_*`, requires a non-empty local password and `pdo_mysql`, and clears `DB_URL` and `DB_SOCKET` so inherited connection settings cannot redirect the test connection.
- The bootstrap also checks `information_schema.TABLES` and refuses to proceed if the selected test database contains **any existing table or view**. This protects against `RefreshDatabase` rebuilding a reused database. The test database must start with zero schema objects; recreate the dedicated disposable database before every rerun, including after a failed migration attempt.
- Laravel connects through its explicit `mariadb` driver, not the generic `mysql` driver.
- `tests/Feature/MariaDbStorageEngineCompatibilityTest.php` checks the exact MariaDB 12.3.4 version family, MariaDB server flavor, InnoDB default and per-table engine, server/database/table charset and collation, plus foreign-key and unique-constraint presence.
- `scripts/testing/run-mariadb-tests.ps1` is a Windows PowerShell 5.1 runner using the established Herd PHP CLI path. It now runs the complete Pest Unit/Feature suite first, then automatically invokes `scripts/testing/run-mariadb-concurrency.php` against the same migrated disposable database.

The runner executes two stages in one invocation: (1) the full Unit/Feature suite through Pest and (2) independent-process booking-slot contention, concurrent invoice idempotency, Outbox claim and InnoDB deadlock-recovery checks. The concurrency stage reuses the schema created by the full suite and writes disposable test records into that same database. Laravel `RefreshDatabase` may create, rebuild and roll back test tables. The database must be empty and disposable at the start. The bootstrap rejects any pre-existing table or view before Laravel boots, but schema objects and concurrency fixtures created by a run remain afterward. **Recreate the dedicated local test database with zero tables/views before every fresh run**, including after a failed/partial migration, using only your local MariaDB administration tool. Never use the Hostinger production connection.

## 2. Production engine evidence

On 2026-12-11, the user ran a PHP bootstrap over Hostinger SSH from `~/domains/bookresa.com/public_html` using `/opt/alt/php84/usr/bin/php`. The read-only query returned:

| Metadata | Observed value |
|---|---|
| `VERSION()` | `12.3.4-MariaDB-log` |
| `@@version_comment` | `MariaDB Server` |
| `@@default_storage_engine` | `InnoDB` |
| `@@character_set_server` | `utf8mb4` |
| `@@collation_server` | `utf8mb4_unicode_ci` |

The expanded read-only audit at 2026-12-11 20:53 UTC also confirmed all 91 observed base tables use InnoDB and `utf8mb4_unicode_ci`; it counted 153 foreign-key columns across 67 tables and 579 index entries across 91 indexed tables. Migration history contained 92 rows with latest batch 16. Eight commercial migrations were pending on production; this Candidate adds the ninth outbox migration. Production counts were 7 tenants, 12 business types, 10 modules and 14 bookings. The four workspace feature-billing tables each had zero rows. The new industry-price tables, commercial/global version and publication tables, and `booking_notification_deliveries` were absent. The existing bookings composite unique key `(id, tenant_id)` and invoice-line selection FK/unique key were present. These are read-only schema observations, not proof that Candidate migrations have run or that MariaDB transaction concurrency passes.

Scheduler and worker logs showed approximately one-minute invocations from 20:37–20:54 UTC on 2026-12-11; invoice generation ran successfully at 20:50 UTC and the dedicated worker reported an empty queue. Sixteen historic `default` jobs remained. This short log window does not prove long-term monitoring or settle those jobs.

An encrypted production backup was created as `bookresa-prod-20261211T210128Z`; 91 CREATE TABLE statements and encrypted file/database archive integrity checks passed. No restore drill has been performed. The backup passphrase was exposed in the conversation, so this copy must not be treated as the final protected recovery copy: rotate the key, create a fresh backup, retain an off-host copy and test restore to an isolated target.

## 3. Prepare a matching local MariaDB instance

Install/run a **local MariaDB 12.3.4** server, not a generic MySQL server. For the proposed side-by-side Windows setup, keep the existing MySQL80 service on port 3306 untouched; install MariaDB as `MariaDBBookResa1234` on port `3307` with its own data directory. This MariaDB service is not installed yet. Do not select an installer upgrade of MySQL. The official [MariaDB downloads page](https://mariadb.com/downloads/) offers Community Server 12.3.4 and a Windows 64-bit download option; select that exact release rather than the latest 13.x line. Configure it with InnoDB and utf8mb4. Before testing, confirm the local server reports the expected version and flavor:

```sql
SELECT
    VERSION() AS server_version,
    @@version_comment AS server_flavor,
    @@default_storage_engine AS default_storage_engine,
    @@character_set_server AS server_charset,
    @@collation_server AS server_collation;
```

The suite rejects a server version that does not start with `12.3.4-MariaDB`, and verifies the schema/table collation is exactly `utf8mb4_unicode_ci`.

## 4. Create a disposable local test database and user

Run this only in your **local** MariaDB administration tool, never in Hostinger production:

```sql
CREATE DATABASE `bookresa_test_local`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE USER 'bookresa_test_runner'@'127.0.0.1'
    IDENTIFIED BY 'REPLACE_WITH_A_UNIQUE_LOCAL_TEST_PASSWORD';

GRANT ALL PRIVILEGES ON `bookresa_test_local`.*
    TO 'bookresa_test_runner'@'127.0.0.1';
```

Do not use the production username/password or a local root/application account. The runner and bootstrap both require the database and user names to start with `bookresa_test_`.

## 5. Run from Windows PowerShell 5.1

From the BookResa repository, set the disposable local connection values:

```powershell
$env:BOOKRESA_MARIADB_TEST_HOST = '127.0.0.1'
$env:BOOKRESA_MARIADB_TEST_PORT = '3307'
$env:BOOKRESA_MARIADB_TEST_DATABASE = 'bookresa_test_local'
$env:BOOKRESA_MARIADB_TEST_USERNAME = 'bookresa_test_runner'
$env:BOOKRESA_MARIADB_TEST_PASSWORD = 'REPLACE_WITH_YOUR_LOCAL_TEST_PASSWORD'

.\scripts\testing\run-mariadb-tests.ps1
```

The runner uses:
`%USERPROFILE%\.config\herd\bin\php.bat`.

The password is never printed. The script keeps its guarded `BOOKRESA_*` environment active for both test stages, then restores the caller's environment after execution. The PHP bootstrap independently enforces loopback-IP, dedicated database/user, password and `pdo_mysql` checks, then validates server version/engine/database collation and an empty schema over PDO **before Laravel migrations run**. The concurrency stage repeats its own MariaDB 12.3.4/InnoDB/utf8mb4/database-identity preflight. Bypassing the PowerShell runner does not bypass the PHP-side safety checks.

## 6. What a pass proves — and what it does not

A successful runner execution proves the current Unit/Feature migration/test suite runs on the exact MariaDB 12.3.4 version family, the resulting schema passes the InnoDB, utf8mb4_unicode_ci, foreign-key and unique-constraint assertions, and the multi-process booking/invoice/Outbox/deadlock checks complete with their expected outcomes.

It does **not** by itself prove:

- real multi-process booking-slot contention, duplicate invoice/settlement races, outbox claim races, commercial publish/rollback locks or deadlock recovery;
- the Hostinger production migration table and schema match the candidate;
- production queue/Cron behavior, Kashier funds flow, backups or restore procedures.

Those remain separate release gates. Record the local server output, exact candidate commit, full command output and test totals. A SQLite CI pass is not a MariaDB pass, and a local MariaDB pass is not proof that production has been migrated.

## 7. CI validation boundary

Latest candidate revision `7af487352e347d8904b2c3b035f0e4ead57e65cd` passed GitHub Actions run [48878596134](https://github.com/mazensabry2712/bookresa/actions/runs/48878596134): **864 passed, 1 skipped, 5,464 assertions in 44.93 seconds**. PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed. This run used the normal SQLite configuration; the opt-in MariaDB suite was not executed. It validates the default application suite, not MariaDB 12.3.4 compatibility.

## 8. Failure handling

- If the runner rejects the host or database/user name, correct the local disposable test setup; do not weaken the guards.
- If `pdo_mysql` is missing, enable it for the exact Herd PHP CLI selected by the runner.
- If the server version is not MariaDB 12.3.4, do not change the expected version to make the test green. Use a matching local server or record the version mismatch and keep the gate open.
- If migrations/tests fail, preserve the first complete exception and SQLSTATE. MariaDB DDL may leave schema objects after a partial migration; recreate only the dedicated local `bookresa_test_*` database so it is empty before rerunning. Do not weaken the empty-database guard or point the runner at an existing application database.
- Never point this runner at Hostinger or another remote database. `RefreshDatabase` is allowed to rebuild the dedicated test database.
