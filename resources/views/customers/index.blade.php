@extends('layouts.dashboard')

@section('title', __('app.customer_ui.customers').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.customer_ui.customers'))

@section('content')
    <div class="space-y-6">
        <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-brand-indigo">{{ __('app.customer_ui.workspace_operations') }}</p>
                <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-950 dark:text-white">{{ __('app.customer_ui.customers') }}</h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.customer_ui.list_help') }}</p>
            </div>
            @can('customers.create')
                <a href="#customer-form" class="inline-flex min-h-11 w-full shrink-0 items-center justify-center rounded-xl bg-brand-indigo px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2 sm:w-auto">
                    {{ __('app.customer_ui.add_customer') }}
                </a>
            @endcan
        </section>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="{{ __('app.customer_ui.customers_overview') }}">
            <article class="br-panel p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.customer_ui.total_customers') }}</p>
                        <p class="mt-2 text-3xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($customerStats['total']) }}</p>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.customer_ui.total_customers_help') }}</p>
                    </div>
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-brand-navy dark:bg-slate-800 dark:text-indigo-300" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="9" cy="8" r="3"/>
                            <path stroke-linecap="round" d="M3.5 19a5.5 5.5 0 0 1 11 0M16 5.5a3 3 0 0 1 0 5.8M17 14a5 5 0 0 1 3.5 4.7"/>
                        </svg>
                    </span>
                </div>
            </article>

            <article class="br-panel p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.customer_ui.vip_customers') }}</p>
                        <p class="mt-2 text-3xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($customerStats['vip']) }}</p>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.customer_ui.vip_customers_help') }}</p>
                    </div>
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3Z"/>
                        </svg>
                    </span>
                </div>
            </article>

            <article class="br-panel p-5 sm:col-span-2 xl:col-span-1">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.customer_ui.customers_with_bookings') }}</p>
                        <p class="mt-2 text-3xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($customerStats['withBookings']) }}</p>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.customer_ui.customers_with_bookings_help') }}</p>
                    </div>
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <rect x="3.5" y="5" width="17" height="15" rx="2"/>
                            <path stroke-linecap="round" d="M7.5 3.5v3M16.5 3.5v3M3.5 9.5h17M8 14h3m2 0h3"/>
                        </svg>
                    </span>
                </div>
            </article>
        </section>

        @can('customers.create')
            <section id="customer-form" class="br-panel scroll-mt-6 p-5 sm:p-6">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.customer_ui.new_record') }}</p>
                    <h3 class="mt-2 text-xl font-bold text-slate-950 dark:text-white">{{ __('app.customer_ui.add_customer') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.customer_ui.add_help') }}</p>
                </div>

                <form method="POST" action="{{ route('customers.store', ['tenant' => $tenant->slug]) }}" class="mt-5 grid gap-4 lg:grid-cols-3">
                    @csrf
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.customer_ui.name') }}</span>
                        <input name="name" type="text" value="{{ old('name') }}" required maxlength="160" autocomplete="name"
                               class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.customer_ui.phone') }}</span>
                        <input name="phone" type="tel" value="{{ old('phone') }}" inputmode="tel" autocomplete="tel"
                               class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.customer_ui.email') }}</span>
                        <input name="email" type="email" value="{{ old('email') }}" autocomplete="email"
                               class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </label>

                    <div class="flex flex-col gap-4 border-t border-slate-200 pt-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between lg:col-span-3">
                        <label class="flex cursor-pointer items-start gap-3 text-sm">
                            <input type="hidden" name="is_vip" value="0">
                            <input type="checkbox" name="is_vip" value="1" @checked(old('is_vip')) class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-indigo focus:ring-brand-indigo dark:border-slate-600 dark:bg-slate-950">
                            <span>
                                <span class="block font-semibold text-slate-800 dark:text-slate-100">{{ __('app.customer_ui.vip_customer') }}</span>
                                <span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __('app.customer_ui.vip_customer_help') }}</span>
                            </span>
                        </label>
                        <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2 sm:w-auto">
                            {{ __('app.customer_ui.save_customer') }}
                        </button>
                    </div>
                </form>
            </section>
        @endcan

        <section class="br-panel overflow-hidden">
            <div class="flex flex-col gap-4 border-b border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-5">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.customer_ui.customer_list') }}</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ __('app.customer_ui.customer_list_help') }}</p>
                    </div>
                    <p class="text-xs font-semibold tabular-nums text-slate-500">{{ __('app.customer_ui.results_found', ['count' => number_format($customers->total())]) }}</p>
                </div>

                <form method="GET" action="{{ route('customers.index', ['tenant' => $tenant->slug]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_12rem_auto]">
                    <label class="sr-only" for="customer-search">{{ __('app.customer_ui.search') }}</label>
                    <input id="customer-search" name="search" value="{{ $search }}" type="search"
                           placeholder="{{ __('app.customer_ui.search_placeholder') }}"
                           class="min-h-11 min-w-0 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <label class="sr-only" for="customer-vip-filter">{{ __('app.customer_ui.customer_type') }}</label>
                    <select id="customer-vip-filter" name="vip"
                            class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200">
                        <option value="all" @selected($vipFilter === 'all')>{{ __('app.customer_ui.all_customers') }}</option>
                        <option value="vip" @selected($vipFilter === 'vip')>{{ __('app.customer_ui.vip_customers') }}</option>
                        <option value="regular" @selected($vipFilter === 'regular')>{{ __('app.customer_ui.regular_customers') }}</option>
                    </select>
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-bold text-white transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2">
                        {{ __('app.customer_ui.apply_filters') }}
                    </button>
                </form>
                @if ($search !== '' || $vipFilter !== 'all')
                    <div>
                        <a href="{{ route('customers.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-9 items-center text-sm font-semibold text-brand-indigo hover:text-indigo-700 dark:text-indigo-300 dark:hover:text-indigo-200">
                            {{ __('app.customer_ui.clear_filters') }}
                        </a>
                    </div>
                @endif
            </div>

            <div class="grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($customers as $customer)
                    <a href="{{ route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]) }}"
                       class="group block min-w-0 rounded-2xl border border-slate-200 bg-white p-4 transition duration-200 hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-800 dark:hover:bg-slate-900/80">
                        <div class="flex min-w-0 items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-3">
                                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-sm font-extrabold text-brand-navy dark:bg-slate-800 dark:text-indigo-300">
                                    {{ str($customer->name)->substr(0, 1)->upper() }}
                                </div>
                                <div class="min-w-0">
                                    <h4 class="break-words font-bold text-slate-950 group-hover:text-brand-indigo dark:text-white dark:group-hover:text-indigo-300">{{ $customer->name }}</h4>
                                    @if ($customer->is_vip)
                                        <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                                            <span aria-hidden="true">★</span>
                                            {{ __('app.customer_ui.vip_customer') }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <span class="br-direction-arrow shrink-0 text-lg text-slate-300 transition group-hover:text-brand-indigo dark:text-slate-600" aria-hidden="true">→</span>
                        </div>

                        <div class="mt-4 min-h-12 space-y-1.5 text-sm text-slate-500 dark:text-slate-400">
                            @if ($customer->phone)
                                <p class="break-all">{{ $customer->phone }}</p>
                            @endif
                            @if ($customer->email)
                                <p class="break-all">{{ $customer->email }}</p>
                            @endif
                            @if (! $customer->phone && ! $customer->email)
                                <p class="italic">{{ __('app.customer_ui.no_contact_details') }}</p>
                            @endif
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.customer_ui.bookings') }}</p>
                                <p class="mt-1 text-lg font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($customer->bookings_count) }}</p>
                            </div>
                            <div class="text-end">
                                <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.customer_ui.last_seen') }}</p>
                                <p class="mt-1 text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $customer->last_seen_at?->diffForHumans() ?? '—' }}</p>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="col-span-full px-5 py-12">
                        <div class="mx-auto max-w-md text-center">
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-soft text-brand-navy dark:bg-slate-800 dark:text-indigo-300" aria-hidden="true">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <circle cx="9" cy="8" r="3"/>
                                    <path stroke-linecap="round" d="M3.5 19a5.5 5.5 0 0 1 11 0M16 5.5a3 3 0 0 1 0 5.8M17 14a5 5 0 0 1 3.5 4.7"/>
                                </svg>
                            </div>
                            <h4 class="mt-4 font-semibold text-slate-950 dark:text-white">
                                {{ ($search !== '' || $vipFilter !== 'all') ? __('app.customer_ui.no_filtered_customers') : __('app.customer_ui.no_customers') }}
                            </h4>
                            <p class="mt-1 text-sm leading-6 text-slate-500">
                                {{ ($search !== '' || $vipFilter !== 'all') ? __('app.customer_ui.no_filtered_customers_help') : __('app.customer_ui.no_customers_help') }}
                            </p>
                            @if ($search !== '' || $vipFilter !== 'all')
                                <a href="{{ route('customers.index', ['tenant' => $tenant->slug]) }}"
                                   class="mt-4 inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                    {{ __('app.customer_ui.clear_filters') }}
                                </a>
                            @elseif (auth()->user()?->can('customers.create'))
                                <a href="#customer-form" class="mt-4 inline-flex min-h-10 items-center justify-center rounded-xl bg-brand-indigo px-4 py-2 text-sm font-bold text-white transition hover:bg-indigo-600">
                                    {{ __('app.customer_ui.add_customer') }}
                                </a>
                            @endif
                        </div>
                    </div>
                @endforelse
            </div>

            @if ($customers->hasPages())
                <div class="border-t border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-5">
                    {{ $customers->links() }}
                </div>
            @endif
        </section>
    </div>
@endsection
