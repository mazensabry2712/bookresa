<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\WhatsAppMessageDeliveryStatus;
use App\Domain\Assistant\Exceptions\WhatsAppIntegrationException;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\AssistantMessage;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Models\WhatsAppMessageDelivery;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Infrastructure\WhatsApp\WhatsAppCloudApi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

final class WhatsAppTeamInboxService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly ConversationManager $conversations,
        private readonly WhatsAppIntegrationManager $integrations,
        private readonly WhatsAppCloudApi $cloudApi,
    ) {
    }

    public function claim(AssistantConversation $conversation, User $user): AssistantConversation
    {
        $tenantId = $this->assertTenantAndConversation($conversation);

        $activeMembership = DB::table('tenant_memberships')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->getKey())
            ->where('status', MembershipStatus::Active->value)
            ->exists();

        if (!$activeMembership) {
            throw new LogicException('An active workspace membership is required to claim this conversation.');
        }

        return DB::transaction(function () use ($conversation, $user): AssistantConversation {
            $locked = AssistantConversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === AssistantConversationStatus::Closed) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.conversation_closed'));
            }

            if (
                $locked->assigned_to_user_id !== null
                && (int) $locked->assigned_to_user_id !== (int) $user->getKey()
            ) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.assigned_elsewhere'));
            }

            $locked->forceFill([
                'status' => AssistantConversationStatus::HumanHandoff,
                'handoff_requested_at' => $locked->handoff_requested_at ?? now(),
                'assigned_to_user_id' => $user->getKey(),
            ])->save();

            return $locked->fresh(['assignedUser']);
        }, 3);
    }

    public function release(AssistantConversation $conversation, User $user): AssistantConversation
    {
        $this->assertTenantAndConversation($conversation);

        return DB::transaction(function () use ($conversation, $user): AssistantConversation {
            $locked = AssistantConversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === AssistantConversationStatus::Closed) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.conversation_closed'));
            }

            if ((int) $locked->assigned_to_user_id !== (int) $user->getKey()) {
                throw new LogicException('Only the assigned team member can release this conversation.');
            }

            $locked->forceFill(['assigned_to_user_id' => null])->save();

            return $locked->fresh(['assignedUser']);
        }, 3);
    }

    public function close(AssistantConversation $conversation, User $user): AssistantConversation
    {
        $this->assertTenantAndConversation($conversation);

        return DB::transaction(function () use ($conversation, $user): AssistantConversation {
            $locked = AssistantConversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === AssistantConversationStatus::Closed) {
                return $locked;
            }

            if (
                $locked->assigned_to_user_id !== null
                && (int) $locked->assigned_to_user_id !== (int) $user->getKey()
            ) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.assigned_elsewhere'));
            }

            $locked->forceFill([
                'status' => AssistantConversationStatus::Closed,
                'closed_at' => now(),
                'assigned_to_user_id' => null,
            ])->save();

            return $locked->fresh(['assignedUser']);
        }, 3);
    }

    public function reply(
        AssistantConversation $conversation,
        User $user,
        string $body,
        string $clientMessageId,
    ): WhatsAppMessageDelivery {
        $tenant = $this->currentTenant->get();

        if ($tenant === null || $tenant->status !== TenantStatus::Active) {
            throw new RuntimeException(__('app.whatsapp_inbox_ui.integration_unavailable'));
        }

        $this->assertTenantAndConversation($conversation);

        // Lock ownership through message creation so a concurrent release/reassignment
        // cannot let a former assignee send after losing control of the conversation.
        $prepared = DB::transaction(function () use (
            $conversation,
            $tenant,
            $user,
            $body,
            $clientMessageId,
        ): array {
            $lockedConversation = AssistantConversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedConversation->status === AssistantConversationStatus::Closed) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.conversation_closed'));
            }

            if ($lockedConversation->status !== AssistantConversationStatus::HumanHandoff) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.takeover_required'));
            }

            if ((int) $lockedConversation->assigned_to_user_id !== (int) $user->getKey()) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.claim_required'));
            }

            $integration = TenantWhatsAppIntegration::query()
                ->where('is_enabled', true)
                ->first();

            if ($integration === null || !$integration->hasUsableCredentials()) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.integration_unavailable'));
            }

            $lastInbound = DB::table('whatsapp_inbound_messages')
                ->where('conversation_id', $lockedConversation->getKey())
                ->max('received_at');

            if (!is_string($lastInbound) || trim($lastInbound) === '') {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.reply_window_expired'));
            }

            $windowExpiresAt = CarbonImmutable::parse($lastInbound, 'UTC')->addHours(24);

            if ($windowExpiresAt->lessThanOrEqualTo(CarbonImmutable::now('UTC'))) {
                throw new RuntimeException(__('app.whatsapp_inbox_ui.reply_window_expired'));
            }

            $staffMessage = $this->conversations->recordStaffMessage(
                $lockedConversation,
                $body,
                $clientMessageId,
            );

            $delivery = WhatsAppMessageDelivery::query()->firstOrCreate(
                ['assistant_message_id' => $staffMessage->getKey()],
                [
                    'tenant_id' => $tenant->getKey(),
                    'integration_id' => $integration->getKey(),
                    'conversation_id' => $lockedConversation->getKey(),
                    'recipient' => (string) $lockedConversation->external_contact_id,
                    'status' => WhatsAppMessageDeliveryStatus::Pending,
                ],
            );

            return [
                'conversation' => $lockedConversation,
                'integration' => $integration,
                'message' => $staffMessage,
                'delivery' => $delivery,
                'window_expires_at' => $windowExpiresAt,
            ];
        }, 3);

        /** @var AssistantConversation $lockedConversation */
        $lockedConversation = $prepared['conversation'];
        /** @var TenantWhatsAppIntegration $integration */
        $integration = $prepared['integration'];
        /** @var AssistantMessage $staffMessage */
        $staffMessage = $prepared['message'];
        /** @var WhatsAppMessageDelivery $delivery */
        $delivery = $prepared['delivery'];
        /** @var CarbonImmutable $windowExpiresAt */
        $windowExpiresAt = $prepared['window_expires_at'];

        if ($delivery->status !== WhatsAppMessageDeliveryStatus::Pending) {
            return $delivery;
        }

        $claimed = DB::transaction(function () use ($delivery, $integration, $windowExpiresAt): bool {
            $lockedDelivery = WhatsAppMessageDelivery::query()
                ->whereKey($delivery->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDelivery->status !== WhatsAppMessageDeliveryStatus::Pending) {
                return false;
            }

            if (!$this->integrations->reserveFreeServiceMessage($integration)) {
                $lockedDelivery->forceFill([
                    'status' => WhatsAppMessageDeliveryStatus::BlockedFreeTier,
                    'last_error' => 'monthly_free_service_limit_reached',
                    'service_window_expires_at' => $windowExpiresAt,
                ])->save();

                return false;
            }

            $lockedDelivery->forceFill([
                'status' => WhatsAppMessageDeliveryStatus::Attempted,
                'reserved_at' => now(),
                'service_window_expires_at' => $windowExpiresAt,
            ])->save();

            return true;
        }, 3);

        if (!$claimed) {
            return $delivery->fresh();
        }

        try {
            $providerMessageId = $this->cloudApi->sendText(
                $integration,
                (string) $lockedConversation->external_contact_id,
                $staffMessage->body,
            );

            $delivery->forceFill([
                'status' => WhatsAppMessageDeliveryStatus::Sent,
                'provider_message_id' => $providerMessageId,
                'sent_at' => now(),
                'last_error' => null,
            ])->save();
        } catch (WhatsAppIntegrationException) {
            // Never retry automatically when the remote provider may have accepted the message.
            $delivery->forceFill([
                'status' => WhatsAppMessageDeliveryStatus::Failed,
                'failed_at' => now(),
                'last_error' => 'provider_delivery_unconfirmed',
            ])->save();
        }

        return $delivery->fresh();
    }

    private function assertTenantAndConversation(AssistantConversation $conversation): int
    {
        $tenant = $this->currentTenant->get();

        if ($tenant === null || $tenant->status !== TenantStatus::Active) {
            throw new LogicException('An active workspace is required.');
        }

        $tenantId = (int) $tenant->getKey();

        if (
            (int) $conversation->tenant_id !== $tenantId
            || $conversation->channel !== AssistantConversationChannel::WhatsApp
        ) {
            throw new LogicException('The WhatsApp conversation does not belong to the current workspace.');
        }

        return $tenantId;
    }
}
