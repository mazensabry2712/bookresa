<?php

namespace App\Http\Requests\Inventory;

use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventorySupplierPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.products.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'supplier_sku' => trim((string) $this->input('supplier_sku')) ?: null,
            'unit_cost' => trim((string) $this->input('unit_cost')),
            'currency' => strtoupper(trim((string) $this->input('currency', 'EGP'))),
            'minimum_order_quantity' => trim((string) $this->input('minimum_order_quantity', '1')),
            'notes' => trim((string) $this->input('notes')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->idOrFail();

        return [
            'product_id' => [
                'required', 'integer',
                Rule::exists('inventory_products', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'supplier_sku' => ['nullable', 'string', 'max:64'],
            'unit_cost' => ['required', 'string', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'minimum_order_quantity' => ['required', 'numeric', 'gt:0', 'max:99999999999.999', 'regex:/^\d{1,11}(?:\.\d{1,3})?$/'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
