@extends('layouts.dashboard')

@section('title', __('app.whatsapp_inbox_ui.title').' — BookResa')
@section('heading', __('app.whatsapp_inbox_ui.customer_number'))

@section('content')
    @php
        $statusValue = $conversation->status->value;
        $isAssignedToMe = (int) $conversation->assigned_to_user_id === (int) auth()->id();
        $isAssignedElsewhere = $conversation->assigned_to_user_id !== null && !$isAssignedToMe;
        $isClosed = $statusValue === 'closed';
        $windowOpen = $serviceWindowExpiresAt !== null && $serviceWindowExpiresAt->isFuture();
        $canSend = $isAssignedToMe
            && !$isClosed
            && $statusValue === 'human_handoff'
            && $windowOpen
            && $integration?->hasUsableCredentials();
        $statusLabels = [
            'active' => __('app.whatsapp_inbox_ui.status_active'),
            'human_handoff' => __('app.whatsapp_inbox_ui.status_human_handoff'),
            'closed' => __('app.whatsapp_inbox_ui.status_closed'),
        ];
        $statusClasses = [
            'active' => 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900/70 dark:bg-sky-950/30 dark:text-sky-200',
            'human_handoff' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/70 dark:bg-amber-950/30 dark:text-amber-200',
            'closed' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        ];
        $deliveryLabels = [
            'pending' => __('app.whatsapp_inbox_ui.delivery_pending'),
            'attempted' => __('app.whatsapp_inbox_ui.delivery_attempted'),
            'sent' => __('app.whatsapp_inbox_ui.delivery_sent'),
            'delivered' => __('app.whatsapp_inbox_ui.delivery_delivered'),
            'read' => __('app.whatsapp_inbox_ui.delivery_read'),
            'failed' => __('app.whatsapp_inbox_ui.delivery_failed'),
            'blocked_window' => __('app.whatsapp_inbox_ui.delivery_blocked_window'),
            'blocked_free_tier' => __('app.whatsapp_inbox_ui.delivery_blocked_free_tier'),
        ];
    @endphp

    <div class="space-y-5 sm:space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('business.whatsapp.inbox.index', ['tenant' => $tenant->slug]) }}" class="inline-flex w-fit items-center gap-2 text-sm font-bold text-slate-500 transition hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">
                <span aria-hidden="true">→</span>
                {{ __('app.whatsapp_inbox_ui.back_to_inbox') }}
            </a>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full border px-3 py-1.5 text-xs font-bold {{ $statusClasses[$statusValue] ?? $statusClasses['active'] }}">
                    {{ $statusLabels[$statusValue] ?? $statusLabels['active'] }}
                </span>
                @if ($conversation->assignedUser)
                    <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        {{ __('app.whatsapp_inbox_ui.assigned_to') }}: {{ $isAssignedToMe ? __('app.whatsapp_inbox_ui.you') : $conversation->assignedUser->name }}
                    </span>
                @endif
            </div>
        </div>

        <section class="br-panel overflow-hidden rounded-[1.75rem]">
            <div class="flex flex-col gap-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex min-w-0 items-center gap-3">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 11.5a7.5 7.5 0 0 1-11.2 6.5L4 19l1-4.3A7.5 7.5 0 1 1 20 11.5Z"/>
                            <path stroke-linecap="round" d="M9 9.5c.6 2 2 3.4 4 4"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h2 class="truncate text-base font-extrabold text-slate-900 dark:text-white" dir="ltr">+{{ $conversation->external_contact_id }}</h2>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_inbox_ui.message_count') }}: {{ $messages->count() }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if (!$isClosed && !$isAssignedElsewhere && !$isAssignedToMe)
                        <form method="POST" action="{{ route('business.whatsapp.inbox.claim', ['tenant' => $tenant->slug, 'conversation' => $conversation->getKey()]) }}">
                            @csrf
                            <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-800 dark:bg-emerald-400 dark:text-slate-950 dark:hover:bg-emerald-300">
                                {{ __('app.whatsapp_inbox_ui.claim') }}
                            </button>
                        </form>
                    @elseif ($isAssignedToMe && !$isClosed)
                        <form method="POST" action="{{ route('business.whatsapp.inbox.release', ['tenant' => $tenant->slug, 'conversation' => $conversation->getKey()]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                                {{ __('app.whatsapp_inbox_ui.release') }}
                            </button>
                        </form>
                    @endif

                    @if (!$isClosed && !$isAssignedElsewhere)
                        <form method="POST" action="{{ route('business.whatsapp.inbox.close', ['tenant' => $tenant->slug, 'conversation' => $conversation->getKey()]) }}" onsubmit="return confirm(@js(__('app.whatsapp_inbox_ui.close')));">
                            @csrf
                            <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-700 transition hover:bg-rose-100 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200 dark:hover:bg-rose-950/60">
                                {{ __('app.whatsapp_inbox_ui.close') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($errors->any())
                <div role="alert" class="border-b border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200 sm:px-5">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <div class="max-h-[62vh] min-h-[320px] space-y-4 overflow-y-auto bg-slate-50/80 p-3 dark:bg-slate-950/50 sm:p-5">
                @forelse ($messages as $message)
                    @php
                        $sender = $message->sender_type->value;
                        $isCustomer = $sender === 'customer';
                        $senderLabel = match ($sender) {
                            'customer' => __('app.whatsapp_inbox_ui.message_customer'),
                            'assistant' => __('app.whatsapp_inbox_ui.message_assistant'),
                            default => __('app.whatsapp_inbox_ui.message_staff'),
                        };
                        $bubbleClass = $isCustomer
                            ? 'border-slate-200 bg-white text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
                            : ($sender === 'staff'
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-950 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100'
                                : 'border-indigo-200 bg-indigo-50 text-indigo-950 dark:border-indigo-900/60 dark:bg-indigo-950/40 dark:text-indigo-100');
                        $deliveryStatus = $message->whatsappDelivery?->status?->value;
                    @endphp
                    <div class="flex {{ $isCustomer ? 'justify-start' : 'justify-end' }}">
                        <article class="w-full max-w-[min(88%,42rem)] rounded-2xl border p-3.5 shadow-sm sm:p-4 {{ $bubbleClass }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[11px] font-extrabold">{{ $senderLabel }}</span>
                                <time class="text-[10px] opacity-60" datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->setTimezone($tenant->profile?->timezone ?: config('app.timezone'))->format('Y-m-d H:i') }}</time>
                            </div>
                            <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-7">{{ $message->body }}</p>
                            @if ($deliveryStatus)
                                <p class="mt-2 text-[10px] font-semibold opacity-70">{{ $deliveryLabels[$deliveryStatus] ?? $deliveryStatus }}</p>
                            @endif
                        </article>
                    </div>
                @empty
                    <p class="py-16 text-center text-sm text-slate-500 dark:text-slate-400">—</p>
                @endforelse
            </div>

            <div class="border-t border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:p-5">
                @if ($isClosed)
                    <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_inbox_ui.conversation_closed') }}</p>
                @elseif ($isAssignedElsewhere)
                    <p class="text-sm font-semibold text-amber-700 dark:text-amber-300">{{ __('app.whatsapp_inbox_ui.assigned_elsewhere') }}</p>
                @elseif (!$isAssignedToMe || $statusValue !== 'human_handoff')
                    <p class="text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_inbox_ui.claim_help') }}</p>
                @elseif (!$integration || !$integration->hasUsableCredentials())
                    <p class="text-sm leading-6 text-amber-700 dark:text-amber-300">{{ __('app.whatsapp_inbox_ui.integration_unavailable') }}</p>
                @elseif (!$windowOpen)
                    <p class="text-sm leading-6 text-amber-700 dark:text-amber-300">{{ __('app.whatsapp_inbox_ui.reply_window_expired') }}</p>
                @else
                    <p class="mb-3 text-xs leading-5 text-slate-500 dark:text-slate-400">
                        {{ __('app.whatsapp_inbox_ui.reply_help') }}
                        @if ($serviceWindowExpiresAt)
                            <span class="font-semibold text-emerald-700 dark:text-emerald-300">{{ __('app.whatsapp_inbox_ui.service_window_open', ['time' => $serviceWindowExpiresAt->setTimezone($tenant->profile?->timezone ?: config('app.timezone'))->format('Y-m-d H:i')]) }}</span>
                        @endif
                    </p>
                    <form method="POST" action="{{ route('business.whatsapp.inbox.reply', ['tenant' => $tenant->slug, 'conversation' => $conversation->getKey()]) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="client_message_id" value="{{ $replyIdempotencyKey }}">
                        <label class="sr-only" for="whatsapp-staff-reply">{{ __('app.whatsapp_inbox_ui.reply_placeholder') }}</label>
                        <textarea id="whatsapp-staff-reply" name="body" rows="3" maxlength="2000" required placeholder="{{ __('app.whatsapp_inbox_ui.reply_placeholder') }}"
                                  class="w-full resize-y rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm leading-6 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-emerald-950">{{ old('body') }}</textarea>
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <span class="text-[11px] text-slate-400">2000</span>
                            <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-emerald-700 px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 dark:bg-emerald-400 dark:text-slate-950 dark:hover:bg-emerald-300">
                                {{ __('app.whatsapp_inbox_ui.reply') }}
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </section>
    </div>
@endsection
