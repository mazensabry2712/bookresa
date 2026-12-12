<?php

namespace App\Http\Requests\Inventory;

use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.products.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'name_en' => trim((string) $this->input('name_en')),
            'name_ar' => trim((string) $this->input('name_ar')),
            'city' => trim((string) $this->input('city')) ?: null,
            'address' => trim((string) $this->input('address')) ?: null,
            'is_active' => $this->boolean('is_active'),
            'make_default' => $this->boolean('make_default'),
        ]);
    }

    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->idOrFail();
        $warehouse = $this->route('warehouse');
        $warehouseId = $warehouse instanceof InventoryWarehouse ? $warehouse->getKey() : null;

        return [
            'code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('inventory_warehouses', 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($warehouseId),
            ],
            'name_en' => ['required', 'string', 'max:160'],
            'name_ar' => ['required', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:2000'],
            'city' => ['nullable', 'string', 'max:120'],
            'is_active' => ['required', 'boolean'],
            'make_default' => ['sometimes', 'boolean'],
        ];
    }
}
