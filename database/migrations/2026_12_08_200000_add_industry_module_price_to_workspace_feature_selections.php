<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_feature_selections', function (Blueprint $table): void {
            $table->foreignId('business_type_module_price_id')
                ->nullable()
                ->after('module_price_id')
                ->constrained('business_type_module_prices')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        $tableName = 'workspace_feature_selections';
        $columnName = 'business_type_module_price_id';

        if (!Schema::hasColumn($tableName, $columnName)) {
            return;
        }

        foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
            if (!in_array($columnName, $foreignKey['columns'] ?? [], true)) {
                continue;
            }

            $name = $foreignKey['name'] ?? null;
            $dropName = is_string($name) && $name !== ''
                ? $name
                : [$columnName];

            Schema::table($tableName, function (Blueprint $table) use ($dropName): void {
                $table->dropForeign($dropName);
            });
        }

        Schema::table($tableName, function (Blueprint $table) use ($columnName): void {
            $table->dropColumn($columnName);
        });
    }
};
