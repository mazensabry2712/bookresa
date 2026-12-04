<?php

namespace App\Domain\Sales\Models;

use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesLead extends Model
{
    use HasFactory;

    protected $fillable = [
        'representative_id',
        'tenant_id',
        'business_name',
        'contact_name',
        'email',
        'phone',
        'business_type',
        'source',
        'status',
        'notes',
        'next_follow_up_at',
        'trial_started_at',
        'converted_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'next_follow_up_at' => 'immutable_datetime',
            'trial_started_at' => 'immutable_datetime',
            'converted_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<SalesRepresentative, $this> */
    public function representative(): BelongsTo
    {
        return $this->belongsTo(SalesRepresentative::class, 'representative_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<SalesCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(SalesCommission::class, 'lead_id');
    }
}
