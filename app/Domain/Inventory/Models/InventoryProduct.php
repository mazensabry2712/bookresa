<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $category_id
 * @property array<string, mixed> $name
 * @property array<string, mixed>|null $description
 * @property string $sku
 * @property string|null $barcode
 * @property string $unit
 * @property int $cost_minor
 * @property int|null $selling_price_minor
 * @property string $currency
 * @property string $stock_on_hand
 * @property string $reorder_level
 * @property bool $is_active
 */
class InventoryProduct extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id', 'category_id', 'name', 'description', 'sku', 'barcode',
        'unit', 'cost_minor', 'selling_price_minor', 'currency', 'reorder_level', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'cost_minor' => 'integer',
            'selling_price_minor' => 'integer',
            'stock_on_hand' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $product): void {
            if ($product->isDirty('unit') && $product->unitIsLocked()) {
                throw ValidationException::withMessages([
                    'unit' => __('app.inventory_ui.unit_change_locked'),
                ]);
            }
        });
    }

    public function unitIsLocked(): bool
    {
        if (! $this->exists) {
            return false;
        }

        if ((float) $this->getRawOriginal('stock_on_hand') > 0 || $this->movements()->exists()) {
            return true;
        }

        foreach ([
            'inventory_supplier_prices',
            'inventory_purchase_order_lines',
            'inventory_stock_transfer_lines',
        ] as $table) {
            if (
                Schema::hasTable($table)
                && DB::table($table)
                    ->where('tenant_id', $this->tenant_id)
                    ->where('product_id', $this->getKey())
                    ->exists()
            ) {
                return true;
            }
        }

        return false;
    }

    /** @return BelongsTo<InventoryCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id');
    }

    /** @return HasMany<InventoryStockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryStockMovement::class, 'product_id');
    }

    /** @return HasMany<InventoryWarehouseStock, $this> */
    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(InventoryWarehouseStock::class, 'product_id');
    }

    public function isOutOfStock(): bool
    {
        return (float) $this->stock_on_hand <= 0;
    }

    public function isLowStock(): bool
    {
        return $this->isOutOfStock() === false
            && (float) $this->reorder_level > 0
            && (float) $this->stock_on_hand <= (float) $this->reorder_level;
    }
}
