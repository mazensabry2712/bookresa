<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Inventory\Enums\InventoryStockTransferStatus;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property InventoryStockTransferStatus $status
 * @property int $tenant_id
 * @property int $source_warehouse_id
 * @property int $destination_warehouse_id
 */
class InventoryStockTransfer extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'source_warehouse_id',
        'destination_warehouse_id',
        'transfer_number',
        'status',
        'dispatch_idempotency_key',
        'dispatch_payload_hash',
        'created_by',
        'dispatched_by',
        'dispatched_at',
        'cancelled_by',
        'cancelled_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => InventoryStockTransferStatus::class,
            'dispatched_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<InventoryWarehouse, $this> */
    public function sourceWarehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'source_warehouse_id');
    }

    /** @return BelongsTo<InventoryWarehouse, $this> */
    public function destinationWarehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'destination_warehouse_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<InventoryStockTransferLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InventoryStockTransferLine::class, 'transfer_id');
    }

    /** @return HasMany<InventoryStockTransferReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(InventoryStockTransferReceipt::class, 'transfer_id');
    }

    /** @return HasMany<InventoryStockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryStockMovement::class, 'transfer_id');
    }
}
