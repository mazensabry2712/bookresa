@extends('layouts.dashboard')

@section('title', __('app.support_ui.title').' — BookResa')
@section('heading', __('app.support_ui.title'))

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

        <section class="br-support-hero relative isolate overflow-hidden rounded-[1.75rem] p-5 shadow-xl sm:p-7 lg:p-8">
            <div class="relative flex min-w-0 flex-col gap-6 xl:flex-row xl:items-end xl:justify-between">
                <div class="min-w-0 max-w-3xl">
                    <div class="br-support-hero__eyebrow inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-bold">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" aria-hidden="true"></span>
                        <span>{{ $tenant->slug }}</span>
                    </div>
                    <h2 class="br-support-hero__title mt-4 break-words text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('app.support_ui.title') }}</h2>
                    <p class="br-support-hero__description mt-2 max-w-2xl text-sm leading-6">{{ __('app.support_ui.page_help') }}</p>
                    @can('support.create')
                        <a href="#support-ticket-form" class="mt-5 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-indigo-500 px-4 py-2.5 text-sm font-extrabold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 focus-visible:ring-offset-2 focus-visible:ring-offset-slate-900">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                            {{ __('app.support_ui.open_ticket') }}
                        </a>
                    @endcan
                </div>
                <div class="br-support-hero__summary grid min-w-0 grid-cols-2 gap-3 rounded-2xl p-4 sm:min-w-[19rem] sm:p-5">
                    <div class="br-support-hero__summary-cell rounded-xl px-3 py-3">
                        <p class="text-xs font-semibold">{{ __('app.support_ui.status_open') }}</p>
                        <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ number_format($ticketCounts->get('open', 0)) }}</p>
                    </div>
                    <div class="br-support-hero__summary-cell rounded-xl px-3 py-3">
                        <p class="text-xs font-semibold">{{ __('app.support_ui.status_in_progress') }}</p>
                        <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ number_format($ticketCounts->get('in_progress', 0)) }}</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="{{ __('app.support_ui.title') }}">
            <article class="br-support-stat">
                <div class="min-w-0">
                    <p class="br-support-stat__label">{{ __('app.support_ui.total_tickets') }}</p>
                    <p class="br-support-stat__value">{{ number_format($totalTickets) }}</p>
                </div>
                <span class="br-support-stat__icon bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M7 4.5h10A2.5 2.5 0 0 1 19.5 7v13l-3.5-2-4 2-4-2-3.5 2V7A2.5 2.5 0 0 1 7 4.5Z"/><path stroke-linecap="round" d="M8 9h8M8 12.5h5"/></svg>
                </span>
            </article>
            <article class="br-support-stat">
                <div class="min-w-0">
                    <p class="br-support-stat__label">{{ __('app.support_ui.status_open') }}</p>
                    <p class="br-support-stat__value">{{ number_format($ticketCounts->get('open', 0)) }}</p>
                </div>
                <span class="br-support-stat__icon bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                </span>
            </article>
            <article class="br-support-stat">
                <div class="min-w-0">
                    <p class="br-support-stat__label">{{ __('app.support_ui.status_in_progress') }}</p>
                    <p class="br-support-stat__value">{{ number_format($ticketCounts->get('in_progress', 0)) }}</p>
                </div>
                <span class="br-support-stat__icon bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 12a8 8 0 1 0 2.35-5.65L4 8.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M4 4.5v4h4M12 8v4l2.5 1.5"/></svg>
                </span>
            </article>
            <article class="br-support-stat">
                <div class="min-w-0">
                    <p class="br-support-stat__label">{{ __('app.support_ui.status_resolved_closed') }}</p>
                    <p class="br-support-stat__value">{{ number_format($ticketCounts->get('resolved', 0) + $ticketCounts->get('closed', 0)) }}</p>
                </div>
                <span class="br-support-stat__icon bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="m8 12 2.5 2.5L16.5 9"/></svg>
                </span>
            </article>
        </section>

        @can('support.create')
            <section id="support-ticket-form" class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-6">
                    <div class="flex items-start gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300" aria-hidden="true">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                        </span>
                        <div class="min-w-0">
                            <h3 class="text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.support_ui.new_ticket') }}</h3>
                            <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.support_ui.new_ticket_help') }}</p>
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('support.store', ['tenant' => $tenant->slug]) }}" class="grid min-w-0 gap-5 p-4 sm:p-6 lg:grid-cols-3">
                    @csrf
                    <div class="min-w-0 lg:col-span-2">
                        <label for="support-subject" class="mb-1.5 block text-sm font-bold text-slate-700 dark:text-slate-200">{{ __('app.support_ui.subject') }}</label>
                        <input id="support-subject" name="subject" type="text" required minlength="5" maxlength="180" value="{{ old('subject') }}" autocomplete="off"
                               aria-describedby="support-subject-help"
                               class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 shadow-sm placeholder:text-slate-400 transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950"
                               placeholder="{{ __('app.support_ui.subject_placeholder') }}">
                        <p id="support-subject-help" class="mt-1.5 text-xs leading-5 text-slate-500">{{ __('app.support_ui.subject_help') }}</p>
                        @error('subject') <p class="mt-1.5 text-sm font-semibold text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="min-w-0">
                        <label for="support-priority" class="mb-1.5 block text-sm font-bold text-slate-700 dark:text-slate-200">{{ __('app.support_ui.priority') }}</label>
                        <select id="support-priority" name="priority" required
                                class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950">
                            <option value="normal" @selected(old('priority', 'normal') === 'normal')>{{ $priorityLabels['normal'] }}</option>
                            <option value="low" @selected(old('priority') === 'low')>{{ $priorityLabels['low'] }}</option>
                            <option value="high" @selected(old('priority') === 'high')>{{ $priorityLabels['high'] }}</option>
                            <option value="urgent" @selected(old('priority') === 'urgent')>{{ $priorityLabels['urgent'] }}</option>
                        </select>
                        <p class="mt-1.5 text-xs leading-5 text-slate-500">{{ __('app.support_ui.priority_help') }}</p>
                        @error('priority') <p class="mt-1.5 text-sm font-semibold text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="min-w-0 lg:col-span-3">
                        <label for="support-message" class="mb-1.5 block text-sm font-bold text-slate-700 dark:text-slate-200">{{ __('app.support_ui.message') }}</label>
                        <textarea id="support-message" name="message" required minlength="10" maxlength="10000" rows="5"
                                  aria-describedby="support-message-help support-message-limit"
                                  class="min-h-36 w-full resize-y rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm leading-6 text-slate-900 shadow-sm placeholder:text-slate-400 transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950"
                                  placeholder="{{ __('app.support_ui.message_placeholder') }}">{{ old('message') }}</textarea>
                        <div class="mt-2 flex flex-col gap-1 text-xs leading-5 text-slate-500 sm:flex-row sm:items-start sm:justify-between">
                            <p id="support-message-help">{{ __('app.support_ui.message_help') }}</p>
                            <p id="support-message-limit">{{ __('app.support_ui.message_limit') }}</p>
                        </div>
                        @error('message') <p class="mt-1.5 text-sm font-semibold text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex min-w-0 flex-col gap-3 border-t border-slate-100 pt-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between lg:col-span-3">
                        <p class="max-w-2xl text-xs leading-5 text-slate-500">{{ __('app.support_ui.private_help') }}</p>
                        <button type="submit" class="inline-flex min-h-12 w-full shrink-0 items-center justify-center rounded-xl bg-brand-indigo px-6 py-3 text-sm font-extrabold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 focus-visible:ring-offset-2 sm:w-auto">
                            {{ __('app.support_ui.submit_ticket') }}
                        </button>
                    </div>
                </form>
            </section>
        @endcan

        <section class="br-panel min-w-0 overflow-hidden" aria-labelledby="support-tickets-heading">
            <div class="border-b border-slate-200 p-4 dark:border-slate-800 sm:p-6">
                <div class="flex min-w-0 flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div class="min-w-0">
                        <h3 id="support-tickets-heading" class="text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.support_ui.your_tickets') }}</h3>
                        <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.support_ui.your_tickets_help') }}</p>
                    </div>
                    <span class="inline-flex w-fit shrink-0 items-center rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold tabular-nums text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                        {{ __('app.support_ui.results_count', ['count' => number_format($tickets->total())]) }}
                    </span>
                </div>

                <form method="GET" action="{{ route('support.index', ['tenant' => $tenant->slug]) }}" class="mt-5 grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="block min-w-0 xl:col-span-2">
                        <span class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-200">{{ __('app.support_ui.search') }}</span>
                        <input type="search" name="q" value="{{ $search }}" maxlength="120"
                               placeholder="{{ __('app.support_ui.search_placeholder') }}"
                               class="min-h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 shadow-sm placeholder:text-slate-400 transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950">
                    </label>
                    <label class="block min-w-0">
                        <span class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-200">{{ __('app.support_ui.status') }}</span>
                        <select name="status" class="min-h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950">
                            <option value="">{{ __('app.support_ui.all_statuses') }}</option>
                            @foreach ($statuses as $ticketStatus)
                                <option value="{{ $ticketStatus->value }}" @selected($status === $ticketStatus->value)>{{ $statusLabels[$ticketStatus->value] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block min-w-0">
                        <span class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-200">{{ __('app.support_ui.priority') }}</span>
                        <select name="priority" class="min-h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950">
                            <option value="">{{ __('app.support_ui.all_priorities') }}</option>
                            @foreach ($priorities as $ticketPriority)
                                <option value="{{ $ticketPriority->value }}" @selected($priority === $ticketPriority->value)>{{ $priorityLabels[$ticketPriority->value] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="flex min-w-0 flex-wrap items-center gap-2 sm:col-span-2 xl:col-span-4">
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-navy px-5 py-2.5 text-sm font-extrabold text-white shadow-sm transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2">{{ __('app.support_ui.apply_filters') }}</button>
                        <a href="{{ route('support.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('app.support_ui.clear_filters') }}</a>
                    </div>
                </form>
            </div>

            <div class="hidden overflow-x-auto md:block">
                <table class="w-full min-w-[780px] text-start text-sm" aria-label="{{ __('app.support_ui.your_tickets') }}">
                    <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-950/60">
                        <tr class="text-start text-xs font-extrabold uppercase tracking-wide text-slate-500">
                            <th scope="col" class="px-5 py-3">#</th>
                            <th scope="col" class="px-5 py-3">{{ __('app.support_ui.subject') }}</th>
                            <th scope="col" class="px-5 py-3">{{ __('app.support_ui.status') }}</th>
                            <th scope="col" class="px-5 py-3">{{ __('app.support_ui.priority') }}</th>
                            <th scope="col" class="px-5 py-3">{{ __('app.support_ui.messages') }}</th>
                            <th scope="col" class="px-5 py-3">{{ __('app.support_ui.last_activity') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($tickets as $ticket)
                            <tr class="transition hover:bg-slate-50/80 dark:hover:bg-slate-950/40">
                                <td class="whitespace-nowrap px-5 py-4 align-top text-xs font-mono text-slate-500">#{{ $ticket->id }}</td>
                                <td class="min-w-64 px-5 py-4">
                                    <a class="font-bold text-brand-indigo hover:underline focus-visible:rounded-sm" href="{{ route('support.show', ['tenant' => $tenant->slug, 'ticket' => $ticket->getKey()]) }}">{{ $ticket->subject }}</a>
                                    <p class="mt-1.5 max-w-xl break-words text-xs leading-5 text-slate-500">{{ \Illuminate\Support\Str::limit(strip_tags($ticket->message), 112) }}</p>
                                    <p class="mt-2 text-[11px] text-slate-400">{{ __('app.support_ui.created') }}: {{ $ticket->created_at?->copy()->timezone($timezone)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 align-top">
                                    <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-extrabold {{ $statusClasses[$ticket->status->value] ?? $statusClasses['open'] }}">{{ $statusLabels[$ticket->status->value] ?? $ticket->status->value }}</span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 align-top text-sm font-bold {{ $priorityClasses[$ticket->priority->value] ?? $priorityClasses['normal'] }}">{{ $priorityLabels[$ticket->priority->value] ?? $ticket->priority->value }}</td>
                                <td class="whitespace-nowrap px-5 py-4 align-top text-sm font-semibold tabular-nums text-slate-600 dark:text-slate-300">{{ number_format($ticket->messages_count) }}</td>
                                <td class="whitespace-nowrap px-5 py-4 align-top text-xs text-slate-500">
                                    <time datetime="{{ $ticket->last_replied_at?->toIso8601String() }}">{{ $ticket->last_replied_at?->copy()->timezone($timezone)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</time>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-14 text-center">
                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M7 4.5h10A2.5 2.5 0 0 1 19.5 7v13l-3.5-2-4 2-4-2-3.5 2V7A2.5 2.5 0 0 1 7 4.5Z"/><path stroke-linecap="round" d="M8 9h8M8 12.5h5"/></svg>
                                    </div>
                                    <p class="mt-3 font-extrabold text-slate-950 dark:text-white">{{ $hasFilters ? __('app.support_ui.no_filtered_tickets') : __('app.support_ui.no_tickets') }}</p>
                                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ $hasFilters ? __('app.support_ui.no_filtered_tickets_help') : __('app.support_ui.no_tickets_help') }}</p>
                                    @if ($hasFilters)
                                        <a href="{{ route('support.index', ['tenant' => $tenant->slug]) }}" class="mt-3 inline-flex text-sm font-bold text-brand-indigo hover:underline">{{ __('app.support_ui.clear_filters') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="divide-y divide-slate-100 dark:divide-slate-800 md:hidden">
                @forelse ($tickets as $ticket)
                    <article class="br-support-ticket-card p-4 sm:p-5">
                        <div class="flex min-w-0 items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-mono text-xs font-semibold text-slate-400">#{{ $ticket->id }}</p>
                                <a class="mt-1 inline-block break-words text-base font-extrabold text-brand-indigo hover:underline" href="{{ route('support.show', ['tenant' => $tenant->slug, 'ticket' => $ticket->getKey()]) }}">{{ $ticket->subject }}</a>
                            </div>
                            <span class="inline-flex max-w-[45%] shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-extrabold {{ $statusClasses[$ticket->status->value] ?? $statusClasses['open'] }}">{{ $statusLabels[$ticket->status->value] ?? $ticket->status->value }}</span>
                        </div>
                        <p class="mt-2 break-words text-sm leading-6 text-slate-500">{{ \Illuminate\Support\Str::limit(strip_tags($ticket->message), 112) }}</p>
                        <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-slate-100 pt-3 text-xs dark:border-slate-800">
                            <span class="font-bold {{ $priorityClasses[$ticket->priority->value] ?? $priorityClasses['normal'] }}">{{ $priorityLabels[$ticket->priority->value] ?? $ticket->priority->value }}</span>
                            <span class="text-slate-500">{{ __('app.support_ui.messages') }}: {{ number_format($ticket->messages_count) }}</span>
                            <time class="text-slate-400" datetime="{{ $ticket->last_replied_at?->toIso8601String() }}">{{ $ticket->last_replied_at?->copy()->timezone($timezone)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—' }}</time>
                        </div>
                    </article>
                @empty
                    <div class="px-5 py-12 text-center">
                        <p class="font-extrabold text-slate-950 dark:text-white">{{ $hasFilters ? __('app.support_ui.no_filtered_tickets') : __('app.support_ui.no_tickets') }}</p>
                        <p class="mt-1 text-sm leading-6 text-slate-500">{{ $hasFilters ? __('app.support_ui.no_filtered_tickets_help') : __('app.support_ui.no_tickets_help') }}</p>
                        @if ($hasFilters)
                            <a href="{{ route('support.index', ['tenant' => $tenant->slug]) }}" class="mt-3 inline-flex text-sm font-bold text-brand-indigo hover:underline">{{ __('app.support_ui.clear_filters') }}</a>
                        @endif
                    </div>
                @endforelse
            </div>

            @if ($tickets->hasPages())
                <div class="border-t border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-6">
                    {{ $tickets->links() }}
                </div>
            @endif
        </section>
    </div>
@endsection
