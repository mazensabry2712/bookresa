<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Keep this test discoverable in normal CI, but execute its SQL only in MariaDB mode.
if (getenv('BOOKRESA_TEST_DB_DRIVER') === 'mariadb') {
    uses(RefreshDatabase::class);

    test('the Hostinger-matched MariaDB schema uses InnoDB utf8mb4 and enforced constraints', function (): void {
        expect(DB::getDriverName())->toBe('mariadb');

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

        $expectedVersion = (string) getenv('BOOKRESA_MARIADB_EXPECTED_VERSION');

        expect($expectedVersion)->not->toBeEmpty()
            ->and(str_starts_with((string) $server->server_version, $expectedVersion.'-MariaDB'))->toBeTrue()
            ->and(stripos((string) $server->server_flavor, 'MariaDB'))->not->toBeFalse()
            ->and(strcasecmp((string) $server->default_storage_engine, 'InnoDB'))->toBe(0)
            ->and($server->server_charset)->toBe('utf8mb4')
            ->and($server->server_collation)->toBe('utf8mb4_unicode_ci')
            ->and($database)->not->toBeNull()
            ->and($database->database_charset)->toBe('utf8mb4')
            ->and($database->database_collation)->toBe('utf8mb4_unicode_ci')
            ->and($server->database_name)->toBe((string) getenv('BOOKRESA_MARIADB_TEST_DATABASE'));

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
            ->filter(fn (object $table): bool => strcasecmp((string) $table->table_collation, 'utf8mb4_unicode_ci') !== 0)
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
