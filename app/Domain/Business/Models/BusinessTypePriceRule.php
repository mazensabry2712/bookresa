<?php

namespace App\Domain\Business\Models;

use App\Domain\Business\Enums\BusinessTypePriceRuleType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One non-stacking group price rule for an exact module configuration or industry default.
 *
 * @property string $configuration_key SHA-256 of sorted selected module keys, or "*" for industry default.
 * @property array<int, string>|null $module_keys
 * @property BusinessTypePriceRuleType $rule_type
 * @property int|null $value_minor
 * @property int|null $percentage_basis_points
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 */
class BusinessTypePriceRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_type_id',
        'name',
        'configuration_key',
        'module_keys',
        'rule_type',
        'value_minor',
        'percentage_basis_points',
        'currency',
        'billing_period',
        'application_scope',
        'priority',
        'is_active',
        'starts_at',
        'ends_at',
        'created_by_user_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'module_keys' => 'array',
            'rule_type' => BusinessTypePriceRuleType::class,
            'value_minor' => 'integer',
            'percentage_basis_points' => 'integer',
            'priority' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<BusinessType, $this> */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    public function isEffectiveAt(
        ?CarbonInterface $at = null,
        bool $forRenewal = false,
    ): bool {
        $at ??= now();
        $scope = $forRenewal ? 'renewals' : 'new_workspaces';

        return $this->is_active
            && in_array($this->application_scope, ['both', $scope], true)
            && $this->starts_at->lessThanOrEqualTo($at)
            && ($this->ends_at === null || $this->ends_at->greaterThan($at));
    }
}
