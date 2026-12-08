@extends('customer-portal.layout')

@section('title', __('customer_portal.overview'))

@section('content')
    @php
        $metricCards = [
            [__('customer_portal.total_bookings'), $metrics['total_bookings'], 'calendar-days'],
            [__('customer_portal.completed_visits'), $metrics['completed_bookings'], 'check-circle-2'],
            [__('customer_portal.upcoming_bookings'), $metrics['upcoming_bookings'], 'calendar-clock'],
            [__('customer_portal.connected_businesses'), $metrics['linked_workspaces'], 'store'],
        ];
    @endphp

    <div class="space-y-8">
        <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('customer_portal.personal_space') }}</p>
                <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-4xl">
                    {{ __('customer_portal.hello', ['name' => $account->name]) }}
                </h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('customer_portal.dashboard_intro') }}</p>
            </div>
            <a href="{{ route('customer.portal.bookings') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                {{ __('customer_portal.view_all_bookings') }}
            </a>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($metricCards as [$label, $value, $icon])
                <article class="br-panel rounded-2xl p-5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">{{ $label }}</p>
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-50 text-brand-indigo dark:bg-indigo-950/50 dark:text-indigo-300">
                            @if ($icon === 'calendar-days')
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3.5" y="5" width="17" height="16" rx="2"/><path stroke-linecap="round" d="M8 3v4M16 3v4M3.5 10h17"/></svg>
                            @elseif ($icon === 'check-circle-2')
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="m8 12 2.5 2.5L16 9"/></svg>
                            @elseif ($icon === 'calendar-clock')
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4.5" width="18" height="16" rx="2"/><path stroke-linecap="round" d="M8 2.5v4M16 2.5v4M3 9h18M12 13v3l2 1"/></svg>
                            @else
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10 12 4l9 6v10H3V10Z"/><path stroke-linecap="round" d="M9 20v-6h6v6"/></svg>
                            @endif
                        </span>
                    </div>
                    <p class="mt-4 text-3xl font-extrabold tracking-tight text-slate-950 dark:text-white tabular-nums">{{ number_format((int) $value) }}</p>
                </article>
            @endforeach
        </section>

        <section class="grid gap-6 lg:grid-cols-[1.25fr_0.75fr]">
            <div class="br-panel rounded-3xl p-5 sm:p-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-extrabold">{{ __('customer_portal.next_appointments') }}</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ __('customer_portal.upcoming_intro') }}</p>
                    </div>
                    <a href="{{ route('customer.portal.bookings') }}" class="text-sm font-bold text-brand-indigo hover:underline">{{ __('customer_portal.see_all') }}</a>
                </div>

                @forelse ($upcomingBookings as $booking)
                    @php
                        $business = data_get($booking->customer?->tenant?->profile?->name, app()->getLocale())
                            ?? data_get($booking->customer?->tenant?->profile?->name, 'en')
                            ?? $booking->customer?->tenant?->slug
                            ?? '—';
                        $service = data_get($booking->service?->name, app()->getLocale())
                            ?? data_get($booking->service?->name, 'en')
                            ?? data_get($booking->service?->name, 'ar')
                            ?? '—';
                        $timezone = data_get($booking->customer?->tenant?->profile, 'timezone', 'UTC');
                    @endphp
                    <article class="mt-4 rounded-2xl border border-slate-100 p-4 dark:border-slate-800">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-brand-indigo">{{ $business }}</p>
                                <h3 class="mt-1 truncate font-extrabold">{{ $service }}</h3>
                                <p class="mt-1 text-xs text-slate-500" dir="auto">{{ $booking->starts_at->setTimezone($timezone)->locale(app()->getLocale())->translatedFormat('l، d M Y · H:i') }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ __('customer_portal.status_'.$booking->status->value) }}</span>
                                <span class="rounded-full bg-indigo-50 px-3 py-1.5 text-xs font-bold text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300">{{ $booking->booking_reference }}</span>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="mt-5 rounded-2xl border border-dashed border-slate-200 px-5 py-10 text-center dark:border-slate-700">
                        <p class="font-bold">{{ __('customer_portal.no_upcoming') }}</p>
                        <p class="mt-2 text-sm text-slate-500">{{ __('customer_portal.no_upcoming_hint') }}</p>
                    </div>
                @endforelse
            </div>

            <div class="space-y-6">
                <section class="br-panel rounded-3xl p-5 sm:p-6">
                    <h2 class="text-lg font-extrabold">{{ __('customer_portal.payment_summary') }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ __('customer_portal.payment_summary_hint') }}</p>
                    @forelse ($paidTotals as $total)
                        <div class="mt-4 flex items-end justify-between gap-3 border-b border-slate-100 pb-3 last:border-0 last:pb-0 dark:border-slate-800">
                            <span class="text-sm font-semibold text-slate-500">{{ $total->currency }}</span>
                            <strong class="text-xl font-extrabold tabular-nums">{{ number_format((int) $total->net_paid_minor / 100, 2) }}</strong>
                        </div>
                    @empty
                        <p class="mt-5 text-sm text-slate-500">{{ __('customer_portal.no_paid_totals') }}</p>
                    @endforelse
                </section>

                <section class="br-panel rounded-3xl p-5 sm:p-6">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-extrabold">{{ __('customer_portal.connected_businesses') }}</h2>
                            <p class="mt-1 text-xs text-slate-500">{{ __('customer_portal.connected_businesses_hint') }}</p>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold tabular-nums dark:bg-slate-800">{{ $profiles->count() }}</span>
                    </div>
                    <div class="mt-4 space-y-3">
                        @forelse ($profiles as $profile)
                            @php
                                $businessName = data_get($profile->tenant?->profile?->name, app()->getLocale())
                                    ?? data_get($profile->tenant?->profile?->name, 'en')
                                    ?? $profile->tenant?->slug
                                    ?? '—';
                            @endphp
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-sm font-extrabold text-slate-600 dark:bg-slate-800 dark:text-slate-200">{{ str($businessName)->substr(0, 1)->upper() }}</span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold">{{ $businessName }}</p>
                                    <p class="text-xs text-slate-500">{{ __('customer_portal.profile_connected') }}</p>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm leading-6 text-slate-500">{{ __('customer_portal.no_connected_businesses') }}</p>
                        @endforelse
                    </div>
                </section>
            </div>
        </section>
    </div>
@endsection
