# BookResa — Guarded MySQL Integration Test Runbook

**Created:** 2026-12-11  
**Scope:** local MySQL/MariaDB integration test execution from Windows PowerShell 5.1 using Laravel Herd.  
**Safety:** this runbook is for a disposable local test database only. It is not a production migration or Hostinger runbook.

## 1. What this adds

- `phpunit.mysql.xml` is a separate opt-in PHPUnit/Pest configuration. The existing `phpunit.xml` and default test behavior remain SQLite in-memory.
- `tests/bootstrap.php` selects MySQL only when `BOOKRESA_TEST_DB_DRIVER=mysql` is explicitly supplied.
- The bootstrap accepts only loopback IPs (`127.0.0.1` or `::1`), requires both the database and dedicated database user to match `bookresa_test_*`, requires a non-empty unique local password and `pdo_mysql`, and clears `DB_URL` so an inherited URL cannot redirect the test connection.
- `scripts/testing/run-mysql-tests.ps1` is a Windows PowerShell 5.1 runner that checks the Herd PHP CLI and the same local-host/database-name restrictions before invoking Pest.
- `tests/Feature/MySqlStorageEngineCompatibilityTest.php` verifies that migrated tables use InnoDB and utf8mb4 collations and that the migrated schema contains foreign keys and unique constraints.

The runner executes the Unit and Feature suites against the selected MySQL database. The MySQL-only InnoDB/utf8mb4/foreign-key/unique-constraint assertion is registered inside the Feature suite only when the MySQL test configuration is active. Tests using Laravel `RefreshDatabase` may create or rebuild tables and roll back test data. The database must be empty and disposable.

## 2. Match the Hostinger database engine first

Before choosing a local server version, inspect the actual Hostinger database metadata through phpMyAdmin using this read-only query:

```sql
SELECT
    VERSION() AS server_version,
    @@version_comment AS server_flavor,
    @@default_storage_engine AS default_storage_engine,
    @@character_set_server AS server_charset,
    @@collation_server AS server_collation;
```

Record the output privately. Use a local MySQL or MariaDB installation with the same database family and compatible major version. MySQL and MariaDB must not be treated as interchangeable version labels. This query reads server metadata only; it does not change production data or schema.

## 3. Create a disposable local test database

In the local database administration tool (not Hostinger production), create a dedicated empty database and user. Example for a local MySQL instance:

```sql
CREATE DATABASE `bookresa_test_local`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE USER 'bookresa_test_runner'@'127.0.0.1'
    IDENTIFIED BY 'REPLACE_WITH_A_UNIQUE_LOCAL_TEST_PASSWORD';

GRANT ALL PRIVILEGES ON `bookresa_test_local`.*
    TO 'bookresa_test_runner'@'127.0.0.1';
```

Use a unique local password. Do not reuse the BookResa production username/password, and do not create these test objects on the production database.

## 4. Run from PowerShell 5.1

From the BookResa repository, set the local connection values in the current PowerShell window. The password is not printed by the runner:

```powershell
$env:BOOKRESA_MYSQL_TEST_HOST = '127.0.0.1'
$env:BOOKRESA_MYSQL_TEST_PORT = '3306'
$env:BOOKRESA_MYSQL_TEST_DATABASE = 'bookresa_test_local'
$env:BOOKRESA_MYSQL_TEST_USERNAME = 'bookresa_test_runner'
$env:BOOKRESA_MYSQL_TEST_PASSWORD = 'REPLACE_WITH_YOUR_LOCAL_TEST_PASSWORD'

.\scripts\testing\run-mysql-tests.ps1
```

The runner uses the established Herd PHP CLI path:
`%USERPROFILE%\.config\herd\bin\php.bat`.

It restores its temporary `BOOKRESA_*` environment variables after execution. The PHP bootstrap separately enforces the local-host and `bookresa_test_*` checks, so bypassing the PowerShell runner does not bypass the main safety boundary.

## 5. What a pass proves — and what it does not

A successful run proves the current migration/test suite can execute on the selected local MySQL-compatible server and that the resulting schema passes the InnoDB, utf8mb4 and foreign-key assertions.

It does **not** by itself prove:

- the local database family/version exactly matches Hostinger;
- real multi-process booking contention, duplicate invoice/settlement races, outbox claim races, deadlock recovery or catalog publish/rollback locking;
- the Hostinger production schema matches the candidate migrations;
- production queue/Cron behavior, Kashier funds flow, backups or restore procedures.

Those remain separate release gates. Record the local server version, exact candidate commit, command output and test totals before treating this as acceptance evidence. A SQLite CI pass is not a substitute for this run, and a local MySQL pass is not proof that production has been migrated.

## 6. CI validation boundary

The candidate test-harness source revision `cc3a1b0e585906818df20334d28f092a5254eb99` passed GitHub Actions run [48685205654](https://github.com/mazensabry2712/bookresa/actions/runs/48685205654): **860 passed, 1 skipped, 5,442 assertions** in 40.93 seconds. PHPStan, PHP syntax scan, Pint, npm audit and Vite production build passed. This is the regular CI run with the default SQLite configuration. The MySQL-only compatibility test is conditionally not registered in that run, so the run validates the unchanged default suite and source formatting but is **not** a MySQL pass. Execute this runbook on a version-matched local MySQL/MariaDB instance to close the database-engine test gate.

## 7. Failure handling

- If the script rejects the host or database name, do not weaken the guard. Correct the local test connection instead.
- If `pdo_mysql` is missing, enable it for the exact Herd PHP CLI selected by the runner.
- If migrations or tests fail on MySQL, preserve the first complete exception and SQLSTATE, fix the underlying schema/query/test portability issue, and rerun the complete suite.
- Never point this runner at Hostinger or another remote database. The test suite is allowed to rebuild its dedicated database.
