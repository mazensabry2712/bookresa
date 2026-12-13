<?php

namespace App\\Domain\\Inventory\\Models;

use App\\Domain\\Tenant\\Concerns\\BelongsToTenant;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class InventoryStockTransferLine extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'transfer_id',
        'product_id',
        'product_name_snapshot',
        'sku_snapshot',
        'unit_snapshot',
        'requested_quantity',
        'dispatched_quantity',
        'received_quantity',
    ];

    protected function casts(): array
    {
        return [
            'product_name_snapshot' => 'array',
            'requested_quantity' => 'decimal:3',
            'dispatched_quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
        ];
    }

    /** @return BelongsTo<InventoryStockTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryStockTransfer::class, 'transfer_id');
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }
}
