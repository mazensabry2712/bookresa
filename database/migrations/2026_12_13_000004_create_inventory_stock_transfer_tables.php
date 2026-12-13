<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('source_warehouse_id');
            $table->unsignedBigInteger('destination_warehouse_id');
            $table->string('transfer_number', 48);
            $table->string('status', 24)->default('draft');
            $table->uuid('dispatch_idempotency_key')->nullable();
            $table->char('dispatch_payload_hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'transfer_number']);
            $table->unique(['tenant_id', 'dispatch_idempotency_key'], 'inventory_stock_transfers_dispatch_key_unique');
            $table->index(['tenant_id', 'status', 'created_at'], 'inventory_stock_transfers_status_date_idx');
            $table->foreign(['source_warehouse_id', 'tenant_id'], 'inventory_stock_transfers_source_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_warehouses')->restrictOnDelete();
            $table->foreign(['destination_warehouse_id', 'tenant_id'], 'inventory_stock_transfers_destination_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_warehouses')->restrictOnDelete();
        });

        Schema::create('inventory_stock_transfer_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('transfer_id');
            $table->unsignedBigInteger('product_id');
            $table->json('product_name_snapshot');
            $table->string('sku_snapshot', 64);
            $table->string('unit_snapshot', 20);
            $table->decimal('requested_quantity', 14, 3)->unsigned();
            $table->decimal('dispatched_quantity', 14, 3)->unsigned()->default(0);
            $table->decimal('received_quantity', 14, 3)->unsigned()->default(0);
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'transfer_id', 'product_id'], 'inventory_stock_transfer_lines_product_unique');
            $table->index(['tenant_id', 'transfer_id'], 'inventory_stock_transfer_lines_transfer_idx');
            $table->foreign(['transfer_id', 'tenant_id'], 'inventory_stock_transfer_lines_transfer_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_transfers')->restrictOnDelete();
            $table->foreign(['product_id', 'tenant_id'], 'inventory_stock_transfer_lines_product_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_products')->restrictOnDelete();
        });

        Schema::create('inventory_stock_transfer_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('transfer_id');
            $table->string('receipt_number', 48);
            $table->uuid('idempotency_key');
            $table->char('payload_hash', 64);
            $table->timestamp('received_at');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->unique(['id', 'transfer_id', 'tenant_id'], 'inventory_transfer_receipts_id_transfer_tenant_unique');
            $table->unique(['tenant_id', 'receipt_number'], 'inventory_transfer_receipts_tenant_number_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'inventory_transfer_receipts_idempotency_unique');
            $table->index(['tenant_id', 'transfer_id', 'received_at'], 'inventory_transfer_receipts_transfer_date_idx');
            $table->foreign(['transfer_id', 'tenant_id'], 'inventory_transfer_receipts_transfer_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_transfers')->restrictOnDelete();
        });

        Schema::create('inventory_stock_transfer_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('transfer_line_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('movement_id');
            $table->decimal('quantity', 14, 3)->unsigned();
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'receipt_id', 'transfer_line_id'], 'inventory_transfer_receipt_lines_line_unique');
            $table->unique(['tenant_id', 'movement_id'], 'inventory_transfer_receipt_lines_movement_unique');
            $table->index(['tenant_id', 'transfer_line_id'], 'inventory_transfer_receipt_lines_transfer_line_idx');
            $table->foreign(['receipt_id', 'tenant_id'], 'inventory_transfer_receipt_lines_receipt_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_transfer_receipts')->restrictOnDelete();
            $table->foreign(['transfer_line_id', 'tenant_id'], 'inventory_transfer_receipt_lines_transfer_line_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_transfer_lines')->restrictOnDelete();
            $table->foreign(['product_id', 'tenant_id'], 'inventory_transfer_receipt_lines_product_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_products')->restrictOnDelete();
            $table->foreign(['movement_id', 'tenant_id'], 'inventory_transfer_receipt_lines_movement_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_movements')->restrictOnDelete();
        });

        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->unsignedBigInteger('transfer_id')->nullable();
            $table->unsignedBigInteger('transfer_receipt_id')->nullable();
            $table->index(['tenant_id', 'transfer_id', 'recorded_at'], 'inventory_movements_transfer_date_idx');
            $table->foreign(['transfer_id', 'tenant_id'], 'inventory_movements_transfer_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_transfers')->restrictOnDelete();
            $table->foreign(['transfer_receipt_id', 'transfer_id', 'tenant_id'], 'inventory_movements_transfer_receipt_tenant_fk')
                ->references(['id', 'transfer_id', 'tenant_id'])->on('inventory_stock_transfer_receipts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->dropForeign('inventory_movements_transfer_receipt_tenant_fk');
            $table->dropForeign('inventory_movements_transfer_tenant_fk');
            $table->dropIndex('inventory_movements_transfer_date_idx');
            $table->dropColumn(['transfer_id', 'transfer_receipt_id']);
        });

        Schema::dropIfExists('inventory_stock_transfer_receipt_lines');
        Schema::dropIfExists('inventory_stock_transfer_receipts');
        Schema::dropIfExists('inventory_stock_transfer_lines');
        Schema::dropIfExists('inventory_stock_transfers');
    }
};
