<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'workspace_feature_selections';

    private const COLUMN = 'business_type_module_price_id';

    private const FOREIGN_KEY = 'wfs_bt_module_price_fk';

    public function up(): void
    {
        if (!Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->foreignId(self::COLUMN)
                    ->nullable()
                    ->after('module_price_id');
            });
        }

        $foreignKeyExists = collect(Schema::getForeignKeys(self::TABLE))->contains(
            static fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === [self::COLUMN]
                && ($foreignKey['foreign_table'] ?? null) === 'business_type_module_prices'
                && ($foreignKey['foreign_columns'] ?? []) === ['id'],
        );

        if ($foreignKeyExists) {
            return;
        }

        $hasOrphanedPrices = DB::table(self::TABLE)
            ->leftJoin(
                'business_type_module_prices',
                'business_type_module_prices.id',
                '=',
                self::TABLE.'.'.self::COLUMN,
            )
            ->whereNotNull(self::TABLE.'.'.self::COLUMN)
            ->whereNull('business_type_module_prices.id')
            ->exists();

        if ($hasOrphanedPrices) {
            throw new RuntimeException(
                'Cannot add the business type module price foreign key because orphaned selections exist.',
            );
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->foreign(self::COLUMN, self::FOREIGN_KEY)
                ->references('id')
                ->on('business_type_module_prices')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        foreach (Schema::getForeignKeys(self::TABLE) as $foreignKey) {
            if (($foreignKey['columns'] ?? []) !== [self::COLUMN]) {
                continue;
            }

            $name = $foreignKey['name'] ?? null;
            $dropName = is_string($name) && $name !== ''
                ? $name
                : [self::COLUMN];

            Schema::table(self::TABLE, function (Blueprint $table) use ($dropName): void {
                $table->dropForeign($dropName);
            });
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::COLUMN);
        });
    }
};
