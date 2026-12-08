<?php

namespace App\Domain\Business\Models;

use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Module\Models\Module;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Commercial availability of a module inside one business industry.
 *
 * @property int $business_type_id
 * @property int $module_id
 * @property BusinessTypeModuleAvailability $availability
 * @property int $display_order
 * @property bool $trial_access_enabled
 * @property array<string, mixed>|null $metadata
 */
class BusinessTypeModuleRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_type_id',
        'module_id',
        'availability',
        'display_order',
        'trial_access_enabled',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'availability' => BusinessTypeModuleAvailability::class,
            'display_order' => 'integer',
            'trial_access_enabled' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<BusinessType, $this> */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }
}
