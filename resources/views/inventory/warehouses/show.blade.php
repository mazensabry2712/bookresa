@extends('layouts.dashboard')
@section('title', data_get($warehouse->name, app()->getLocale()).' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.warehouse_balance'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
$quantity = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <a href="{{ route('inventory.warehouses.index', ['tenant' => $tenant->slug]) }}" class="text-sm font-semibold text-brand-indigo">← {{ __('app.inventory_ui.warehouses') }}</a>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <h2 class="text-2xl font-extrabold">{{ $localized($warehouse->name) }}</h2>
                @if((int) $warehouse->id === (int) $defaultWarehouse->id)
                    <span class="rounded-full bg-brand-indigo/10 px-2.5 py-1 text-xs font-bold text-brand-indigo">{{ __('app.inventory_ui.warehouse_default') }}</span>
                @endif
            </div>
            <p class="mt-2 text-sm text-slate-500">{{ $warehouse->code }} · {{ collect([$warehouse->city, $warehouse->address])->filter()->join(' · ') }}</p>
        </div>
        @can('inventory.products.manage')
            <a href="{{ route('inventory.warehouses.edit', ['tenant' => $tenant->slug, 'warehouse' => $warehouse]) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.edit_warehouse') }}</a>
        @endcan
    </section>

    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <article class="br-panel p-4">
            <p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.warehouse_status') }}</p>
            <p class="mt-2 text-lg font-extrabold">{{ $warehouse->is_active ? __('app.inventory_ui.active') : __('app.inventory_ui.inactive') }}</p>
        </article>
        <article class="br-panel p-4">
            <p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.warehouse_product_balances') }}</p>
            <p class="mt-2 text-lg font-extrabold tabular-nums">{{ number_format($products->total()) }}</p>
        </article>
        @foreach($totalsByCurrency as $total)
            <article class="br-panel p-4">
                <p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.estimated_stock_value') }} · {{ $total->currency }}</p>
                <p class="mt-2 text-lg font-extrabold tabular-nums">{{ number_format($total->value_minor / 100, 2) }}</p>
            </article>
        @endforeach
    </section>

    <section class="br-panel overflow-hidden">
        <div class="space-y-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
            <div>
                <h3 class="font-bold">{{ __('app.inventory_ui.warehouse_product_balances') }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.warehouse_location_help') }}</p>
            </div>
            <form method="GET" action="{{ route('inventory.warehouses.show', ['tenant' => $tenant->slug, 'warehouse' => $warehouse]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_12rem_auto_auto]">
                <label class="sr-only" for="warehouse-product-search">{{ __('app.inventory_ui.search') }}</label>
                <input id="warehouse-product-search" name="search" type="search" value="{{ $search }}" placeholder="{{ __('app.inventory_ui.search_placeholder') }}" class="min-h-11 rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                <label class="sr-only" for="warehouse-product-status">{{ __('app.inventory_ui.status') }}</label>
                <select id="warehouse-product-status" name="status" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="all" @selected($statusFilter === 'all')>{{ __('app.inventory_ui.all_warehouse_products') }}</option>
                    <option value="stocked" @selected($statusFilter === 'stocked')>{{ __('app.inventory_ui.warehouse_stocked') }}</option>
                    <option value="out" @selected($statusFilter === 'out')>{{ __('app.inventory_ui.warehouse_out') }}</option>
                </select>
                <button class="min-h-11 rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.apply_filters') }}</button>
                <a href="{{ route('inventory.warehouses.show', ['tenant' => $tenant->slug, 'warehouse' => $warehouse]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.clear_filters') }}</a>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[760px] w-full text-start text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 dark:bg-slate-900/70">
                    <tr>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.product') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.warehouse_balance') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.total_product_balance') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.reorder_level') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.cost_price') }}</th>
                        <th class="px-4 py-3 text-end">{{ __('app.inventory_ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($products as $product)
                        <tr>
                            <td class="px-4 py-4">
                                <a href="{{ route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product->id]) }}" class="font-bold text-brand-indigo">{{ $localized($product->name) }}</a>
                                <p class="mt-1 text-xs text-slate-500">{{ $product->sku }} · {{ __('app.inventory_ui.'.$product->unit) }}</p>
                            </td>
                            <td class="px-4 py-4 font-extrabold tabular-nums">{{ $quantity($product->selected_warehouse_stock) }}</td>
                            <td class="px-4 py-4 tabular-nums">{{ $quantity($product->stock_on_hand) }}</td>
                            <td class="px-4 py-4 tabular-nums">{{ $quantity($product->reorder_level) }}</td>
                            <td class="px-4 py-4 tabular-nums">{{ $product->currency }} {{ number_format($product->cost_minor / 100, 2) }}</td>
                            <td class="px-4 py-4 text-end">
                                <a href="{{ route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'receipt', 'product' => $product->id, 'warehouse' => $warehouse->id]) }}" class="font-semibold text-brand-indigo">{{ __('app.inventory_ui.stock_entry') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-12 text-center"><p class="font-semibold">{{ __('app.inventory_ui.warehouse_no_products') }}</p><p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.warehouse_no_products_help') }}</p></td></tr>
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
