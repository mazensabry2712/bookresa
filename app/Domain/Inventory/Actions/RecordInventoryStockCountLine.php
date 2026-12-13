<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\InventoryStockCountStatus;
use App\Domain\Inventory\Models\InventoryStockCount;
use App\Domain\Inventory\Models\InventoryStockCountLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecordInventoryStockCountLine
{
    public function handle(InventoryStockCount $count, int $lineId, string $quantity, ?string $notes, int $actorId): InventoryStockCountLine
    {
        return DB::transaction(function () use ($count, $lineId, $quantity, $notes, $actorId): InventoryStockCountLine {
            $locked = InventoryStockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== InventoryStockCountStatus::Counting) {
                throw ValidationException::withMessages(['count' => 'This stock count is no longer open for counting.']);
            }

            if (preg_match('/^\d{1,11}(?:\.\d{1,3})?$/', $quantity) !== 1) {
                throw ValidationException::withMessages(['counted_quantity' => 'Enter a non-negative quantity with up to three decimal places.']);
            }

            $line = InventoryStockCountLine::query()
                ->where('count_id', $locked->getKey())
                ->whereKey($lineId)
                ->lockForUpdate()
                ->firstOrFail();

            $line->forceFill([
                'counted_quantity' => $quantity,
                'variance_quantity' => $this->subtract($quantity, (string) $line->system_quantity),
                'counted_by' => $actorId,
                'counted_at' => now(),
                'notes' => $notes,
            ])->save();

            return $line;
        }, attempts: 3);
    }

    private function subtract(string $left, string $right): string
    {
        $toInt = static function (string $value): int {
            [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
            return ((int) $whole * 1000) + (int) str_pad($fraction, 3, '0');
        };
        $delta = $toInt($left) - $toInt($right);
        return ($delta < 0 ? '-' : '').intdiv(abs($delta), 1000).'.'.str_pad((string) (abs($delta) % 1000), 3, '0', STR_PAD_LEFT);
    }
}
