<?php

namespace App\Domain\Business\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Versioned mandatory base subscription price for one business industry.
 *
 * @property int $business_type_id
 * @property string $currency
 * @property string $billing_period
 * @property int $amount_minor
 * @property bool $is_complimentary
 * @property string|null $reason
 * @property string $application_scope
 * @property bool $is_active
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 */
class BusinessTypePrice extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_type_id',
        'currency',
        'billing_period',
        'amount_minor',
        'is_complimentary',
        'reason',
        'application_scope',
        'is_active',
        'starts_at',
        'ends_at',
        'created_by_user_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'is_complimentary' => 'boolean',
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

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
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
