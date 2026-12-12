<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\InventoryPurchaseOrderStatus;
use App\Domain\Inventory\Models\InventoryPurchaseOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApproveInventoryPurchaseOrder
{
    public function handle(InventoryPurchaseOrder $purchaseOrder, int $actorId): InventoryPurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $actorId): InventoryPurchaseOrder {
            $locked = InventoryPurchaseOrder::query()
                ->whereKey($purchaseOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== InventoryPurchaseOrderStatus::Draft) {
                throw ValidationException::withMessages([
                    'purchase_order' => 'Only draft purchase orders can be approved.',
                ]);
            }

            $locked->load(['supplier', 'lines.product']);

            if (! $locked->supplier?->is_active || $locked->lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'purchase_order' => 'An active supplier and at least one purchase-order line are required.',
                ]);
            }

            foreach ($locked->lines as $line) {
                if (! $line->product?->is_active || $line->product->currency !== $locked->currency) {
                    throw ValidationException::withMessages([
                        'purchase_order' => 'All ordered products must remain active and use the purchase-order currency before approval.',
                    ]);
                }
            }

            $locked->forceFill([
                'status' => InventoryPurchaseOrderStatus::Approved,
                'approved_by' => $actorId,
                'approved_at' => now(),
            ])->save();

            return $locked->fresh(['supplier', 'lines.product']);
        }, attempts: 3);
    }
}
