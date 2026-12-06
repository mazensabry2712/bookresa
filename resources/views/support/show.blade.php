@extends('layouts.dashboard')

@section('title', $ticket->subject.' — '.__('app.support_ui.title'))
@section('heading', $ticket->subject)

@section('content')
    @php
        $statusClasses = [
            'open' => 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900/70 dark:bg-sky-950/30 dark:text-sky-200',
            'in_progress' => 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900/70 dark:bg-indigo-950/30 dark:text-indigo-200',
            'resolved' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-200',
            'closed' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        ];
        $priorityClasses = [
            'low' => 'text-slate-500 dark:text-slate-400',
            'normal' => 'text-slate-600 dark:text-slate-300',
            'high' => 'text-amber-700 dark:text-amber-300',
            'urgent' => 'text-rose-700 dark:text-rose-300',
        ];
        $statusLabels = [
            'open' => __('app.support_ui.status_open'),
            'in_progress' => __('app.support_ui.status_in_progress'),
            'resolved' => __('app.support_ui.status_resolved'),
            'closed' => __('app.support_ui.status_closed'),
        ];
        $priorityLabels = [
            'low' => __('app.support_ui.priority_low'),
            'normal' => __('app.support_ui.priority_normal'),
            'high' => __('app.support_ui.priority_high'),
            'urgent' => __('app.support_ui.priority_urgent'),
        ];
    @endphp

    <div class="space-y-6 sm:space-y-7">
        @if (session('status'))
            <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-200">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900/70 dark:bg-rose-950/30 dark:text-rose-200">
                <p class="font-bold">{{ __('app.support_ui.fix_form_errors') }}</p>
                <ul class="mt-2 list-disc space-y-1 ps-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="br-support-ticket-hero relative overflow-hidden rounded-[1.75rem] p-5 shadow-xl sm:p-7">
            <div class="relative flex min-w-0 flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                <div class="min-w-0">
                    <a href="{{ route('support.index', ['tenant' => $tenant->slug]) }}" class="br-support-ticket-hero__back inline-flex min-h-9 items-center gap-2 rounded-lg px-2 text-sm font-bold transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300">
                        <span aria-hidden="true">←</span>
                        {{ __('app.support_ui.back_to_tickets') }}
                    </a>
                    <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-xs">
                        <span class="br-support-ticket-hero__eyebrow rounded-full px-3 py-1.5 font-bold tabular-nums">{{ __('app.support_ui.ticket_number', ['id' => $ticket->getKey()]) }}</span>
                        <span class="br-support-ticket-hero__meta">{{ __('app.support_ui.created') }}: {{ $ticket->created_at?->copy()->timezone($timezone)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</span>
                    </div>
                    <h2 class="br-support-ticket-hero__title mt-3 max-w-4xl break-words text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $ticket->subject }}</h2>
                    <p class="br-support-ticket-hero__description mt-2 text-sm leading-6">{{ __('app.support_ui.conversation_help') }}</p>
                </div>
                <div class="flex min-w-0 flex-wrap gap-2 xl:max-w-xs xl:justify-end">
                    <span class="inline-flex items-center rounded-full border px-3 py-1.5 text-xs font-extrabold {{ $statusClasses[$ticket->status->value] ?? $statusClasses['open'] }}">{{ $statusLabels[$ticket->status->value] ?? $ticket->status->value }}</span>
                    <span class="br-support-ticket-hero__priority inline-flex items-center rounded-full px-3 py-1.5 text-xs font-extrabold {{ $priorityClasses[$ticket->priority->value] ?? $priorityClasses['normal'] }}">{{ $priorityLabels[$ticket->priority->value] ?? $ticket->priority->value }}</span>
                </div>
            </div>
        </section>

        <section class="br-panel min-w-0 overflow-hidden" aria-labelledby="support-conversation-heading">
            <div class="border-b border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-6">
                <h3 id="support-conversation-heading" class="text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.support_ui.conversation') }}</h3>
                <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.support_ui.conversation_help') }}</p>
            </div>
            <div class="br-support-thread space-y-4 p-4 sm:p-6">
                @forelse ($ticket->messages as $message)
                    @php
                        $isTenantMessage = $message->author_kind === 'tenant';
                        $messageAuthor = $isTenantMessage
                            ? ($message->author?->name ?? __('app.support_ui.workspace_member'))
                            : __('app.support_ui.bookresa_support');
                        $messageInitial = str($messageAuthor)->trim()->substr(0, 1)->upper();
                    @endphp
                    <article class="br-support-message {{ $isTenantMessage ? 'br-support-message--workspace' : 'br-support-message--support' }}">
                        <div class="br-support-message__avatar {{ $isTenantMessage ? 'br-support-message__avatar--workspace' : 'br-support-message__avatar--support' }}" aria-hidden="true">{{ $messageInitial }}</div>
                        <div class="min-w-0 flex-1">
                            <div class="flex min-w-0 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <p class="break-words text-sm font-extrabold text-slate-900 dark:text-white">{{ $messageAuthor }}</p>
                                    <p class="mt-0.5 text-xs font-medium text-slate-500">{{ $isTenantMessage ? __('app.support_ui.you_sent') : __('app.support_ui.support_replied') }}</p>
                                </div>
                                <time class="shrink-0 text-xs font-medium text-slate-500" datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->copy()->timezone($timezone)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</time>
                            </div>
                            <p dir="auto" class="mt-3 whitespace-pre-line break-words text-sm leading-7 text-slate-700 dark:text-slate-200">{{ $message->message }}</p>
                        </div>
                    </article>
                @empty
                    <p class="rounded-2xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500 dark:bg-slate-950">{{ __('app.support_ui.no_messages') }}</p>
                @endforelse
            </div>
        </section>

        @if ($ticket->status === \App\Domain\Support\Enums\SupportTicketStatus::Closed)
            <section class="br-support-closed rounded-2xl p-5 sm:p-6" role="status">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="3"/><path stroke-linecap="round" d="M9 9l6 6m0-6-6 6"/></svg>
                    </span>
                    <div>
                        <p class="font-extrabold text-slate-900 dark:text-white">{{ __('app.support_ui.ticket_closed') }}</p>
                        <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('app.support_ui.closed_reply_help') }}</p>
                    </div>
                </div>
            </section>
        @elseif (auth()->user()?->can('support.reply'))
            <section class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-6">
                    <h3 class="text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.support_ui.reply') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.support_ui.reply_help') }}</p>
                </div>
                <form method="POST" action="{{ route('support.reply', ['tenant' => $tenant->slug, 'ticket' => $ticket->getKey()]) }}" class="space-y-4 p-4 sm:p-6">
                    @csrf
                    <label for="support-reply" class="sr-only">{{ __('app.support_ui.message') }}</label>
                    <textarea id="support-reply" name="message" rows="5" required minlength="2" maxlength="10000"
                              aria-describedby="support-reply-help"
                              class="min-h-32 w-full resize-y rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm leading-7 text-slate-900 shadow-sm placeholder:text-slate-400 transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950"
                              placeholder="{{ __('app.support_ui.reply_placeholder') }}">{{ old('message') }}</textarea>
                    @error('message') <p class="text-sm font-semibold text-rose-600">{{ $message }}</p> @enderror
                    <div class="flex min-w-0 flex-col gap-3 border-t border-slate-100 pt-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                        <p id="support-reply-help" class="text-xs leading-5 text-slate-500">{{ __('app.support_ui.reply_reopens_help') }}</p>
                        <button type="submit" class="inline-flex min-h-12 w-full shrink-0 items-center justify-center rounded-xl bg-brand-indigo px-6 py-3 text-sm font-extrabold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 focus-visible:ring-offset-2 sm:w-auto">{{ __('app.support_ui.send_reply') }}</button>
                    </div>
                </form>
            </section>
        @endif
    </div>
@endsection
