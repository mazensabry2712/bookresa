<?php

namespace App\Domain\Assistant\Models;

use App\Domain\Assistant\Enums\WhatsAppMessageDeliveryStatus;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $integration_id
 * @property int $conversation_id
 * @property int $assistant_message_id
 * @property string $recipient
 * @property string|null $provider_message_id
 * @property WhatsAppMessageDeliveryStatus $status
 * @property CarbonImmutable|null $service_window_expires_at
 * @property CarbonImmutable|null $reserved_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $failed_at
 * @property string|null $last_error
 */
class WhatsAppMessageDelivery extends Model
{
    use BelongsToTenant;

    protected $table = 'whatsapp_message_deliveries';

    protected $fillable = [
        'tenant_id',
        'integration_id',
        'conversation_id',
        'assistant_message_id',
        'recipient',
        'provider_message_id',
        'status',
        'service_window_expires_at',
        'reserved_at',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'status' => WhatsAppMessageDeliveryStatus::class,
            'service_window_expires_at' => 'immutable_datetime',
            'reserved_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }
}
