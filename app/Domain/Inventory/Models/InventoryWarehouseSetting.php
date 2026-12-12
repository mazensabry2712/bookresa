<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryWarehouseSetting extends Model
{
    use BelongsToTenant;

    protected $primaryKey = 'tenant_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'tenant_id',
        'default_warehouse_id',
    ];

    /** @return BelongsTo<InventoryWarehouse, $this> */
    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'default_warehouse_id');
    }
}
