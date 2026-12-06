<?php

namespace App\Domain\Assistant\Models;

use App\Domain\Assistant\Enums\AssistantMessageSender;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $conversation_id
 * @property AssistantMessageSender $sender_type
 * @property string $body
 * @property string|null $client_message_id
 * @property array<string, mixed>|null $metadata
 */
class AssistantMessage extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'conversation_id',
        'sender_type',
        'body',
        'client_message_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'sender_type' => AssistantMessageSender::class,
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<AssistantConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'conversation_id');
    }

    /** @return HasOne<WhatsAppMessageDelivery, $this> */
    public function whatsappDelivery(): HasOne
    {
        return $this->hasOne(WhatsAppMessageDelivery::class, 'assistant_message_id');
    }
}
