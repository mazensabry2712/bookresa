<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('customers.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();

        $normalized = [
            'name' => is_string($input['name'] ?? null) ? trim($input['name']) : ($input['name'] ?? null),
            'phone' => is_string($input['phone'] ?? null) ? (trim($input['phone']) ?: null) : ($input['phone'] ?? null),
            'email' => is_string($input['email'] ?? null) ? (trim($input['email']) ?: null) : ($input['email'] ?? null),
        ];

        if (array_key_exists('is_vip', $input)) {
            $normalized['is_vip'] = $this->boolean('is_vip');
        }

        $this->merge($normalized);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:254'],
            'is_vip' => ['boolean'],
        ];
    }
}
