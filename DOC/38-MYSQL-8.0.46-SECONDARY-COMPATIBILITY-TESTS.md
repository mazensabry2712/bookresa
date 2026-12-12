# BookResa — Local MySQL 8.0.46 Secondary Compatibility Tests

**Created:** 2026-12-12  
**Purpose:** Exercise the current Laravel Unit/Feature suite against the developer's existing local MySQL 8.0.46 server without changing the application database or production.  
**Implementation CI:** release-candidate SHA `41d181bedb5de00eabce4cf6690daebd28a24ef2`, [GitHub Actions run 48917787419](https://github.com/mazensabry2712/bookresa/actions/runs/48917787419) passed **867 passed, 1 skipped, 5,476 assertions**; the run syntax-checks the PHP test source, applies Pint to the changed PHP file, and confirms the default SQLite suite remains green.  
**Local MySQL acceptance:** not run. The local database/user have not been created and the MySQL 8.0.46 suite has not been executed.

## 1. Observed local server

The developer provided this phpMyAdmin server metadata output:

| Metadata | Observed value |
|---|---|
| Server | MySQL Community Server - GPL |
| `VERSION()` | `8.0.46` |
| Default storage engine | `InnoDB` |
| Server character set | `utf8mb4` |
| Server collation | `utf8mb4_0900_ai_ci` |
| Currently selected database | `edubook_db` |

This is **MySQL**, not MariaDB. Do not change the MariaDB runner's expected engine/version to make this server pass. Do not point either runner at `edubook_db`; `RefreshDatabase` may create/rebuild tables, so that database is explicitly outside the accepted test boundary.

## 2. What this secondary suite proves

The dedicated runner `scripts/testing/run-mysql-tests.ps1` uses the PHP 8.4 CLI installed by Laravel Herd and runs the complete Unit/Feature suite with `phpunit.mysql.xml`.

The PHP bootstrap checks all of the following before Laravel starts or any test migration runs:

- loopback host only (`127.0.0.1` or `::1`);
- exact MySQL Community Server version `8.0.46`, and rejects MariaDB;
- InnoDB default engine, server charset `utf8mb4` and observed server collation `utf8mb4_0900_ai_ci`;
- dedicated database and user names matching `bookresa_test_*`;
- database charset `utf8mb4` and database collation `utf8mb4_unicode_ci`, matching the production schema collation;
- a non-empty dedicated test-user password and the `pdo_mysql` extension;
- an empty database schema (zero tables and views) before allowing test migrations.

The suite also checks that the migrated tables use InnoDB and `utf8mb4_unicode_ci`, and that foreign keys and unique constraints exist.

**Important boundary:** this is supplementary MySQL 8.0.46 compatibility evidence. It does not replace the exact production-matched MariaDB 12.3.4 suite or its independent-process booking, invoice, Outbox and InnoDB deadlock checks. The MySQL runner does not claim to execute those MariaDB concurrency scenarios.

## 3. Create a disposable local database and user

In phpMyAdmin connected to the **local MySQL server**, open SQL and run the following once. Choose a new unique password locally; do not reuse BookResa, other applications or Hostinger credentials.

```sql
CREATE DATABASE `bookresa_test_local`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE USER 'bookresa_test_runner'@'127.0.0.1'
    IDENTIFIED BY 'REPLACE_WITH_A_NEW_UNIQUE_LOCAL_PASSWORD';

GRANT ALL PRIVILEGES ON `bookresa_test_local`.*
    TO 'bookresa_test_runner'@'127.0.0.1';
```

This creates a separate test database/user. It does not change `edubook_db` or any production database.

Do not pre-create tables in `bookresa_test_local`. The PHP bootstrap rejects any existing table or view. Laravel migrations create the schema during the test run.

## 4. Run from Windows PowerShell 5.1

From the BookResa repository root:

```powershell
$env:BOOKRESA_MYSQL_TEST_HOST = '127.0.0.1'
$env:BOOKRESA_MYSQL_TEST_PORT = '3306'
$env:BOOKRESA_MYSQL_TEST_DATABASE = 'bookresa_test_local'
$env:BOOKRESA_MYSQL_TEST_USERNAME = 'bookresa_test_runner'
$env:BOOKRESA_MYSQL_TEST_PASSWORD = 'PASTE_THE_NEW_LOCAL_TEST_PASSWORD_HERE'

.\scripts\testing\run-mysql-tests.ps1
```

The runner verifies the Herd PHP CLI at `%USERPROFILE%\.config\herd\bin\php.bat`, requires `pdo_mysql`, never prints the password, and restores all `BOOKRESA_*` environment variables when finished.

The exact database name is checked again in PHP. Changing the target to `edubook_db`, another application database, a remote host or any non-`bookresa_test_*` name is blocked.

## 5. Re-run safety

The bootstrap refuses any pre-existing table or view. Laravel `RefreshDatabase` can create/rebuild the schema, and the resulting schema may remain in the disposable test database after the run. Before every new full run—including after a partial migration failure—drop and recreate **only** `bookresa_test_local` as an empty database, then rerun the SQL grants if needed.

Do not weaken the empty-database guard. Do not run the suite against the normal BookResa local database, `edubook_db`, Hostinger, or any existing application database.

## 6. Acceptance record

After a successful run, record:

- the exact candidate Git commit SHA;
- the server metadata above as returned at test time;
- full Unit/Feature totals and assertion count;
- any MariaDB-specific failures still open.

A MySQL 8.0.46 pass improves confidence in MySQL compatibility but does not close the MariaDB production-engine gate. A MariaDB 12.3.4 pass still requires its own guarded runner and concurrency checks.
