<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Notifications\WhatsAppInboxHandoffNotification;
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
            || $conversation->status !== AssistantConversationStatus::HumanHandoff
            || $conversation->assigned_to_user_id !== null
        ) {
            throw new LogicException('Only an unassigned handoff in the same workspace can be notified.');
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
    }
}
