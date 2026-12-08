<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A single workspace's independently selected, billable feature.
 *
 * @property int $tenant_id
 * @property int $billing_account_id
 * @property int $module_id
 * @property int|null $module_price_id
 * @property int|null $business_type_module_price_id
 * @property WorkspaceFeatureSelectionStatus $status
 * @property int $amount_minor
 * @property string $currency
 * @property string $billing_period
 * @property array<string, mixed> $price_snapshot
 * @property CarbonImmutable $selected_at
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $current_period_start
 * @property CarbonImmutable|null $current_period_end
 * @property CarbonImmutable|null $next_invoice_at
 * @property bool $cancel_at_period_end
 * @property CarbonImmutable|null $cancellation_requested_at
 * @property CarbonImmutable|null $cancelled_at
 * @property array<string, mixed>|null $metadata
 */
class WorkspaceFeatureSelection extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'billing_account_id',
        'module_id',
        'module_price_id',
        'business_type_module_price_id',
        'selected_by_user_id',
        'reference',
        'status',
        'amount_minor',
        'currency',
        'billing_period',
        'price_snapshot',
        'selected_at',
        'activated_at',
        'current_period_start',
        'current_period_end',
        'next_invoice_at',
        'cancel_at_period_end',
        'cancellation_requested_at',
        'cancelled_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => WorkspaceFeatureSelectionStatus::class,
            'amount_minor' => 'integer',
            'price_snapshot' => 'array',
            'selected_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
            'current_period_start' => 'immutable_datetime',
            'current_period_end' => 'immutable_datetime',
            'next_invoice_at' => 'immutable_datetime',
            'cancel_at_period_end' => 'boolean',
            'cancellation_requested_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<WorkspaceFeatureBillingAccount, $this> */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(WorkspaceFeatureBillingAccount::class, 'billing_account_id');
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

    /** @return BelongsTo<BusinessTypeModulePrice, $this> */
    public function businessTypeModulePrice(): BelongsTo
    {
        return $this->belongsTo(BusinessTypeModulePrice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function selectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selected_by_user_id');
    }

    /** @return HasMany<WorkspaceFeatureInvoiceLine, $this> */
    public function invoiceLines(): HasMany
    {
        return $this->hasMany(WorkspaceFeatureInvoiceLine::class, 'selection_id');
    }
}
