<?php

namespace App\Domain\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesCommissionPayout extends Model
{
    use HasFactory;

    protected $fillable = [
        'representative_id',
        'currency',
        'total_amount_minor',
        'payout_method',
        'payout_reference',
        'notes',
        'created_by',
        'paid_at',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'proof_path',
        'proof_original_name',
        'proof_mime_type',
        'proof_size_bytes',
    ];

    protected function casts(): array
    {
        return [
            'total_amount_minor' => 'integer',
            'paid_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'proof_size_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<SalesRepresentative, $this> */
    public function representative(): BelongsTo
    {
        return $this->belongsTo(SalesRepresentative::class, 'representative_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<SalesRepresentativePayablePayoutItem, $this> */
    public function payableItems(): HasMany
    {
        return $this->hasMany(SalesRepresentativePayablePayoutItem::class, 'payout_id');
    }

    /** @return HasMany<SalesCommissionPayoutItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SalesCommissionPayoutItem::class, 'payout_id');
    }
}