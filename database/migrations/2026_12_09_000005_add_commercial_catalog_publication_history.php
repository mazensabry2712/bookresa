<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const VERSIONS_TABLE = 'commercial_catalog_versions';

    private const EVENTS_TABLE = 'commercial_catalog_publication_events';

    public function up(): void
    {
        $this->ensureColumn(self::VERSIONS_TABLE, 'source_snapshot', static function (Blueprint $table): void {
            $table->json('source_snapshot')->nullable()->after('snapshot');
        });

        $this->ensureColumn(self::VERSIONS_TABLE, 'source_checksum', static function (Blueprint $table): void {
            $table->char('source_checksum', 64)->nullable()->after('snapshot_checksum');
        });

        if (!Schema::hasTable(self::EVENTS_TABLE)) {
            Schema::create(self::EVENTS_TABLE, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('business_type_id');
                $table->unsignedBigInteger('version_id');
                $table->unsignedBigInteger('previous_published_version_id')->nullable();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('event_type', 24);
                $table->char('approved_candidate_checksum', 64);
                $table->char('published_snapshot_checksum', 64);
                $table->char('source_checksum', 64);
                $table->text('reason')->nullable();
                $table->timestamp('occurred_at');

                $table->unique('version_id', 'cc_pub_event_version_unique');
                $table->index(
                    ['business_type_id', 'event_type', 'occurred_at'],
                    'cc_pub_events_type_date_idx',
                );

                $table->foreign('business_type_id', 'cc_pub_event_business_type_fk')
                    ->references('id')
                    ->on('business_types')
                    ->restrictOnDelete();

                $table->foreign('version_id', 'cc_pub_event_version_fk')
                    ->references('id')
                    ->on(self::VERSIONS_TABLE)
                    ->restrictOnDelete();

                $table->foreign('previous_published_version_id', 'cc_pub_event_previous_fk')
                    ->references('id')
                    ->on(self::VERSIONS_TABLE)
                    ->nullOnDelete();

                $table->foreign('actor_user_id', 'cc_pub_event_actor_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }

        $this->ensureColumn(self::EVENTS_TABLE, 'business_type_id', static function (Blueprint $table): void {
            $table->unsignedBigInteger('business_type_id');
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'version_id', static function (Blueprint $table): void {
            $table->unsignedBigInteger('version_id');
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'previous_published_version_id', static function (Blueprint $table): void {
            $table->unsignedBigInteger('previous_published_version_id')->nullable();
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'actor_user_id', static function (Blueprint $table): void {
            $table->unsignedBigInteger('actor_user_id')->nullable();
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'event_type', static function (Blueprint $table): void {
            $table->string('event_type', 24);
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'approved_candidate_checksum', static function (Blueprint $table): void {
            $table->char('approved_candidate_checksum', 64);
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'published_snapshot_checksum', static function (Blueprint $table): void {
            $table->char('published_snapshot_checksum', 64);
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'source_checksum', static function (Blueprint $table): void {
            $table->char('source_checksum', 64);
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'reason', static function (Blueprint $table): void {
            $table->text('reason')->nullable();
        });

        $this->ensureColumn(self::EVENTS_TABLE, 'occurred_at', static function (Blueprint $table): void {
            $table->timestamp('occurred_at');
        });

        $this->ensureIndex(self::EVENTS_TABLE, ['version_id'], 'cc_pub_event_version_unique', true);
        $this->ensureIndex(
            self::EVENTS_TABLE,
            ['business_type_id', 'event_type', 'occurred_at'],
            'cc_pub_events_type_date_idx',
        );

        $this->ensureForeignKey(
            self::EVENTS_TABLE,
            ['business_type_id'],
            'business_types',
            ['id'],
            'cc_pub_event_business_type_fk',
            'restrict',
        );

        $this->ensureForeignKey(
            self::EVENTS_TABLE,
            ['version_id'],
            self::VERSIONS_TABLE,
            ['id'],
            'cc_pub_event_version_fk',
            'restrict',
        );

        $this->ensureForeignKey(
            self::EVENTS_TABLE,
            ['previous_published_version_id'],
            self::VERSIONS_TABLE,
            ['id'],
            'cc_pub_event_previous_fk',
            'set null',
        );

        $this->ensureForeignKey(
            self::EVENTS_TABLE,
            ['actor_user_id'],
            'users',
            ['id'],
            'cc_pub_event_actor_fk',
            'set null',
        );
    }

    private function ensureColumn(string $tableName, string $columnName, callable $definition): void
    {
        if (Schema::hasColumn($tableName, $columnName)) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($definition): void {
            $definition($table);
        });
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $referencedColumns
     */
    private function ensureForeignKey(
        string $tableName,
        array $columns,
        string $referencedTable,
        array $referencedColumns,
        string $name,
        string $onDelete,
    ): void {
        $exists = collect(Schema::getForeignKeys($tableName))->contains(
            static fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === $columns
                && ($foreignKey['foreign_table'] ?? null) === $referencedTable
                && ($foreignKey['foreign_columns'] ?? []) === $referencedColumns
                && strtolower((string) ($foreignKey['on_delete'] ?? '')) === $onDelete,
        );

        if ($exists) {
            return;
        }

        if (count($columns) !== 1 || count($referencedColumns) !== 1) {
            throw new RuntimeException('Unsupported foreign key definition in publication history migration.');
        }

        $column = $columns[0];
        $referencedColumn = $referencedColumns[0];

        $hasOrphans = DB::table($tableName)
            ->leftJoin(
                $referencedTable,
                $referencedTable.'.'.$referencedColumn,
                '=',
                $tableName.'.'.$column,
            )
            ->whereNotNull($tableName.'.'.$column)
            ->whereNull($referencedTable.'.'.$referencedColumn)
            ->exists();

        if ($hasOrphans) {
            throw new RuntimeException(
                'Cannot add '.$name.' because '.$tableName.'.'.$column.' contains orphaned references.',
            );
        }

        Schema::table($tableName, static function (Blueprint $table) use (
            $columns,
            $referencedTable,
            $referencedColumns,
            $name,
            $onDelete,
        ): void {
            $table->foreign($columns, $name)
                ->references($referencedColumns)
                ->on($referencedTable)
                ->onDelete($onDelete);
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function ensureIndex(string $tableName, array $columns, string $name, bool $unique = false): void
    {
        $exists = collect(Schema::getIndexes($tableName))->contains(
            static fn (array $index): bool => ($index['columns'] ?? []) === $columns
                && (bool) ($index['unique'] ?? false) === $unique,
        );

        if ($exists) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($columns, $name, $unique): void {
            if ($unique) {
                $table->unique($columns, $name);

                return;
            }

            $table->index($columns, $name);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::EVENTS_TABLE);

        if (!Schema::hasTable(self::VERSIONS_TABLE)) {
            return;
        }

        $columns = array_values(array_filter(
            ['source_snapshot', 'source_checksum'],
            static fn (string $column): bool => Schema::hasColumn(self::VERSIONS_TABLE, $column),
        ));

        if ($columns !== []) {
            Schema::table(self::VERSIONS_TABLE, static function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
