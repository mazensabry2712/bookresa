@extends('customer-portal.layout')

@section('title', __('customer_portal.my_bookings'))

@section('content')
    <div class="space-y-6">
        <section>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('customer_portal.personal_space') }}</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-tight">{{ __('customer_portal.my_bookings') }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('customer_portal.booking_history_intro') }}</p>
        </section>

        <section class="br-panel overflow-hidden rounded-3xl">
            @forelse ($bookings as $booking)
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
                <article class="border-b border-slate-100 p-5 last:border-0 dark:border-slate-800 sm:p-6">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-brand-indigo">{{ $business }}</p>
                            <h2 class="mt-1 truncate text-lg font-extrabold">{{ $service }}</h2>
                            <p class="mt-1 text-sm text-slate-500" dir="auto">{{ $booking->starts_at->setTimezone($timezone)->locale(app()->getLocale())->translatedFormat('l، d M Y · H:i') }}</p>
                            <p class="mt-2 text-xs font-semibold tracking-wide text-slate-400" dir="ltr">{{ $booking->booking_reference }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ __('customer_portal.status_'.$booking->status->value) }}</span>
                            <span class="rounded-full bg-indigo-50 px-3 py-1.5 text-xs font-bold text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300">{{ __('customer_portal.payment_'.$booking->payment_status->value) }}</span>
                        </div>
                    </div>
                </article>
            @empty
                <div class="px-6 py-16 text-center">
                    <h2 class="text-lg font-extrabold">{{ __('customer_portal.no_bookings') }}</h2>
                    <p class="mt-2 text-sm text-slate-500">{{ __('customer_portal.no_bookings_hint') }}</p>
                </div>
            @endforelse
        </section>

        @if ($bookings->hasPages())
            <div class="px-1">{{ $bookings->links() }}</div>
        @endif
    </div>
@endsection
