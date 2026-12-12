<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Inventory\Enums\InventoryMovementType;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $product_id
 * @property int|null $warehouse_id
 * @property int|null $recorded_by
 * @property string $reference
 * @property string $idempotency_key
 * @property string $payload_hash
 * @property InventoryMovementType $movement_type
 * @property string $quantity_delta
 * @property string $quantity_before
 * @property string $quantity_after
 * @property string $warehouse_quantity_before
 * @property string $warehouse_quantity_after
 * @property array<string, mixed> $product_name_snapshot
 * @property string $sku_snapshot
 * @property int|null $unit_cost_minor
 * @property string $currency
 * @property string|null $external_reference
 * @property string|null $notes
 * @property CarbonImmutable $recorded_at
 */
class InventoryStockMovement extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id', 'product_id', 'warehouse_id', 'recorded_by', 'reference',
        'idempotency_key', 'payload_hash', 'movement_type', 'quantity_delta',
        'quantity_before', 'quantity_after', 'warehouse_quantity_before',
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
}
