<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventoryPurchaseOrderReceiptLine extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'receipt_id', 'purchase_order_line_id', 'product_id',
        'movement_id', 'quantity', 'unit_cost_minor', 'currency',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost_minor' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $line): never {
            throw new LogicException('Purchase-order receipt lines are immutable.');
        });
        static::deleting(static function (self $line): never {
            throw new LogicException('Purchase-order receipt lines cannot be deleted.');
        });
    }

    /** @return BelongsTo<InventoryPurchaseOrderReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseOrderReceipt::class, 'receipt_id');
    }

    /** @return BelongsTo<InventoryPurchaseOrderLine, $this> */
    public function purchaseOrderLine(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseOrderLine::class, 'purchase_order_line_id');
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    /** @return BelongsTo<InventoryStockMovement, $this> */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(InventoryStockMovement::class, 'movement_id');
    }
}
