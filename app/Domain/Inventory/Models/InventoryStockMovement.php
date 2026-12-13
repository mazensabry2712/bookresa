<?php

namespace App\\Domain\\Inventory\\Models;

use App\\Domain\\Inventory\\Enums\\InventoryMovementType;
use App\\Domain\\Tenant\\Concerns\\BelongsToTenant;
use App\\Models\\User;
use Carbon\\CarbonImmutable;
use Illuminate\\Database\\Eloquent\\Factories\\HasFactory;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use LogicException;

class InventoryStockMovement extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id', 'product_id', 'warehouse_id', 'transfer_id', 'transfer_receipt_id',
        'recorded_by', 'reference', 'idempotency_key', 'payload_hash', 'movement_type',
        'quantity_delta', 'quantity_before', 'quantity_after', 'warehouse_quantity_before',
        'warehouse_quantity_after', 'product_name_snapshot', 'sku_snapshot',
        'unit_cost_minor', 'currency', 'external_reference', 'notes', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => InventoryMovementType::class,
            'quantity_delta' => 'decimal:3',
            'quantity_before' => 'decimal:3',
            'quantity_after' => 'decimal:3',
            'warehouse_quantity_before' => 'decimal:3',
            'warehouse_quantity_after' => 'decimal:3',
            'product_name_snapshot' => 'array',
            'unit_cost_minor' => 'integer',
            'recorded_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $movement): never {
            throw new LogicException('Inventory stock movements are immutable.');
        });

        static::deleting(static function (self $movement): never {
            throw new LogicException('Inventory stock movements cannot be deleted.');
        });
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    /** @return BelongsTo<InventoryWarehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<InventoryStockTransfer, $this> */
    public function stockTransfer(): BelongsTo
    {
        return $this->belongsTo(InventoryStockTransfer::class, 'transfer_id');
    }

    /** @return BelongsTo<InventoryStockTransferReceipt, $this> */
    public function stockTransferReceipt(): BelongsTo
    {
        return $this->belongsTo(InventoryStockTransferReceipt::class, 'transfer_receipt_id');
    }
}
