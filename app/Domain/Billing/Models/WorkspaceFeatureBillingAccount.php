<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Domain\Tenant\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One billing profile for the independently selected workspace features.
 *
 * @property int $tenant_id
 * @property string $currency
 * @property int|null $business_type_price_id
 * @property WorkspaceBaseSubscriptionStatus|null $base_subscription_status
 * @property string|null $billing_period
 * @property array<string, mixed>|null $base_price_snapshot
 * @property CarbonImmutable|null $base_grace_ends_at
 * @property WorkspaceFeatureBillingAccountStatus $status
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $billing_anchor_at
 * @property CarbonImmutable|null $current_period_start
 * @property CarbonImmutable|null $current_period_end
 * @property CarbonImmutable|null $next_invoice_at
 * @property CarbonImmutable|null $last_invoice_at
 * @property array<string, mixed>|null $metadata
 */
class WorkspaceFeatureBillingAccount extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'currency',
        'business_type_price_id',
        'base_subscription_status',
        'billing_period',
        'base_price_snapshot',
        'base_grace_ends_at',
        'status',
        'trial_ends_at',
        'billing_anchor_at',
        'current_period_start',
        'current_period_end',
        'next_invoice_at',
        'last_invoice_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => WorkspaceFeatureBillingAccountStatus::class,
            'base_subscription_status' => WorkspaceBaseSubscriptionStatus::class,
            'business_type_price_id' => 'integer',
            'base_price_snapshot' => 'array',
            'base_grace_ends_at' => 'immutable_datetime',
            'trial_ends_at' => 'immutable_datetime',
            'billing_anchor_at' => 'immutable_datetime',
            'current_period_start' => 'immutable_datetime',
            'current_period_end' => 'immutable_datetime',
            'next_invoice_at' => 'immutable_datetime',
            'last_invoice_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<BusinessTypePrice, $this> */
    public function businessTypePrice(): BelongsTo
    {
        return $this->belongsTo(BusinessTypePrice::class);
    }

    /** @return HasMany<WorkspaceFeatureSelection, $this> */
    public function selections(): HasMany
    {
        return $this->hasMany(WorkspaceFeatureSelection::class, 'billing_account_id');
    }

    /** @return HasMany<WorkspaceFeatureInvoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(WorkspaceFeatureInvoice::class, 'billing_account_id');
    }
}
