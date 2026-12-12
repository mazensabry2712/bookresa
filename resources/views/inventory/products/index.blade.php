@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.products').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.products'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
$quantity = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.title') }}</p>
            <h2 class="mt-2 text-2xl font-extrabold tracking-tight">{{ __('app.inventory_ui.products') }}</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.products_page_help') }}</p>
        </div>
        @can('inventory.products.manage')
            <a href="{{ route('inventory.products.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white shadow-sm">+ {{ __('app.inventory_ui.new_product') }}</a>
        @endcan
    </section>
    <section class="br-panel overflow-hidden">
        <div class="space-y-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h3 class="font-bold">{{ __('app.inventory_ui.product_list') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.product_list_help') }}</p>
                </div>
                <p class="text-xs font-semibold tabular-nums text-slate-500">{{ __('app.inventory_ui.results_found', ['count' => number_format($products->total())]) }}</p>
            </div>
            <form method="GET" action="{{ route('inventory.products.index', ['tenant' => $tenant->slug]) }}" class="grid gap-2 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_13rem_12rem_auto_auto]">
                <label class="sr-only" for="inventory-search">{{ __('app.inventory_ui.search') }}</label>
                <input id="inventory-search" name="search" value="{{ $search }}" type="search" placeholder="{{ __('app.inventory_ui.search_placeholder') }}" class="min-h-11 rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                <label class="sr-only" for="inventory-category-filter">{{ __('app.inventory_ui.category') }}</label>
                <select id="inventory-category-filter" name="category" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="">{{ __('app.inventory_ui.all_categories') }}</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected($categoryFilter === (string) $category->id)>{{ $localized($category->name) }}</option>
                    @endforeach
                </select>
                <label class="sr-only" for="inventory-status-filter">{{ __('app.inventory_ui.status') }}</label>
                <select id="inventory-status-filter" name="status" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="all" @selected($statusFilter === 'all')>{{ __('app.inventory_ui.all_statuses') }}</option>
                    <option value="active" @selected($statusFilter === 'active')>{{ __('app.inventory_ui.active') }}</option>
                    <option value="inactive" @selected($statusFilter === 'inactive')>{{ __('app.inventory_ui.inactive') }}</option>
                    <option value="low" @selected($statusFilter === 'low')>{{ __('app.inventory_ui.low_stock') }}</option>
                    <option value="out" @selected($statusFilter === 'out')>{{ __('app.inventory_ui.out_of_stock') }}</option>
                </select>
                <button type="submit" class="min-h-11 rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.apply_filters') }}</button>
                <a href="{{ route('inventory.products.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.clear_filters') }}</a>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[900px] w-full text-start text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 dark:bg-slate-900/70">
                    <tr>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.product') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.category') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.stock_on_hand') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.cost_price') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.selling_price') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.status') }}</th>
                        <th class="px-4 py-3 text-end">{{ __('app.inventory_ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($products as $product)
                        <tr class="transition hover:bg-slate-50/80 dark:hover:bg-slate-900/50">
                            <td class="px-4 py-3">
                                <a href="{{ route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product]) }}" class="font-bold text-brand-indigo">{{ $localized($product->name) }}</a>
                                <p class="mt-1 text-xs text-slate-500">{{ $product->sku }} @if($product->barcode)· {{ $product->barcode }}@endif</p>
                            </td>
                            <td class="px-4 py-3">{{ $product->category ? $localized($product->category->name) : '—' }}</td>
                            <td class="px-4 py-3">
                                <p class="font-bold tabular-nums">{{ $quantity($product->stock_on_hand) }} {{ __('app.inventory_ui.'.$product->unit) }}</p>
                                @if($product->isOutOfStock())
                                    <span class="text-xs font-semibold text-rose-600">{{ __('app.inventory_ui.out_of_stock') }}</span>
                                @elseif($product->isLowStock())
                                    <span class="text-xs font-semibold text-amber-700">{{ __('app.inventory_ui.low_stock') }}</span>
                                @else
                                    <span class="text-xs text-slate-500">{{ __('app.inventory_ui.in_stock') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 tabular-nums">{{ $product->currency }} {{ number_format($product->cost_minor / 100, 2) }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $product->selling_price_minor === null ? '—' : $product->currency.' '.number_format($product->selling_price_minor / 100, 2) }}</td>
                            <td class="px-4 py-3">{{ $product->is_active ? __('app.inventory_ui.active') : __('app.inventory_ui.inactive') }}</td>
                            <td class="px-4 py-3 text-end">
                                <a href="{{ route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product]) }}" class="font-semibold text-brand-indigo">{{ auth()->user()?->can('inventory.products.manage') ? __('app.inventory_ui.edit') : __('app.inventory_ui.view') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-14 text-center">
                                <p class="font-semibold">{{ __('app.inventory_ui.no_products') }}</p>
                                <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.no_products_help') }}</p>
                                @can('inventory.products.manage')
                                    <a href="{{ route('inventory.products.create', ['tenant' => $tenant->slug]) }}" class="mt-4 inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">+ {{ __('app.inventory_ui.new_product') }}</a>
                                @endcan
                            </td>
                        </tr>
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
