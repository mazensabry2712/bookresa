@extends('layouts.dashboard')
@section('title', ($category ? __('app.inventory_ui.edit_category') : __('app.inventory_ui.new_category')).' — '.config('app.name', 'BookResa'))
@section('heading', $category ? __('app.inventory_ui.edit_category') : __('app.inventory_ui.new_category'))
@section('content')
@php
$isEditing = $category !== null;
$action = $isEditing
    ? route('inventory.categories.update', ['tenant' => $tenant->slug, 'category' => $category])
    : route('inventory.categories.store', ['tenant' => $tenant->slug]);
@endphp
<div class="mx-auto max-w-4xl space-y-6">
    @include('inventory.partials.navigation')
    <section class="br-panel p-5 sm:p-7">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.categories') }}</p>
                <h2 class="mt-2 text-2xl font-extrabold">{{ $isEditing ? __('app.inventory_ui.edit_category') : __('app.inventory_ui.new_category') }}</h2>
                <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.category_form_help') }}</p>
            </div>
            <a href="{{ route('inventory.categories.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
        </div>
        <form method="POST" action="{{ $action }}" class="mt-6 space-y-5">
            @csrf
            @if($isEditing) @method('PUT') @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.name_english') }}</span>
                    <input name="name_en" required maxlength="160" value="{{ old('name_en', data_get($category?->name, 'en')) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                    @error('name_en')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <label class="space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.name_arabic') }}</span>
                    <input name="name_ar" dir="rtl" maxlength="160" value="{{ old('name_ar', data_get($category?->name, 'ar')) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                    @error('name_ar')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <label class="space-y-1.5 text-sm sm:col-span-2">
                    <span class="font-semibold">{{ __('app.inventory_ui.description_english') }}</span>
                    <textarea name="description_en" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('description_en', data_get($category?->description, 'en')) }}</textarea>
                </label>
                <label class="space-y-1.5 text-sm sm:col-span-2">
                    <span class="font-semibold">{{ __('app.inventory_ui.description_arabic') }}</span>
                    <textarea name="description_ar" dir="rtl" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('description_ar', data_get($category?->description, 'ar')) }}</textarea>
                </label>
            </div>
            <label class="block max-w-xs space-y-1.5 text-sm">
                <span class="font-semibold">{{ __('app.inventory_ui.sort_order') }}</span>
                <input name="sort_order" type="number" min="0" max="65535" value="{{ old('sort_order', $category?->sort_order ?? 0) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
            </label>
            <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:justify-end">
                <a href="{{ route('inventory.categories.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
                <button class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ $isEditing ? __('app.inventory_ui.update_category') : __('app.inventory_ui.create_category') }}</button>
            </div>
        </form>
    </section>
</div>
@endsection
