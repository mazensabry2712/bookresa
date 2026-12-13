<?php

namespace App\\Http\\Requests\\Inventory;

use App\\Domain\\Tenant\\Services\\CurrentTenant;
use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Validation\\Rule;

class StoreInventoryStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.stock.transfer') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines', []);
        if (is_array($lines)) {
            $lines = array_values(array_filter($lines, static fn ($line): bool => is_array($line)
                && (
                    trim((string) ($line['product_id'] ?? '')) !== ''
                    || trim((string) ($line['quantity'] ?? '')) !== ''
                )));
        }

        $this->merge([
            'source_warehouse_id' => $this->input('source_warehouse_id') ?: null,
            'destination_warehouse_id' => $this->input('destination_warehouse_id') ?: null,
            'notes' => trim((string) $this->input('notes')) ?: null,
            'lines' => $lines,
        ]);
    }

    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->idOrFail();

        return [
            'source_warehouse_id' => [
                'required',
                'integer',
                Rule::exists('inventory_warehouses', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'destination_warehouse_id' => [
                'required',
                'integer',
                'different:source_warehouse_id',
                Rule::exists('inventory_warehouses', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('inventory_products', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'lines.*.quantity' => [
                'required',
                'string',
                'regex:/^\\d{1,11}(?:\\.\\d{1,3})?$/',
                'numeric',
                'gt:0',
                'max:99999999999.999',
            ],
        ];
    }
}
