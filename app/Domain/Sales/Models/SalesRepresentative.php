<?php

namespace App\Domain\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesRepresentative extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'referral_code',
        'level',
        'portal_access_enabled',
        'acquisition_rate_basis_points_override',
        'renewal_rate_basis_points_override',
        'status',
        'manager_id',
        'created_by',
        'notes',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'portal_access_enabled' => 'boolean',
            'acquisition_rate_basis_points_override' => 'integer',
            'renewal_rate_basis_points_override' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<SalesRepresentative, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    /** @return HasMany<SalesRepresentative, $this> */
    public function teamMembers(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    /** @return HasMany<SalesLead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(SalesLead::class, 'representative_id');
    }

    /** @return HasMany<SalesCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(SalesCommission::class, 'representative_id');
    }

    /** @return HasMany<SalesRepresentativePayable, $this> */
    public function payables(): HasMany
    {
        return $this->hasMany(SalesRepresentativePayable::class, 'representative_id');
    }

    /** @return HasMany<SalesRepresentativeCommissionPolicy, $this> */
    public function commissionPolicies(): HasMany
    {
        return $this->hasMany(SalesRepresentativeCommissionPolicy::class, 'representative_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
