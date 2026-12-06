<?php

namespace App\Domain\Assistant\Models;

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\AssistantConversationStep;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property AssistantConversationChannel $channel
 * @property string|null $external_contact_id
 * @property AssistantConversationStatus $status
 * @property AssistantConversationStep $current_step
 * @property array<string, mixed>|null $state
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $handoff_requested_at
 * @property int|null $assigned_to_user_id
 * @property CarbonImmutable|null $closed_at
 */
class AssistantConversation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'public_id',
        'channel',
        'external_contact_id',
        'status',
        'current_step',
        'state',
        'last_message_at',
        'handoff_requested_at',
        'assigned_to_user_id',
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
        return $this->hasMany(AssistantMessage::class, 'conversation_id')->orderBy('id');
    }

    /** @return HasOne<AssistantMessage, $this> */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(AssistantMessage::class, 'conversation_id')->latestOfMany();
    }

    /** @return BelongsTo<User, $this> */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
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
