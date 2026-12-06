<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStep;
use App\Domain\Assistant\Enums\AssistantIntent;
use App\Domain\Assistant\Enums\AssistantMessageSender;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\AssistantMessage;
use Illuminate\Support\Facades\DB;

final class AssistantMessageProcessor
{
    public function __construct(
        private readonly ConversationManager $conversations,
        private readonly IntentResolver $intents,
        private readonly AssistantReplyComposer $replies,
        private readonly WhatsAppBookingAssistant $whatsAppBooking,
    ) {
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{intent:string,message:string,status:int,duplicate:bool,assistant_message_id:int|null}
     */
    public function process(
        AssistantConversation $conversation,
        string $body,
        string $locale,
        array $context = [],
        ?string $clientMessageId = null,
    ): array {
        return DB::transaction(function () use (
            $conversation,
            $body,
            $locale,
            $context,
            $clientMessageId,
        ): array {
            $lockedConversation = AssistantConversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $intent = $this->intents->resolve($body);
            $customerMessage = $this->conversations->recordCustomerMessage(
                $lockedConversation,
                $body,
                $clientMessageId,
            );

            if (!$customerMessage->wasRecentlyCreated) {
                $storedReply = AssistantMessage::query()
                    ->where('conversation_id', $lockedConversation->getKey())
                    ->where('sender_type', AssistantMessageSender::Assistant->value)
                    ->where('id', '>', $customerMessage->getKey())
                    ->orderBy('id')
                    ->first();

                if ($storedReply !== null) {
                    return [
                        'intent' => $intent->value,
                        'message' => $storedReply->body,
                        'status' => 200,
                        'duplicate' => true,
                        'assistant_message_id' => $storedReply->getKey(),
                    ];
                }
            }

            if (!$lockedConversation->canReceiveAssistantReply()) {
                return [
                    'intent' => $intent->value,
                    'message' => $locale === 'ar'
                        ? 'المحادثة دي متوقفة عن الرد الآلي حاليًا. استخدم بيانات التواصل الظاهرة في صفحة النشاط.'
                        : 'Automated replies are paused for this conversation. Use the contact details shown on the business page.',
                    'status' => 409,
                    'duplicate' => false,
                    'assistant_message_id' => null,
                ];
            }

            if (
                $lockedConversation->channel === AssistantConversationChannel::WhatsApp
                && $intent === AssistantIntent::HumanHandoff
            ) {
                $reply = $this->replies->reply(
                    $intent,
                    ['channel' => 'whatsapp'] + $context,
                    $locale,
                );
            } else {
                $reply = $lockedConversation->channel === AssistantConversationChannel::WhatsApp
                    && (
                        $lockedConversation->current_step !== AssistantConversationStep::Welcome
                        || $intent === AssistantIntent::BookAppointment
                    )
                    ? $this->whatsAppBooking->reply($lockedConversation, $body, $locale)
                    : $this->replies->reply($intent, $context, $locale);
            }

            $assistantMessage = $this->conversations->recordAssistantMessage($lockedConversation, $reply);

            if ($intent === AssistantIntent::HumanHandoff) {
                $this->conversations->requestHumanHandoff($lockedConversation);
            }

            return [
                'intent' => $intent->value,
                'message' => $reply,
                'status' => 200,
                'duplicate' => false,
                'assistant_message_id' => $assistantMessage->getKey(),
            ];
        }, 3);
    }
}
