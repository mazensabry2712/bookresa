<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Inventory\Enums\InventoryPurchaseOrderStatus;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $order_number
 * @property InventoryPurchaseOrderStatus $status
 * @property string $currency
 * @property int $subtotal_minor
 * @property CarbonImmutable $order_date
 * @property CarbonImmutable|null $expected_at
 */
class InventoryPurchaseOrder extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'supplier_id', 'order_number', 'status', 'order_date',
        'expected_at', 'currency', 'subtotal_minor', 'notes', 'created_by',
        'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => InventoryPurchaseOrderStatus::class,
            'order_date' => 'immutable_date',
            'expected_at' => 'immutable_date',
            'subtotal_minor' => 'integer',
            'approved_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<InventorySupplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InventorySupplier::class, 'supplier_id');
    }

    /** @return HasMany<InventoryPurchaseOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InventoryPurchaseOrderLine::class, 'purchase_order_id');
    }

    /** @return HasMany<InventoryPurchaseOrderReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(InventoryPurchaseOrderReceipt::class, 'purchase_order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
