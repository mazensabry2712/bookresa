<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryPurchaseOrderLine extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'purchase_order_id', 'product_id', 'product_name_snapshot',
        'sku_snapshot', 'supplier_sku', 'unit_snapshot', 'ordered_quantity',
        'received_quantity', 'unit_cost_minor', 'line_total_minor',
    ];

    protected function casts(): array
    {
        return [
            'product_name_snapshot' => 'array',
            'ordered_quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'unit_cost_minor' => 'integer',
            'line_total_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<InventoryPurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseOrder::class, 'purchase_order_id');
    }

    /** @return BelongsTo<InventoryProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }
}
