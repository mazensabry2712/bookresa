<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_feature_billing_accounts', function (Blueprint $table): void {
            $table->foreignId('business_type_price_id')->nullable();
            $table->foreign('business_type_price_id', 'wfb_type_price_fk')
                ->references('id')
                ->on('business_type_prices')
                ->nullOnDelete();

            $table->string('base_subscription_status', 24)->nullable();
            $table->string('billing_period', 16)->nullable();
            $table->json('base_price_snapshot')->nullable();
            $table->timestamp('base_grace_ends_at')->nullable();

            $table->index(
                ['base_subscription_status', 'next_invoice_at'],
                'workspace_feature_base_subscription_due_idx',
            );
        });

        Schema::table('workspace_feature_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('adjustment_minor')
                ->default(0)
                ->after('discount_minor');
        });

        // Drop both constraints before replacing their shared composite index.
        // InnoDB may use that index to support either foreign key.
        Schema::table('workspace_feature_invoice_lines', function (Blueprint $table): void {
            $table->dropForeign(['invoice_id']);
            $table->dropForeign(['selection_id']);
        });

        Schema::table('workspace_feature_invoice_lines', function (Blueprint $table): void {
            $table->dropUnique('workspace_feature_invoice_line_selection_unique');
            $table->foreignId('selection_id')->nullable()->change();

            $table->string('line_type', 32)->default('module_addon');
            $table->string('line_key', 160)->nullable();

            $table->foreignId('business_type_price_id')->nullable();
            $table->foreign('business_type_price_id', 'wfil_type_price_fk')
                ->references('id')
                ->on('business_type_prices')
                ->nullOnDelete();

            $table->foreignId('business_type_module_price_id')->nullable();
            $table->foreign('business_type_module_price_id', 'wfil_bt_module_price_fk')
                ->references('id')
                ->on('business_type_module_prices')
                ->nullOnDelete();
        });

        DB::table('workspace_feature_invoice_lines')
            ->whereNotNull('selection_id')
            ->orderBy('id')
            ->chunkById(100, function ($lines): void {
                foreach ($lines as $line) {
                    DB::table('workspace_feature_invoice_lines')
                        ->where('id', $line->id)
                        ->update([
                            'line_key' => 'module-addon:'.$line->selection_id,
                        ]);
                }
            });

        Schema::table('workspace_feature_invoice_lines', function (Blueprint $table): void {
            $table->string('line_key', 160)->nullable(false)->change();
            $table->unique(
                ['invoice_id', 'line_key'],
                'workspace_feature_invoice_line_key_unique',
            );
            $table->index(
                'selection_id',
                'workspace_feature_invoice_lines_selection_idx',
            );
        });

        // Restore the original relationships after their supporting indexes exist.
        Schema::table('workspace_feature_invoice_lines', function (Blueprint $table): void {
            $table->foreign('invoice_id')
                ->references('id')
                ->on('workspace_feature_invoices')
                ->cascadeOnDelete();
            $table->foreign('selection_id')
                ->references('id')
                ->on('workspace_feature_selections')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (
            Schema::hasColumn('workspace_feature_invoice_lines', 'line_type')
            && DB::table('workspace_feature_invoice_lines')->where('line_type', '!=', 'module_addon')->exists()
        ) {
            throw new RuntimeException(
                'Cannot roll back industry base invoice lines while non-add-on invoice lines exist.',
            );
        }

        if (
            Schema::hasColumn('workspace_feature_invoice_lines', 'selection_id')
            && DB::table('workspace_feature_invoice_lines')->whereNull('selection_id')->exists()
        ) {
            throw new RuntimeException(
                'Cannot restore required feature selections while invoice lines without selections exist.',
            );
        }

        $indexExists = static function (string $tableName, string $indexName): bool {
            if (! Schema::hasTable($tableName)) {
                return false;
            }

            foreach (Schema::getIndexes($tableName) as $index) {
                if (($index['name'] ?? null) === $indexName) {
                    return true;
                }
            }

            return false;
        };

        $dropIndexIfExists = static function (string $tableName, string $indexName) use ($indexExists): void {
            if ($indexExists($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->dropIndex($indexName);
                });
            }
        };

        $dropColumnsIfExist = static function (string $tableName, array $columns): void {
            if (! Schema::hasTable($tableName)) {
                return;
            }

            $existingColumns = array_values(array_filter(
                $columns,
                static fn (string $column): bool => Schema::hasColumn($tableName, $column),
            ));

            if ($existingColumns !== []) {
                Schema::table($tableName, function (Blueprint $table) use ($existingColumns): void {
                    $table->dropColumn($existingColumns);
                });
            }
        };

        // Historical and partially rolled-back schemas may have different FK names.
        $dropForeignKeysForColumns = static function (string $tableName, array $columns): void {
            if (! Schema::hasTable($tableName)) {
                return;
            }

            foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
                $foreignKeyColumns = $foreignKey['columns'] ?? [];
                $name = $foreignKey['name'] ?? null;
                $dropName = is_string($name) && $name !== '' ? $name : $foreignKeyColumns;

                if (count(array_intersect($columns, $foreignKeyColumns)) > 0 && $dropName !== []) {
                    Schema::table($tableName, function (Blueprint $table) use ($dropName): void {
                        $table->dropForeign($dropName);
                    });
                }
            }
        };

        $linesTable = 'workspace_feature_invoice_lines';

        $dropForeignKeysForColumns($linesTable, [
            'invoice_id',
            'selection_id',
            'business_type_price_id',
            'business_type_module_price_id',
        ]);

        $dropIndexIfExists($linesTable, 'workspace_feature_invoice_line_key_unique');
        $dropIndexIfExists($linesTable, 'workspace_feature_invoice_lines_selection_idx');

        $dropColumnsIfExist($linesTable, [
            'line_type',
            'line_key',
            'business_type_price_id',
            'business_type_module_price_id',
        ]);

        if (Schema::hasColumn($linesTable, 'selection_id')) {
            Schema::table($linesTable, function (Blueprint $table): void {
                $table->foreignId('selection_id')
                    ->nullable(false)
                    ->change();
            });
        }

        if (! $indexExists($linesTable, 'workspace_feature_invoice_line_selection_unique')) {
            Schema::table($linesTable, function (Blueprint $table): void {
                $table->unique(
                    ['invoice_id', 'selection_id'],
                    'workspace_feature_invoice_line_selection_unique',
                );
            });
        }

        // Restore missing original relationships after their supporting index exists.
        Schema::table($linesTable, function (Blueprint $table): void {
            $table->foreign('invoice_id')
                ->references('id')
                ->on('workspace_feature_invoices')
                ->cascadeOnDelete();
            $table->foreign('selection_id')
                ->references('id')
                ->on('workspace_feature_selections')
                ->restrictOnDelete();
        });

        $dropColumnsIfExist('workspace_feature_invoices', ['adjustment_minor']);

        $accountsTable = 'workspace_feature_billing_accounts';

        $dropForeignKeysForColumns($accountsTable, ['business_type_price_id']);
        $dropIndexIfExists($accountsTable, 'workspace_feature_base_subscription_due_idx');
        $dropColumnsIfExist($accountsTable, [
            'business_type_price_id',
            'base_subscription_status',
            'billing_period',
            'base_price_snapshot',
            'base_grace_ends_at',
        ]);
    }
};
