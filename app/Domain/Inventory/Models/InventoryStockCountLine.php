<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $product_id
 * @property string $system_quantity
 * @property string|null $counted_quantity
 * @property string|null $variance_quantity
 */
class InventoryStockCountLine extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'count_id', 'product_id', 'product_name_snapshot', 'sku_snapshot',
        'unit_snapshot', 'system_quantity', 'counted_quantity', 'variance_quantity',
        'counted_by', 'counted_at', 'notes', 'posting_idempotency_key', 'movement_id',
    ];

    protected function casts(): array
    {
        return [
            'product_name_snapshot' => 'array',
            'system_quantity' => 'decimal:3',
            'counted_quantity' => 'decimal:3',
            'variance_quantity' => 'decimal:3',
            'counted_at' => 'immutable_datetime',
        ];
    }

    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(InventoryStockCount::class, 'count_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(InventoryStockMovement::class, 'movement_id');
    }
}
