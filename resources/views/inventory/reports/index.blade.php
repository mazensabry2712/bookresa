@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.reports').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.reports'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
$quantity = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.title') }}</p>
            <h2 class="mt-2 text-2xl font-extrabold">{{ __('app.inventory_ui.stock_health') }}</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.reports_page_help') }}</p>
        </div>
        <a href="{{ route('inventory.movements.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 items-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.movement_history') }}</a>
    </section>
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <a href="{{ route('inventory.reports.index', ['tenant' => $tenant->slug, 'status' => 'all']) }}" class="br-panel p-4 transition hover:-translate-y-0.5 hover:shadow-sm">
            <p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.active_products') }}</p>
            <p class="mt-2 text-3xl font-extrabold tabular-nums">{{ number_format($stats['active']) }}</p>
            <span class="mt-2 block text-xs font-semibold text-brand-indigo">{{ __('app.inventory_ui.all_stock') }}</span>
        </a>
        <a href="{{ route('inventory.reports.index', ['tenant' => $tenant->slug, 'status' => 'low']) }}" class="br-panel p-4 transition hover:-translate-y-0.5 hover:shadow-sm">
            <p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.low_stock_products') }}</p>
            <p class="mt-2 text-3xl font-extrabold tabular-nums text-amber-700">{{ number_format($stats['low']) }}</p>
            <span class="mt-2 block text-xs font-semibold text-brand-indigo">{{ __('app.inventory_ui.view_all') }}</span>
        </a>
        <a href="{{ route('inventory.reports.index', ['tenant' => $tenant->slug, 'status' => 'out']) }}" class="br-panel p-4 transition hover:-translate-y-0.5 hover:shadow-sm">
            <p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.out_of_stock_products') }}</p>
            <p class="mt-2 text-3xl font-extrabold tabular-nums text-rose-700">{{ number_format($stats['out']) }}</p>
            <span class="mt-2 block text-xs font-semibold text-brand-indigo">{{ __('app.inventory_ui.view_all') }}</span>
        </a>
    </section>
    <section class="br-panel p-5 sm:p-6">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="font-bold">{{ __('app.inventory_ui.stock_value_by_currency') }}</h3>
                <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.stock_value_help') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach($stockValueByCurrency as $value)
                    <span class="rounded-xl bg-slate-100 px-3 py-2 text-sm font-bold tabular-nums dark:bg-slate-800">{{ $value->currency }} {{ number_format((float) $value->value_minor / 100, 2) }}</span>
                @endforeach
            </div>
        </div>
    </section>
    <section class="br-panel overflow-hidden">
        <div class="space-y-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h3 class="font-bold">{{ __('app.inventory_ui.stock_health') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.stock_health_help') }}</p>
                </div>
                <span class="text-xs text-slate-500">{{ __('app.inventory_ui.results_found', ['count' => number_format($products->total())]) }}</span>
            </div>
            <form method="GET" action="{{ route('inventory.reports.index', ['tenant' => $tenant->slug]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_14rem_auto_auto]">
                <input type="search" name="search" value="{{ $search }}" placeholder="{{ __('app.inventory_ui.search_placeholder') }}" class="min-h-11 rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                <select name="status" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="all" @selected($statusFilter === 'all')>{{ __('app.inventory_ui.all_statuses') }}</option>
                    <option value="low" @selected($statusFilter === 'low')>{{ __('app.inventory_ui.low_stock') }}</option>
                    <option value="out" @selected($statusFilter === 'out')>{{ __('app.inventory_ui.out_of_stock') }}</option>
                </select>
                <button class="min-h-11 rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.apply_filters') }}</button>
                <a href="{{ route('inventory.reports.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.clear_filters') }}</a>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[760px] w-full text-start text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 dark:bg-slate-900/70">
                    <tr>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.product') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.category') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.stock_on_hand') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.reorder_level') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.status') }}</th>
                        <th class="px-4 py-3 text-end">{{ __('app.inventory_ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($products as $product)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product]) }}" class="font-bold text-brand-indigo">{{ $localized($product->name) }}</a><p class="mt-1 text-xs text-slate-500">{{ $product->sku }}</p></td>
                            <td class="px-4 py-3">{{ $product->category ? $localized($product->category->name) : '—' }}</td>
                            <td class="px-4 py-3 font-bold tabular-nums">{{ $quantity($product->stock_on_hand) }} {{ __('app.inventory_ui.'.$product->unit) }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $quantity($product->reorder_level) }}</td>
                            <td class="px-4 py-3">
                                @if($product->isOutOfStock())
                                    <span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-bold text-rose-700">{{ __('app.inventory_ui.out_of_stock') }}</span>
                                @elseif($product->isLowStock())
                                    <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">{{ __('app.inventory_ui.low_stock') }}</span>
                                @else
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-700">{{ __('app.inventory_ui.in_stock') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end"><a href="{{ route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product]) }}" class="font-semibold text-brand-indigo">{{ __('app.inventory_ui.view') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-14 text-center"><p class="font-semibold">{{ __('app.inventory_ui.stock_report_empty') }}</p><p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.stock_report_empty_help') }}</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($products->hasPages())
            <div class="border-t border-slate-200 px-4 py-4 dark:border-slate-800">{{ $products->links() }}</div>
        @endif
    </section>
</div>
@endsection
