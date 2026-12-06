<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\AssistantConversationStep;
use App\Domain\Assistant\Enums\AssistantMessageSender;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\AssistantMessage;
use App\Domain\Tenant\Services\CurrentTenant;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

final class ConversationManager
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {
    }

    public function start(
        AssistantConversationChannel $channel = AssistantConversationChannel::Web,
        ?string $externalContactId = null,
    ): AssistantConversation {
        $tenantId = $this->currentTenant->idOrFail();
        $externalContactId = $externalContactId !== null ? trim($externalContactId) : null;

        if ($externalContactId !== null && ($externalContactId === '' || Str::length($externalContactId) > 100)) {
            throw new InvalidArgumentException('The external assistant contact identifier is invalid.');
        }

        if ($channel === AssistantConversationChannel::WhatsApp && $externalContactId === null) {
            throw new InvalidArgumentException('WhatsApp conversations require an external contact identifier.');
        }

        return AssistantConversation::query()->create([
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'channel' => $channel->value,
            'external_contact_id' => $externalContactId,
            'status' => AssistantConversationStatus::Active,
            'current_step' => AssistantConversationStep::Welcome,
            'state' => [],
        ]);
    }

    public function findOpenForExternalContact(
        AssistantConversationChannel $channel,
        string $externalContactId,
    ): ?AssistantConversation {
        $this->currentTenant->idOrFail();
        $externalContactId = trim($externalContactId);

        if ($externalContactId === '' || Str::length($externalContactId) > 100) {
            throw new InvalidArgumentException('The external assistant contact identifier is invalid.');
        }

        return AssistantConversation::query()
            ->where('channel', $channel->value)
            ->where('external_contact_id', $externalContactId)
            ->whereIn('status', [
                AssistantConversationStatus::Active->value,
                AssistantConversationStatus::HumanHandoff->value,
            ])
            ->latest('id')
            ->first();
    }

    public function recordCustomerMessage(
        AssistantConversation $conversation,
        string $body,
        ?string $clientMessageId = null,
    ): AssistantMessage {
        return $this->recordMessage(
            $conversation,
            AssistantMessageSender::Customer,
            $body,
            $clientMessageId,
        );
    }

    public function recordAssistantMessage(
        AssistantConversation $conversation,
        string $body,
    ): AssistantMessage {
        return $this->recordMessage(
            $conversation,
            AssistantMessageSender::Assistant,
            $body,
        );
    }

    public function recordStaffMessage(
        AssistantConversation $conversation,
        string $body,
        ?string $clientMessageId = null,
    ): AssistantMessage {
        return $this->recordMessage(
            $conversation,
            AssistantMessageSender::Staff,
            $body,
            $clientMessageId,
        );
    }

    public function requestHumanHandoff(AssistantConversation $conversation): AssistantConversation
    {
        return $this->withLockedConversation($conversation, function (AssistantConversation $lockedConversation): AssistantConversation {
            if ($lockedConversation->status === AssistantConversationStatus::Closed) {
                throw new LogicException('A closed conversation cannot be transferred.');
            }

            if ($lockedConversation->status !== AssistantConversationStatus::HumanHandoff) {
                $lockedConversation->forceFill([
                    'status' => AssistantConversationStatus::HumanHandoff,
                    'handoff_requested_at' => now(),
                ])->save();
            }

            return $lockedConversation;
        });
    }

    public function close(AssistantConversation $conversation): AssistantConversation
    {
        return $this->withLockedConversation($conversation, function (AssistantConversation $lockedConversation): AssistantConversation {
            if ($lockedConversation->status !== AssistantConversationStatus::Closed) {
                $lockedConversation->forceFill([
                    'status' => AssistantConversationStatus::Closed,
                    'closed_at' => now(),
                ])->save();
            }

            return $lockedConversation;
        });
    }

    private function recordMessage(
        AssistantConversation $conversation,
        AssistantMessageSender $sender,
        string $body,
        ?string $clientMessageId = null,
    ): AssistantMessage {
        $body = trim($body);

        if ($body === '' || Str::length($body) > 2000) {
            throw new InvalidArgumentException('Assistant messages must contain between 1 and 2,000 characters.');
        }

        if ($clientMessageId !== null) {
            $clientMessageId = trim($clientMessageId);

            if (!in_array($sender, [AssistantMessageSender::Customer, AssistantMessageSender::Staff], true) || $clientMessageId === '' || Str::length($clientMessageId) > 100) {
                throw new InvalidArgumentException('The client message identifier is invalid.');
            }
        }

        return $this->withLockedConversation($conversation, function (AssistantConversation $lockedConversation) use (
            $sender,
            $body,
            $clientMessageId,
        ): AssistantMessage {
            if (!$lockedConversation->canReceiveCustomerMessage()) {
                throw new LogicException('A closed conversation cannot receive messages.');
            }

            if ($sender === AssistantMessageSender::Assistant && !$lockedConversation->canReceiveAssistantReply()) {
                throw new LogicException('The assistant cannot reply while a human has taken over.');
            }

            if ($sender === AssistantMessageSender::Staff && $lockedConversation->status !== AssistantConversationStatus::HumanHandoff) {
                throw new LogicException('A staff reply requires an active human handoff.');
            }

            if ($clientMessageId !== null) {
                $existingMessage = AssistantMessage::query()
                    ->where('conversation_id', $lockedConversation->getKey())
                    ->where('sender_type', AssistantMessageSender::Customer->value)
                    ->where('client_message_id', $clientMessageId)
                    ->first();

                if ($existingMessage !== null) {
                    if ($existingMessage->body !== $body) {
                        throw new LogicException('A client message identifier cannot be reused for different content.');
                    }

                    return $existingMessage;
                }
            }

            $message = $lockedConversation->messages()->create([
                'tenant_id' => $this->currentTenant->idOrFail(),
                'sender_type' => $sender,
                'body' => $body,
                'client_message_id' => $clientMessageId,
            ]);

            $lockedConversation->forceFill([
                'last_message_at' => now(),
            ])->save();

            return $message;
        });
    }

    /**
     * @template TResult
     *
     * @param  Closure(AssistantConversation): TResult  $operation
     * @return TResult
     */
    private function withLockedConversation(
        AssistantConversation $conversation,
        Closure $operation,
    ): mixed {
        $tenantId = $this->currentTenant->idOrFail();

        if ((int) $conversation->tenant_id !== $tenantId) {
            throw new LogicException('The conversation does not belong to the current tenant.');
        }

        try {
            return DB::transaction(function () use ($conversation, $operation): mixed {
                $lockedConversation = AssistantConversation::query()
                    ->whereKey($conversation->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                return $operation($lockedConversation);
            }, 3);
        } catch (ModelNotFoundException $exception) {
            throw new LogicException('The conversation is not available in the current tenant.', previous: $exception);
        }
    }
}
