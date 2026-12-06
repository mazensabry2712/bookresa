<?php

namespace App\Domain\Module\Models;

use App\Domain\Module\Enums\ModulePurchaseStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property int $tenant_id
 * @property int $module_id
 * @property int|null $module_price_id
 * @property ModulePurchaseStatus $status
 * @property int $amount_minor
 * @property string $currency
 * @property string $billing_period
 * @property array<string, mixed> $price_snapshot
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $refunded_at
 * @property array<string, mixed>|null $metadata
 */
class ModulePurchase extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'module_id',
        'module_price_id',
        'created_by_user_id',
        'reference',
        'status',
        'amount_minor',
        'currency',
        'billing_period',
        'price_snapshot',
        'starts_at',
        'ends_at',
        'paid_at',
        'refunded_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => ModulePurchaseStatus::class,
            'amount_minor' => 'integer',
            'price_snapshot' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return BelongsTo<ModulePrice, $this> */
    public function modulePrice(): BelongsTo
    {
        return $this->belongsTo(ModulePrice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }
}
