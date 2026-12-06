@extends('layouts.dashboard')

@section('title', __('app.calendar_ui.calendar').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.calendar_ui.calendar'))

@section('content')
    @php
        $serviceName = static function ($serviceOrName): string {
            $values = is_array($serviceOrName) ? $serviceOrName : data_get($serviceOrName, 'name');

            return (string) (
                data_get($values, app()->getLocale())
                ?? data_get($values, 'en')
                ?? data_get($values, 'ar')
                ?? '—'
            );
        };

        $statusLabels = [
            'pending' => __('app.calendar_ui.status_pending'),
            'confirmed' => __('app.calendar_ui.status_confirmed'),
            'rescheduled' => __('app.calendar_ui.status_rescheduled'),
            'completed' => __('app.calendar_ui.status_completed'),
            'cancelled' => __('app.calendar_ui.status_cancelled'),
            'no_show' => __('app.calendar_ui.status_no_show'),
        ];

        $statusClasses = [
            'pending' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/70 dark:bg-amber-950/30 dark:text-amber-200',
            'confirmed' => 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900/70 dark:bg-indigo-950/30 dark:text-indigo-200',
            'rescheduled' => 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900/70 dark:bg-indigo-950/30 dark:text-indigo-200',
            'completed' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-200',
            'cancelled' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
            'no_show' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/70 dark:bg-rose-950/30 dark:text-rose-200',
        ];

        $paymentLabels = [
            'unpaid' => __('app.calendar_ui.payment_unpaid'),
            'partially_paid' => __('app.calendar_ui.payment_partial'),
            'paid' => __('app.calendar_ui.payment_paid'),
            'refunded' => __('app.calendar_ui.payment_refunded'),
        ];

        $dayLabels = [
            1 => __('app.calendar_ui.mon'),
            2 => __('app.calendar_ui.tue'),
            3 => __('app.calendar_ui.wed'),
            4 => __('app.calendar_ui.thu'),
            5 => __('app.calendar_ui.fri'),
            6 => __('app.calendar_ui.sat'),
            7 => __('app.calendar_ui.sun'),
        ];

        $dayShortLabels = [
            1 => __('app.calendar_ui.mon_short'),
            2 => __('app.calendar_ui.tue_short'),
            3 => __('app.calendar_ui.wed_short'),
            4 => __('app.calendar_ui.thu_short'),
            5 => __('app.calendar_ui.fri_short'),
            6 => __('app.calendar_ui.sat_short'),
            7 => __('app.calendar_ui.sun_short'),
        ];

        $periodBookingCount = $bookingsByDate->flatten(1)->count();
        $periodBookingSummary = __('app.calendar_ui.period_bookings', ['count' => $periodBookingCount]);

        $viewLabels = [
            'day' => __('app.calendar_ui.day'),
            'week' => __('app.calendar_ui.week'),
            'month' => __('app.calendar_ui.month'),
        ];

        $periodTitle = match ($viewMode) {
            'day' => $reference->locale(app()->getLocale())->isoFormat('dddd, D MMMM YYYY'),
            'week' => $periodStart->locale(app()->getLocale())->isoFormat('D MMMM').' — '.$periodEnd->locale(app()->getLocale())->isoFormat('D MMMM YYYY'),
            default => $reference->locale(app()->getLocale())->isoFormat('MMMM YYYY'),
        };
    @endphp

    <div class="space-y-5 sm:space-y-6">
        <section class="br-panel br-calendar-hero p-5 sm:p-7">
            <div class="flex flex-col gap-5 xl:flex-row xl:items-center xl:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="br-calendar-hero-mark" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <rect x="3.5" y="5" width="17" height="16" rx="2"/>
                                <path stroke-linecap="round" d="M8 3v4M16 3v4M3.5 10h17M8 14h2M14 14h2M8 18h2M14 18h2"/>
                            </svg>
                        </span>
                        <span class="text-xs font-extrabold uppercase tracking-[0.16em] text-brand-indigo dark:text-indigo-300">{{ __('app.calendar_ui.calendar') }}</span>
                        <span class="br-calendar-meta">{{ $tenant->slug }}</span>
                        <span class="br-calendar-meta">{{ $timezone }}</span>
                    </div>

                    <h2 class="mt-4 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-3xl">
                        {{ $periodTitle }}
                    </h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600 dark:text-slate-300">
                        {{ __('app.calendar_ui.page_help') }}
                    </p>
                    <p class="mt-4 inline-flex items-center gap-2 rounded-full border border-indigo-100 bg-white/80 px-3 py-1.5 text-xs font-bold text-slate-600 dark:border-indigo-900/50 dark:bg-slate-950/40 dark:text-slate-300"
                       data-calendar-period-bookings>
                        <span class="h-2 w-2 rounded-full bg-brand-indigo" aria-hidden="true"></span>
                        {{ $periodBookingSummary }}
                    </p>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center xl:flex-col xl:items-end">
                    @can('bookings.create')
                        <a href="{{ route('booking.management.create', ['tenant' => $tenant->slug]) }}"
                           class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-indigo px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-indigo-900/10 transition hover:-translate-y-0.5 hover:bg-indigo-600 focus-visible:outline-offset-2">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" d="M12 5v14M5 12h14"/>
                            </svg>
                            {{ __('app.booking_ui.new_booking') }}
                        </a>
                    @endcan

                    <nav class="br-calendar-view-switch" aria-label="{{ __('app.calendar_ui.calendar') }}">
                        @foreach ($viewLabels as $key => $label)
                            <a href="{{ route('calendar.index', ['tenant' => $tenant->slug, 'view' => $key, 'date' => $reference->format('Y-m-d'), 'service_id' => request('service_id'), 'staff_id' => request('staff_id'), 'status' => request('status')]) }}"
                               @if ($viewMode === $key) aria-current="page" @endif
                               class="br-calendar-view-link {{ $viewMode === $key ? 'is-active' : '' }}">
                                {{ $label }}
                            </a>
                        @endforeach
                    </nav>
                </div>
            </div>
        </section>

        <section class="br-panel p-4 sm:p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="br-calendar-navigation">
                    <a href="{{ route('calendar.index', ['tenant' => $tenant->slug, 'view' => $viewMode, 'date' => $previousDate->format('Y-m-d'), 'service_id' => request('service_id'), 'staff_id' => request('staff_id'), 'status' => request('status')]) }}"
                       class="br-calendar-nav-button"
                       aria-label="{{ __('app.calendar_ui.previous') }}">
                        <span class="br-direction-arrow" aria-hidden="true">←</span>
                        {{ __('app.calendar_ui.previous') }}
                    </a>
                    <a href="{{ route('calendar.index', ['tenant' => $tenant->slug, 'view' => $viewMode, 'date' => $today, 'service_id' => request('service_id'), 'staff_id' => request('staff_id'), 'status' => request('status')]) }}"
                       class="br-calendar-nav-button is-today">
                        {{ __('app.calendar_ui.today') }}
                    </a>
                    <a href="{{ route('calendar.index', ['tenant' => $tenant->slug, 'view' => $viewMode, 'date' => $nextDate->format('Y-m-d'), 'service_id' => request('service_id'), 'staff_id' => request('staff_id'), 'status' => request('status')]) }}"
                       class="br-calendar-nav-button"
                       aria-label="{{ __('app.calendar_ui.next') }}">
                        {{ __('app.calendar_ui.next') }}
                        <span class="br-direction-arrow" aria-hidden="true">→</span>
                    </a>
                </div>

                <p class="inline-flex items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="3.5" y="5" width="17" height="16" rx="2"/>
                        <path stroke-linecap="round" d="M8 3v4M16 3v4M3.5 10h17"/>
                    </svg>
                    {{ $periodStart->locale(app()->getLocale())->isoFormat('D MMM YYYY') }} — {{ $periodEnd->locale(app()->getLocale())->isoFormat('D MMM YYYY') }}
                </p>
            </div>

            <form method="GET" class="br-calendar-filter-grid mt-5">
                <input type="hidden" name="view" value="{{ $viewMode }}">
                <input type="hidden" name="date" value="{{ $reference->format('Y-m-d') }}">

                <label class="min-w-0">
                    <span class="mb-2 block text-xs font-bold text-slate-500 dark:text-slate-400">{{ __('app.calendar_ui.service') }}</span>
                    <select name="service_id" class="br-calendar-filter-control">
                        <option value="">{{ __('app.calendar_ui.all_services') }}</option>
                        @foreach ($services as $service)
                            <option value="{{ $service->id }}" @selected((string) request('service_id') === (string) $service->id)>{{ $serviceName($service) }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="min-w-0">
                    <span class="mb-2 block text-xs font-bold text-slate-500 dark:text-slate-400">{{ __('app.calendar_ui.staff') }}</span>
                    <select name="staff_id" class="br-calendar-filter-control">
                        <option value="">{{ __('app.calendar_ui.all_staff') }}</option>
                        @foreach ($staff as $member)
                            <option value="{{ $member->id }}" @selected((string) request('staff_id') === (string) $member->id)>{{ $member->display_name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="min-w-0">
                    <span class="mb-2 block text-xs font-bold text-slate-500 dark:text-slate-400">{{ __('app.calendar_ui.status') }}</span>
                    <select name="status" class="br-calendar-filter-control">
                        <option value="">{{ __('app.calendar_ui.all_statuses') }}</option>
                        @foreach ($statuses as $statusOption)
                            <option value="{{ $statusOption->value }}" @selected(request('status') === $statusOption->value)>{{ $statusLabels[$statusOption->value] ?? $statusOption->value }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="flex items-end">
                    <button type="submit" class="br-calendar-filter-submit">
                        {{ __('app.calendar_ui.apply_filters') }}
                    </button>
                </div>
            </form>
        </section>

        @if ($viewMode === 'month')
            <section class="br-panel br-calendar-month-compact overflow-hidden" aria-label="{{ __('app.calendar_ui.month') }}">
                <div class="grid grid-cols-7 border-b border-slate-200 dark:border-slate-800">
                    @foreach ($dayShortLabels as $dayNumber => $dayLabel)
                        <div class="py-3 text-center text-[10px] font-extrabold uppercase tracking-wide text-slate-400 dark:text-slate-500"
                             title="{{ $dayLabels[$dayNumber] }}">
                            {{ $dayLabel }}
                        </div>
                    @endforeach
                </div>

                <div class="grid grid-cols-7">
                    @foreach ($calendarDays as $day)
                        @php
                            $dayBookings = $bookingsByDate->get($day->toDateString(), collect());
                            $isCurrentMonth = $day->format('Y-m') === $reference->format('Y-m');
                            $isToday = $day->toDateString() === $today;
                        @endphp
                        <a href="{{ route('calendar.index', ['tenant' => $tenant->slug, 'view' => 'day', 'date' => $day->format('Y-m-d'), 'service_id' => request('service_id'), 'staff_id' => request('staff_id'), 'status' => request('status')]) }}"
                           class="br-calendar-compact-day {{ $isCurrentMonth ? '' : 'is-outside-month' }} {{ $isToday ? 'is-today' : '' }}"
                           aria-label="{{ $day->locale(app()->getLocale())->isoFormat('dddd, D MMMM YYYY') }} — {{ $dayBookings->count() }} {{ __('app.calendar_ui.bookings_count') }}"
                           title="{{ $day->locale(app()->getLocale())->isoFormat('dddd, D MMMM YYYY') }}"
                           @if ($isToday) aria-current="date" @endif>
                            <span class="br-calendar-compact-day-number">{{ $day->day }}</span>
                            @if ($dayBookings->isNotEmpty())
                                <span class="br-calendar-compact-count">{{ $dayBookings->count() }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>

                <p class="border-t border-slate-100 px-4 py-3 text-center text-xs leading-5 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                    {{ __('app.calendar_ui.mobile_month_hint') }}
                </p>
            </section>

            <section class="br-panel br-calendar-month-desktop overflow-hidden" aria-label="{{ __('app.calendar_ui.month') }}">
                <div class="grid grid-cols-7 border-b border-slate-200 dark:border-slate-800">
                    @foreach ($dayLabels as $dayLabel)
                        <div class="bg-slate-50 px-3 py-3 text-center text-xs font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">{{ $dayLabel }}</div>
                    @endforeach
                </div>

                <div class="grid grid-cols-7">
                    @foreach ($calendarDays as $day)
                        @php
                            $dayBookings = $bookingsByDate->get($day->toDateString(), collect());
                            $isCurrentMonth = $day->format('Y-m') === $reference->format('Y-m');
                            $isToday = $day->toDateString() === $today;
                        @endphp
                        <div class="br-calendar-month-cell {{ $isCurrentMonth ? '' : 'is-outside-month' }} {{ $isToday ? 'is-today' : '' }}">
                            <div class="flex items-center justify-between gap-2">
                                <a href="{{ route('calendar.index', ['tenant' => $tenant->slug, 'view' => 'day', 'date' => $day->format('Y-m-d'), 'service_id' => request('service_id'), 'staff_id' => request('staff_id'), 'status' => request('status')]) }}"
                                   class="br-calendar-month-date {{ $isToday ? 'is-today' : '' }}"
                                   @if ($isToday) aria-current="date" @endif
                                   aria-label="{{ $day->locale(app()->getLocale())->isoFormat('dddd, D MMMM YYYY') }}">
                                    {{ $day->day }}
                                </a>
                                @if ($dayBookings->isNotEmpty())
                                    <span class="text-[11px] font-bold text-slate-400">{{ $dayBookings->count() }}</span>
                                @endif
                            </div>

                            <div class="mt-2 space-y-1.5">
                                @foreach ($dayBookings->take(4) as $booking)
                                    @php $bookingStatus = $booking->status->value; @endphp
                                    @can('bookings.view')
                                        <a href="{{ route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $booking]) }}"
                                           class="br-calendar-event">
                                    @else
                                        <div class="br-calendar-event">
                                    @endcan
                                        <span class="br-calendar-event-time">{{ $booking->starts_at->setTimezone($timezone)->format('H:i') }}</span>
                                        <span class="br-calendar-event-customer">{{ $booking->customer?->name ?? '—' }}</span>
                                        <span class="br-calendar-event-service">{{ $serviceName($booking->service_name_snapshot ?? $booking->service) }}</span>
                                        <span class="br-calendar-event-reference">{{ $booking->booking_reference }}</span>
                                        <span class="br-calendar-event-status {{ $statusClasses[$bookingStatus] ?? $statusClasses['pending'] }}">
                                            {{ $statusLabels[$bookingStatus] ?? $bookingStatus }}
                                        </span>
                                    @can('bookings.view')
                                        </a>
                                    @else
                                        </div>
                                    @endcan
                                @endforeach

                                @if ($dayBookings->count() > 4)
                                    <a href="{{ route('calendar.index', ['tenant' => $tenant->slug, 'view' => 'day', 'date' => $day->format('Y-m-d'), 'service_id' => request('service_id'), 'staff_id' => request('staff_id'), 'status' => request('status')]) }}"
                                       class="block px-1 text-[11px] font-bold text-brand-indigo hover:underline">
                                        +{{ $dayBookings->count() - 4 }} {{ __('app.calendar_ui.more') }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @elseif ($viewMode === 'week')
            <section class="br-panel br-calendar-week-compact overflow-hidden">
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($calendarDays as $day)
                        @php $dayBookings = $bookingsByDate->get($day->toDateString(), collect()); @endphp
                        <article class="br-calendar-week-row {{ $day->toDateString() === $today ? 'is-today' : '' }}">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <span class="br-calendar-week-date {{ $day->toDateString() === $today ? 'is-today' : '' }}">{{ $day->format('d') }}</span>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $dayLabels[$day->dayOfWeekIso] }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $day->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</p>
                                    </div>
                                </div>
                                <span class="br-calendar-day-count">{{ $dayBookings->count() }}</span>
                            </div>

                            @if ($dayBookings->isNotEmpty())
                                <div class="br-calendar-week-bookings mt-3">
                                    @foreach ($dayBookings as $booking)
                                        @php $bookingStatus = $booking->status->value; @endphp
                                        @can('bookings.view')
                                            <a href="{{ route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $booking]) }}"
                                               class="br-calendar-booking-card">
                                        @else
                                            <div class="br-calendar-booking-card">
                                        @endcan
                                            <p class="text-xs font-extrabold text-brand-indigo">
                                                {{ $booking->starts_at->setTimezone($timezone)->format('H:i') }}
                                                <span class="font-medium text-slate-400">— {{ $booking->ends_at->setTimezone($timezone)->format('H:i') }}</span>
                                            </p>
                                            <p class="mt-2 truncate text-sm font-bold text-slate-950 dark:text-white">{{ $booking->customer?->name ?? '—' }}</p>
                                            <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{{ $serviceName($booking->service_name_snapshot ?? $booking->service) }}</p>
                                            <div class="mt-2 flex flex-wrap gap-1.5">
                                                <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold {{ $statusClasses[$bookingStatus] ?? $statusClasses['pending'] }}">{{ $statusLabels[$bookingStatus] ?? $bookingStatus }}</span>
                                                <span class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-bold text-slate-500 dark:border-slate-700 dark:bg-slate-800">{{ $paymentLabels[$booking->payment_status->value] ?? $booking->payment_status->value }}</span>
                                            </div>
                                        @can('bookings.view')
                                            </a>
                                        @else
                                            </div>
                                        @endcan
                                    @endforeach
                                </div>
                            @else
                                <p class="mt-3 text-xs text-slate-400">{{ __('app.calendar_ui.no_bookings') }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>

            <section class="br-panel br-calendar-week-desktop overflow-hidden">
                <div class="grid grid-cols-7 divide-x divide-slate-200 dark:divide-slate-800">
                        @foreach ($calendarDays as $day)
                            @php $dayBookings = $bookingsByDate->get($day->toDateString(), collect()); @endphp
                            <div class="{{ $day->toDateString() === $today ? 'bg-indigo-50/40 dark:bg-indigo-950/15' : '' }}">
                                <div class="border-b border-slate-200 px-3 py-4 dark:border-slate-800">
                                    <p class="text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ $dayLabels[$day->dayOfWeekIso] }}</p>
                                    <p class="mt-1 text-lg font-bold text-slate-950 dark:text-white">{{ $day->format('d') }}</p>
                                    <p class="text-xs text-slate-500">{{ $day->locale(app()->getLocale())->isoFormat('MMM') }}</p>
                                </div>

                                <div class="min-h-[28rem] space-y-2 p-2.5">
                                    @forelse ($dayBookings as $booking)
                                        @php $bookingStatus = $booking->status->value; @endphp
                                        @can('bookings.view')
                                            <a href="{{ route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $booking]) }}"
                                               class="block rounded-xl border border-slate-200 bg-white p-3 shadow-sm transition hover:border-indigo-200 hover:shadow dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-900">
                                        @else
                                            <div class="block rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                                        @endcan
                                            <p class="text-xs font-extrabold text-brand-indigo">
                                                {{ $booking->starts_at->setTimezone($timezone)->format('H:i') }}
                                                <span class="font-medium text-slate-400">— {{ $booking->ends_at->setTimezone($timezone)->format('H:i') }}</span>
                                            </p>
                                            <p class="mt-2 truncate text-sm font-bold text-slate-950 dark:text-white">{{ $booking->customer?->name ?? '—' }}</p>
                                            <p class="mt-1 truncate text-xs text-slate-500">{{ $serviceName($booking->service_name_snapshot ?? $booking->service) }}</p>
                                            <div class="mt-2 flex flex-wrap gap-1.5">
                                                <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold {{ $statusClasses[$bookingStatus] ?? $statusClasses['pending'] }}">{{ $statusLabels[$bookingStatus] ?? $bookingStatus }}</span>
                                                <span class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-bold text-slate-500 dark:border-slate-700 dark:bg-slate-800">{{ $paymentLabels[$booking->payment_status->value] ?? $booking->payment_status->value }}</span>
                                            </div>
                                        @can('bookings.view')
                                            </a>
                                        @else
                                            </div>
                                        @endcan
                                    @empty
                                        <p class="py-10 text-center text-xs font-medium text-slate-400">{{ __('app.calendar_ui.no_bookings') }}</p>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                </div>
            </section>
        @else
            @php $dayBookings = $bookingsByDate->get($reference->toDateString(), collect()); @endphp
            <section class="br-panel overflow-hidden">
                <div class="flex flex-col gap-1 border-b border-slate-200 px-5 py-5 dark:border-slate-800">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.calendar_ui.day_schedule') }}</p>
                    <h3 class="text-xl font-bold text-slate-950 dark:text-white">{{ $reference->locale(app()->getLocale())->isoFormat('dddd, D MMMM YYYY') }}</h3>
                </div>

                @forelse ($dayBookings as $booking)
                    @php $bookingStatus = $booking->status->value; @endphp
                    @can('bookings.view')
                        <a href="{{ route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $booking]) }}"
                           class="flex flex-col gap-4 border-b border-slate-200 px-5 py-5 transition last:border-b-0 hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:hover:bg-slate-950/30">
                    @else
                        <div class="flex flex-col gap-4 border-b border-slate-200 px-5 py-5 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                    @endcan
                        <div class="flex items-start gap-4">
                            <div class="w-16 shrink-0">
                                <p class="text-sm font-extrabold text-brand-indigo">{{ $booking->starts_at->setTimezone($timezone)->format('H:i') }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ $booking->ends_at->setTimezone($timezone)->format('H:i') }}</p>
                            </div>
                            <div class="min-w-0">
                                <p class="truncate text-base font-bold text-slate-950 dark:text-white">{{ $booking->customer?->name ?? '—' }}</p>
                                <p class="mt-1 truncate text-sm text-slate-500">{{ $serviceName($booking->service_name_snapshot ?? $booking->service) }} · {{ $booking->staff?->display_name ?? __('app.calendar_ui.auto_assigned') }}</p>
                                <p class="mt-1 font-mono text-xs text-slate-400">{{ $booking->booking_reference }}</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                            <span class="rounded-full border px-2.5 py-1 text-xs font-bold {{ $statusClasses[$bookingStatus] ?? $statusClasses['pending'] }}">{{ $statusLabels[$bookingStatus] ?? $bookingStatus }}</span>
                            <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-bold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $paymentLabels[$booking->payment_status->value] ?? $booking->payment_status->value }}</span>
                        </div>
                    @can('bookings.view')
                        </a>
                    @else
                        </div>
                    @endcan
                @empty
                    <div class="px-5 py-14 text-center">
                        <p class="font-bold text-slate-950 dark:text-white">{{ __('app.calendar_ui.no_bookings') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('app.calendar_ui.no_day_bookings_help') }}</p>
                    </div>
                @endforelse
            </section>
        @endif
    </div>
@endsection
