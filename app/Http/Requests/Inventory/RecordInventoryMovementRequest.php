<?php

namespace App\Http\Requests\Inventory;

use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordInventoryMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = match ($this->input('type')) {
            'receipt' => 'inventory.stock.receive',
            'issue' => 'inventory.stock.issue',
            'adjustment' => 'inventory.stock.adjust',
            default => null,
        };

        return $permission !== null && ($this->user()?->can($permission) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $routeProduct = $this->route('product');
        $productId = is_object($routeProduct) && method_exists($routeProduct, 'getKey')
            ? $routeProduct->getKey()
            : $routeProduct;

        $this->merge([
            'type' => trim((string) ($this->route('type') ?? $this->input('type'))),
            'product_id' => $productId ?: $this->input('product_id'),
            'warehouse_id' => $this->input('warehouse_id') ?: null,
            'quantity' => trim((string) $this->input('quantity')) ?: null,
            'counted_quantity' => trim((string) $this->input('counted_quantity')) ?: null,
            'idempotency_key' => trim((string) $this->input('idempotency_key')),
            'external_reference' => trim((string) $this->input('external_reference')) ?: null,
            'notes' => trim((string) $this->input('notes')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->idOrFail();

        return [
            'type' => ['required', Rule::in(['receipt', 'issue', 'adjustment'])],
            'product_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => [
                'nullable',
                'integer',
                Rule::exists('inventory_warehouses', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where('is_active', true),
            ],
            'quantity' => ['required_if:type,receipt,issue', 'nullable', 'numeric', 'min:0.001', 'max:99999999999.999', 'regex:/^\d{1,11}(?:\.\d{1,3})?$/'],
            'counted_quantity' => ['required_if:type,adjustment', 'nullable', 'numeric', 'min:0', 'max:99999999999.999', 'regex:/^\d{1,11}(?:\.\d{1,3})?$/'],
            'idempotency_key' => ['required', 'uuid'],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
