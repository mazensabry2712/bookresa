@extends('layouts.dashboard')

@section('title', __('app.report_ui.reports').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.report_ui.reports'))

@section('content')
    @php
        $totalBookings = max((int) $metrics['bookings'], 1);
        $fromDisplayDate = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $fromDate)
            ->locale(app()->getLocale())
            ->translatedFormat('d F Y');
        $toDisplayDate = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $toDate)
            ->locale(app()->getLocale())
            ->translatedFormat('d F Y');

        $statusColors = [
            'pending' => 'bg-amber-400',
            'confirmed' => 'bg-indigo-500',
            'rescheduled' => 'bg-sky-500',
            'completed' => 'bg-emerald-500',
            'cancelled' => 'bg-slate-400',
            'no_show' => 'bg-rose-500',
        ];

        $statusLabels = [
            'pending' => __('app.report_ui.status_pending'),
            'confirmed' => __('app.report_ui.status_confirmed'),
            'rescheduled' => __('app.report_ui.status_rescheduled'),
            'completed' => __('app.report_ui.status_completed'),
            'cancelled' => __('app.report_ui.status_cancelled'),
            'no_show' => __('app.report_ui.status_no_show'),
        ];

        $metricTones = [
            'indigo' => 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300',
            'cyan' => 'bg-cyan-50 text-cyan-700 dark:bg-cyan-950/50 dark:text-cyan-300',
            'emerald' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
            'violet' => 'bg-violet-50 text-violet-700 dark:bg-violet-950/50 dark:text-violet-300',
            'amber' => 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
            'rose' => 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300',
        ];

        $metricCards = [
            [
                'key' => 'bookings',
                'label' => __('app.report_ui.bookings'),
                'value' => number_format($metrics['bookings']),
                'help' => __('app.report_ui.metric_bookings_help'),
                'tone' => 'indigo',
                'icon' => 'calendar',
            ],
            [
                'key' => 'customers',
                'label' => __('app.report_ui.customers'),
                'value' => number_format($metrics['customers']),
                'help' => __('app.report_ui.metric_customers_help'),
                'tone' => 'cyan',
                'icon' => 'users',
            ],
            [
                'key' => 'revenue',
                'label' => __('app.report_ui.revenue'),
                'value' => null,
                'help' => __('app.report_ui.metric_revenue_help'),
                'tone' => 'emerald',
                'icon' => 'wallet',
            ],
            [
                'key' => 'completed',
                'label' => __('app.report_ui.completed'),
                'value' => number_format($metrics['completed']),
                'help' => __('app.report_ui.metric_completed_help'),
                'tone' => 'violet',
                'icon' => 'check',
            ],
            [
                'key' => 'cancellations',
                'label' => __('app.report_ui.cancellations'),
                'value' => number_format($metrics['cancellations']),
                'help' => __('app.report_ui.metric_cancellations_help'),
                'tone' => 'amber',
                'icon' => 'x',
            ],
            [
                'key' => 'no_shows',
                'label' => __('app.report_ui.no_shows'),
                'value' => number_format($metrics['noShows']),
                'help' => __('app.report_ui.metric_no_shows_help'),
                'tone' => 'rose',
                'icon' => 'user-minus',
            ],
        ];
    @endphp

    <div class="space-y-6 sm:space-y-7">
        <section class="br-report-hero relative isolate overflow-hidden rounded-[1.75rem] p-5 shadow-xl sm:p-7">
            <div class="relative flex min-w-0 flex-col gap-5 xl:flex-row xl:items-end xl:justify-between">
                <div class="min-w-0 max-w-3xl">
                    <div class="br-report-hero__eyebrow inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-bold">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" aria-hidden="true"></span>
                        {{ __('app.report_ui.reports') }}
                    </div>
                    <h2 class="br-report-hero__title mt-4 break-words text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('app.report_ui.title') }}</h2>
                    <p class="br-report-hero__description mt-2 max-w-2xl text-sm leading-6">{{ __('app.report_ui.page_help') }}</p>
                </div>

                <div class="br-report-period min-w-0 rounded-2xl p-4 shadow-inner sm:min-w-[17rem] sm:p-5">
                    <p class="br-report-period__label text-[11px] font-bold uppercase tracking-[0.14em]">{{ __('app.report_ui.selected_period') }}</p>
                    <p class="br-report-period__dates mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 break-words text-lg font-extrabold tabular-nums sm:text-xl"><time datetime="{{ $fromDate }}" dir="auto">{{ $fromDisplayDate }}</time> <span class="br-report-period__arrow font-medium" aria-hidden="true">→</span> <time datetime="{{ $toDate }}" dir="auto">{{ $toDisplayDate }}</time></p>
                    <p class="br-report-period__timezone mt-1 break-words text-xs font-medium">{{ $timezone }}</p>
                </div>
            </div>
        </section>

        <section class="br-panel p-4 sm:p-5" aria-labelledby="report-filters-heading">
            <div class="mb-4">
                <h3 id="report-filters-heading" class="text-sm font-extrabold text-slate-950 dark:text-white">{{ __('app.report_ui.date_range') }}</h3>
                <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.report_ui.filters_help') }}</p>
            </div>

            <form method="GET" action="{{ route('reports.business', ['tenant' => $tenant->slug]) }}" class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto_auto] xl:items-end">
                <label class="block min-w-0">
                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-bold uppercase tracking-[0.12em] text-slate-700 dark:text-slate-200">{{ __('app.report_ui.from') }}</span><time datetime="{{ $fromDate }}" dir="auto" class="br-report-date-preview">{{ $fromDisplayDate }}</time></div>
                    <input type="date" name="from" value="{{ $fromDate }}" aria-label="{{ __('app.report_ui.from') }}" class="min-h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:focus:ring-indigo-950">
                </label>

                <label class="block min-w-0">
                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-bold uppercase tracking-[0.12em] text-slate-700 dark:text-slate-200">{{ __('app.report_ui.to') }}</span><time datetime="{{ $toDate }}" dir="auto" class="br-report-date-preview">{{ $toDisplayDate }}</time></div>
                    <input type="date" name="to" value="{{ $toDate }}" aria-label="{{ __('app.report_ui.to') }}" class="min-h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:focus:ring-indigo-950">
                </label>

                <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-navy px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2 sm:col-span-2 xl:col-span-1">
                    {{ __('app.report_ui.apply') }}
                </button>

                <a href="{{ route('reports.business', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-bold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 sm:col-span-2 xl:col-span-1">
                    {{ __('app.report_ui.reset') }}
                </a>
            </form>
        </section>

        <section class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="{{ __('app.report_ui.report_summary') }}">
            @foreach ($metricCards as $metric)
                <article class="br-panel min-w-0 p-4 transition duration-200 hover:-translate-y-0.5 hover:shadow-md sm:p-5">
                    <div class="flex min-w-0 items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-extrabold uppercase tracking-[0.12em] text-slate-400">{{ $metric['label'] }}</p>

                            @if ($metric['key'] === 'revenue')
                                @if ($metrics['revenueByCurrency']->isNotEmpty())
                                    <div class="mt-3 flex min-w-0 flex-wrap gap-2">
                                        @foreach ($metrics['revenueByCurrency'] as $revenue)
                                            <span class="inline-flex max-w-full items-center rounded-xl bg-emerald-50 px-3 py-2 text-lg font-extrabold tabular-nums text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                                                <span class="break-words">{{ number_format((int) $revenue->total_minor / 100, 2) }} {{ $revenue->currency }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="mt-3 break-words text-2xl font-extrabold tabular-nums text-slate-950 dark:text-white">0.00 EGP</p>
                                @endif
                            @else
                                <p class="mt-3 break-words text-3xl font-extrabold tabular-nums tracking-tight text-slate-950 dark:text-white">{{ $metric['value'] }}</p>
                            @endif
                        </div>

                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl {{ $metricTones[$metric['tone']] }}" aria-hidden="true">
                            @switch($metric['icon'])
                                @case('calendar')
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="5" width="17" height="16" rx="2"/><path stroke-linecap="round" d="M8 3v4M16 3v4M3.5 10h17"/></svg>
                                    @break
                                @case('users')
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="8" r="3"/><path stroke-linecap="round" d="M3.5 20a5.5 5.5 0 0 1 11 0M16 7.5a3 3 0 0 1 0 5.8M16 15.5a4.5 4.5 0 0 1 4.5 4.5"/></svg>
                                    @break
                                @case('wallet')
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path stroke-linecap="round" d="M3 9h18M16 14h.01"/></svg>
                                    @break
                                @case('check')
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/><circle cx="12" cy="12" r="9"/></svg>
                                    @break
                                @case('x')
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="m9 9 6 6m0-6-6 6"/></svg>
                                    @break
                                @case('user-minus')
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="8" r="3"/><path stroke-linecap="round" d="M3.5 20a5.5 5.5 0 0 1 11 0M16 12h5"/></svg>
                                    @break
                            @endswitch
                        </span>
                    </div>

                    <p class="mt-4 border-t border-slate-100 pt-3 text-xs leading-5 text-slate-500 dark:border-slate-800">{{ $metric['help'] }}</p>
                </article>
            @endforeach
        </section>

        <div class="grid min-w-0 gap-5 xl:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)]">
            <section class="br-panel min-w-0 overflow-hidden" aria-labelledby="report-status-heading">
                <div class="flex flex-col gap-2 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <h3 id="report-status-heading" class="font-extrabold text-slate-950 dark:text-white">{{ __('app.report_ui.bookings_by_status') }}</h3>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.report_ui.status_breakdown_help') }}</p>
                    </div>
                    <span class="inline-flex w-fit shrink-0 items-center rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-extrabold tabular-nums text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                        {{ number_format($metrics['bookings']) }}
                    </span>
                </div>

                @if ($metrics['bookings'] > 0)
                    <div class="space-y-5 p-5">
                        @foreach ($statuses as $status)
                            @php
                                $count = (int) $statusCounts->get($status->value, 0);
                                $percent = min(100, (int) round(($count / $totalBookings) * 100));
                                $statusLabel = $statusLabels[$status->value] ?? str($status->value)->headline();
                            @endphp

                            <div class="min-w-0">
                                <div class="flex min-w-0 items-center justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate font-semibold text-slate-700 dark:text-slate-200">{{ $statusLabel }}</span>
                                    <span class="shrink-0 text-xs font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($count) }} <span class="font-semibold text-slate-400">· {{ $percent }}%</span></span>
                                </div>
                                <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-label="{{ $statusLabel }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-valuetext="{{ number_format($count) }} · {{ $percent }}%">
                                    <div class="h-full rounded-full {{ $statusColors[$status->value] ?? 'bg-slate-400' }} transition-[width] duration-500" style="width: {{ $percent }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="px-5 py-12 text-center">
                        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800" aria-hidden="true">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M4 19V5m0 14h16M8 15l3-4 3 2 5-6"/></svg>
                        </span>
                        <p class="mt-3 font-bold text-slate-900 dark:text-white">{{ __('app.report_ui.no_data') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('app.report_ui.no_data_help') }}</p>
                    </div>
                @endif
            </section>

            <section class="br-panel min-w-0 overflow-hidden" aria-labelledby="report-services-heading">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h3 id="report-services-heading" class="font-extrabold text-slate-950 dark:text-white">{{ __('app.report_ui.top_services') }}</h3>
                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.report_ui.top_services_help') }}</p>
                </div>

                @if ($topServices->isNotEmpty())
                    @php
                        $serviceMax = max((int) $topServices->max('booking_count'), 1);
                    @endphp

                    <div class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($topServices as $index => $row)
                            @php
                                $serviceCount = (int) $row->booking_count;
                                $servicePercent = min(100, (int) round(($serviceCount / $serviceMax) * 100));
                                $serviceName = data_get($row->service?->name, app()->getLocale())
                                    ?? data_get($row->service?->name, 'en')
                                    ?? '—';
                            @endphp

                            <div class="min-w-0 px-5 py-4">
                                <div class="flex min-w-0 items-center gap-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-xs font-extrabold tabular-nums text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300">
                                        {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex min-w-0 items-center justify-between gap-3">
                                            <span class="min-w-0 truncate text-sm font-bold text-slate-950 dark:text-white">{{ $serviceName }}</span>
                                            <span class="shrink-0 text-xs font-extrabold tabular-nums text-slate-500">{{ number_format($serviceCount) }}</span>
                                        </div>
                                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-label="{{ $serviceName }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $servicePercent }}">
                                            <div class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-violet-500 transition-[width] duration-500" style="width: {{ $servicePercent }}%"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="px-5 py-12 text-center">
                        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800" aria-hidden="true">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M4 6h16M4 12h10M4 18h7"/></svg>
                        </span>
                        <p class="mt-3 font-bold text-slate-900 dark:text-white">{{ __('app.report_ui.no_data') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('app.report_ui.no_data_help') }}</p>
                    </div>
                @endif
            </section>
        </div>

        <section class="br-panel p-5 sm:p-6">
            <div class="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 11v5m0-8h.01"/></svg>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-slate-400">{{ __('app.report_ui.reading') }}</p>
                        <h3 class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.report_ui.report_scope') }}</h3>
                        <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-500">{{ __('app.report_ui.scope_help') }}</p>
                    </div>
                </div>
                <span class="shrink-0 rounded-xl bg-slate-50 px-3 py-2 text-xs font-bold tabular-nums text-slate-500 dark:bg-slate-900 dark:text-slate-300">{{ $timezone }}</span>
            </div>
        </section>
    </div>
@endsection
