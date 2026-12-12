@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.stock_entry').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.stock_entry'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
$isAdjustment = $movementType === 'adjustment';
$quantityField = $isAdjustment ? 'counted_quantity' : 'quantity';
@endphp
<div class="mx-auto max-w-3xl space-y-6">
    @include('inventory.partials.navigation')
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.stock_entry') }}</p>
            <h2 class="mt-2 text-2xl font-extrabold">{{ __('app.inventory_ui.'.$operation['title']) }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.movement_form_help') }}</p>
        </div>
        <a href="{{ route('inventory.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 items-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
    </div>

    @if($products->isEmpty())
        <section class="br-panel px-5 py-12 text-center">
            <h3 class="font-bold">{{ __('app.inventory_ui.no_active_products') }}</h3>
            <p class="mt-2 text-sm text-slate-500">{{ __('app.inventory_ui.no_active_products_help') }}</p>
            @can('inventory.products.manage')
                <a href="{{ route('inventory.products.create', ['tenant' => $tenant->slug]) }}" class="mt-4 inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">+ {{ __('app.inventory_ui.new_product') }}</a>
            @endcan
        </section>
    @else
        <section class="br-panel p-5 sm:p-7">
            <form method="POST" action="{{ route('inventory.stock.store', ['tenant' => $tenant->slug, 'type' => $movementType]) }}" class="space-y-5">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
                <label class="block space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.select_warehouse') }}</span>
                    <select name="warehouse_id" required class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @foreach($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id', $selectedWarehouse->id) === (int) $warehouse->id)>{{ data_get($warehouse->name, app()->getLocale()) ?? data_get($warehouse->name, 'en') }} · {{ $warehouse->code }}{{ (int) $warehouse->id === (int) $selectedWarehouse->id ? ' · '.__('app.inventory_ui.warehouse_default') : '' }}</option>
                        @endforeach
                    </select>
                    @error('warehouse_id')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <label class="block space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.select_product') }}</span>
                    <select name="product_id" required class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        <option value="">{{ __('app.inventory_ui.select_product_help') }}</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" @selected((string) old('product_id', $selectedProduct?->id) === (string) $product->id)>{{ $localized($product->name) }} · {{ $product->sku }} · {{ rtrim(rtrim(number_format((float) $product->stock_on_hand, 3, '.', ','), '0'), '.') }} {{ __('app.inventory_ui.'.$product->unit) }}</option>
                        @endforeach
                    </select>
                    @error('product_id')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                @if($selectedProduct)
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900">
                        <p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.selected_warehouse_balance') }}</p>
                        <p class="mt-1 text-2xl font-extrabold tabular-nums">{{ rtrim(rtrim(number_format((float) $selectedWarehouseBalance, 3, '.', ','), '0'), '.') }} {{ __('app.inventory_ui.'.$selectedProduct->unit) }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $localized($selectedProduct->name) }} · {{ $selectedProduct->sku }} · {{ __('app.inventory_ui.total_product_balance') }}: {{ rtrim(rtrim(number_format((float) $selectedProduct->stock_on_hand, 3, '.', ','), '0'), '.') }}</p>
                    </div>
                @endif
                <label class="block space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.'.$quantityField) }}</span>
                    <input name="{{ $quantityField }}" type="number" min="{{ $isAdjustment ? '0' : '0.001' }}" max="99999999999.999" step="0.001" required value="{{ old($quantityField) }}" class="min-h-12 w-full rounded-xl border border-slate-300 px-3.5 text-lg font-semibold tabular-nums dark:border-slate-700 dark:bg-slate-950">
                    @if($isAdjustment)<span class="block text-xs text-slate-500">{{ __('app.inventory_ui.counted_quantity_help') }}</span>@endif
                    @error($quantityField)<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.external_reference') }}</span>
                        <input name="external_reference" maxlength="120" value="{{ old('external_reference') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @error('external_reference')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="block space-y-1.5 text-sm sm:col-span-2">
                        <span class="font-semibold">{{ __('app.inventory_ui.notes') }}</span>
                        <textarea name="notes" rows="3" maxlength="1500" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('notes') }}</textarea>
                        @error('notes')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                </div>
                <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:justify-end">
                    <a href="{{ route('inventory.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.record_'.$movementType) }}</button>
                </div>
            </form>
        </section>
    @endif
</div>
@endsection
