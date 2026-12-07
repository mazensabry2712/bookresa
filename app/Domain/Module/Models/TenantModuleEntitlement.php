<?php

namespace App\Domain\Module\Models;

use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ModuleEntitlementSource $source
 * @property ModuleEntitlementStatus $status
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $revoked_at
 */
class TenantModuleEntitlement extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'module_id',
        'source',
        'status',
        'starts_at',
        'ends_at',
        'amount_minor',
        'currency',
        'billing_period',
        'price_snapshot',
        'reference',
        'created_by_user_id',
        'revoked_by_user_id',
        'reason',
        'revoked_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'source' => ModuleEntitlementSource::class,
            'status' => ModuleEntitlementStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'amount_minor' => 'integer',
            'price_snapshot' => 'array',
            'revoked_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    public function isUsableAt(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->status === ModuleEntitlementStatus::Active
            && $this->revoked_at === null
            && $this->starts_at->lessThanOrEqualTo($at)
            && ($this->ends_at === null || $this->ends_at->greaterThan($at));
    }
}
