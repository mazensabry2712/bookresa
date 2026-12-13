<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\InventoryStockCountStatus;
use App\Domain\Inventory\Models\InventoryStockCount;
use App\Domain\Inventory\Models\InventoryStockCountLine;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SubmitInventoryStockCount
{
    public function handle(InventoryStockCount $count, int $actorId): InventoryStockCount
    {
        return DB::transaction(function () use ($count, $actorId): InventoryStockCount {
            $locked = InventoryStockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== InventoryStockCountStatus::Counting) {
                throw ValidationException::withMessages(['count' => 'Only an open stock count can be submitted.']);
            }

            /** @var Collection<int, InventoryStockCountLine> $lines */
            $lines = $locked->lines()->lockForUpdate()->get();
            if ($lines->isEmpty() || $lines->contains(fn ($line): bool => $line->counted_quantity === null)) {
                throw ValidationException::withMessages(['count' => 'Enter an actual quantity for every product before submitting the count.']);
            }

            $locked->forceFill([
                'status' => InventoryStockCountStatus::Submitted,
                'submitted_by' => $actorId,
                'submitted_at' => now(),
            ])->save();

            return $locked->fresh(['warehouse', 'lines']);
        }, attempts: 3);
    }
}
