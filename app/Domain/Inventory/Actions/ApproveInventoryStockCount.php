<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\InventoryStockCountStatus;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockCount;
use App\Domain\Inventory\Models\InventoryStockCountLine;
use App\Domain\Inventory\Models\InventoryWarehouseStock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApproveInventoryStockCount
{
    public function handle(InventoryStockCount $count, int $actorId): InventoryStockCount
    {
        return DB::transaction(function () use ($count, $actorId): InventoryStockCount {
            $locked = InventoryStockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== InventoryStockCountStatus::Submitted) {
                throw ValidationException::withMessages(['count' => 'Only a submitted stock count can be approved.']);
            }

            /** @var Collection<int, InventoryStockCountLine> $lines */
            $lines = $locked->lines()->orderBy('product_id')->lockForUpdate()->get();

            InventoryProduct::query()->whereIn('id', $lines->pluck('product_id'))->orderBy('id')->lockForUpdate()->get();
            foreach ($lines as $line) {
                $current = InventoryWarehouseStock::query()
                    ->where('warehouse_id', $locked->warehouse_id)
                    ->where('product_id', $line->product_id)
                    ->lockForUpdate()
                    ->value('stock_on_hand') ?? '0.000';

                if ($this->milli((string) $current) !== $this->milli((string) $line->system_quantity)) {
                    throw ValidationException::withMessages([
                        'count' => 'Stock changed after this count began. Start a fresh count before approval; no variance was posted.',
                    ]);
                }
            }

            $locked->forceFill([
                'status' => InventoryStockCountStatus::Approved,
                'approved_by' => $actorId,
                'approved_at' => now(),
            ])->save();

            return $locked->fresh(['warehouse', 'lines']);
        }, attempts: 3);
    }

    private function milli(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return ((int) $whole * 1000) + (int) str_pad($fraction, 3, '0');
    }
}
