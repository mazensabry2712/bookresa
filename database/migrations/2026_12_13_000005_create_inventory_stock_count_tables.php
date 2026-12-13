<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->string('count_number', 48);
            $table->string('status', 24)->default('counting');
            $table->timestamp('snapshot_at');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'count_number']);
            $table->index(['tenant_id', 'status', 'created_at'], 'inventory_stock_counts_status_date_idx');
            $table->foreign(['warehouse_id', 'tenant_id'], 'inventory_stock_counts_warehouse_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_warehouses')->restrictOnDelete();
        });

        Schema::create('inventory_stock_count_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('count_id');
            $table->unsignedBigInteger('product_id');
            $table->json('product_name_snapshot');
            $table->string('sku_snapshot', 64);
            $table->string('unit_snapshot', 20);
            $table->decimal('system_quantity', 14, 3)->unsigned();
            $table->decimal('counted_quantity', 14, 3)->unsigned()->nullable();
            $table->decimal('variance_quantity', 14, 3)->nullable();
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('counted_at')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('posting_idempotency_key')->nullable();
            $table->unsignedBigInteger('movement_id')->nullable();
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'count_id', 'product_id'], 'inventory_stock_count_lines_product_unique');
            $table->unique(['tenant_id', 'movement_id'], 'inventory_stock_count_lines_movement_unique');
            $table->index(['tenant_id', 'count_id'], 'inventory_stock_count_lines_count_idx');
            $table->foreign(['count_id', 'tenant_id'], 'inventory_stock_count_lines_count_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_counts')->restrictOnDelete();
            $table->foreign(['product_id', 'tenant_id'], 'inventory_stock_count_lines_product_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_products')->restrictOnDelete();
            $table->foreign(['movement_id', 'tenant_id'], 'inventory_stock_count_lines_movement_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_stock_movements')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_count_lines');
        Schema::dropIfExists('inventory_stock_counts');
    }
};
