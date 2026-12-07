<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesRepresentativePayablePayoutItem extends Model
{
    protected $fillable = [
        'payout_id',
        'payable_id',
        'amount_minor',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<SalesCommissionPayout, $this> */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(SalesCommissionPayout::class, 'payout_id');
    }

    /** @return BelongsTo<SalesRepresentativePayable, $this> */
    public function payable(): BelongsTo
    {
        return $this->belongsTo(SalesRepresentativePayable::class, 'payable_id');
    }
}
