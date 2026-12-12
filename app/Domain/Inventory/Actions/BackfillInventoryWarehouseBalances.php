<?php

namespace App\Domain\Inventory\Actions;

use Illuminate\Support\Facades\DB;

final class BackfillInventoryWarehouseBalances
{
    public function handle(): void
    {
        DB::table('tenants')->select('id')->orderBy('id')->chunkById(200, function ($tenants): void {
            foreach ($tenants as $tenant) {
                $tenantId = (int) $tenant->id;
                $setting = DB::table('inventory_warehouse_settings')
                    ->where('tenant_id', $tenantId)
                    ->first();

                if ($setting === null) {
                    $now = now();
                    $warehouseId = (int) DB::table('inventory_warehouses')->insertGetId([
                        'tenant_id' => $tenantId,
                        'code' => 'MAIN',
                        'name' => json_encode([
                            'en' => 'Main Warehouse',
                            'ar' => 'المخزن الرئيسي',
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    DB::table('inventory_warehouse_settings')->insert([
                        'tenant_id' => $tenantId,
                        'default_warehouse_id' => $warehouseId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $warehouseId = (int) $setting->default_warehouse_id;
                }

                DB::table('inventory_products')
                    ->where('tenant_id', $tenantId)
                    ->orderBy('id')
                    ->chunkById(500, function ($products) use ($tenantId, $warehouseId): void {
                        $productIds = $products->pluck('id')->map(static fn ($id): int => (int) $id);
                        $existingIds = DB::table('inventory_warehouse_stocks')
                            ->where('tenant_id', $tenantId)
                            ->whereIn('product_id', $productIds)
                            ->pluck('product_id')
                            ->map(static fn ($id): int => (int) $id)
                            ->all();

                        $existing = array_fill_keys($existingIds, true);
                        $now = now();
                        $rows = [];

                        foreach ($products as $product) {
                            if (isset($existing[(int) $product->id])) {
                                continue;
                            }

                            $rows[] = [
                                'tenant_id' => $tenantId,
                                'warehouse_id' => $warehouseId,
                                'product_id' => (int) $product->id,
                                'stock_on_hand' => (string) $product->stock_on_hand,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }

                        if ($rows !== []) {
                            DB::table('inventory_warehouse_stocks')->insert($rows);
                        }
                    });

                DB::table('inventory_stock_movements')
                    ->where('tenant_id', $tenantId)
                    ->whereNull('warehouse_id')
                    ->orderBy('id')
                    ->chunkById(500, function ($movements) use ($tenantId, $warehouseId): void {
                        foreach ($movements as $movement) {
                            DB::table('inventory_stock_movements')
                                ->where('tenant_id', $tenantId)
                                ->where('id', $movement->id)
                                ->whereNull('warehouse_id')
                                ->update([
                                    'warehouse_id' => $warehouseId,
                                    'warehouse_quantity_before' => $movement->quantity_before,
                                    'warehouse_quantity_after' => $movement->quantity_after,
                                ]);
                        }
                    });

                DB::table('inventory_purchase_order_receipts')
                    ->where('tenant_id', $tenantId)
                    ->whereNull('warehouse_id')
                    ->update(['warehouse_id' => $warehouseId]);
            }
        });
    }
}
