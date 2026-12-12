<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventorySupplierPrice extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'supplier_id', 'product_id', 'supplier_sku',
        'unit_cost_minor', 'currency', 'minimum_order_quantity',
        'lead_time_days', 'effective_from', 'notes', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost_minor' => 'integer',
            'minimum_order_quantity' => 'decimal:3',
            'lead_time_days' => 'integer',
            'effective_from' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $price): never {
            throw new LogicException('Supplier price history is append-only.');
        });
        static::deleting(static function (self $price): never {
            throw new LogicException('Supplier price history cannot be deleted.');
        });
    }

    /** @return BelongsTo<InventorySupplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InventorySupplier::class, 'supplier_id');
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
