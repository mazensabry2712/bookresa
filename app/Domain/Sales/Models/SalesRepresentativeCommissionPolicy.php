<?php

namespace App\Domain\Sales\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesRepresentativeCommissionPolicy extends Model
{
    use HasFactory;

    protected $fillable = [
        'representative_id',
        'acquisition_rate_basis_points',
        'renewal_rate_basis_points',
        'renewal_limit',
        'renewal_window_months',
        'attribution_window_days',
        'subscriptions_enabled',
        'feature_invoices_enabled',
        'effective_from',
        'effective_until',
        'change_reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'representative_id' => 'integer',
            'acquisition_rate_basis_points' => 'integer',
            'renewal_rate_basis_points' => 'integer',
            'renewal_limit' => 'integer',
            'renewal_window_months' => 'integer',
            'attribution_window_days' => 'integer',
            'subscriptions_enabled' => 'boolean',
            'feature_invoices_enabled' => 'boolean',
            'effective_from' => 'immutable_datetime',
            'effective_until' => 'immutable_datetime',
        ];
    }

    public static function effectiveAt(
        int $representativeId,
        CarbonInterface|string $moment,
    ): ?self {
        return self::query()
            ->where('representative_id', $representativeId)
            ->where('effective_from', '<=', $moment)
            ->where(function ($query) use ($moment): void {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>', $moment);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    public static function attributionWindowDaysAt(
        int $representativeId,
        CarbonInterface|string $moment,
    ): int {
        $policy = self::effectiveAt($representativeId, $moment);

        return max(
            (int) ($policy->attribution_window_days
                ?? SalesCommissionPolicy::attributionWindowDaysAt($moment)),
            1,
        );
    }

    /** @return BelongsTo<SalesRepresentative, $this> */
    public function representative(): BelongsTo
    {
        return $this->belongsTo(SalesRepresentative::class, 'representative_id');
    }

    /** @return BelongsTo<\App\Models\User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
