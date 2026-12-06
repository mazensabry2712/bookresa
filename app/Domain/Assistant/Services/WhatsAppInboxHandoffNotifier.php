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
        if (
            (int) $conversation->tenant_id !== (int) $tenant->getKey()
            || $conversation->channel !== AssistantConversationChannel::WhatsApp
            || $conversation->status !== AssistantConversationStatus::HumanHandoff
            || $conversation->assigned_to_user_id !== null
        ) {
            throw new LogicException('Only an unassigned WhatsApp handoff in the same workspace can be notified.');
        }

        return DB::transaction(function () use ($tenant, $conversation, $customerNumber): int {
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
                        ->where('data->conversation_id', (int) $conversation->getKey())
                        ->exists();

                    if ($alreadyNotified) {
                        continue;
                    }

                    $user->notify(new WhatsAppInboxHandoffNotification(
                        (int) $tenant->getKey(),
                        (int) $conversation->getKey(),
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
