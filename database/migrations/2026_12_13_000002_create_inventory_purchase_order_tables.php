<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        // A failed MariaDB DDL statement can leave earlier CREATE TABLE statements committed.
        // Remove only empty tables from this still-pending migration, in reverse FK order.
        $partialTables = [
            'inventory_purchase_order_receipt_lines',
            'inventory_purchase_order_receipts',
            'inventory_purchase_order_lines',
            'inventory_purchase_orders',
        ];

        foreach ($partialTables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    "Cannot resume inventory purchase-order migration: {$table} contains records. "
                    .'No partial tables were dropped.'
                );
            }
        }

        foreach ($partialTables as $table) {
            Schema::dropIfExists($table);
        }

        $movementTenantIndexExists = DB::table('information_schema.statistics')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'inventory_stock_movements')
            ->where('INDEX_NAME', 'inventory_stock_movements_id_tenant_unique')
            ->exists();

        if (! $movementTenantIndexExists) {
            Schema::table('inventory_stock_movements', function (Blueprint $table): void {
                $table->unique(['id', 'tenant_id'], 'inventory_stock_movements_id_tenant_unique');
            });
        }

        Schema::create('inventory_purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id');
            $table->string('order_number', 48);
            $table->string('status', 24)->default('draft');
            $table->date('order_date');
            $table->date('expected_at')->nullable();
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'order_number']);
            $table->index(['tenant_id', 'status', 'order_date'], 'inventory_purchase_orders_status_date_idx');
            $table->foreign(['supplier_id', 'tenant_id'], 'inventory_purchase_orders_supplier_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_suppliers')->restrictOnDelete();
        });

        Schema::create('inventory_purchase_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('product_id');
            $table->json('product_name_snapshot');
            $table->string('sku_snapshot', 64);
            $table->string('supplier_sku', 64)->nullable();
            $table->string('unit_snapshot', 20);
            $table->decimal('ordered_quantity', 14, 3)->unsigned();
            $table->decimal('received_quantity', 14, 3)->unsigned()->default(0);
            $table->unsignedBigInteger('unit_cost_minor');
            $table->unsignedBigInteger('line_total_minor');
            $table->timestamps();
            $table->unique(['id', 'tenant_id']);
            $table->index(['tenant_id', 'purchase_order_id'], 'inventory_purchase_order_lines_order_idx');
            $table->foreign(['purchase_order_id', 'tenant_id'], 'inventory_purchase_order_lines_order_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_purchase_orders')->restrictOnDelete();
            $table->foreign(['product_id', 'tenant_id'], 'inventory_purchase_order_lines_product_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_products')->restrictOnDelete();
        });

        Schema::create('inventory_purchase_order_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('purchase_order_id');
            $table->string('receipt_number', 48);
            $table->uuid('idempotency_key');
            $table->char('payload_hash', 64);
            $table->string('supplier_delivery_reference', 120)->nullable();
            $table->timestamp('received_at');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'receipt_number'], 'inventory_po_receipts_tenant_number_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'inventory_po_receipts_idempotency_unique');
            $table->index(['tenant_id', 'purchase_order_id', 'received_at'], 'inventory_purchase_order_receipts_order_idx');
            $table->foreign(['purchase_order_id', 'tenant_id'], 'inventory_purchase_order_receipts_order_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_purchase_orders')->restrictOnDelete();
        });

        Schema::create('inventory_purchase_order_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('purchase_order_line_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('movement_id');
            $table->decimal('quantity', 14, 3)->unsigned();
            $table->unsignedBigInteger('unit_cost_minor');
            $table->char('currency', 3);
            $table->timestamps();
            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'receipt_id', 'purchase_order_line_id'], 'inventory_po_receipt_lines_line_unique');
            $table->unique(['tenant_id', 'movement_id'], 'inventory_po_receipt_lines_movement_unique');
            $table->index(['tenant_id', 'purchase_order_line_id'], 'inventory_po_receipt_lines_order_line_idx');
            $table->foreign(['receipt_id', 'tenant_id'], 'inventory_po_receipt_lines_receipt_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_purchase_order_receipts')->restrictOnDelete();
            $table->foreign(['purchase_order_line_id', 'tenant_id'], 'inventory_po_receipt_lines_order_line_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_purchase_order_lines')->restrictOnDelete();
            $table->foreign(['product_id', 'tenant_id'], 'inventory_po_receipt_lines_product_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_products')->restrictOnDelete();
            $table->foreign(['movement_id', 'tenant_id'], 'inventory_po_receipt_lines_movement_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_movements')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_purchase_order_receipt_lines');
        Schema::dropIfExists('inventory_purchase_order_receipts');
        Schema::dropIfExists('inventory_purchase_order_lines');
        Schema::dropIfExists('inventory_purchase_orders');

        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->dropUnique('inventory_stock_movements_id_tenant_unique');
        });
    }
};
