<?php

namespace App\Http\Requests\Inventory;

use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryPurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.purchases.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines', []);
        if (is_array($lines)) {
            $lines = array_values(array_filter($lines, static fn ($line): bool => is_array($line)
                && (
                    trim((string) ($line['product_id'] ?? '')) !== ''
                    || trim((string) ($line['quantity'] ?? '')) !== ''
                    || trim((string) ($line['unit_cost'] ?? '')) !== ''
                )));
        }

        $this->merge([
            'currency' => strtoupper(trim((string) $this->input('currency', 'EGP'))),
            'notes' => trim((string) $this->input('notes')) ?: null,
            'lines' => $lines,
        ]);
    }

    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->idOrFail();

        return [
            'supplier_id' => [
                'required', 'integer',
                Rule::exists('inventory_suppliers', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'expected_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:order_date'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('inventory_products', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'lines.*.supplier_sku' => ['nullable', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,6}(?:\.\d{1,3})?$/', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.unit_cost' => ['required', 'string', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/', 'numeric', 'min:0', 'max:999999.99'],
        ];
    }
}
