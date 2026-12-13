<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\InventoryStockCountStatus;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockCount;
use App\Domain\Inventory\Models\InventoryStockCountLine;
use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Inventory\Models\InventoryWarehouseStock;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateInventoryStockCount
{
    public function __construct(private readonly CurrentTenant $tenant)
    {
    }

    public function handle(int $warehouseId, int $actorId, ?string $notes = null): InventoryStockCount
    {
        $tenantId = $this->tenant->idOrFail();

        return DB::transaction(function () use ($warehouseId, $actorId, $notes, $tenantId): InventoryStockCount {
            $warehouse = InventoryWarehouse::query()->whereKey($warehouseId)->lockForUpdate()->firstOrFail();
            if (! $warehouse->is_active) {
                throw ValidationException::withMessages(['warehouse_id' => 'Choose an active warehouse for a new stock count.']);
            }

            $products = InventoryProduct::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'name', 'sku', 'unit']);

            if ($products->isEmpty()) {
                throw ValidationException::withMessages(['warehouse_id' => 'Add active inventory products before starting a stock count.']);
            }

            $balances = InventoryWarehouseStock::query()
                ->where('warehouse_id', $warehouse->getKey())
                ->whereIn('product_id', $products->modelKeys())
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $count = InventoryStockCount::query()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouse->getKey(),
                'count_number' => 'CNT-'.now()->format('ymd').'-'.Str::upper(Str::random(7)),
                'status' => InventoryStockCountStatus::Counting,
                'snapshot_at' => now(),
                'started_by' => $actorId,
                'notes' => $notes,
            ]);

            foreach ($products as $product) {
                InventoryStockCountLine::query()->create([
                    'tenant_id' => $tenantId,
                    'count_id' => $count->getKey(),
                    'product_id' => $product->getKey(),
                    'product_name_snapshot' => $product->name,
                    'sku_snapshot' => $product->sku,
                    'unit_snapshot' => $product->unit,
                    'system_quantity' => $balances->get($product->getKey())?->stock_on_hand ?? '0.000',
                ]);
            }

            return $count->load('warehouse', 'lines');
        }, attempts: 3);
    }
}
