<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventorySupplier extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'code', 'name', 'legal_name', 'tax_registration_number',
        'email', 'phone', 'whatsapp', 'website', 'address', 'city',
        'country_code', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<InventorySupplierContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(InventorySupplierContact::class, 'supplier_id');
    }

    /** @return HasMany<InventorySupplierPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(InventorySupplierPrice::class, 'supplier_id');
    }

    /** @return HasMany<InventoryPurchaseOrder, $this> */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(InventoryPurchaseOrder::class, 'supplier_id');
    }
}
