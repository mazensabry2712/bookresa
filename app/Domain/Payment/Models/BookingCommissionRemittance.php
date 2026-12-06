<?php

namespace App\Domain\Payment\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingCommissionRemittance extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'booking_commission_allocation_id',
        'reference',
        'type',
        'amount_minor',
        'currency',
        'external_reference',
        'recorded_by',
        'recorded_at',
        'notes',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'recorded_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<BookingCommissionAllocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(BookingCommissionAllocation::class, 'booking_commission_allocation_id');
    }

    /** @return BelongsTo<\App\Domain\Tenant\Models\Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\Tenant\Models\Tenant::class);
    }

    /** @return BelongsTo<\App\Models\User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'recorded_by');
    }
}
