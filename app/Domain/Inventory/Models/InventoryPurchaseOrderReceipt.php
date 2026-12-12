<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property CarbonImmutable $received_at
 */
class InventoryPurchaseOrderReceipt extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'purchase_order_id', 'warehouse_id', 'receipt_number', 'idempotency_key',
        'payload_hash', 'supplier_delivery_reference', 'received_at', 'received_by', 'notes',
    ];

    protected function casts(): array
    {
        return ['received_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $receipt): never {
            throw new LogicException('Purchase-order receipts are immutable.');
        });

        static::deleting(static function (self $receipt): never {
            throw new LogicException('Purchase-order receipts cannot be deleted.');
        });
    }

    /** @return BelongsTo<InventoryPurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseOrder::class, 'purchase_order_id');
    }

    /** @return BelongsTo<InventoryWarehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    /** @return HasMany<InventoryPurchaseOrderReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InventoryPurchaseOrderReceiptLine::class, 'receipt_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
