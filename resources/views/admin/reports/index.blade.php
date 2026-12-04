@extends('layouts.admin')

@section('title', __('Platform reports').' — BookResa')
@section('heading', __('Platform reports'))

@section('content')
    @php
        $money = static fn (int|float $minor, string $currency): string => number_format($minor / 100, 2).' '.$currency;
    @endphp

    <div class="space-y-7">
        <section class="relative isolate overflow-hidden rounded-[1.75rem] bg-slate-950 px-5 py-7 text-white shadow-xl sm:px-8 sm:py-8">
            <div class="pointer-events-none absolute -end-20 -top-28 -z-10 h-64 w-64 rounded-full bg-indigo-500/25 blur-3xl"></div>
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-indigo-200">{{ __('Platform intelligence') }}</p>
                    <h2 class="mt-2 text-2xl font-black tracking-tight sm:text-3xl">{{ __('Platform reports') }}</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">{{ __('A consolidated view of platform activity and financial performance across all workspaces.') }}</p>
                </div>
                <div class="rounded-xl border border-white/15 bg-white/5 px-4 py-3 text-sm text-slate-200">
                    <p class="text-xs text-slate-400">{{ __('Selected period') }}</p>
                    <p class="mt-1 font-bold">{{ $fromDate }} → {{ $toDate }}</p>
                    <p class="mt-1 text-xs text-slate-400">{{ $timezone }}</p>
                </div>
            </div>
        </section>

        <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:grid-cols-[1fr_1fr_auto_auto]">
            <label class="text-sm">
                <span class="mb-1 block font-semibold text-slate-600 dark:text-slate-300">{{ __('From') }}</span>
                <input type="date" name="from" value="{{ $fromDate }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 dark:border-slate-700 dark:bg-slate-950">
            </label>
            <label class="text-sm">
                <span class="mb-1 block font-semibold text-slate-600 dark:text-slate-300">{{ __('To') }}</span>
                <input type="date" name="to" value="{{ $toDate }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 dark:border-slate-700 dark:bg-slate-950">
            </label>
            <button class="self-end rounded-xl bg-slate-950 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-950 dark:hover:bg-slate-200">{{ __('Apply') }}</button>
            <a href="{{ route('admin.reports.index') }}" class="self-end rounded-xl border border-slate-300 px-5 py-2.5 text-center text-sm font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('Reset') }}</a>
        </form>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                [__('Businesses'), $metrics['businesses'], 'admin.businesses.index'],
                [__('New businesses'), $metrics['newBusinesses'], 'admin.businesses.index'],
                [__('Active businesses'), $metrics['activeBusinesses'], 'admin.businesses.index'],
                [__('Suspended businesses'), $metrics['suspendedBusinesses'], 'admin.businesses.index'],
                [__('Bookings'), $metrics['bookings'], null],
                [__('Subscriptions started'), $metrics['subscriptionsStarted'], 'admin.subscriptions.index'],
                [__('Active subscriptions'), $metrics['activeSubscriptions'], 'admin.subscriptions.index'],
                [__('Over-limit businesses'), $metrics['overLimitBusinesses'], 'admin.usage.index'],
            ] as [$label, $value, $target])
                @if ($target)
                    <a href="{{ route($target) }}" class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-md dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-800">
                        <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                        <p class="mt-3 text-3xl font-black tracking-tight text-slate-950 dark:text-white">{{ number_format($value) }}</p>
                        <p class="mt-2 text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ __('Open details') }} →</p>
                    </a>
                @else
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                        <p class="mt-3 text-3xl font-black tracking-tight text-slate-950 dark:text-white">{{ number_format($value) }}</p>
                        <p class="mt-2 text-xs text-slate-400">{{ __('Across all workspaces') }}</p>
                    </article>
                @endif
            @endforeach
        </section>

        <section class="grid gap-4 xl:grid-cols-2">
            @foreach ([
                [$subscriptionRevenueByCurrency, __('Subscription revenue by currency'), __('Net payments received for platform subscriptions, after recorded refunds.'), 'payment_count', __('payments')],
                [$bookingRevenueByCurrency, __('Online booking collections by currency'), __('Customer booking payments confirmed by the provider, after recorded refunds.'), 'payment_count', __('payments')],
                [$usageRevenueByCurrency, __('Collected usage charges by currency'), __('Usage amounts from paid customer-usage periods.'), 'period_count', __('periods')],
                [$outstandingUsageChargesByCurrency, __('Outstanding usage charges by currency'), __('Open and invoiced usage amounts that have not been recorded as paid.'), 'period_count', __('periods')],
                [$platformRevenueByCurrency, __('Platform revenue by currency'), __('Subscription payments plus collected usage charges. Currency groups are never combined.'), null, null],
            ] as [$rows, $title, $description, $countKey, $countLabel])
                <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                        <h3 class="font-bold text-slate-900 dark:text-white">{{ $title }}</h3>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ $description }}</p>
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($rows as $row)
                            <div class="flex items-center justify-between gap-4 px-5 py-4">
                                <div>
                                    <p class="text-sm font-bold">{{ $row->currency }}</p>
                                    @if ($countKey)
                                        <p class="mt-1 text-xs text-slate-500">{{ number_format($row->{$countKey}) }} {{ $countLabel }}</p>
                                    @endif
                                </div>
                                <p class="text-lg font-black tabular-nums text-slate-950 dark:text-white">{{ $money((int) $row->total_minor, $row->currency) }}</p>
                            </div>
                        @empty
                            <p class="px-5 py-9 text-center text-sm text-slate-500">{{ __('No records for the selected period.') }}</p>
                        @endforelse
                    </div>
                </article>
            @endforeach
        </section>

        <p class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs leading-5 text-slate-500 dark:border-slate-800 dark:bg-slate-900">{{ __('All platform statistics are tenant-independent. Financial totals are grouped by currency; no implicit exchange rate or cross-currency addition is applied.') }} <span class="ms-1">{{ $fromDate }} → {{ $toDate }} · {{ $timezone }}</span></p>
    </div>
@endsection
