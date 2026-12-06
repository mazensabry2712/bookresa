<?php

namespace App\Http\Controllers;

use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\AssistantMessageSender;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\AssistantMessage;
use App\Domain\Assistant\Services\AssistantReplyComposer;
use App\Domain\Assistant\Services\ConversationManager;
use App\Domain\Assistant\Services\IntentResolver;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

final class PublicAssistantController
{
    public function start(
        Request $request,
        Tenant $tenant,
        CurrentTenant $currentTenant,
        ConversationManager $conversationManager,
    ): JsonResponse {
        $this->ensurePublicTenant($tenant);

        return $currentTenant->run($tenant, function () use ($request, $tenant, $conversationManager): JsonResponse {
            $sessionKey = $this->sessionKey($tenant);
            $storedPublicId = session()->get($sessionKey);

            $conversation = is_string($storedPublicId)
                ? AssistantConversation::query()
                    ->where('public_id', $storedPublicId)
                    ->where('status', AssistantConversationStatus::Active->value)
                    ->first()
                : null;

            if ($conversation === null) {
                $conversation = $conversationManager->start();
                session()->put($sessionKey, $conversation->public_id);

                $welcome = $this->locale($request) === 'ar'
                    ? 'أهلاً بيك! أنا مساعد الاستقبال في BookResa. أقدر أساعدك تعرف الخدمات والأسعار أو تراجع المواعيد المتاحة.'
                    : 'Welcome! I am the BookResa reception assistant. I can help with services, prices, and actual availability.';

                $conversationManager->recordAssistantMessage($conversation, $welcome);
            }

            $messages = AssistantMessage::query()
                ->where('conversation_id', $conversation->getKey())
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->reverse()
                ->values()
                ->map(fn (AssistantMessage $message): array => [
                    'role' => $message->sender_type->value,
                    'content' => $message->body,
                ]);

            return response()->json([
                'conversation_id' => $conversation->public_id,
                'messages' => $messages,
            ]);
        });
    }

    public function message(
        Request $request,
        Tenant $tenant,
        string $conversation,
        CurrentTenant $currentTenant,
        ConversationManager $conversationManager,
        IntentResolver $intentResolver,
        AssistantReplyComposer $replyComposer,
    ): JsonResponse {
        $this->ensurePublicTenant($tenant);

        $sessionPublicId = session()->get($this->sessionKey($tenant));

        abort_unless(
            is_string($sessionPublicId) && hash_equals($sessionPublicId, $conversation),
            404,
        );

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'client_message_id' => ['nullable', 'string', 'max:100'],
            'context' => ['sometimes', 'array'],
            'context.service_id' => ['nullable', 'integer', 'min:1'],
            'context.date' => ['nullable', 'date_format:Y-m-d'],
            'context.staff_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return $currentTenant->run($tenant, function () use (
            $request,
            $conversation,
            $validated,
            $conversationManager,
            $intentResolver,
            $replyComposer,
        ): JsonResponse {
            $conversationModel = AssistantConversation::query()
                ->where('public_id', $conversation)
                ->firstOrFail();

            $intent = $intentResolver->resolve($validated['message']);

            try {
                $customerMessage = $conversationManager->recordCustomerMessage(
                    $conversationModel,
                    $validated['message'],
                    $validated['client_message_id'] ?? null,
                );
            } catch (LogicException) {
                return response()->json([
                    'message' => $this->locale($request) === 'ar'
                        ? 'المحادثة دي مش متاحة للرد حاليًا. ابدأ محادثة جديدة من الصفحة.'
                        : 'This conversation is no longer available. Start a new chat from the booking page.',
                ], 409);
            }

            if (! $customerMessage->wasRecentlyCreated) {
                $storedReply = AssistantMessage::query()
                    ->where('conversation_id', $conversationModel->getKey())
                    ->where('sender_type', AssistantMessageSender::Assistant->value)
                    ->where('id', '>', $customerMessage->getKey())
                    ->orderBy('id')
                    ->first();

                if ($storedReply !== null) {
                    return response()->json([
                        'intent' => $intent->value,
                        'message' => $storedReply->body,
                    ]);
                }
            }

            if (! $conversationModel->canReceiveAssistantReply()) {
                return response()->json([
                    'message' => $this->locale($request) === 'ar'
                        ? 'المحادثة دي متوقفة عن الرد الآلي حاليًا. استخدم بيانات التواصل الظاهرة في صفحة النشاط.'
                        : 'Automated replies are paused for this conversation. Use the contact details shown on the business page.',
                ], 409);
            }

            $reply = $replyComposer->reply(
                $intent,
                $validated['context'] ?? [],
                $this->locale($request),
            );

            try {
                $conversationManager->recordAssistantMessage($conversationModel, $reply);
            } catch (LogicException) {
                return response()->json([
                    'message' => $this->locale($request) === 'ar'
                        ? 'تعذر إرسال الرد حاليًا. حاول تاني.'
                        : 'The reply could not be sent right now. Please try again.',
                ], 409);
            }

            return response()->json([
                'intent' => $intent->value,
                'message' => $reply,
            ]);
        });
    }

    private function sessionKey(Tenant $tenant): string
    {
        return 'bookresa.assistant.tenant.'.$tenant->getKey();
    }

    private function locale(Request $request): string
    {
        return $request->query('locale', app()->getLocale()) === 'ar' ? 'ar' : 'en';
    }

    private function ensurePublicTenant(Tenant $tenant): void
    {
        abort_unless($tenant->status === TenantStatus::Active, 404);
    }
}
