<?php

namespace App\\Domain\\Inventory\\Actions;

use App\\Domain\\Inventory\\Enums\\InventoryStockTransferStatus;
use App\\Domain\\Inventory\\Models\\InventoryProduct;
use App\\Domain\\Inventory\\Models\\InventoryStockTransfer;
use App\\Domain\\Inventory\\Models\\InventoryStockTransferLine;
use App\\Domain\\Inventory\\Models\\InventoryStockTransferReceipt;
use App\\Domain\\Inventory\\Models\\InventoryStockTransferReceiptLine;
use App\\Domain\\Inventory\\Models\\InventoryWarehouse;
use App\\Domain\\Tenant\\Services\\CurrentTenant;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use Illuminate\\Validation\\ValidationException;

final class ReceiveInventoryStockTransfer
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordInventoryStockMovement $recordMovement,
    ) {
    }

    /**
     * @param array{
     *     idempotency_key:string,
     *     lines:array<int, array{line_id:int|string, quantity:string}>,
     *     notes?:?string
     * } $data
     */
    public function handle(InventoryStockTransfer $transfer, array $data, int $actorId): InventoryStockTransferReceipt
    {
        $tenantId = $this->currentTenant->idOrFail();
        $lines = [];

        foreach ($data['lines'] as $line) {
            $lineId = (int) $line['line_id'];
            if (isset($lines[$lineId])) {
                throw ValidationException::withMessages(['lines' => 'A transfer line can appear only once per receipt.']);
            }

            $lines[$lineId] = $this->normalizeQuantity((string) $line['quantity']);
        }

        ksort($lines, SORT_NUMERIC);

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Enter at least one quantity that was physically received.']);
        }

        $payloadHash = hash('sha256', json_encode([
            'transfer_id' => (int) $transfer->getKey(),
            'lines' => $lines,
            'notes' => $data['notes'] ?? null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use (
            $transfer,
            $data,
            $actorId,
            $lines,
            $payloadHash,
            $tenantId,
        ): InventoryStockTransferReceipt {
            $lockedTransfer = InventoryStockTransfer::query()
                ->whereKey($transfer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $idempotencyKey = (string) $data['idempotency_key'];
            $existing = InventoryStockTransferReceipt::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if (
                    (int) $existing->transfer_id !== (int) $lockedTransfer->getKey()
                    || ! hash_equals($existing->payload_hash, $payloadHash)
                ) {
                    throw ValidationException::withMessages([
                        'receipt' => 'This receipt request key was already used with different transfer details.',
                    ]);
                }

                return $existing->load('lines');
            }

            if (! $lockedTransfer->status->canReceive()) {
                throw ValidationException::withMessages([
                    'transfer' => 'Only dispatched or partially received transfers can accept stock.',
                ]);
            }

            $warehouse = InventoryWarehouse::query()
                ->whereKey($lockedTransfer->destination_warehouse_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedLines = InventoryStockTransferLine::query()
                ->where('transfer_id', $lockedTransfer->getKey())
                ->whereIn('id', array_keys($lines))
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lockedLines->count() !== count($lines)) {
                throw ValidationException::withMessages([
                    'lines' => 'One or more selected lines do not belong to this transfer.',
                ]);
            }

            $productIds = $lockedLines->pluck('product_id')->map(static fn ($id): int => (int) $id)->unique()->sort()->values()->all();
            $products = InventoryProduct::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages(['lines' => 'A transfer product no longer belongs to this workspace.']);
            }

            $receiptNumber = 'TRR-'.now()->format('ymdHis').'-'.Str::upper(Str::random(6));
            $receipt = InventoryStockTransferReceipt::query()->create([
                'tenant_id' => $tenantId,
                'transfer_id' => $lockedTransfer->getKey(),
                'receipt_number' => $receiptNumber,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'received_at' => now(),
                'received_by' => $actorId,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($lines as $lineId => $quantity) {
                /** @var InventoryStockTransferLine $line */
                $line = $lockedLines->get($lineId);
                $requestedMilli = $this->toMilliUnits($quantity);
                $dispatchedMilli = $this->toMilliUnits((string) $line->dispatched_quantity);
                $receivedMilli = $this->toMilliUnits((string) $line->received_quantity);
                $remainingMilli = $dispatchedMilli - $receivedMilli;

                if ($requestedMilli <= 0 || $requestedMilli > $remainingMilli) {
                    throw ValidationException::withMessages([
                        'lines' => 'A receipt quantity must be positive and cannot exceed the quantity still in transit.',
                    ]);
                }

                /** @var InventoryProduct $product */
                $product = $products->get((int) $line->product_id);
                $movement = $this->recordMovement->handle($product, [
                    'type' => 'receipt',
                    'warehouse_id' => $warehouse->getKey(),
                    'quantity' => $quantity,
                    'idempotency_key' => (string) Str::uuid(),
                    'external_reference' => $receiptNumber,
                    'notes' => 'Inter-warehouse transfer '.$lockedTransfer->transfer_number.' · '.$receiptNumber,
                    'transfer_id' => $lockedTransfer->getKey(),
                    'transfer_receipt_id' => $receipt->getKey(),
                ], $actorId);

                InventoryStockTransferReceiptLine::query()->create([
                    'tenant_id' => $tenantId,
                    'receipt_id' => $receipt->getKey(),
                    'transfer_line_id' => $line->getKey(),
                    'product_id' => $product->getKey(),
                    'movement_id' => $movement->getKey(),
                    'quantity' => $quantity,
                ]);

                $line->forceFill([
                    'received_quantity' => $this->fromMilliUnits($receivedMilli + $requestedMilli),
                ])->save();
            }

            $hasOutstanding = InventoryStockTransferLine::query()
                ->where('transfer_id', $lockedTransfer->getKey())
                ->whereColumn('received_quantity', '<', 'dispatched_quantity')
                ->exists();

            $lockedTransfer->forceFill([
                'status' => $hasOutstanding
                    ? InventoryStockTransferStatus::PartiallyReceived
                    : InventoryStockTransferStatus::Received,
            ])->save();

            return $receipt->load('lines');
        }, attempts: 3);
    }

    private function normalizeQuantity(string $quantity): string
    {
        $quantity = trim($quantity);
        if (preg_match('/^(\\d{1,11})(?:\\.(\\d{1,3}))?$/', $quantity, $matches) === 0) {
            throw ValidationException::withMessages(['lines' => 'Enter a positive quantity with up to three decimal places.']);
        }

        $whole = ltrim($matches[1], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = rtrim($matches[2] ?? '', '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    private function toMilliUnits(string $value): int
    {
        if (preg_match('/^(\\d{1,11})(?:\\.(\\d{1,3}))?$/', $value, $matches) === 0) {
            throw ValidationException::withMessages(['lines' => 'A transfer quantity is invalid.']);
        }

        return ((int) $matches[1] * 1000) + (int) str_pad($matches[2] ?? '', 3, '0');
    }

    private function fromMilliUnits(int $value): string
    {
        return intdiv($value, 1000).'.'.str_pad((string) ($value % 1000), 3, '0', STR_PAD_LEFT);
    }
}
