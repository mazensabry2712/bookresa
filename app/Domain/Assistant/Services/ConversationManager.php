<?php

namespace App\\Domain\\Assistant\\Services;

use App\\Domain\\Assistant\\Enums\\AssistantConversationChannel;
use App\\Domain\\Assistant\\Enums\\AssistantConversationStatus;
use App\\Domain\\Assistant\\Enums\\AssistantConversationStep;
use App\\Domain\\Assistant\\Enums\\AssistantMessageSender;
use App\\Domain\\Assistant\\Models\\AssistantConversation;
use App\\Domain\\Assistant\\Models\\AssistantMessage;
use App\\Domain\\Tenant\\Services\\CurrentTenant;
use Illuminate\\Database\\Eloquent\\ModelNotFoundException;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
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
    ): AssistantConversation {
        $tenantId = $this->currentTenant->idOrFail();

        return AssistantConversation::query()->create([
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'channel' => $channel,
            'status' => AssistantConversationStatus::Active,
            'current_step' => AssistantConversationStep::Welcome,
            'state' => [],
        ]);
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
    ): AssistantMessage {
        return $this->recordMessage(
            $conversation,
            AssistantMessageSender::Staff,
            $body,
        );
    }

    public function requestHumanHandoff(AssistantConversation $conversation): AssistantConversation
    {
        $lockedConversation = $this->lockConversation($conversation);

        if ($lockedConversation->status === AssistantConversationStatus::Closed) {
            throw new LogicException('A closed conversation cannot be transferred.');
        }

        if ($lockedConversation->status !== AssistantConversationStatus::HumanHandoff) {
            $lockedConversation->forceFill([
                'status' => AssistantConversationStatus::HumanHandoff,
                'handoff_requested_at' => now(),
            ])->save();
        }

        return $lockedConversation->refresh();
    }

    public function close(AssistantConversation $conversation): AssistantConversation
    {
        $lockedConversation = $this->lockConversation($conversation);

        if ($lockedConversation->status !== AssistantConversationStatus::Closed) {
            $lockedConversation->forceFill([
                'status' => AssistantConversationStatus::Closed,
                'closed_at' => now(),
            ])->save();
        }

        return $lockedConversation->refresh();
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

            if ($sender !== AssistantMessageSender::Customer || $clientMessageId === '' || Str::length($clientMessageId) > 100) {
                throw new InvalidArgumentException('The client message identifier is invalid.');
            }
        }

        $lockedConversation = $this->lockConversation($conversation);

        if ($lockedConversation->status === AssistantConversationStatus::Closed) {
            throw new LogicException('A closed conversation cannot receive messages.');
        }

        if ($sender === AssistantMessageSender::Assistant && ! $lockedConversation->canReceiveAssistantReply()) {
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

        return DB::transaction(function () use ($lockedConversation, $sender, $body, $clientMessageId): AssistantMessage {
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
        }, 3);
    }

    private function lockConversation(AssistantConversation $conversation): AssistantConversation
    {
        $tenantId = $this->currentTenant->idOrFail();

        if ((int) $conversation->tenant_id !== $tenantId) {
            throw new LogicException('The conversation does not belong to the current tenant.');
        }

        try {
            return DB::transaction(function () use ($conversation): AssistantConversation {
                return AssistantConversation::query()
                    ->whereKey($conversation->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
            }, 3);
        } catch (ModelNotFoundException $exception) {
            throw new LogicException('The conversation is not available in the current tenant.', previous: $exception);
        }
    }
}
