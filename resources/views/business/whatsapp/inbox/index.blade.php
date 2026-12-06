@extends('layouts.dashboard')

@section('title', __('app.whatsapp_inbox_ui.title').' — BookResa')
@section('heading', __('app.whatsapp_inbox_ui.title'))

@section('content')
    @php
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
        $tabs = [
            '' => __('app.whatsapp_inbox_ui.all'),
            'waiting' => __('app.whatsapp_inbox_ui.waiting'),
            'mine' => __('app.whatsapp_inbox_ui.mine'),
            'active' => __('app.whatsapp_inbox_ui.automated'),
            'closed' => __('app.whatsapp_inbox_ui.closed'),
        ];
    @endphp

    <div class="space-y-6 sm:space-y-7">
        <section class="relative isolate overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950 p-5 text-white shadow-xl sm:p-7 lg:p-8">
            <div class="absolute -end-10 -top-20 h-64 w-64 rounded-full bg-emerald-400/10 blur-3xl" aria-hidden="true"></div>
            <div class="relative flex flex-col gap-5 xl:flex-row xl:items-end xl:justify-between">
                <div class="max-w-3xl">
                    <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-bold text-emerald-100">
                        <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                        WhatsApp Business
                    </span>
                    <h2 class="mt-4 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('app.whatsapp_inbox_ui.heading') }}</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300 sm:text-base">{{ __('app.whatsapp_inbox_ui.description') }}</p>
                    <p class="mt-4 text-xs font-semibold text-slate-300">{{ $tenant->profile?->name[app()->getLocale()] ?? $tenant->slug }}</p>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:min-w-[390px]">
                    <div class="rounded-2xl border border-white/10 bg-white/10 p-4">
                        <p class="text-xs font-semibold text-slate-300">{{ __('app.whatsapp_inbox_ui.all') }}</p>
                        <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ (int) $counts->sum() }}</p>
                    </div>
                    <div class="rounded-2xl border border-amber-300/20 bg-amber-300/10 p-4">
                        <p class="text-xs font-semibold text-amber-100">{{ __('app.whatsapp_inbox_ui.waiting') }}</p>
                        <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ (int) $counts->get('human_handoff', 0) }}</p>
                    </div>
                    <div class="col-span-2 rounded-2xl border border-sky-300/20 bg-sky-300/10 p-4 sm:col-span-1">
                        <p class="text-xs font-semibold text-sky-100">{{ __('app.whatsapp_inbox_ui.automated') }}</p>
                        <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ (int) $counts->get('active', 0) }}</p>
                    </div>
                </div>
            </div>
        </section>

        @if (!$integration || !$integration->hasUsableCredentials())
            <div class="flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-100 sm:flex-row sm:items-center sm:justify-between">
                <p class="leading-6">{{ __('app.whatsapp_inbox_ui.connect_first') }}</p>
                @can('settings.manage')
                    <a href="{{ route('business.whatsapp.index', ['tenant' => $tenant->slug]) }}" class="inline-flex shrink-0 items-center justify-center rounded-xl bg-amber-900 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-amber-800 dark:bg-amber-200 dark:text-amber-950 dark:hover:bg-amber-100">
                        {{ __('app.whatsapp_ui.heading') }}
                    </a>
                @endcan
            </div>
        @endif

        <section class="br-panel min-w-0 overflow-hidden rounded-2xl">
            <div class="border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
                <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                    <div class="flex min-w-0 flex-wrap gap-2">
                        @foreach ($tabs as $value => $label)
                            <a href="{{ route('business.whatsapp.inbox.index', ['tenant' => $tenant->slug, 'status' => $value, 'q' => $search ?: null]) }}"
                               aria-current="{{ $status === $value ? 'page' : 'false' }}"
                               class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2.5 text-xs font-bold transition {{ $status === $value ? 'border-slate-900 bg-slate-900 text-white shadow-sm dark:border-white dark:bg-white dark:text-slate-950' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' }}">
                                {{ $label }}
                                @php
                                    $tabCount = match ($value) {
                                        'waiting' => $waitingCount,
                                        'mine' => $myCount,
                                        'active' => (int) $counts->get('active', 0),
                                        'closed' => (int) $counts->get('closed', 0),
                                        default => (int) $counts->sum(),
                                    };
                                @endphp
                                <span class="rounded-full bg-white/15 px-1.5 py-0.5 text-[10px] tabular-nums">{{ $tabCount }}</span>
                            </a>
                        @endforeach
                    </div>

                    <form method="GET" action="{{ route('business.whatsapp.inbox.index', ['tenant' => $tenant->slug]) }}" class="flex w-full min-w-0 flex-col gap-2 sm:flex-row xl:max-w-xl">
                        @if ($status !== '')
                            <input type="hidden" name="status" value="{{ $status }}">
                        @endif
                        <label class="sr-only" for="whatsapp-inbox-search">{{ __('app.whatsapp_inbox_ui.search') }}</label>
                        <input id="whatsapp-inbox-search" name="q" value="{{ $search }}" maxlength="120" placeholder="{{ __('app.whatsapp_inbox_ui.search') }}"
                               class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-emerald-950">
                        <button type="submit" class="inline-flex shrink-0 items-center justify-center rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-slate-700 dark:bg-emerald-400 dark:text-slate-950 dark:hover:bg-emerald-300">
                            {{ __('app.whatsapp_inbox_ui.search_button') }}
                        </button>
                        @if ($search !== '')
                            <a href="{{ route('business.whatsapp.inbox.index', ['tenant' => $tenant->slug, 'status' => $status ?: null]) }}" class="inline-flex shrink-0 items-center justify-center rounded-xl border border-slate-200 px-3 py-2.5 text-xs font-bold text-slate-500 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                                {{ __('app.whatsapp_inbox_ui.clear_filters') }}
                            </a>
                        @endif
                    </form>
                </div>
            </div>

            @if ($conversations->isEmpty())
                <div class="px-5 py-16 text-center sm:px-8">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300">
                        <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 11.5a7.5 7.5 0 0 1-11.2 6.5L4 19l1-4.3A7.5 7.5 0 1 1 20 11.5Z"/>
                            <path stroke-linecap="round" d="M9 9.5c.6 2 2 3.4 4 4"/>
                        </svg>
                    </div>
                    <h3 class="mt-4 text-base font-extrabold text-slate-900 dark:text-white">{{ __('app.whatsapp_inbox_ui.no_conversations') }}</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_inbox_ui.no_conversations_help') }}</p>
                </div>
            @else
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($conversations as $conversation)
                        @php
                            $conversationStatus = $conversation->status->value;
                            $lastMessage = $conversation->latestMessage;
                        @endphp
                        <a href="{{ route('business.whatsapp.inbox.show', ['tenant' => $tenant->slug, 'conversation' => $conversation->getKey()]) }}"
                           class="group flex min-w-0 flex-col gap-3 p-4 transition hover:bg-slate-50/80 dark:hover:bg-slate-900/70 sm:flex-row sm:items-center sm:gap-4 sm:px-5">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-sm font-extrabold text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 11.5a7.5 7.5 0 0 1-11.2 6.5L4 19l1-4.3A7.5 7.5 0 1 1 20 11.5Z"/>
                                    <path stroke-linecap="round" d="M9 9.5c.6 2 2 3.4 4 4"/>
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex min-w-0 flex-col gap-1.5 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2">
                                    <p class="truncate text-sm font-extrabold text-slate-900 dark:text-white" dir="ltr">+{{ $conversation->external_contact_id }}</p>
                                    <span class="inline-flex w-fit items-center rounded-full border px-2.5 py-1 text-[10px] font-bold {{ $statusClasses[$conversationStatus] ?? $statusClasses['active'] }}">
                                        {{ $statusLabels[$conversationStatus] ?? $statusLabels['active'] }}
                                    </span>
                                    @if ($conversation->assignedUser)
                                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_inbox_ui.assigned_to') }}: {{ $conversation->assignedUser->name }}</span>
                                    @endif
                                </div>
                                <p class="mt-1.5 line-clamp-2 break-words text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $lastMessage?->body ?? '—' }}</p>
                            </div>
                            <div class="flex shrink-0 items-center justify-between gap-3 sm:flex-col sm:items-end sm:justify-center">
                                <span class="text-[11px] text-slate-400">{{ $conversation->last_message_at?->setTimezone($tenant->profile?->timezone ?: config('app.timezone'))->diffForHumans() ?? $conversation->created_at->diffForHumans() }}</span>
                                <span class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 transition group-hover:gap-2 dark:text-emerald-300">
                                    {{ __('app.whatsapp_inbox_ui.open_conversation') }}
                                    <span aria-hidden="true">←</span>
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>

                @if ($conversations->hasPages())
                    <div class="border-t border-slate-200 p-4 dark:border-slate-800 sm:p-5">
                        {{ $conversations->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
@endsection
