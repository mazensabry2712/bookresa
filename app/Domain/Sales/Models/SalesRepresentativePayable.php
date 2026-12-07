<?php

namespace App\Domain\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesRepresentativePayable extends Model
{
    protected $fillable = [
        'representative_id',
        'type',
        'description',
        'amount_minor',
        'paid_amount_minor',
        'currency',
        'status',
        'notes',
        'due_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'paid_amount_minor' => 'integer',
            'due_at' => 'immutable_datetime',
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

    /** @return HasMany<SalesRepresentativePayablePayoutItem, $this> */
    public function payoutItems(): HasMany
    {
        return $this->hasMany(SalesRepresentativePayablePayoutItem::class, 'payable_id');
    }
}
