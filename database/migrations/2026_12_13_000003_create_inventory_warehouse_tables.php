<?php

use App\Domain\Inventory\Actions\BackfillInventoryWarehouseBalances;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_warehouses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 32);
            $table->json('name');
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active', 'name'], 'inventory_warehouses_status_name_idx');
        });

        Schema::create('inventory_warehouse_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('default_warehouse_id');
            $table->timestamps();
        });

        Schema::create('inventory_warehouse_stocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('stock_on_hand', 14, 3)->unsigned()->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'warehouse_id', 'product_id'], 'inventory_warehouse_stocks_balance_unique');
            $table->index(['tenant_id', 'product_id'], 'inventory_warehouse_stocks_product_idx');
            $table->foreign(['warehouse_id', 'tenant_id'], 'inventory_warehouse_stocks_warehouse_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_warehouses')->restrictOnDelete();
            $table->foreign(['product_id', 'tenant_id'], 'inventory_warehouse_stocks_product_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_products')->restrictOnDelete();
        });

        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->decimal('warehouse_quantity_before', 14, 3)->unsigned()->default(0);
            $table->decimal('warehouse_quantity_after', 14, 3)->unsigned()->default(0);
            $table->index(['tenant_id', 'warehouse_id', 'recorded_at'], 'inventory_movements_warehouse_date_idx');
        });

        Schema::table('inventory_purchase_order_receipts', function (Blueprint $table): void {
            $table->unsignedBigInteger('warehouse_id')->nullable();
        });

        app(BackfillInventoryWarehouseBalances::class)->handle();

        Schema::table('inventory_warehouse_settings', function (Blueprint $table): void {
            $table->foreign(['default_warehouse_id', 'tenant_id'], 'inventory_warehouse_settings_default_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_warehouses')->restrictOnDelete();
        });

        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->foreign(['warehouse_id', 'tenant_id'], 'inventory_movements_warehouse_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_warehouses')->restrictOnDelete();
        });

        Schema::table('inventory_purchase_order_receipts', function (Blueprint $table): void {
            $table->foreign(['warehouse_id', 'tenant_id'], 'inventory_po_receipts_warehouse_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_warehouses')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_purchase_order_receipts', function (Blueprint $table): void {
            $table->dropForeign('inventory_po_receipts_warehouse_tenant_fk');
            $table->dropColumn('warehouse_id');
        });

        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->dropForeign('inventory_movements_warehouse_tenant_fk');
            $table->dropIndex('inventory_movements_warehouse_date_idx');
            $table->dropColumn(['warehouse_id', 'warehouse_quantity_before', 'warehouse_quantity_after']);
        });

        Schema::dropIfExists('inventory_warehouse_stocks');

        Schema::table('inventory_warehouse_settings', function (Blueprint $table): void {
            $table->dropForeign('inventory_warehouse_settings_default_tenant_fk');
        });

        Schema::dropIfExists('inventory_warehouse_settings');
        Schema::dropIfExists('inventory_warehouses');
    }
};
