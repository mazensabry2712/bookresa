<?php

namespace App\Domain\Assistant\Models;

use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class TenantWhatsAppIntegration extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'waba_id',
        'phone_number_id',
        'display_phone_number',
        'verified_name',
        'access_token',
        'is_enabled',
        'service_message_period',
        'service_messages_reserved',
        'last_webhook_received_at',
        'connected_at',
    ];

    protected $hidden = [
        'access_token_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'service_messages_reserved' => 'integer',
            'last_webhook_received_at' => 'immutable_datetime',
            'connected_at' => 'immutable_datetime',
        ];
    }

    public function setAccessTokenAttribute(?string $value): void
    {
        $this->attributes['access_token_encrypted'] = filled($value)
            ? Crypt::encryptString($value)
            : '';
    }

    public function getAccessTokenAttribute(): ?string
    {
        $encrypted = $this->attributes['access_token_encrypted'] ?? null;

        if (!is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
    }

    public function hasUsableCredentials(): bool
    {
        return $this->is_enabled
            && filled($this->phone_number_id)
            && filled($this->waba_id)
            && filled($this->access_token);
    }
}
