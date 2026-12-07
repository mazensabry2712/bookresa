<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesCommissionPayoutItem extends Model
{
    use HasFactory;

    protected $fillable = ['payout_id', 'commission_id', 'amount_minor'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }

    /** @return BelongsTo<SalesCommissionPayout, $this> */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(SalesCommissionPayout::class, 'payout_id');
    }

    /** @return BelongsTo<SalesCommission, $this> */
    public function commission(): BelongsTo
    {
        return $this->belongsTo(SalesCommission::class, 'commission_id');
    }
}