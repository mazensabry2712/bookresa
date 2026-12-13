@extends('layouts.dashboard')
@section('title', ($product ? __('app.inventory_ui.edit_product') : __('app.inventory_ui.create_product')).' — '.config('app.name', 'BookResa'))
@section('heading', $product ? __('app.inventory_ui.product_details') : __('app.inventory_ui.create_product'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
$canManage = auth()->user()?->can('inventory.products.manage') ?? false;
$isEditing = $product !== null;
$unitLocked = (bool) ($unitLocked ?? false);
$price = static fn (?int $minor): string => $minor === null ? '—' : number_format($minor / 100, 2);
$quantity = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');
$action = $isEditing
    ? route('inventory.products.update', ['tenant' => $tenant->slug, 'product' => $product])
    : route('inventory.products.store', ['tenant' => $tenant->slug]);
@endphp
<div class="mx-auto max-w-5xl space-y-6">
    @include('inventory.partials.navigation')
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('inventory.products.index', ['tenant' => $tenant->slug]) }}" class="text-sm font-semibold text-brand-indigo">← {{ __('app.inventory_ui.back_to_products') }}</a>
        @if($isEditing)
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $product->sku }} · {{ $quantity($product->stock_on_hand) }} {{ __('app.inventory_ui.'.$product->unit) }}</span>
        @endif
    </div>

    @if($isEditing && !$canManage)
        <section class="br-panel p-5 sm:p-7">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.product_summary') }}</p>
                    <h2 class="mt-2 text-2xl font-extrabold">{{ $localized($product->name) }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $product->sku }} @if($product->barcode)· {{ $product->barcode }}@endif</p>
                </div>
                <span class="rounded-full px-3 py-1.5 text-xs font-bold {{ $product->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $product->is_active ? __('app.inventory_ui.active') : __('app.inventory_ui.inactive') }}</span>
            </div>
            <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-2xl bg-slate-50 p-4 dark:bg-slate-900"><p class="text-xs text-slate-500">{{ __('app.inventory_ui.stock_on_hand') }}</p><p class="mt-2 text-xl font-extrabold tabular-nums">{{ $quantity($product->stock_on_hand) }} {{ __('app.inventory_ui.'.$product->unit) }}</p></div>
                <div class="rounded-2xl bg-slate-50 p-4 dark:bg-slate-900"><p class="text-xs text-slate-500">{{ __('app.inventory_ui.category') }}</p><p class="mt-2 font-bold">{{ $product->category ? $localized($product->category->name) : '—' }}</p></div>
                <div class="rounded-2xl bg-slate-50 p-4 dark:bg-slate-900"><p class="text-xs text-slate-500">{{ __('app.inventory_ui.cost_price') }}</p><p class="mt-2 font-bold tabular-nums">{{ $product->currency }} {{ $price($product->cost_minor) }}</p></div>
                <div class="rounded-2xl bg-slate-50 p-4 dark:bg-slate-900"><p class="text-xs text-slate-500">{{ __('app.inventory_ui.selling_price') }}</p><p class="mt-2 font-bold tabular-nums">{{ $product->selling_price_minor === null ? '—' : $product->currency.' '.$price($product->selling_price_minor) }}</p></div>
            </div>
            <p class="mt-5 rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-500 dark:border-slate-700">{{ __('app.inventory_ui.view_only') }}</p>
        </section>
    @elseif($canManage)
        <section class="br-panel p-5 sm:p-7">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.products') }}</p>
                <h2 class="mt-2 text-2xl font-extrabold">{{ $isEditing ? __('app.inventory_ui.edit_product') : __('app.inventory_ui.create_product') }}</h2>
                <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.product_form_help') }}</p>
            </div>
            <form method="POST" action="{{ $action }}" class="mt-6 space-y-5">
                @csrf
                @if($isEditing) @method('PUT') @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach([
                        ['name_en', 'name_english', data_get($product?->name, 'en'), 160],
                        ['name_ar', 'name_arabic', data_get($product?->name, 'ar'), 160],
                        ['sku', 'sku', $product?->sku, 64],
                        ['barcode', 'barcode', $product?->barcode, 64],
                    ] as [$field, $label, $value, $max])
                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.inventory_ui.'.$label) }}</span>
                            <input name="{{ $field }}" type="text" maxlength="{{ $max }}" value="{{ old($field, $value) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                            @error($field)<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                        </label>
                    @endforeach
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.category') }}</span>
                        <select name="category_id" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                            <option value="">{{ __('app.inventory_ui.no_category') }}</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) old('category_id', $product?->category_id) === (string) $category->id)>{{ data_get($category->name, app()->getLocale(), data_get($category->name, 'en')) }}</option>
                            @endforeach
                        </select>
                        @error('category_id')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.unit') }}</span>
                        <select name="unit" @disabled($unitLocked) class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                            @foreach(['piece', 'pack', 'box', 'kg', 'g', 'liter', 'ml', 'meter', 'set'] as $unit)
                                <option value="{{ $unit }}" @selected(old('unit', $product?->unit ?? 'piece') === $unit)>{{ __('app.inventory_ui.'.$unit) }}</option>
                            @endforeach
                        </select>
                        @if($unitLocked)
                            <input type="hidden" name="unit" value="{{ $product->unit }}">
                            <span class="block text-xs text-slate-500">{{ __('app.inventory_ui.unit_change_locked') }}</span>
                        @endif
                        @error('unit')<span class="block text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.cost_price') }}</span>
                        <input name="cost_price" type="number" min="0" step="0.01" required value="{{ old('cost_price', $product?->cost_minor !== null ? number_format($product->cost_minor / 100, 2, '.', '') : '0.00') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @error('cost_price')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.selling_price') }}</span>
                        <input name="selling_price" type="number" min="0" step="0.01" value="{{ old('selling_price', $product?->selling_price_minor !== null ? number_format($product->selling_price_minor / 100, 2, '.', '') : '') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @error('selling_price')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.currency') }}</span>
                        <input name="currency" minlength="3" maxlength="3" value="{{ old('currency', $product?->currency ?? 'EGP') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 uppercase dark:border-slate-700 dark:bg-slate-950">
                        @error('currency')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.reorder_level') }}</span>
                        <input name="reorder_level" type="number" min="0" max="99999999999.999" step="0.001" required value="{{ old('reorder_level', rtrim(rtrim(number_format((float) ($product?->reorder_level ?? 0), 3, '.', ''), '0'), '.')) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        <span class="text-xs text-slate-500">{{ __('app.inventory_ui.reorder_help') }}</span>
                        @error('reorder_level')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm sm:col-span-2">
                        <span class="font-semibold">{{ __('app.inventory_ui.description_english') }}</span>
                        <textarea name="description_en" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('description_en', data_get($product?->description, 'en')) }}</textarea>
                    </label>
                    <label class="space-y-1.5 text-sm sm:col-span-2">
                        <span class="font-semibold">{{ __('app.inventory_ui.description_arabic') }}</span>
                        <textarea name="description_ar" dir="rtl" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('description_ar', data_get($product?->description, 'ar')) }}</textarea>
                    </label>
                </div>
                <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-800">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product?->is_active ?? true))>
                    <span><span class="block font-semibold">{{ __('app.inventory_ui.active_product') }}</span><span class="text-xs text-slate-500">{{ __('app.inventory_ui.active_product_help') }}</span></span>
                </label>
                <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:justify-end">
                    <a href="{{ route('inventory.products.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
                    <button class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ $isEditing ? __('app.inventory_ui.update_product') : __('app.inventory_ui.save_product') }}</button>
                </div>
            </form>
        </section>
    @endif

    @if($isEditing && $canManage)
        <section class="br-panel p-5 sm:p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-bold">{{ __('app.inventory_ui.stock_actions') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.product_saved_help') }}</p>
                </div>
                <strong class="text-xl tabular-nums">{{ $quantity($product->stock_on_hand) }} {{ __('app.inventory_ui.'.$product->unit) }}</strong>
            </div>
            <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @can('inventory.stock.receive')
                    <a href="{{ route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'receipt', 'product' => $product->id]) }}" class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 font-bold text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/20 dark:text-emerald-300">{{ __('app.inventory_ui.new_receipt') }}</a>
                @endcan
                @can('inventory.stock.issue')
                    <a href="{{ route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'issue', 'product' => $product->id]) }}" class="rounded-2xl border border-rose-200 bg-rose-50/60 p-4 font-bold text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/20 dark:text-rose-300">{{ __('app.inventory_ui.new_issue') }}</a>
                @endcan
                @can('inventory.stock.adjust')
                    <a href="{{ route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'adjustment', 'product' => $product->id]) }}" class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 font-bold text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/20 dark:text-amber-300">{{ __('app.inventory_ui.new_adjustment') }}</a>
                @endcan
                @can('inventory.reports.view')
                    <a href="{{ route('inventory.movements.index', ['tenant' => $tenant->slug, 'search' => $product->sku]) }}" class="rounded-2xl border border-slate-200 p-4 font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200">{{ __('app.inventory_ui.view_movement_history') }}</a>
                @endcan
            </div>
        </section>
    @endif
</div>
@endsection
