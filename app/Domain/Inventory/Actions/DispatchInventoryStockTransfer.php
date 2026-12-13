<?php

namespace App\\Domain\\Inventory\\Actions;

use App\\Domain\\Inventory\\Enums\\InventoryStockTransferStatus;
use App\\Domain\\Inventory\\Models\\InventoryProduct;
use App\\Domain\\Inventory\\Models\\InventoryStockTransfer;
use App\\Domain\\Inventory\\Models\\InventoryStockTransferLine;
use App\\Domain\\Inventory\\Models\\InventoryWarehouse;
use App\\Domain\\Inventory\\Models\\InventoryWarehouseStock;
use App\\Domain\\Tenant\\Services\\CurrentTenant;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use Illuminate\\Validation\\ValidationException;

final class DispatchInventoryStockTransfer
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordInventoryStockMovement $recordMovement,
    ) {
    }

    public function handle(InventoryStockTransfer $transfer, string $idempotencyKey, int $actorId): InventoryStockTransfer
    {
        $tenantId = $this->currentTenant->idOrFail();

        return DB::transaction(function () use ($transfer, $idempotencyKey, $actorId, $tenantId): InventoryStockTransfer {
            $lockedTransfer = InventoryStockTransfer::query()
                ->whereKey($transfer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lines = InventoryStockTransferLine::query()
                ->where('transfer_id', $lockedTransfer->getKey())
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            $payload = [
                'transfer_id' => (int) $lockedTransfer->getKey(),
                'source_warehouse_id' => (int) $lockedTransfer->source_warehouse_id,
                'destination_warehouse_id' => (int) $lockedTransfer->destination_warehouse_id,
                'lines' => $lines->map(fn (InventoryStockTransferLine $line): array => [
                    'line_id' => (int) $line->getKey(),
                    'product_id' => (int) $line->product_id,
                    'quantity' => (string) $line->requested_quantity,
                ])->all(),
            ];
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($lockedTransfer->status !== InventoryStockTransferStatus::Draft) {
                if (
                    $lockedTransfer->dispatch_idempotency_key === $idempotencyKey
                    && hash_equals((string) $lockedTransfer->dispatch_payload_hash, $payloadHash)
                ) {
                    return $lockedTransfer->load(['sourceWarehouse', 'destinationWarehouse', 'lines']);
                }

                throw ValidationException::withMessages([
                    'transfer' => 'Only an unchanged draft transfer can be dispatched. Refresh the transfer before trying again.',
                ]);
            }

            $keyOwner = InventoryStockTransfer::query()
                ->where('dispatch_idempotency_key', $idempotencyKey)
                ->whereKeyNot($lockedTransfer->getKey())
                ->exists();

            if ($keyOwner) {
                throw ValidationException::withMessages([
                    'transfer' => 'This dispatch request key has already been used. Refresh and try again.',
                ]);
            }

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['transfer' => 'A transfer must contain at least one product line.']);
            }

            if ((int) $lockedTransfer->source_warehouse_id === (int) $lockedTransfer->destination_warehouse_id) {
                throw ValidationException::withMessages(['destination_warehouse_id' => 'The source and destination warehouses must be different.']);
            }

            $source = InventoryWarehouse::query()
                ->whereKey($lockedTransfer->source_warehouse_id)
                ->lockForUpdate()
                ->firstOrFail();
            $destination = InventoryWarehouse::query()
                ->whereKey($lockedTransfer->destination_warehouse_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $source->is_active || ! $destination->is_active) {
                throw ValidationException::withMessages([
                    'transfer' => 'Both warehouses must be active when a transfer is dispatched.',
                ]);
            }

            $productIds = $lines->pluck('product_id')->map(static fn ($id): int => (int) $id)->all();
            $products = InventoryProduct::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages(['transfer' => 'A transfer product no longer belongs to this workspace.']);
            }

            foreach ($lines as $line) {
                $product = $products->get((int) $line->product_id);
                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'lines' => 'All products must remain active until the transfer is dispatched.',
                    ]);
                }

                $stock = InventoryWarehouseStock::query()
                    ->where('warehouse_id', $source->getKey())
                    ->where('product_id', $product->getKey())
                    ->lockForUpdate()
                    ->first();

                $available = $this->toMilliUnits((string) ($stock?->stock_on_hand ?? '0.000'));
                $requested = $this->toMilliUnits((string) $line->requested_quantity);

                if ($requested <= 0 || $requested > $available) {
                    throw ValidationException::withMessages([
                        'lines' => 'The source warehouse does not have enough stock for every requested transfer line.',
                    ]);
                }
            }

            foreach ($lines as $line) {
                /** @var InventoryProduct $product */
                $product = $products->get((int) $line->product_id);
                $quantity = (string) $line->requested_quantity;

                $this->recordMovement->handle($product, [
                    'type' => 'issue',
                    'warehouse_id' => $source->getKey(),
                    'quantity' => $quantity,
                    'idempotency_key' => (string) Str::uuid(),
                    'external_reference' => $lockedTransfer->transfer_number,
                    'notes' => 'Inter-warehouse transfer dispatch '.$lockedTransfer->transfer_number,
                    'transfer_id' => $lockedTransfer->getKey(),
                ], $actorId);

                $line->forceFill(['dispatched_quantity' => $quantity])->save();
            }

            $lockedTransfer->forceFill([
                'status' => InventoryStockTransferStatus::Dispatched,
                'dispatch_idempotency_key' => $idempotencyKey,
                'dispatch_payload_hash' => $payloadHash,
                'dispatched_by' => $actorId,
                'dispatched_at' => now(),
            ])->save();

            return $lockedTransfer->load(['sourceWarehouse', 'destinationWarehouse', 'lines']);
        }, attempts: 3);
    }

    private function toMilliUnits(string $value): int
    {
        if (preg_match('/^(\\d{1,11})(?:\\.(\\d{1,3}))?$/', $value, $matches) === 0) {
            throw ValidationException::withMessages(['lines' => 'A transfer quantity is invalid.']);
        }

        return ((int) $matches[1] * 1000) + (int) str_pad($matches[2] ?? '', 3, '0');
    }
}
