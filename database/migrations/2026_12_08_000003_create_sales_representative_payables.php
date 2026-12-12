<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->ensurePayoutLedgerTables();
        $this->ensurePayablesTable();
        $this->ensurePayablePayoutItemsTable();
        $this->ensurePayablePayoutItemsIndexesAndForeignKeys();
    }

    private function ensurePayoutLedgerTables(): void
    {
        if (!Schema::hasTable('sales_commission_payouts')) {
            Schema::create('sales_commission_payouts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('representative_id')
                    ->constrained('sales_representatives')
                    ->restrictOnDelete();
                $table->char('currency', 3);
                $table->unsignedBigInteger('total_amount_minor');
                $table->string('payout_method', 24);
                $table->string('payout_reference', 128)->unique();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('paid_at');
                $table->timestamps();

                $table->index(
                    ['representative_id', 'currency', 'paid_at'],
                    'sales_commission_payouts_rep_paid_index',
                );
            });
        } else {
            $this->assertColumnsExist('sales_commission_payouts', [
                'id',
                'representative_id',
                'currency',
                'total_amount_minor',
                'payout_method',
                'payout_reference',
                'notes',
                'created_by',
                'paid_at',
                'created_at',
                'updated_at',
            ]);
        }

        if (!Schema::hasTable('sales_commission_payout_items')) {
            Schema::create('sales_commission_payout_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('payout_id')
                    ->constrained('sales_commission_payouts')
                    ->cascadeOnDelete();
                $table->foreignId('commission_id')
                    ->constrained('sales_commissions')
                    ->restrictOnDelete();
                $table->unsignedBigInteger('amount_minor');
                $table->timestamps();

                $table->unique(
                    ['payout_id', 'commission_id'],
                    'sales_commission_payout_items_unique',
                );
                $table->index('commission_id', 'sales_commission_payout_items_commission_index');
            });
        } else {
            $this->assertColumnsExist('sales_commission_payout_items', [
                'id',
                'payout_id',
                'commission_id',
                'amount_minor',
                'created_at',
                'updated_at',
            ]);
        }
    }

    private function ensurePayablesTable(): void
    {
        if (Schema::hasTable('sales_representative_payables')) {
            $this->assertColumnsExist('sales_representative_payables', [
                'id',
                'representative_id',
                'type',
                'description',
                'amount_minor',
                'paid_amount_minor',
                'currency',
                'status',
                'notes',
                'due_at',
                'created_by',
                'created_at',
                'updated_at',
            ]);

            return;
        }

        Schema::create('sales_representative_payables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('representative_id')
                ->constrained('sales_representatives')
                ->restrictOnDelete();
            $table->string('type', 40);
            $table->string('description', 160);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('paid_amount_minor')->default(0);
            $table->char('currency', 3);
            $table->string('status', 24)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->foreignId('created_by')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['representative_id', 'status'], 'sales_rep_payables_rep_status_idx');
            $table->index(['status', 'due_at'], 'sales_rep_payables_status_due_idx');
        });
    }

    private function ensurePayablePayoutItemsTable(): void
    {
        if (Schema::hasTable('sales_representative_payable_payout_items')) {
            $this->assertColumnsExist('sales_representative_payable_payout_items', [
                'id',
                'payout_id',
                'payable_id',
                'amount_minor',
                'created_at',
                'updated_at',
            ]);

            return;
        }

        Schema::create('sales_representative_payable_payout_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payout_id')
                ->constrained('sales_commission_payouts')
                ->cascadeOnDelete();
            $table->foreignId('payable_id')
                ->constrained('sales_representative_payables')
                ->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();

            $table->unique(['payout_id', 'payable_id'], 'sales_rep_payable_payout_unique');
            $table->index(['payable_id', 'created_at'], 'sales_rep_payable_payout_date_idx');
        });
    }

    private function ensurePayablePayoutItemsIndexesAndForeignKeys(): void
    {
        $tableName = 'sales_representative_payable_payout_items';
        $indexes = Schema::getIndexes($tableName);

        $hasUniquePair = collect($indexes)->contains(
            static fn (array $index): bool => ($index['unique'] ?? false)
                && ($index['columns'] ?? []) === ['payout_id', 'payable_id'],
        );

        if (!$hasUniquePair) {
            $hasDuplicates = DB::table($tableName)
                ->select('payout_id', 'payable_id')
                ->groupBy('payout_id', 'payable_id')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if ($hasDuplicates) {
                throw new RuntimeException(
                    'Cannot add the payable payout unique index because duplicate payout/payable pairs exist.',
                );
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->unique(['payout_id', 'payable_id'], 'sales_rep_payable_payout_unique');
            });
        }

        $indexes = Schema::getIndexes($tableName);
        $hasPayableDateIndex = collect($indexes)->contains(
            static fn (array $index): bool => ($index['columns'] ?? []) === ['payable_id', 'created_at'],
        );

        if (!$hasPayableDateIndex) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->index(['payable_id', 'created_at'], 'sales_rep_payable_payout_date_idx');
            });
        }

        $foreignKeys = Schema::getForeignKeys($tableName);

        $hasPayoutForeignKey = collect($foreignKeys)->contains(
            static fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['payout_id']
                && ($foreignKey['foreign_table'] ?? null) === 'sales_commission_payouts'
                && ($foreignKey['foreign_columns'] ?? []) === ['id'],
        );

        if (!$hasPayoutForeignKey) {
            $hasOrphanPayout = DB::table($tableName)
                ->leftJoin('sales_commission_payouts', 'sales_commission_payouts.id', '=', $tableName.'.payout_id')
                ->whereNull('sales_commission_payouts.id')
                ->exists();

            if ($hasOrphanPayout) {
                throw new RuntimeException(
                    'Cannot restore the payout foreign key because orphan payout references exist.',
                );
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreign('payout_id')
                    ->references('id')
                    ->on('sales_commission_payouts')
                    ->cascadeOnDelete();
            });
        }

        $foreignKeys = Schema::getForeignKeys($tableName);

        $hasPayableForeignKey = collect($foreignKeys)->contains(
            static fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['payable_id']
                && ($foreignKey['foreign_table'] ?? null) === 'sales_representative_payables'
                && ($foreignKey['foreign_columns'] ?? []) === ['id'],
        );

        if (!$hasPayableForeignKey) {
            $hasOrphanPayable = DB::table($tableName)
                ->leftJoin('sales_representative_payables', 'sales_representative_payables.id', '=', $tableName.'.payable_id')
                ->whereNull('sales_representative_payables.id')
                ->exists();

            if ($hasOrphanPayable) {
                throw new RuntimeException(
                    'Cannot restore the payable foreign key because orphan payable references exist.',
                );
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreign('payable_id')
                    ->references('id')
                    ->on('sales_representative_payables')
                    ->restrictOnDelete();
            });
        }
    }

    private function assertColumnsExist(string $tableName, array $requiredColumns): void
    {
        $missingColumns = array_values(array_diff(
            $requiredColumns,
            Schema::getColumnListing($tableName),
        ));

        if ($missingColumns !== []) {
            throw new RuntimeException(
                'Existing '.$tableName.' table is incomplete. Missing columns: '.implode(', ', $missingColumns),
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_representative_payable_payout_items');
        Schema::dropIfExists('sales_representative_payables');
    }
};
