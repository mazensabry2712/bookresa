@extends('layouts.dashboard')

@section('title', __('app.support_ui.new_ticket').' — BookResa')
@section('heading', __('app.support_ui.new_ticket'))

@section('content')
    @php
        $priorityLabels = [
            'low' => __('app.support_ui.priority_low'),
            'normal' => __('app.support_ui.priority_normal'),
            'high' => __('app.support_ui.priority_high'),
            'urgent' => __('app.support_ui.priority_urgent'),
        ];
    @endphp

    <div class="mx-auto max-w-5xl space-y-6 sm:space-y-7">
        <section class="br-support-hero overflow-hidden rounded-3xl p-5 sm:p-7 lg:p-8">
            <div class="flex min-w-0 flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="br-support-hero__eyebrow inline-flex rounded-full px-3 py-1.5 text-xs font-extrabold">
                        {{ __('app.support_ui.title') }}
                    </p>
                    <h2 class="br-support-hero__title mt-3 text-2xl font-extrabold tracking-tight sm:text-3xl">
                        {{ __('app.support_ui.new_ticket') }}
                    </h2>
                    <p class="br-support-hero__description mt-2 max-w-2xl text-sm leading-7">
                        {{ __('app.support_ui.new_ticket_help') }}
                    </p>
                </div>

                <a href="{{ route('support.index', ['tenant' => $tenant->slug]) }}"
                   class="inline-flex min-h-11 w-full shrink-0 items-center justify-center gap-2 rounded-xl border border-slate-500/70 bg-white/10 px-4 py-2.5 text-sm font-extrabold text-white shadow-sm transition hover:bg-white/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 sm:w-auto">
                    <svg class="h-4 w-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7-7-7 7 7 7"/></svg>
                    {{ __('app.support_ui.back_to_tickets') }}
                </a>
            </div>
        </section>

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900/70 dark:bg-rose-950/30 dark:text-rose-200">
                <p class="font-extrabold">{{ __('app.support_ui.fix_form_errors') }}</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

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
                    <textarea id="support-message" name="message" required minlength="10" maxlength="10000" rows="7"
                              aria-describedby="support-message-help support-message-limit"
                              class="min-h-44 w-full resize-y rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm leading-6 text-slate-900 shadow-sm placeholder:text-slate-400 transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950"
                              placeholder="{{ __('app.support_ui.message_placeholder') }}">{{ old('message') }}</textarea>
                    <div class="mt-2 flex flex-col gap-1 text-xs leading-5 text-slate-500 sm:flex-row sm:items-start sm:justify-between">
                        <p id="support-message-help">{{ __('app.support_ui.message_help') }}</p>
                        <p id="support-message-limit">{{ __('app.support_ui.message_limit') }}</p>
                    </div>
                    @error('message') <p class="mt-1.5 text-sm font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex min-w-0 flex-col gap-3 border-t border-slate-100 pt-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between lg:col-span-3">
                    <p class="max-w-2xl text-xs leading-5 text-slate-500">{{ __('app.support_ui.private_help') }}</p>
                    <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row sm:items-center">
                        <a href="{{ route('support.index', ['tenant' => $tenant->slug]) }}"
                           class="inline-flex min-h-12 items-center justify-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-900">
                            {{ __('app.support_ui.back_to_tickets') }}
                        </a>
                        <button type="submit" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-brand-indigo px-6 py-3 text-sm font-extrabold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 focus-visible:ring-offset-2">
                            {{ __('app.support_ui.submit_ticket') }}
                        </button>
                    </div>
                </div>
            </form>
        </section>
    </div>
@endsection
