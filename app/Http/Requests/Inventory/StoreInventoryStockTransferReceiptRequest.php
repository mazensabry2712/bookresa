<?php

namespace App\\Http\\Requests\\Inventory;

use App\\Domain\\Inventory\\Models\\InventoryStockTransfer;
use App\\Domain\\Tenant\\Services\\CurrentTenant;
use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Validation\\Rule;

class StoreInventoryStockTransferReceiptRequest extends FormRequest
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
            'notes' => trim((string) $this->input('notes')) ?: null,
            'lines' => $lines,
        ]);
    }

    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->idOrFail();
        $transfer = $this->route('transfer');
        $transferId = $transfer instanceof InventoryStockTransfer ? $transfer->getKey() : 0;

        return [
            'idempotency_key' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.line_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('inventory_stock_transfer_lines', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where('transfer_id', $transferId),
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
