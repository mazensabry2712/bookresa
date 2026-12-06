<?php

namespace App\\Domain\\Assistant\\Models;

use App\\Domain\\Assistant\\Enums\\AssistantConversationChannel;
use App\\Domain\\Assistant\\Enums\\AssistantConversationStatus;
use App\\Domain\\Assistant\\Enums\\AssistantConversationStep;
use App\\Domain\\Assistant\\Enums\\AssistantMessageSender;
use App\\Domain\\Tenant\\Concerns\\BelongsToTenant;
use App\\Domain\\Tenant\\Models\\Tenant;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property AssistantConversationChannel $channel
 * @property AssistantConversationStatus $status
 * @property AssistantConversationStep $current_step
 * @property array<string, mixed>|null $state
 * @property \\Illuminate\\Support\\Carbon|null $last_message_at
 * @property \\Illuminate\\Support\\Carbon|null $handoff_requested_at
 * @property \\Illuminate\\Support\\Carbon|null $closed_at
 */
class AssistantConversation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'public_id',
        'channel',
        'status',
        'current_step',
        'state',
        'last_message_at',
        'handoff_requested_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'channel' => AssistantConversationChannel::class,
            'status' => AssistantConversationStatus::class,
            'current_step' => AssistantConversationStep::class,
            'state' => 'array',
            'last_message_at' => 'immutable_datetime',
            'handoff_requested_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<AssistantMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class)->orderBy('id');
    }

    public function canReceiveAssistantReply(): bool
    {
        return $this->status === AssistantConversationStatus::Active;
    }

    public function canReceiveCustomerMessage(): bool
    {
        return $this->status !== AssistantConversationStatus::Closed;
    }
}
