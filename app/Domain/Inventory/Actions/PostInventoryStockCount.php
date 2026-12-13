<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\InventoryMovementType;
use App\Domain\Inventory\Enums\InventoryStockCountStatus;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockCount;
use App\Domain\Inventory\Models\InventoryStockCountLine;
use App\Domain\Inventory\Models\InventoryWarehouseStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PostInventoryStockCount
{
    public function __construct(private readonly RecordInventoryStockMovement $recordMovement)
    {
    }

    public function handle(InventoryStockCount $count, int $actorId): InventoryStockCount
    {
        return DB::transaction(function () use ($count, $actorId): InventoryStockCount {
            $locked = InventoryStockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status === InventoryStockCountStatus::Posted) {
                return $locked->fresh(['warehouse', 'lines']);
            }
            if ($locked->status !== InventoryStockCountStatus::Approved) {
                throw ValidationException::withMessages(['count' => 'Approve the submitted stock count before posting its variances.']);
            }

            $lines = InventoryStockCountLine::query()->where('count_id', $locked->getKey())->orderBy('product_id')->lockForUpdate()->get();
            $products = InventoryProduct::query()->whereIn('id', $lines->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($lines as $line) {
                $current = InventoryWarehouseStock::query()
                    ->where('warehouse_id', $locked->warehouse_id)
                    ->where('product_id', $line->product_id)
                    ->lockForUpdate()
                    ->value('stock_on_hand') ?? '0.000';
                if ($this->milli((string) $current) !== $this->milli((string) $line->system_quantity)) {
                    throw ValidationException::withMessages([
                        'count' => 'Stock changed after approval. The count cannot be posted; start a new count.',
                    ]);
                }
            }

            foreach ($lines as $line) {
                if ($this->milli((string) $line->counted_quantity) === $this->milli((string) $line->system_quantity)) {
                    continue;
                }
                $product = $products->get((int) $line->product_id);
                if (! $product) {
                    throw ValidationException::withMessages(['count' => 'A counted product is no longer available in this workspace.']);
                }
                $key = $line->posting_idempotency_key ?: (string) Str::uuid();
                $movement = $this->recordMovement->handle($product, [
                    'type' => InventoryMovementType::Adjustment->value,
                    'warehouse_id' => $locked->warehouse_id,
                    'counted_quantity' => (string) $line->counted_quantity,
                    'idempotency_key' => $key,
                    'external_reference' => $locked->count_number,
                    'notes' => 'Approved stock count '.$locked->count_number.($line->notes ? ': '.$line->notes : ''),
                ], $actorId);
                $line->forceFill([
                    'posting_idempotency_key' => $key,
                    'movement_id' => $movement->getKey(),
                ])->save();
            }

            $locked->forceFill([
                'status' => InventoryStockCountStatus::Posted,
                'posted_by' => $actorId,
                'posted_at' => now(),
            ])->save();

            return $locked->fresh(['warehouse', 'lines.movement']);
        }, attempts: 3);
    }

    private function milli(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return ((int) $whole * 1000) + (int) str_pad($fraction, 3, '0');
    }
}
