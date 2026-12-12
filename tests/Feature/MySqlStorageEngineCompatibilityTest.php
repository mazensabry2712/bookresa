<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Keep this test discoverable in SQLite and MariaDB runs; execute only in MySQL mode.
if (getenv('BOOKRESA_TEST_DB_DRIVER') === 'mysql') {
    uses(RefreshDatabase::class);

    test('the local MySQL schema uses InnoDB utf8mb4 and enforced constraints', function (): void {
        expect(DB::getDriverName())->toBe('mysql');

        $server = DB::selectOne(
            <<<'SQL'
                SELECT
                    VERSION() AS server_version,
                    @@version_comment AS server_flavor,
                    @@default_storage_engine AS default_storage_engine,
                    @@character_set_server AS server_charset,
                    @@collation_server AS server_collation,
                    DATABASE() AS database_name
            SQL,
        );

        $database = DB::selectOne(
            <<<'SQL'
                SELECT
                    DEFAULT_CHARACTER_SET_NAME AS database_charset,
                    DEFAULT_COLLATION_NAME AS database_collation
                FROM information_schema.SCHEMATA
                WHERE SCHEMA_NAME = DATABASE()
            SQL,
        );

        $expectedVersion = (string) getenv('BOOKRESA_MYSQL_EXPECTED_VERSION');
        $expectedServerCollation = (string) getenv('BOOKRESA_MYSQL_SERVER_COLLATION');
        $expectedDatabaseCollation = (string) getenv('BOOKRESA_MYSQL_TEST_COLLATION');

        expect($expectedVersion)->toBe('8.0.46')
            ->and($expectedServerCollation)->toBe('utf8mb4_0900_ai_ci')
            ->and($expectedDatabaseCollation)->toBe('utf8mb4_unicode_ci')
            ->and((string) $server->server_version)->toBe($expectedVersion)
            ->and(stripos((string) $server->server_flavor, 'MySQL Community Server'))->not->toBeFalse()
            ->and(stripos((string) $server->server_flavor, 'MariaDB'))->toBeFalse()
            ->and(strcasecmp((string) $server->default_storage_engine, 'InnoDB'))->toBe(0)
            ->and($server->server_charset)->toBe('utf8mb4')
            ->and($server->server_collation)->toBe($expectedServerCollation)
            ->and($database)->not->toBeNull()
            ->and($database->database_charset)->toBe('utf8mb4')
            ->and($database->database_collation)->toBe($expectedDatabaseCollation)
            ->and($server->database_name)->toBe((string) getenv('BOOKRESA_MYSQL_TEST_DATABASE'));

        $tables = DB::select(
            <<<'SQL'
                SELECT
                    TABLE_NAME AS table_name,
                    ENGINE AS engine,
                    TABLE_COLLATION AS table_collation
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_TYPE = 'BASE TABLE'
                ORDER BY TABLE_NAME
            SQL,
        );

        expect($tables)->not->toBeEmpty();

        $nonInnoDbTables = collect($tables)
            ->filter(fn (object $table): bool => strcasecmp((string) $table->engine, 'InnoDB') !== 0)
            ->pluck('table_name')
            ->values()
            ->all();

        $nonMatchingCollations = collect($tables)
            ->filter(fn (object $table): bool => strcasecmp((string) $table->table_collation, $expectedDatabaseCollation) !== 0)
            ->pluck('table_name')
            ->values()
            ->all();

        $foreignKeyCount = (int) DB::selectOne(
            <<<'SQL'
                SELECT COUNT(*) AS aggregate
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                  AND REFERENCED_TABLE_NAME IS NOT NULL
            SQL,
        )->aggregate;

        $uniqueConstraintCount = (int) DB::selectOne(
            <<<'SQL'
                SELECT COUNT(*) AS aggregate
                FROM information_schema.TABLE_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = DATABASE()
                  AND CONSTRAINT_TYPE = 'UNIQUE'
            SQL,
        )->aggregate;

        expect($nonInnoDbTables)->toBe([])
            ->and($nonMatchingCollations)->toBe([])
            ->and($foreignKeyCount)->toBeGreaterThan(0)
            ->and($uniqueConstraintCount)->toBeGreaterThan(0);
    });
}
