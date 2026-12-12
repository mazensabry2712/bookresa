@extends('layouts.dashboard')

@section('title', __('app.notification_ui.notifications').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.notification_ui.notifications'))

@section('content')
    @php
        $isDemoViewer = auth()->user()?->hasRole('demo_viewer') ?? false;

        $localized = static function (mixed $values): string {
            if (is_string($values)) {
                return trim($values) !== '' ? $values : '—';
            }

            if (! is_array($values)) {
                return '—';
            }

            return (string) (
                data_get($values, app()->getLocale())
                ?? data_get($values, 'en')
                ?? data_get($values, 'ar')
                ?? '—'
            );
        };

        $typeLabels = [
            'booking_created' => __('app.notification_ui.booking'),
            'booking_confirmed' => __('app.notification_ui.booking'),
            'booking_cancelled' => __('app.notification_ui.booking'),
            'booking_rescheduled' => __('app.notification_ui.booking'),
            'booking_reminder' => __('app.notification_ui.booking'),
            'business_booking_created' => __('app.notification_ui.booking'),
            'business_booking_cancelled' => __('app.notification_ui.booking'),
            'payment_paid' => __('app.notification_ui.payment'),
            'payment_failed' => __('app.notification_ui.payment'),
            'business_payment_paid' => __('app.notification_ui.payment'),
            'subscription_expiring' => __('app.notification_ui.subscription'),
            'usage_warning' => __('app.notification_ui.usage'),
            'platform_broadcast' => __('app.notification_ui.broadcast'),
            'support_reply' => __('app.notification_ui.support'),
            'whatsapp_handoff' => __('app.whatsapp_ui.title'),
            'inventory_low_stock' => __('app.inventory_ui.title'),
        ];

        $categoryFor = static function (string $type): string {
            if (str_starts_with($type, 'booking_') || str_starts_with($type, 'business_booking_')) {
                return 'booking';
            }

            if (str_contains($type, 'payment')) {
                return 'payment';
            }

            if (str_contains($type, 'subscription')) {
                return 'subscription';
            }

            if (str_contains($type, 'usage')) {
                return 'usage';
            }

            if ($type === 'platform_broadcast') {
                return 'broadcast';
            }

            if ($type === 'support_reply') {
                return 'support';
            }

            if ($type === 'whatsapp_handoff') {
                return 'whatsapp';
            }

            if (str_starts_with($type, 'inventory_')) {
                return 'inventory';
            }

            return 'other';
        };

        $categoryClasses = [
            'booking' => 'bg-indigo-50 text-indigo-700 ring-indigo-100 dark:bg-indigo-950/40 dark:text-indigo-300 dark:ring-indigo-900/60',
            'payment' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/35 dark:text-emerald-300 dark:ring-emerald-900/60',
            'subscription' => 'bg-amber-50 text-amber-800 ring-amber-100 dark:bg-amber-950/35 dark:text-amber-200 dark:ring-amber-900/60',
            'usage' => 'bg-amber-50 text-amber-800 ring-amber-100 dark:bg-amber-950/35 dark:text-amber-200 dark:ring-amber-900/60',
            'broadcast' => 'bg-sky-50 text-sky-700 ring-sky-100 dark:bg-sky-950/35 dark:text-sky-300 dark:ring-sky-900/60',
            'support' => 'bg-violet-50 text-violet-700 ring-violet-100 dark:bg-violet-950/35 dark:text-violet-300 dark:ring-violet-900/60',
            'whatsapp' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/35 dark:text-emerald-300 dark:ring-emerald-900/60',
            'inventory' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/35 dark:text-amber-300 dark:ring-amber-900/60',
            'other' => 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700',
        ];

        $tabs = [
            ['key' => 'all', 'label' => __('app.notification_ui.all_filter'), 'count' => $totalCount],
            ['key' => 'unread', 'label' => __('app.notification_ui.unread_filter'), 'count' => $unreadCount],
            ['key' => 'read', 'label' => __('app.notification_ui.read_filter'), 'count' => $readCount],
        ];
    @endphp

    <div class="space-y-6 sm:space-y-7">
        <section class="relative isolate overflow-hidden rounded-[1.5rem] bg-gradient-to-br from-[#17243D] via-[#24365B] to-[#4F46E5] px-5 py-6 text-white shadow-[0_18px_48px_rgba(30,42,68,0.18)] sm:rounded-[1.75rem] sm:px-8 sm:py-8">
            <div class="pointer-events-none absolute -end-12 -top-20 h-64 w-64 rounded-full border-[36px] border-white/5"></div>
            <div class="pointer-events-none absolute -bottom-28 start-1/3 h-72 w-72 rounded-full bg-indigo-300/10 blur-3xl"></div>

            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div class="max-w-2xl">
                    <div class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-[11px] font-extrabold uppercase tracking-[0.16em] text-indigo-100">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-300 shadow-[0_0_0_4px_rgba(110,231,183,0.12)]"></span>
                        {{ __('app.notification_ui.activity_eyebrow') }}
                    </div>
                    <h2 class="mt-4 text-2xl font-extrabold leading-tight tracking-tight text-white sm:text-3xl lg:text-[2.15rem]">
                        {{ __('app.notification_ui.activity_title') }}
                    </h2>
                    <p class="mt-3 max-w-xl text-sm leading-6 text-indigo-100/85 sm:text-[0.9375rem]">
                        {{ __('app.notification_ui.page_help') }}
                    </p>
                    <p class="mt-4 inline-flex items-center gap-2 text-xs font-semibold text-white/70">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 19 6v5.2c0 4.4-2.9 7.5-7 9.3-4.1-1.8-7-4.9-7-9.3V6l7-2.5Z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/>
                        </svg>
                        {{ __('app.notification_ui.workspace_activity_note') }}
                    </p>
                </div>

                <div class="flex w-full flex-col gap-3 sm:flex-row sm:items-center lg:w-auto lg:flex-col lg:items-end">
                    <div class="flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 px-4 py-3 backdrop-blur-sm">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/10 text-white">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
                            </svg>
                        </span>
                        <span class="min-w-0">
                            <span class="block text-xs font-semibold text-indigo-100">{{ __('app.notification_ui.unread_filter') }}</span>
                            <span class="mt-0.5 block text-xl font-extrabold tabular-nums text-white">{{ number_format($unreadCount) }}</span>
                        </span>
                    </div>

                    @if ($unreadCount > 0 && ! $isDemoViewer)
                        @can('notifications.view')
                            <form method="POST" action="{{ route('notifications.read-all', ['tenant' => $tenant->slug]) }}" class="w-full sm:w-auto lg:w-full">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-extrabold text-[#1E2A44] shadow-lg shadow-slate-950/10 transition hover:-translate-y-0.5 hover:bg-indigo-50 focus-visible:outline-white sm:w-auto lg:w-full">
                                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/>
                                    </svg>
                                    {{ __('app.notification_ui.mark_all_read') }}
                                </button>
                            </form>
                        @endcan
                    @endif
                </div>
            </div>
        </section>

        @if (session('status'))
            <div role="status" class="flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-200">
                <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/>
                </svg>
                {{ session('status') }}
            </div>
        @endif

        <section class="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 sm:grid-cols-3 sm:gap-4" aria-label="{{ __('app.notification_ui.activity_overview') }}">
            <article class="br-panel flex items-center gap-3 p-4 sm:p-5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/45 dark:text-indigo-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
                    </svg>
                </span>
                <span class="min-w-0">
                    <span class="block text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.notification_ui.total') }}</span>
                    <span class="mt-1 block text-2xl font-extrabold tabular-nums tracking-tight text-slate-950 dark:text-white">{{ number_format($totalCount) }}</span>
                </span>
            </article>
            <article class="br-panel flex items-center gap-3 p-4 sm:p-5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-amber-700 dark:bg-amber-950/35 dark:text-amber-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="8.5"/>
                        <path stroke-linecap="round" d="M12 7v5l3 2"/>
                    </svg>
                </span>
                <span class="min-w-0">
                    <span class="block text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.notification_ui.unread_filter') }}</span>
                    <span class="mt-1 block text-2xl font-extrabold tabular-nums tracking-tight text-slate-950 dark:text-white">{{ number_format($unreadCount) }}</span>
                </span>
            </article>
            <article class="br-panel flex items-center gap-3 p-4 sm:p-5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/35 dark:text-emerald-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/>
                        <circle cx="12" cy="12" r="9"/>
                    </svg>
                </span>
                <span class="min-w-0">
                    <span class="block text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.notification_ui.read_filter') }}</span>
                    <span class="mt-1 block text-2xl font-extrabold tabular-nums tracking-tight text-slate-950 dark:text-white">{{ number_format($readCount) }}</span>
                </span>
            </article>
        </section>

        <section class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h3 class="text-lg font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-xl">{{ __('app.notification_ui.notification_list') }}</h3>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('app.notification_ui.latest_first') }}</p>
                </div>
                <nav class="-mx-1 flex max-w-full items-center gap-2 overflow-x-auto px-1 pb-1" aria-label="{{ __('app.notification_ui.notification_filters') }}">
                    @foreach ($tabs as $tab)
                        <a href="{{ route('notifications.index', ['tenant' => $tenant->slug, 'filter' => $tab['key']]) }}"
                           @if ($filter === $tab['key']) aria-current="page" @endif
                           class="inline-flex min-h-10 shrink-0 items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-bold transition {{ $filter === $tab['key'] ? 'border-[#1E2A44] bg-[#1E2A44] text-white shadow-sm dark:border-indigo-400 dark:bg-indigo-500 dark:text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' }}">
                            {{ $tab['label'] }}
                            <span class="rounded-lg px-1.5 py-0.5 text-[11px] font-extrabold tabular-nums {{ $filter === $tab['key'] ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300' }}">{{ number_format($tab['count']) }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>

            <div class="br-panel overflow-hidden">
                @forelse ($notifications as $notification)
                    @php
                        $data = $notification->data;
                        $type = (string) data_get($data, 'type', '');
                        $categoryKey = $categoryFor($type);
                        $category = $typeLabels[$type] ?? __('app.notification_ui.other');
                        $categoryClass = $categoryClasses[$categoryKey] ?? $categoryClasses['other'];
                        $isUnread = $notification->read_at === null;
                        $title = $localized(data_get($data, 'title'));
                        $message = $localized(data_get($data, 'message'));
                        $reference = data_get($data, 'booking_reference');
                        $amountMinor = data_get($data, 'amount_minor');
                        $currency = data_get($data, 'currency');
                        $stage = data_get($data, 'stage');
                    @endphp

                    <article class="relative flex gap-3 border-b border-slate-100 px-4 py-5 transition last:border-b-0 hover:bg-slate-50/70 dark:border-slate-800 dark:hover:bg-slate-800/35 sm:gap-4 sm:px-6 sm:py-6 {{ $isUnread ? 'border-s-4 border-s-indigo-500 bg-indigo-50/35 dark:bg-indigo-950/10' : 'bg-white dark:bg-slate-900' }}">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl ring-1 ring-inset {{ $categoryClass }}" aria-hidden="true">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                @if ($categoryKey === 'booking')
                                    <rect x="3.5" y="5" width="17" height="16" rx="2"/>
                                    <path stroke-linecap="round" d="M8 3v4M16 3v4M3.5 10h17M8 14h2M14 14h2"/>
                                @elseif ($categoryKey === 'payment')
                                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                                    <path stroke-linecap="round" d="M3 10h18M7 15h4"/>
                                @elseif ($categoryKey === 'subscription' || $categoryKey === 'usage')
                                    <circle cx="12" cy="12" r="8.5"/>
                                    <path stroke-linecap="round" d="M12 7v5l3 2"/>
                                @elseif ($categoryKey === 'whatsapp')
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 11.5a7.5 7.5 0 0 1-11.2 6.5L4 19l1-4.3A7.5 7.5 0 1 1 20 11.5Z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 9.5c.6 2 2 3.4 4 4"/>
                                @elseif ($categoryKey === 'support')
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5h16v11H9l-5 3v-14Z"/>
                                    <path stroke-linecap="round" d="M8 10h8M8 13.5h5"/>
                                @elseif ($categoryKey === 'inventory')
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 7.8 7.5 4.3 7.5-4.3M12 12v8.5"/>
                                @elseif ($categoryKey === 'broadcast')
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 14V9l13-4v13L4 14Z"/>
                                    <path stroke-linecap="round" d="M7 15.2 9 20h3l-2-5.4M20 8l1.5-1.5M20 15l1.5 1.5"/>
                                @else
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 19 6v5.2c0 4.4-2.9 7.5-7 9.3-4.1-1.8-7-4.9-7-9.3V6l7-2.5Z"/>
                                    <path stroke-linecap="round" d="M12 8v4M12 15.5h.01"/>
                                @endif
                            </svg>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-extrabold ring-1 ring-inset {{ $categoryClass }}">{{ $category }}</span>
                                        @if ($isUnread)
                                            <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-100 px-2 py-1 text-[10px] font-extrabold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                                <span class="h-1.5 w-1.5 rounded-full bg-indigo-500"></span>
                                                {{ __('app.notification_ui.unread') }}
                                            </span>
                                        @endif
                                    </div>
                                    <h4 class="mt-2.5 break-words text-sm font-extrabold leading-6 text-slate-950 dark:text-white sm:text-[0.9375rem]">{{ $title }}</h4>
                                    <p class="mt-1.5 break-words text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $message }}</p>
                                </div>

                                <time class="shrink-0 text-xs font-semibold text-slate-400 sm:pt-1" datetime="{{ $notification->created_at?->toIso8601String() }}">
                                    {{ $notification->created_at?->copy()->setTimezone($timezone)->locale(app()->getLocale())->diffForHumans() }}
                                </time>
                            </div>

                            @if ($reference || is_numeric($amountMinor) || $stage)
                                <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs font-semibold text-slate-500 dark:text-slate-400">
                                    @if ($reference)
                                        <span class="inline-flex items-center gap-1.5 font-mono font-bold">
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" d="M8 7h11M8 12h11M8 17h11M4 7h.01M4 12h.01M4 17h.01"/>
                                            </svg>
                                            {{ $reference }}
                                        </span>
                                    @endif
                                    @if (is_numeric($amountMinor))
                                        <span>{{ number_format((float) $amountMinor / 100, 2) }} {{ $currency }}</span>
                                    @endif
                                    @if ($stage)
                                        <span>{{ str($stage)->replace('_', ' ')->headline() }}</span>
                                    @endif
                                </div>
                            @endif

                            @if (! $isDemoViewer)
                                <div class="mt-4">
                                    @can('notifications.view')
                                    <form method="POST" action="{{ route('notifications.read', ['tenant' => $tenant->slug, 'notification' => $notification->id]) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-10 items-center gap-2 rounded-lg px-3 py-2 text-xs font-extrabold text-indigo-700 transition hover:bg-indigo-50 focus-visible:outline-indigo-500 dark:text-indigo-300 dark:hover:bg-indigo-950/45">
                                            {{ $notification->read_at ? __('app.notification_ui.view_again') : __('app.notification_ui.open_notification') }}
                                            <svg class="h-3.5 w-3.5 rtl-flip" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/>
                                            </svg>
                                        </button>
                                    </form>
                                    @endcan
                                </div>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="px-5 py-14 text-center sm:px-8 sm:py-20">
                        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-[1.35rem] bg-indigo-50 text-indigo-600 ring-1 ring-inset ring-indigo-100 dark:bg-indigo-950/45 dark:text-indigo-300 dark:ring-indigo-900/60" aria-hidden="true">
                            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
                            </svg>
                        </div>
                        <h4 class="mt-5 text-base font-extrabold text-slate-950 dark:text-white">
                            @if ($filter === 'unread' && $unreadCount === 0)
                                {{ __('app.notification_ui.all_caught_up') }}
                            @elseif ($filter !== 'all')
                                {{ __('app.notification_ui.filtered_empty') }}
                            @else
                                {{ __('app.notification_ui.no_notifications') }}
                            @endif
                        </h4>
                        <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500 dark:text-slate-400">
                            @if ($filter === 'unread' && $unreadCount === 0)
                                {{ __('app.notification_ui.all_caught_up_help') }}
                            @elseif ($filter !== 'all')
                                {{ __('app.notification_ui.filtered_empty_help') }}
                            @else
                                {{ __('app.notification_ui.no_notifications_help') }}
                            @endif
                        </p>
                        @if ($filter !== 'all')
                            <a href="{{ route('notifications.index', ['tenant' => $tenant->slug]) }}" class="mt-5 inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                                {{ __('app.notification_ui.all_filter') }}
                            </a>
                        @endif
                    </div>
                @endforelse
            </div>

            @if ($notifications->hasPages())
                <div class="border-t border-slate-100 px-4 py-4 dark:border-slate-800 sm:px-6">
                    {{ $notifications->links() }}
                </div>
            @endif
        </section>
    </div>
@endsection
