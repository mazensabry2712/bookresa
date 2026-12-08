<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Domain\Tenant\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Consolidated, immutable billing document for one workspace and currency period.
 *
 * @property int $tenant_id
 * @property int $billing_account_id
 * @property string $reference
 * @property string $invoice_number
 * @property WorkspaceFeatureInvoiceStatus $status
 * @property string $currency
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $adjustment_minor
 * @property int $tax_minor
 * @property int $total_minor
 * @property int $refunded_minor
 * @property CarbonImmutable|null $issued_at
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $voided_at
 * @property array<string, mixed>|null $pricing_snapshot
 * @property array<string, mixed>|null $metadata
 */
class WorkspaceFeatureInvoice extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'billing_account_id',
        'reference',
        'invoice_number',
        'idempotency_key',
        'status',
        'currency',
        'period_start',
        'period_end',
        'subtotal_minor',
        'discount_minor',
        'adjustment_minor',
        'tax_minor',
        'total_minor',
        'refunded_minor',
        'issued_at',
        'due_at',
        'paid_at',
        'voided_at',
        'pricing_snapshot',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => WorkspaceFeatureInvoiceStatus::class,
            'period_start' => 'immutable_datetime',
            'period_end' => 'immutable_datetime',
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'adjustment_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'refunded_minor' => 'integer',
            'issued_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'pricing_snapshot' => 'array',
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

    /** @return HasMany<WorkspaceFeatureInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(WorkspaceFeatureInvoiceLine::class, 'invoice_id')->orderBy('id');
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }
}
