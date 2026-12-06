<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

final class StoreBookingCommissionRemittanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->user()?->platformAdmin?->hasPlatformPermission('finance.manage') === true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:received,refunded'],
            'amount' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'external_reference' => ['required', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
