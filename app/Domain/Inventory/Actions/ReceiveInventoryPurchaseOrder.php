<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\InventoryPurchaseOrderStatus;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryPurchaseOrder;
use App\Domain\Inventory\Models\InventoryPurchaseOrderLine;
use App\Domain\Inventory\Models\InventoryPurchaseOrderReceipt;
use App\Domain\Inventory\Models\InventoryPurchaseOrderReceiptLine;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReceiveInventoryPurchaseOrder
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordInventoryStockMovement $recordMovement,
        private readonly ResolveInventoryWarehouse $resolveWarehouse,
    ) {
    }

    /**
     * @param array{
     *     idempotency_key:string,
     *     lines:array<int, array{line_id:int|string, quantity:string}>,
     *     supplier_delivery_reference?:?string,
     *     notes?:?string
     * } $data
     */
    public function handle(InventoryPurchaseOrder $purchaseOrder, array $data, int $actorId): InventoryPurchaseOrderReceipt
    {
        $this->currentTenant->idOrFail();
        $lines = [];

        foreach ($data['lines'] as $line) {
            $lineId = (int) $line['line_id'];
            if (isset($lines[$lineId])) {
                throw ValidationException::withMessages(['lines' => 'A purchase-order line can appear only once per receipt.']);
            }

            $lines[$lineId] = $this->normalizeQuantity((string) $line['quantity']);
        }

        ksort($lines, SORT_NUMERIC);

        $receiptPayload = [
            'purchase_order_id' => (int) $purchaseOrder->getKey(),
            'lines' => $lines,
            'supplier_delivery_reference' => $data['supplier_delivery_reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
        if (array_key_exists('warehouse_id', $data)) {
            $receiptPayload['warehouse_id'] = (int) $data['warehouse_id'];
        }
        $payloadHash = hash('sha256', json_encode($receiptPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use (
            $purchaseOrder,
            $data,
            $actorId,
            $lines,
            $payloadHash,
        ): InventoryPurchaseOrderReceipt {
            $lockedOrder = InventoryPurchaseOrder::query()
                ->whereKey($purchaseOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $idempotencyKey = (string) $data['idempotency_key'];
            $existing = InventoryPurchaseOrderReceipt::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if (hash_equals($existing->payload_hash, $payloadHash) === false) {
                    throw ValidationException::withMessages([
                        'receipt' => 'This receipt request key was already used with different quantities or details.',
                    ]);
                }

                return $existing->load('lines');
            }

            if ($lockedOrder->status->canReceive() === false) {
                throw ValidationException::withMessages([
                    'purchase_order' => 'Only approved or partially received purchase orders can receive stock.',
                ]);
            }

            $lockedLines = $lockedOrder->lines()
                ->whereIn('id', array_keys($lines))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lockedLines->count() !== count($lines)) {
                throw ValidationException::withMessages([
                    'lines' => 'One or more selected lines do not belong to this purchase order.',
                ]);
            }

            $warehouse = $this->resolveWarehouse->handle(
                isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null,
            );
            $receiptNumber = 'GRN-'.now()->format('ymdHis').'-'.Str::upper(Str::random(6));
            $receipt = InventoryPurchaseOrderReceipt::query()->create([
                'purchase_order_id' => $lockedOrder->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'receipt_number' => $receiptNumber,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'supplier_delivery_reference' => $data['supplier_delivery_reference'] ?? null,
                'received_at' => now(),
                'received_by' => $actorId,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($lines as $lineId => $quantity) {
                /** @var InventoryPurchaseOrderLine $orderLine */
                $orderLine = $lockedLines->get($lineId);
                $requestedMilli = $this->toMilliUnits($quantity);
                $orderedMilli = $this->toMilliUnits((string) $orderLine->ordered_quantity);
                $receivedMilli = $this->toMilliUnits((string) $orderLine->received_quantity);
                $remainingMilli = $orderedMilli - $receivedMilli;

                if ($requestedMilli <= 0 || $requestedMilli > $remainingMilli) {
                    throw ValidationException::withMessages([
                        'lines' => 'A receipt quantity must be positive and cannot exceed the outstanding quantity.',
                    ]);
                }

                $product = InventoryProduct::query()
                    ->whereKey($orderLine->product_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($product->currency !== $lockedOrder->currency) {
                    throw ValidationException::withMessages([
                        'purchase_order' => 'The product currency changed after approval. Review the product before receiving this order.',
                    ]);
                }

                $movement = $this->recordMovement->handle($product, [
                    'type' => 'receipt',
                    'warehouse_id' => $warehouse->getKey(),
                    'quantity' => $quantity,
                    'idempotency_key' => (string) Str::uuid(),
                    'external_reference' => $receiptNumber,
                    'notes' => 'Purchase order '.$lockedOrder->order_number.' · '.$receiptNumber,
                    'unit_cost_minor' => $orderLine->unit_cost_minor,
                    'currency' => $lockedOrder->currency,
                ], $actorId);

                InventoryPurchaseOrderReceiptLine::query()->create([
                    'receipt_id' => $receipt->getKey(),
                    'purchase_order_line_id' => $orderLine->getKey(),
                    'product_id' => $product->getKey(),
                    'movement_id' => $movement->getKey(),
                    'quantity' => $quantity,
                    'unit_cost_minor' => $orderLine->unit_cost_minor,
                    'currency' => $lockedOrder->currency,
                ]);

                $orderLine->forceFill([
                    'received_quantity' => $this->fromMilliUnits($receivedMilli + $requestedMilli),
                ])->save();
            }

            $hasOutstanding = $lockedOrder->lines()
                ->whereColumn('received_quantity', '<', 'ordered_quantity')
                ->exists();

            $lockedOrder->forceFill([
                'status' => $hasOutstanding
                    ? InventoryPurchaseOrderStatus::PartiallyReceived
                    : InventoryPurchaseOrderStatus::Received,
            ])->save();

            return $receipt->load('lines');
        }, attempts: 3);
    }

    private function normalizeQuantity(string $quantity): string
    {
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/', trim($quantity), $matches) === 0) {
            throw ValidationException::withMessages(['lines' => 'Enter a positive quantity with up to three decimal places.']);
        }

        $whole = ltrim($matches[1], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = rtrim($matches[2] ?? '', '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    private function toMilliUnits(string $value): int
    {
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/', $value, $matches) === 0) {
            throw ValidationException::withMessages(['lines' => 'A purchase-order quantity is invalid.']);
        }

        return ((int) $matches[1] * 1000) + (int) str_pad($matches[2] ?? '', 3, '0');
    }

    private function fromMilliUnits(int $value): string
    {
        return intdiv($value, 1000).'.'.str_pad((string) ($value % 1000), 3, '0', STR_PAD_LEFT);
    }
}
