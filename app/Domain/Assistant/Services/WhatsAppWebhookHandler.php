<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantIntent;
use App\Domain\Assistant\Enums\WhatsAppMessageDeliveryStatus;
use App\Domain\Assistant\Exceptions\WhatsAppIntegrationException;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\AssistantMessage;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Models\WhatsAppMessageDelivery;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Infrastructure\WhatsApp\WhatsAppCloudApi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WhatsAppWebhookHandler
{
    private const INBOUND_PROCESSING_LEASE_MINUTES = 10;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly ConversationManager $conversations,
        private readonly AssistantMessageProcessor $processor,
        private readonly WhatsAppIntegrationManager $integrations,
        private readonly WhatsAppInboxHandoffNotifier $handoffNotifier,
        private readonly WhatsAppCloudApi $cloudApi,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): void
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return;
        }

        $entries = $payload['entry'] ?? [];

        if (!is_array($entries)) {
            return;
        }

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $wabaId = (string) ($entry['id'] ?? '');
            $changes = $entry['changes'] ?? [];

            if (!is_array($changes)) {
                continue;
            }

            foreach ($changes as $change) {
                if (!is_array($change)) {
                    continue;
                }

                $field = (string) ($change['field'] ?? '');

                if ($field === 'account_update') {
                    $this->recordAccountUpdate($wabaId);

                    continue;
                }

                if ($field !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (!is_array($value)) {
                    continue;
                }

                $metadata = $value['metadata'] ?? [];
                $phoneNumberId = is_array($metadata) ? (string) ($metadata['phone_number_id'] ?? '') : '';

                if ($phoneNumberId === '') {
                    continue;
                }

                $integration = TenantWhatsAppIntegration::withoutGlobalScopes()
                    ->where('phone_number_id', $phoneNumberId)
                    ->where('waba_id', $wabaId)
                    ->where('is_enabled', true)
                    ->first();

                if ($integration === null) {
                    continue;
                }

                $tenant = Tenant::query()->find($integration->tenant_id);

                if ($tenant === null) {
                    continue;
                }

                $this->currentTenant->run($tenant, function () use ($integration, $value, $tenant): void {
                    $integration->forceFill(['last_webhook_received_at' => now()])->save();

                    $statuses = $value['statuses'] ?? [];

                    if (is_array($statuses)) {
                        foreach ($statuses as $status) {
                            if (is_array($status)) {
                                $this->recordDeliveryStatus($integration, $status);
                            }
                        }
                    }

                    $messages = $value['messages'] ?? [];

                    if (is_array($messages)) {
                        foreach ($messages as $message) {
                            if (is_array($message)) {
                                $this->processIncomingMessage($integration, $tenant, $message);
                            }
                        }
                    }
                });
            }
        }
    }

    private function recordAccountUpdate(string $wabaId): void
    {
        if ($wabaId === '') {
            return;
        }

        $integrations = TenantWhatsAppIntegration::withoutGlobalScopes()
            ->where('waba_id', $wabaId)
            ->where('is_enabled', true)
            ->get();

        foreach ($integrations as $integration) {
            $tenant = Tenant::query()->find($integration->tenant_id);

            if ($tenant === null) {
                continue;
            }

            $this->currentTenant->run($tenant, function () use ($integration): void {
                $integration->forceFill(['last_webhook_received_at' => now()])->save();
            });
        }
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function processIncomingMessage(
        TenantWhatsAppIntegration $integration,
        Tenant $tenant,
        array $message,
    ): void {
        if (($message['type'] ?? null) !== 'text') {
            return;
        }

        $body = trim((string) data_get($message, 'text.body', ''));
        $recipient = preg_replace('/\D+/', '', (string) ($message['from'] ?? '')) ?? '';
        $providerMessageId = trim((string) ($message['id'] ?? ''));
        $timestamp = trim((string) ($message['timestamp'] ?? ''));

        if (
            $body === ''
            || Str::length($body) > 2000
            || $recipient === ''
            || !preg_match('/^[0-9]{5,20}$/', $recipient)
            || $providerMessageId === ''
            || Str::length($providerMessageId) > 100
            || !ctype_digit($timestamp)
        ) {
            return;
        }

        $receivedAt = CarbonImmutable::createFromTimestampUTC((int) $timestamp);

        if ($receivedAt->greaterThan(now()->addMinutes(5))) {
            return;
        }

        $now = now();
        $inserted = DB::table('whatsapp_inbound_messages')->insertOrIgnore([
            'phone_number_id' => $integration->phone_number_id,
            'provider_message_id' => $providerMessageId,
            'tenant_id' => $tenant->getKey(),
            'sender' => $recipient,
            'status' => $tenant->status === TenantStatus::Active ? 'processing' : 'ignored',
            'received_at' => $receivedAt,
            'processed_at' => $tenant->status === TenantStatus::Active ? null : $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Meta retries webhook deliveries. Completed events stay idempotent.
        // A failed event or an expired processing lease can be reclaimed.
        if ($tenant->status !== TenantStatus::Active) {
            return;
        }

        $inboundId = DB::table('whatsapp_inbound_messages')
            ->where('phone_number_id', $integration->phone_number_id)
            ->where('provider_message_id', $providerMessageId)
            ->value('id');

        if (!is_numeric($inboundId)) {
            return;
        }

        if ($inserted !== 1) {
            $staleProcessingBefore = now()->subMinutes(
                self::INBOUND_PROCESSING_LEASE_MINUTES,
            );

            // This conditional update is the atomic claim: only one replay
            // can change a failed event or an expired processing lease.
            $reclaimed = DB::table('whatsapp_inbound_messages')
                ->where('id', $inboundId)
                ->where(function ($query) use ($staleProcessingBefore): void {
                    $query->where('status', 'failed')
                        ->orWhere(function ($query) use ($staleProcessingBefore): void {
                            $query->where('status', 'processing')
                                ->where('updated_at', '<=', $staleProcessingBefore);
                        });
                })
                ->update([
                    'status' => 'processing',
                    'last_error' => null,
                    'processed_at' => null,
                    'updated_at' => now(),
                ]);

            if ($reclaimed !== 1) {
                return;
            }
        }

        try {
            $conversation = $this->conversations->findOpenForExternalContact(
                AssistantConversationChannel::WhatsApp,
                $recipient,
            );

            if ($conversation === null) {
                $conversation = $this->conversations->start(
                    AssistantConversationChannel::WhatsApp,
                    $recipient,
                );
            }

            $locale = data_get($tenant->profile, 'locale') === 'ar' ? 'ar' : 'en';
            $bookingUrl = route('public.booking.canonical.show', [
                'tenant' => $tenant->slug,
                'locale' => $locale,
            ]);

            $result = $this->processor->process(
                $conversation,
                $body,
                $locale,
                [
                    'channel' => 'whatsapp',
                    'booking_url' => $bookingUrl,
                ],
                $providerMessageId,
            );

            $assistantMessageId = $result['assistant_message_id'];
            $conversationId = $conversation->getKey();

            if ($result['status'] !== 200 || $assistantMessageId === null) {
                DB::table('whatsapp_inbound_messages')
                    ->where('id', $inboundId)
                    ->update([
                        'conversation_id' => $conversationId,
                        'status' => 'processed',
                        'processed_at' => now(),
                        'updated_at' => now(),
                    ]);

                return;
            }

            $delivery = WhatsAppMessageDelivery::query()->firstOrCreate(
                ['assistant_message_id' => $assistantMessageId],
                [
                    'tenant_id' => $tenant->getKey(),
                    'integration_id' => $integration->getKey(),
                    'conversation_id' => $conversationId,
                    'recipient' => $recipient,
                    'status' => WhatsAppMessageDeliveryStatus::Pending,
                ],
            );

            DB::table('whatsapp_inbound_messages')
                ->where('id', $inboundId)
                ->where('status', 'processing')
                ->update([
                    'conversation_id' => $conversationId,
                    'assistant_message_id' => $assistantMessageId,
                    'updated_at' => now(),
                ]);

            if ($result['intent'] === AssistantIntent::HumanHandoff->value) {
                $freshConversation = $conversation->fresh();

                if ($freshConversation instanceof AssistantConversation) {
                    $this->handoffNotifier->notify($tenant, $freshConversation, $recipient);
                }
            }

            DB::table('whatsapp_inbound_messages')
                ->where('id', $inboundId)
                ->where('status', 'processing')
                ->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                    'last_error' => null,
                    'updated_at' => now(),
                ]);

            $windowExpiresAt = $receivedAt->addHours(24);

            if ($windowExpiresAt->lessThanOrEqualTo(now())) {
                if ($delivery->status === WhatsAppMessageDeliveryStatus::Pending) {
                    $delivery->forceFill([
                        'service_window_expires_at' => $windowExpiresAt,
                        'status' => WhatsAppMessageDeliveryStatus::BlockedWindow,
                        'last_error' => 'service_window_expired',
                    ])->save();
                }

                return;
            }

            $assistantMessage = AssistantMessage::query()->whereKey($assistantMessageId)->first();

            if ($assistantMessage === null) {
                return;
            }

            $claimed = DB::transaction(function () use ($delivery, $integration, $windowExpiresAt): bool {
                $locked = WhatsAppMessageDelivery::query()
                    ->whereKey($delivery->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->status !== WhatsAppMessageDeliveryStatus::Pending) {
                    return false;
                }

                if (!$this->integrations->reserveFreeServiceMessage($integration)) {
                    $locked->forceFill([
                        'status' => WhatsAppMessageDeliveryStatus::BlockedFreeTier,
                        'last_error' => 'monthly_free_service_limit_reached',
                        'service_window_expires_at' => $windowExpiresAt,
                    ])->save();

                    return false;
                }

                $locked->forceFill([
                    'status' => WhatsAppMessageDeliveryStatus::Attempted,
                    'reserved_at' => now(),
                    'service_window_expires_at' => $windowExpiresAt,
                ])->save();

                return true;
            }, 3);

            if (!$claimed) {
                return;
            }

            try {
                $outboundMessageId = $this->cloudApi->sendText($integration, $recipient, $assistantMessage->body);

                $delivery->forceFill([
                    'status' => WhatsAppMessageDeliveryStatus::Sent,
                    'provider_message_id' => $outboundMessageId,
                    'sent_at' => now(),
                    'last_error' => null,
                ])->save();
            } catch (WhatsAppIntegrationException) {
                // Do not automatically retry: the remote API may have accepted a message
                // even when the local connection failed before its response arrived.
                $delivery->forceFill([
                    'status' => WhatsAppMessageDeliveryStatus::Failed,
                    'failed_at' => now(),
                    'last_error' => 'provider_delivery_unconfirmed',
                ])->save();
            }
        } catch (\Throwable $exception) {
            DB::table('whatsapp_inbound_messages')
                ->where('id', $inboundId)
                ->where('status', 'processing')
                ->update([
                    'status' => 'failed',
                    'last_error' => 'inbound_processing_failed',
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function recordDeliveryStatus(TenantWhatsAppIntegration $integration, array $status): void
    {
        $providerMessageId = trim((string) ($status['id'] ?? ''));
        $providerStatus = (string) ($status['status'] ?? '');

        if ($providerMessageId === '') {
            return;
        }

        $delivery = WhatsAppMessageDelivery::query()
            ->where('integration_id', $integration->getKey())
            ->where('provider_message_id', $providerMessageId)
            ->first();

        if ($delivery === null) {
            return;
        }

        $timestamp = ctype_digit((string) ($status['timestamp'] ?? ''))
            ? CarbonImmutable::createFromTimestampUTC((int) $status['timestamp'])
            : now();

        $target = match ($providerStatus) {
            'sent' => WhatsAppMessageDeliveryStatus::Sent,
            'delivered' => WhatsAppMessageDeliveryStatus::Delivered,
            'read' => WhatsAppMessageDeliveryStatus::Read,
            'failed' => WhatsAppMessageDeliveryStatus::Failed,
            default => null,
        };

        if ($target === null) {
            return;
        }

        $rank = [
            WhatsAppMessageDeliveryStatus::Pending->value => 0,
            WhatsAppMessageDeliveryStatus::Attempted->value => 1,
            WhatsAppMessageDeliveryStatus::Sent->value => 2,
            WhatsAppMessageDeliveryStatus::Delivered->value => 3,
            WhatsAppMessageDeliveryStatus::Read->value => 4,
        ];

        $currentStatus = $delivery->status;

        if (
            $target !== WhatsAppMessageDeliveryStatus::Failed
            && isset($rank[$currentStatus->value], $rank[$target->value])
            && $rank[$target->value] < $rank[$currentStatus->value]
        ) {
            return;
        }

        if (in_array($currentStatus, [WhatsAppMessageDeliveryStatus::Delivered, WhatsAppMessageDeliveryStatus::Read], true)) {
            return;
        }

        $delivery->status = $target;

        if ($target === WhatsAppMessageDeliveryStatus::Delivered) {
            $delivery->delivered_at = $timestamp;
        } elseif ($target === WhatsAppMessageDeliveryStatus::Read) {
            $delivery->read_at = $timestamp;
        } elseif ($target === WhatsAppMessageDeliveryStatus::Failed) {
            $delivery->failed_at = $timestamp;
            $errors = data_get($status, 'errors', []);
            $errorCode = is_array($errors) && isset($errors[0]['code'])
                ? (string) $errors[0]['code']
                : 'provider_delivery_failed';
            $delivery->last_error = Str::limit($errorCode, 180, '');
        }

        $delivery->save();
    }
}
