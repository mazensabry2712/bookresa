<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Notifications\WhatsAppInboxHandoffNotification;
use Illuminate\Support\Facades\DB;
use LogicException;

final class WhatsAppInboxHandoffNotifier
{
    public function notify(
        Tenant $tenant,
        AssistantConversation $conversation,
        string $customerNumber,
    ): int {
        if ((int) $conversation->tenant_id !== (int) $tenant->getKey()) {
            throw new LogicException('Only an unassigned WhatsApp handoff in the same workspace can be notified.');
        }

        return DB::transaction(function () use ($tenant, $conversation, $customerNumber): int {
            // Explicit tenant filtering is required because this service may
            // be called after the CurrentTenant context has been restored.
            // Locking the conversation serializes concurrent notification
            // attempts for this handoff.
            $lockedConversation = AssistantConversation::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->first();

            if (
                $lockedConversation === null
                || $lockedConversation->channel !== AssistantConversationChannel::WhatsApp
                || $lockedConversation->status !== AssistantConversationStatus::HumanHandoff
                || $lockedConversation->assigned_to_user_id !== null
            ) {
                throw new LogicException('Only an unassigned WhatsApp handoff in the same workspace can be notified.');
            }

            $previousTeamId = getPermissionsTeamId();
            setPermissionsTeamId($tenant->getKey());

            $notified = 0;

            try {
                $memberships = $tenant->memberships()
                    ->where('status', MembershipStatus::Active->value)
                    ->with('user')
                    ->get();

                foreach ($memberships as $membership) {
                    $user = $membership->user;

                    if ($user === null) {
                        continue;
                    }

                    $user->unsetRelation('roles')->unsetRelation('permissions');

                    if (!$user->can('whatsapp.inbox.view')) {
                        continue;
                    }

                    $alreadyNotified = $user->notifications()
                        ->where('type', WhatsAppInboxHandoffNotification::class)
                        ->where('data->tenant_id', (int) $tenant->getKey())
                        ->where('data->conversation_id', (int) $lockedConversation->getKey())
                        ->exists();

                    if ($alreadyNotified) {
                        continue;
                    }

                    $user->notify(new WhatsAppInboxHandoffNotification(
                        (int) $tenant->getKey(),
                        (int) $lockedConversation->getKey(),
                        $customerNumber,
                    ));

                    $notified++;
                }
            } finally {
                setPermissionsTeamId($previousTeamId);
            }

            return $notified;
        }, 3);
    }
}
