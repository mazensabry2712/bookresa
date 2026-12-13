<?php

namespace App\\Domain\\Inventory\\Models;

use App\\Domain\\Tenant\\Concerns\\BelongsToTenant;
use App\\Models\\User;
use Carbon\\CarbonImmutable;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
use LogicException;

class InventoryStockTransferReceipt extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'transfer_id',
        'receipt_number',
        'idempotency_key',
        'payload_hash',
        'received_at',
        'received_by',
        'notes',
    ];

    protected function casts(): array
    {
        return ['received_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $receipt): never {
            throw new LogicException('Stock transfer receipts are immutable.');
        });

        static::deleting(static function (self $receipt): never {
            throw new LogicException('Stock transfer receipts cannot be deleted.');
        });
    }

    /** @return BelongsTo<InventoryStockTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryStockTransfer::class, 'transfer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return HasMany<InventoryStockTransferReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InventoryStockTransferReceiptLine::class, 'receipt_id');
    }
}
