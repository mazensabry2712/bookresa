<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->json('name');
            $table->json('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->index(['tenant_id', 'sort_order']);
        });

        Schema::create('inventory_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('sku', 64);
            $table->string('barcode', 64)->nullable();
            $table->string('unit', 20)->default('piece');
            $table->unsignedBigInteger('cost_minor')->default(0);
            $table->unsignedBigInteger('selling_price_minor')->nullable();
            $table->char('currency', 3)->default('EGP');
            $table->decimal('stock_on_hand', 14, 3)->unsigned()->default(0);
            $table->decimal('reorder_level', 14, 3)->unsigned()->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'sku']);
            $table->unique(['tenant_id', 'barcode']);
            $table->index(['tenant_id', 'category_id', 'is_active']);
            $table->index(
                ['tenant_id', 'is_active', 'stock_on_hand', 'reorder_level'],
                'inventory_products_stock_alert_idx',
            );

            $table->foreign(
                ['category_id', 'tenant_id'],
                'inventory_products_category_tenant_fk',
            )
                ->references(['id', 'tenant_id'])
                ->on('inventory_categories')
                ->restrictOnDelete();
        });

        Schema::create('inventory_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 40);
            $table->char('idempotency_key', 36);
            $table->char('payload_hash', 64);
            $table->string('movement_type', 20);
            $table->decimal('quantity_delta', 14, 3);
            $table->decimal('quantity_before', 14, 3)->unsigned();
            $table->decimal('quantity_after', 14, 3)->unsigned();
            $table->json('product_name_snapshot');
            $table->string('sku_snapshot', 64);
            $table->unsignedBigInteger('unit_cost_minor')->nullable();
            $table->char('currency', 3);
            $table->string('external_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'reference']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'product_id', 'recorded_at']);
            $table->index(
                ['tenant_id', 'movement_type', 'recorded_at'],
                'inventory_movements_type_date_idx',
            );
            $table->index(['tenant_id', 'recorded_at']);

            $table->foreign(
                ['product_id', 'tenant_id'],
                'inventory_movements_product_tenant_fk',
            )
                ->references(['id', 'tenant_id'])
                ->on('inventory_products')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_movements');
        Schema::dropIfExists('inventory_products');
        Schema::dropIfExists('inventory_categories');
    }
};
