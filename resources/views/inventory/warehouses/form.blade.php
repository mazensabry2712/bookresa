@extends('layouts.dashboard')
@section('title', ($warehouse ? __('app.inventory_ui.edit_warehouse') : __('app.inventory_ui.new_warehouse')).' — '.config('app.name', 'BookResa'))
@section('heading', $warehouse ? __('app.inventory_ui.edit_warehouse') : __('app.inventory_ui.new_warehouse'))
@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    @include('inventory.partials.navigation')
    <section class="br-panel p-5 sm:p-7">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.warehouses') }}</p>
            <h2 class="mt-2 text-2xl font-extrabold">{{ $warehouse ? __('app.inventory_ui.edit_warehouse') : __('app.inventory_ui.new_warehouse') }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.warehouse_stock_help') }}</p>
        </div>

        <form method="POST" action="{{ $warehouse ? route('inventory.warehouses.update', ['tenant' => $tenant->slug, 'warehouse' => $warehouse]) : route('inventory.warehouses.store', ['tenant' => $tenant->slug]) }}" class="mt-7 space-y-5">
            @csrf
            @if($warehouse) @method('PUT') @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.warehouse_code') }} *</span>
                    <input name="code" required maxlength="32" dir="ltr" value="{{ old('code', $warehouse?->code) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 uppercase dark:border-slate-700 dark:bg-slate-950">
                    @error('code')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <label class="block space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.warehouse_city') }}</span>
                    <input name="city" maxlength="120" value="{{ old('city', $warehouse?->city) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                    @error('city')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <label class="block space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.name_english') }} *</span>
                    <input name="name_en" required maxlength="160" dir="ltr" value="{{ old('name_en', $warehouse ? data_get($warehouse->name, 'en') : '') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                    @error('name_en')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <label class="block space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.name_arabic') }} *</span>
                    <input name="name_ar" required maxlength="160" value="{{ old('name_ar', $warehouse ? data_get($warehouse->name, 'ar') : '') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                    @error('name_ar')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <label class="block space-y-1.5 text-sm sm:col-span-2">
                    <span class="font-semibold">{{ __('app.inventory_ui.warehouse_address') }}</span>
                    <textarea name="address" rows="3" maxlength="2000" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('address', $warehouse?->address) }}</textarea>
                    @error('address')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
            </div>

            <div class="space-y-3 rounded-2xl border border-slate-200 p-4 dark:border-slate-800">
                <label class="flex items-start gap-3">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $warehouse?->is_active ?? true)) class="mt-1 rounded border-slate-300 text-brand-indigo focus:ring-brand-indigo">
                    <span>
                        <span class="block text-sm font-semibold">{{ __('app.inventory_ui.warehouse_active') }}</span>
                        <span class="mt-1 block text-xs leading-5 text-slate-500">{{ __('app.inventory_ui.warehouse_stock_help') }}</span>
                    </span>
                </label>
                <label class="flex items-start gap-3">
                    <input type="hidden" name="make_default" value="0">
                    <input type="checkbox" name="make_default" value="1" @checked(old('make_default', $warehouse && (int) $warehouse->id === (int) $defaultWarehouse->id)) class="mt-1 rounded border-slate-300 text-brand-indigo focus:ring-brand-indigo">
                    <span>
                        <span class="block text-sm font-semibold">{{ __('app.inventory_ui.make_default_warehouse') }}</span>
                        <span class="mt-1 block text-xs leading-5 text-slate-500">{{ __('app.inventory_ui.default_warehouse_help') }}</span>
                    </span>
                </label>
            </div>
            @error('is_active')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            @error('make_default')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror

            <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:justify-end">
                <a href="{{ $warehouse ? route('inventory.warehouses.show', ['tenant' => $tenant->slug, 'warehouse' => $warehouse]) : route('inventory.warehouses.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
                <button class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ $warehouse ? __('app.inventory_ui.update_product') : __('app.inventory_ui.create_warehouse') }}</button>
            </div>
        </form>
    </section>
</div>
@endsection
