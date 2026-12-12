<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class StoreInventoryPurchaseOrderReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.stock.receive') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines', []);
        if (is_array($lines)) {
            $lines = array_values(array_filter($lines, static fn ($line): bool => is_array($line)
                && trim((string) ($line['quantity'] ?? '')) !== ''));
        }

        $this->merge([
            'idempotency_key' => trim((string) $this->input('idempotency_key')),
            'supplier_delivery_reference' => trim((string) $this->input('supplier_delivery_reference')) ?: null,
            'notes' => trim((string) $this->input('notes')) ?: null,
            'lines' => $lines,
        ]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'supplier_delivery_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.line_id' => ['required', 'integer', 'distinct', 'min:1'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/', 'numeric', 'gt:0', 'max:999999999.999'],
        ];
    }
}
