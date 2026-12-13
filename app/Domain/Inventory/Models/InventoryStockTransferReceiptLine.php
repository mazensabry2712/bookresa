<?php

namespace App\\Domain\\Inventory\\Models;

use App\\Domain\\Tenant\\Concerns\\BelongsToTenant;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use LogicException;

class InventoryStockTransferReceiptLine extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'receipt_id',
        'transfer_line_id',
        'product_id',
        'movement_id',
        'quantity',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $line): never {
            throw new LogicException('Stock transfer receipt lines are immutable.');
        });

        static::deleting(static function (self $line): never {
            throw new LogicException('Stock transfer receipt lines cannot be deleted.');
        });
    }

    /** @return BelongsTo<InventoryStockTransferReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(InventoryStockTransferReceipt::class, 'receipt_id');
    }

    /** @return BelongsTo<InventoryStockTransferLine, $this> */
    public function transferLine(): BelongsTo
    {
        return $this->belongsTo(InventoryStockTransferLine::class, 'transfer_line_id');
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
