<?php

namespace App\Domain\Sales\Models;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SalesCommission extends Model
{
    use HasFactory;

    protected $fillable = [
        'representative_id',
        'lead_id',
        'tenant_id',
        'subscription_id',
        'payable_type',
        'payable_id',
        'payment_id',
        'commission_type',
        'base_amount_minor',
        'rate_basis_points',
        'amount_minor',
        'paid_amount_minor',
        'currency',
        'status',
        'payout_reference',
        'paid_by',
        'earned_at',
        'paid_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'base_amount_minor' => 'integer',
            'rate_basis_points' => 'integer',
            'amount_minor' => 'integer',
            'paid_amount_minor' => 'integer',
            'earned_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<SalesRepresentative, $this> */
    public function representative(): BelongsTo
    {
        return $this->belongsTo(SalesRepresentative::class, 'representative_id');
    }

    /** @return BelongsTo<SalesLead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(SalesLead::class, 'lead_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
