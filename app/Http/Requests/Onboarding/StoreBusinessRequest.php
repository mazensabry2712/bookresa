<?php

namespace App\Http\Requests\Onboarding;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreBusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'slug' => [
                'nullable',
                'string',
                'min:2',
                'max:120',
                'alpha_dash',
                Rule::unique('tenants', 'slug'),
            ],
            'business_type_id' => [
                'required',
                'integer',
                Rule::exists('business_types', 'id')->where('is_active', true),
            ],
            'module_ids' => ['nullable', 'array', 'max:50'],
            'module_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('modules', 'id')->where('is_active', true),
            ],
            'name_en' => ['nullable', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'description_ar' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'timezone' => ['nullable', 'timezone:all'],
            'locale' => ['nullable', Rule::in(config('bookresa.locales', ['en', 'ar']))],
            'quote_fingerprint' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'terms_accepted' => ['required', 'accepted'],
            'terms_version' => ['required', 'string', 'in:industry-commercial-onboarding-v1-2026-12-10'],
        ];
    }
}
