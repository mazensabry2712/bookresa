<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const TABLE = 'booking_commission_remittances';

    public function up(): void
    {
        // Split table creation from constraints so an interrupted MySQL DDL
        // migration can safely resume without dropping a partially-created table.
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id');
                $table->foreignId('booking_commission_allocation_id');
                $table->string('reference', 32);
                $table->string('type', 20);
                $table->unsignedBigInteger('amount_minor');
                $table->char('currency', 3);
                $table->string('external_reference', 128);
                $table->foreignId('recorded_by')->nullable();
                $table->timestamp('recorded_at');
                $table->text('notes')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        $this->ensureForeignKey(
            ['tenant_id'],
            'tenants',
            ['id'],
            'restrict',
            'booking_commission_remittances_tenant_fk',
            function (): void {
                Schema::table(self::TABLE, function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'booking_commission_remittances_tenant_fk')
                        ->references('id')
                        ->on('tenants')
                        ->restrictOnDelete();
                });
            },
        );

        $this->ensureForeignKey(
            ['booking_commission_allocation_id'],
            'booking_commission_allocations',
            ['id'],
            'restrict',
            'booking_commission_remittances_allocation_fk',
            function (): void {
                Schema::table(self::TABLE, function (Blueprint $table): void {
                    $table->foreign(
                        'booking_commission_allocation_id',
                        'booking_commission_remittances_allocation_fk',
                    )->references('id')
                        ->on('booking_commission_allocations')
                        ->restrictOnDelete();
                });
            },
        );

        $this->ensureForeignKey(
            ['recorded_by'],
            'users',
            ['id'],
            'set null',
            'booking_commission_remittances_recorded_by_fk',
            function (): void {
                Schema::table(self::TABLE, function (Blueprint $table): void {
                    $table->foreign('recorded_by', 'booking_commission_remittances_recorded_by_fk')
                        ->references('id')
                        ->on('users')
                        ->nullOnDelete();
                });
            },
        );

        $this->ensureIndex('booking_commission_remittances_reference_unique', function (): void {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'reference'],
                    'booking_commission_remittances_reference_unique',
                );
            });
        });

        $this->ensureIndex('booking_commission_remittances_external_reference_unique', function (): void {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'external_reference'],
                    'booking_commission_remittances_external_reference_unique',
                );
            });
        });

        $this->ensureIndex('booking_commission_remittances_allocation_type_index', function (): void {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->index(
                    ['tenant_id', 'booking_commission_allocation_id', 'type'],
                    'booking_commission_remittances_allocation_type_index',
                );
            });
        });
    }

    /**
     * Resume safely when MySQL created the table or some constraints before a DDL failure.
     *
     * @param  list<string>  $columns
     * @param  list<string>  $referencedColumns
     */
    private function ensureForeignKey(
        array $columns,
        string $referencedTable,
        array $referencedColumns,
        string $onDelete,
        string $name,
        \\Closure $definition,
    ): void {
        foreach (Schema::getForeignKeys(self::TABLE) as $foreignKey) {
            $actualColumns = array_map('strtolower', $foreignKey['columns'] ?? []);
            $actualReferencedColumns = array_map('strtolower', $foreignKey['foreign_columns'] ?? []);

            if (
                $actualColumns === array_map('strtolower', $columns)
                && strtolower($foreignKey['foreign_table'] ?? '') === strtolower($referencedTable)
                && $actualReferencedColumns === array_map('strtolower', $referencedColumns)
                && strtolower($foreignKey['on_delete'] ?? '') === strtolower($onDelete)
            ) {
                return;
            }
        }

        $definition();
    }

    private function ensureIndex(string $name, \\Closure $definition): void
    {
        if (! Schema::hasIndex(self::TABLE, $name)) {
            $definition();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
