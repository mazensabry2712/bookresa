<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Keep the assertion out of SQLite runs while still loading this file in the default Feature suite.
if (getenv('BOOKRESA_TEST_DB_DRIVER') === 'mysql') {
    uses(RefreshDatabase::class);

    test('the MySQL test schema uses InnoDB, utf8mb4, foreign keys and unique constraints', function (): void {
        expect(DB::getDriverName())->toBe('mysql');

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
            ->filter(fn (object $table): bool => strtolower((string) $table->engine) !== 'innodb')
            ->pluck('table_name')
            ->values()
            ->all();

        $nonUtf8mb4Tables = collect($tables)
            ->filter(fn (object $table): bool => ! str_starts_with(strtolower((string) $table->table_collation), 'utf8mb4_'))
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

        $serverMetadata = DB::selectOne('SELECT VERSION() AS server_version, @@version_comment AS server_flavor');
        $serverVersion = (string) $serverMetadata->server_version;
        $serverFlavor = (string) $serverMetadata->server_flavor;

        expect($nonInnoDbTables)->toBe([])
            ->and($nonUtf8mb4Tables)->toBe([])
            ->and($foreignKeyCount)->toBeGreaterThan(0)
            ->and($uniqueConstraintCount)->toBeGreaterThan(0)
            ->and($serverVersion)->not->toBeEmpty()
            ->and($serverFlavor)->not->toBeEmpty();
    });
}
