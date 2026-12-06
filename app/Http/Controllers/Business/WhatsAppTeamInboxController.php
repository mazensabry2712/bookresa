<?php

namespace App\Http\Controllers\Business;

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\WhatsAppMessageDeliveryStatus;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Services\WhatsAppTeamInboxService;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use LogicException;
use RuntimeException;

final class WhatsAppTeamInboxController
{
    public function index(Request $request, CurrentTenant $currentTenant, Tenant $tenant): View
    {
        $activeTenant = $currentTenant->get();
        abort_unless($activeTenant !== null && $tenant->is($activeTenant), 404);

        $statusInput = $request->query('status', '');
        $status = is_string($statusInput) && in_array($statusInput, [
            'waiting',
            'mine',
            AssistantConversationStatus::Active->value,
            AssistantConversationStatus::Closed->value,
        ], true) ? $statusInput : '';

        $searchInput = $request->query('q');
        $search = is_string($searchInput) ? mb_substr(trim($searchInput), 0, 120) : '';

        $baseQuery = AssistantConversation::query()
            ->where('channel', AssistantConversationChannel::WhatsApp->value);

        $counts = (clone $baseQuery)
            ->reorder()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count): int => (int) $count);

        $waitingCount = (clone $baseQuery)
            ->where('status', AssistantConversationStatus::HumanHandoff->value)
            ->whereNull('assigned_to_user_id')
            ->count();

        $myCount = (clone $baseQuery)
            ->where('assigned_to_user_id', $request->user()->getKey())
            ->where('status', '!=', AssistantConversationStatus::Closed->value)
            ->count();

        $conversations = (clone $baseQuery)
            ->with(['latestMessage', 'assignedUser:id,name'])
            ->when($status === 'waiting', fn (Builder $query) => $query
                ->where('status', AssistantConversationStatus::HumanHandoff->value)
                ->whereNull('assigned_to_user_id'))
            ->when($status === 'mine', fn (Builder $query) => $query
                ->where('assigned_to_user_id', $request->user()->getKey())
                ->where('status', '!=', AssistantConversationStatus::Closed->value))
            ->when(in_array($status, [
                AssistantConversationStatus::Active->value,
                AssistantConversationStatus::Closed->value,
            ], true), fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('external_contact_id', 'like', '%'.$search.'%')
                        ->orWhereHas('messages', fn (Builder $messages) => $messages->where('body', 'like', '%'.$search.'%'));
                });
            })
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->paginate(20)
            ->withQueryString();

        $integration = TenantWhatsAppIntegration::query()->first();

        return view('business.whatsapp.inbox.index', [
            'tenant' => $tenant,
            'conversations' => $conversations,
            'counts' => $counts,
            'waitingCount' => $waitingCount,
            'myCount' => $myCount,
            'status' => $status,
            'search' => $search,
            'integration' => $integration,
        ]);
    }

    public function show(
        CurrentTenant $currentTenant,
        Tenant $tenant,
        int $conversation,
    ): View {
        $activeTenant = $currentTenant->get();
        abort_unless($activeTenant !== null && $tenant->is($activeTenant), 404);

        $record = $this->findConversation($activeTenant->getKey(), $conversation)
            ->load('assignedUser:id,name');

        $messages = $record->messages()
            ->reorder()
            ->with('whatsappDelivery')
            ->latest('id')
            ->limit(120)
            ->get()
            ->reverse()
            ->values();

        $lastInbound = DB::table('whatsapp_inbound_messages')
            ->where('conversation_id', $record->getKey())
            ->max('received_at');
        $serviceWindowExpiresAt = is_string($lastInbound) && $lastInbound !== ''
            ? CarbonImmutable::parse($lastInbound, 'UTC')->addHours(24)
            : null;

        $integration = TenantWhatsAppIntegration::query()->first();

        return view('business.whatsapp.inbox.show', [
            'tenant' => $activeTenant,
            'conversation' => $record,
            'messages' => $messages,
            'serviceWindowExpiresAt' => $serviceWindowExpiresAt,
            'integration' => $integration,
            'replyIdempotencyKey' => old('client_message_id', (string) Str::uuid()),
        ]);
    }

    public function claim(
        Request $request,
        CurrentTenant $currentTenant,
        Tenant $tenant,
        int $conversation,
        WhatsAppTeamInboxService $inbox,
    ): RedirectResponse {
        abort_unless($tenant->is($currentTenant->get()), 404);
        $record = $this->findConversation($tenant->getKey(), $conversation);

        try {
            $inbox->claim($record, $request->user());
        } catch (LogicException|RuntimeException $exception) {
            return back()->withErrors(['conversation' => $exception->getMessage()]);
        }

        return to_route('business.whatsapp.inbox.show', [
            'tenant' => $currentTenant->get()->slug,
            'conversation' => $record->getKey(),
        ])->with('status', __('app.whatsapp_inbox_ui.claim_success'));
    }

    public function release(
        Request $request,
        CurrentTenant $currentTenant,
        Tenant $tenant,
        int $conversation,
        WhatsAppTeamInboxService $inbox,
    ): RedirectResponse {
        abort_unless($tenant->is($currentTenant->get()), 404);
        $record = $this->findConversation($tenant->getKey(), $conversation);

        try {
            $inbox->release($record, $request->user());
        } catch (LogicException|RuntimeException $exception) {
            return back()->withErrors(['conversation' => $exception->getMessage()]);
        }

        return to_route('business.whatsapp.inbox.show', [
            'tenant' => $currentTenant->get()->slug,
            'conversation' => $record->getKey(),
        ])->with('status', __('app.whatsapp_inbox_ui.release_success'));
    }

    public function reply(
        Request $request,
        CurrentTenant $currentTenant,
        Tenant $tenant,
        int $conversation,
        WhatsAppTeamInboxService $inbox,
    ): RedirectResponse {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'client_message_id' => ['required', 'uuid'],
        ]);

        abort_unless($tenant->is($currentTenant->get()), 404);
        $record = $this->findConversation($tenant->getKey(), $conversation);

        try {
            $delivery = $inbox->reply(
                $record,
                $request->user(),
                trim($validated['body']),
                $validated['client_message_id'],
            );
        } catch (LogicException|RuntimeException $exception) {
            return back()->withErrors(['body' => $exception->getMessage()])->withInput();
        }

        if (in_array($delivery->status, [
            WhatsAppMessageDeliveryStatus::Sent,
            WhatsAppMessageDeliveryStatus::Delivered,
            WhatsAppMessageDeliveryStatus::Read,
        ], true)) {
            return to_route('business.whatsapp.inbox.show', [
                'tenant' => $currentTenant->get()->slug,
                'conversation' => $record->getKey(),
            ])->with('status', __('app.whatsapp_inbox_ui.reply_success'));
        }

        $message = match ($delivery->status) {
            WhatsAppMessageDeliveryStatus::BlockedWindow => __('app.whatsapp_inbox_ui.reply_window_expired'),
            WhatsAppMessageDeliveryStatus::BlockedFreeTier => __('app.whatsapp_inbox_ui.free_limit_reached'),
            default => __('app.whatsapp_inbox_ui.message_send_failed'),
        };

        return back()->withErrors(['body' => $message])->withInput();
    }

    public function close(
        Request $request,
        CurrentTenant $currentTenant,
        Tenant $tenant,
        int $conversation,
        WhatsAppTeamInboxService $inbox,
    ): RedirectResponse {
        abort_unless($tenant->is($currentTenant->get()), 404);
        $record = $this->findConversation($tenant->getKey(), $conversation);

        try {
            $inbox->close($record, $request->user());
        } catch (LogicException|RuntimeException $exception) {
            return back()->withErrors(['conversation' => $exception->getMessage()]);
        }

        return to_route('business.whatsapp.inbox.index', [
            'tenant' => $currentTenant->get()->slug,
        ])->with('status', __('app.whatsapp_inbox_ui.close_success'));
    }

    private function findConversation(int $tenantId, int $conversationId): AssistantConversation
    {
        return AssistantConversation::query()
            ->where('tenant_id', $tenantId)
            ->where('channel', AssistantConversationChannel::WhatsApp->value)
            ->findOrFail($conversationId);
    }
}
