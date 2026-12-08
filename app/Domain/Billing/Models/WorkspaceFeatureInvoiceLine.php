<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceLineType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Module\Models\Module;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Domain\Tenant\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable price/name/period snapshot for one feature on a consolidated invoice.
 *
 * @property int $tenant_id
 * @property int $invoice_id
 * @property int|null $selection_id
 * @property string $line_key
 * @property WorkspaceFeatureInvoiceLineType $line_type
 * @property int|null $business_type_price_id
 * @property int|null $business_type_module_price_id
 * @property int|null $module_id
 * @property string $module_key
 * @property array<string, mixed> $module_name
 * @property int $quantity
 * @property int $unit_amount_minor
 * @property int $amount_minor
 * @property string $currency
 * @property string $billing_period
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property array<string, mixed> $price_snapshot
 */
class WorkspaceFeatureInvoiceLine extends Model
{
    use BelongsToTenant, HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            if ($line->line_type === null) {
                $line->line_type = WorkspaceFeatureInvoiceLineType::ModuleAddon;
            }

            if (blank($line->line_key) && $line->selection_id !== null) {
                $line->line_key = 'module-addon:'.(int) $line->selection_id;
            }

            if (blank($line->line_key)) {
                throw new \LogicException('An invoice line requires a stable line key.');
            }
        });
    }

    protected $fillable = [
        'tenant_id',
        'invoice_id',
        'selection_id',
        'line_key',
        'line_type',
        'business_type_price_id',
        'business_type_module_price_id',
        'module_id',
        'module_key',
        'module_name',
        'description',
        'quantity',
        'unit_amount_minor',
        'amount_minor',
        'currency',
        'billing_period',
        'period_start',
        'period_end',
        'price_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'line_type' => WorkspaceFeatureInvoiceLineType::class,
            'business_type_price_id' => 'integer',
            'business_type_module_price_id' => 'integer',
            'module_name' => 'array',
            'quantity' => 'integer',
            'unit_amount_minor' => 'integer',
            'amount_minor' => 'integer',
            'period_start' => 'immutable_datetime',
            'period_end' => 'immutable_datetime',
            'price_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<WorkspaceFeatureInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(WorkspaceFeatureInvoice::class, 'invoice_id');
    }

    /** @return BelongsTo<WorkspaceFeatureSelection, $this> */
    public function selection(): BelongsTo
    {
        return $this->belongsTo(WorkspaceFeatureSelection::class, 'selection_id');
    }

    /** @return BelongsTo<BusinessTypePrice, $this> */
    public function businessTypePrice(): BelongsTo
    {
        return $this->belongsTo(BusinessTypePrice::class);
    }

    /** @return BelongsTo<BusinessTypeModulePrice, $this> */
    public function businessTypeModulePrice(): BelongsTo
    {
        return $this->belongsTo(BusinessTypeModulePrice::class);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }
}
