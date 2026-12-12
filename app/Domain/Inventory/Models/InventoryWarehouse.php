<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryWarehouse extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'address',
        'city',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<InventoryWarehouseStock, $this> */
    public function stocks(): HasMany
    {
        return $this->hasMany(InventoryWarehouseStock::class, 'warehouse_id');
    }

    /** @return HasMany<InventoryStockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryStockMovement::class, 'warehouse_id');
    }
}
