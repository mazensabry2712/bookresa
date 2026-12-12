<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = 'sales_commissions';

        if (!Schema::hasTable($tableName)) {
            throw new RuntimeException('Cannot repair the sales commission ledger because sales_commissions does not exist.');
        }

        if (!Schema::hasColumn($tableName, 'subscription_id')) {
            throw new RuntimeException('Cannot repair the sales commission ledger because subscription_id does not exist.');
        }

        $subscriptionColumn = collect(Schema::getColumns($tableName))
            ->firstWhere('name', 'subscription_id');

        if ($subscriptionColumn === null) {
            throw new RuntimeException('Unable to inspect the sales_commissions.subscription_id column.');
        }

        $subscriptionForeignKeys = array_values(array_filter(
            Schema::getForeignKeys($tableName),
            static fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['subscription_id'],
        ));

        if (!($subscriptionColumn['nullable'] ?? false)) {
            foreach ($subscriptionForeignKeys as $foreignKey) {
                $name = $foreignKey['name'] ?? null;
                $dropName = is_string($name) && $name !== '' ? $name : ['subscription_id'];

                Schema::table($tableName, function (Blueprint $table) use ($dropName): void {
                    $table->dropForeign($dropName);
                });
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('subscription_id')->nullable()->change();
            });
        }

        $addedPaidAmountColumn = !Schema::hasColumn($tableName, 'paid_amount_minor');

        Schema::table($tableName, function (Blueprint $table) use ($tableName, $addedPaidAmountColumn): void {
            if (!Schema::hasColumn($tableName, 'payable_type')) {
                $table->string('payable_type')->nullable()->after('subscription_id');
            }

            if (!Schema::hasColumn($tableName, 'payable_id')) {
                $table->unsignedBigInteger('payable_id')->nullable()->after('payable_type');
            }

            if ($addedPaidAmountColumn) {
                $table->unsignedBigInteger('paid_amount_minor')->default(0)->after('amount_minor');
            }
        });

        $indexes = Schema::getIndexes($tableName);
        $hasPayableIndex = collect($indexes)->contains(
            static fn (array $index): bool => ($index['columns'] ?? []) === ['payable_type', 'payable_id'],
        );

        if (!$hasPayableIndex) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->index(['payable_type', 'payable_id'], 'sales_commissions_payable_index');
            });
        }

        $subscriptionForeignKeys = array_values(array_filter(
            Schema::getForeignKeys($tableName),
            static fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['subscription_id']
                && ($foreignKey['foreign_table'] ?? null) === 'subscriptions'
                && ($foreignKey['foreign_columns'] ?? []) === ['id'],
        ));

        if ($subscriptionForeignKeys === []) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreign('subscription_id', 'sales_commissions_subscription_id_foreign')
                    ->references('id')
                    ->on('subscriptions')
                    ->restrictOnDelete();
            });
        }

        if ($addedPaidAmountColumn) {
            DB::table($tableName)
                ->where('status', 'paid')
                ->update(['paid_amount_minor' => DB::raw('amount_minor')]);
        }

        if (
            Schema::hasColumn('payments', 'payable_type')
            && Schema::hasColumn('payments', 'payable_id')
            && Schema::hasColumn($tableName, 'payment_id')
        ) {
            DB::table($tableName)
                ->orderBy('id')
                ->chunkById(200, function ($commissions): void {
                    $payments = DB::table('payments')
                        ->whereIn('id', $commissions->pluck('payment_id')->all())
                        ->get(['id', 'payable_type', 'payable_id'])
                        ->keyBy('id');

                    foreach ($commissions as $commission) {
                        if ($commission->payable_type !== null && $commission->payable_id !== null) {
                            continue;
                        }

                        $payment = $payments->get($commission->payment_id);

                        if ($payment === null) {
                            continue;
                        }

                        DB::table('sales_commissions')
                            ->where('id', $commission->id)
                            ->update([
                                'payable_type' => $commission->payable_type ?? $payment->payable_type,
                                'payable_id' => $commission->payable_id ?? $payment->payable_id,
                            ]);
                    }
                });
        }
    }

    public function down(): void
    {
        // This recovery migration is intentionally forward-only to avoid removing recovered ledger data.
    }
};
