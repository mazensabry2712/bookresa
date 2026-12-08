<?php

namespace App\Domain\Module\Models;

use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Module\Enums\ModulePricingMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property string $key
 * @property array<string, mixed> $name
 * @property array<string, mixed>|null $description
 * @property bool $is_core
 * @property bool $is_active
 * @property ModulePricingMode $pricing_mode
 * @property bool $business_type_restricted
 * @property-read Pivot $pivot
 */
class Module extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'name',
        'description',
        'is_core',
        'is_active',
        'pricing_mode',
        'business_type_restricted',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'is_core' => 'boolean',
            'is_active' => 'boolean',
            'pricing_mode' => ModulePricingMode::class,
            'business_type_restricted' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Tenant, $this> */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(
            Tenant::class,
            'tenant_modules',
        )->withPivot(['enabled', 'settings'])->withTimestamps();
    }

    /** @return HasMany<ModulePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(ModulePrice::class);
    }

    /** @return BelongsToMany<BusinessType, $this> */
    public function businessTypes(): BelongsToMany
    {
        return $this->belongsToMany(
            BusinessType::class,
            'module_business_types',
        )->withTimestamps();
    }

    /** @return HasMany<TenantModuleEntitlement, $this> */
    public function entitlements(): HasMany
    {
        return $this->hasMany(TenantModuleEntitlement::class);
    }

    /** @return HasMany<BusinessTypeModuleRule, $this> */
    public function businessTypeRules(): HasMany
    {
        return $this->hasMany(BusinessTypeModuleRule::class);
    }

    /** @return HasMany<BusinessTypeModulePrice, $this> */
    public function businessTypePrices(): HasMany
    {
        return $this->hasMany(BusinessTypeModulePrice::class);
    }
}
