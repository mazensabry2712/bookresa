<?php

namespace App\Http\Requests\Inventory;

use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventorySupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.products.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $website = trim((string) $this->input('website'));
        if ($website !== '' && ! str_contains($website, '://')) {
            $website = 'https://'.$website;
        }

        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'name' => trim((string) $this->input('name')),
            'legal_name' => trim((string) $this->input('legal_name')) ?: null,
            'tax_registration_number' => trim((string) $this->input('tax_registration_number')) ?: null,
            'email' => strtolower(trim((string) $this->input('email'))) ?: null,
            'phone' => trim((string) $this->input('phone')) ?: null,
            'whatsapp' => trim((string) $this->input('whatsapp')) ?: null,
            'website' => $website !== '' ? $website : null,
            'address' => trim((string) $this->input('address')) ?: null,
            'city' => trim((string) $this->input('city')) ?: null,
            'country_code' => strtoupper(trim((string) $this->input('country_code', 'EG'))),
            'notes' => trim((string) $this->input('notes')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->idOrFail();
        $supplier = $this->route('supplier');

        return [
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9._-]{0,39}$/',
                Rule::unique('inventory_suppliers', 'code')->where('tenant_id', $tenantId)->ignore($supplier?->getKey()),
            ],
            'name' => ['required', 'string', 'max:180'],
            'legal_name' => ['nullable', 'string', 'max:180'],
            'tax_registration_number' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email:rfc', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\-\s]{7,40}$/'],
            'whatsapp' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\-\s]{7,40}$/'],
            'website' => ['nullable', 'url', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
