<?php

namespace App\Domain\Business\Models;

use App\Domain\Module\Models\Module;
use App\Domain\Tenant\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessType extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'description',
        'default_modules',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'default_modules' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /** @return BelongsToMany<Module, $this> */
    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(
            Module::class,
            'module_business_types',
        )->withTimestamps();
    }

    /** @return HasMany<CommercialCatalogVersion, $this> */
    public function commercialCatalogVersions(): HasMany
    {
        return $this->hasMany(CommercialCatalogVersion::class);
    }

    /** @return HasMany<BusinessTypePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(BusinessTypePrice::class);
    }

    /** @return HasMany<BusinessTypeModuleRule, $this> */
    public function moduleRules(): HasMany
    {
        return $this->hasMany(BusinessTypeModuleRule::class);
    }

    /** @return HasMany<BusinessTypeModulePrice, $this> */
    public function modulePrices(): HasMany
    {
        return $this->hasMany(BusinessTypeModulePrice::class);
    }

    /** @return HasMany<BusinessTypePriceRule, $this> */
    public function priceRules(): HasMany
    {
        return $this->hasMany(BusinessTypePriceRule::class);
    }
}
