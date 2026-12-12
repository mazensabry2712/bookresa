@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.categories').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.categories'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.title') }}</p>
            <h2 class="mt-2 text-2xl font-extrabold">{{ __('app.inventory_ui.categories') }}</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.categories_page_help') }}</p>
        </div>
        @can('inventory.categories.manage')
            <a href="{{ route('inventory.categories.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white shadow-sm">+ {{ __('app.inventory_ui.new_category') }}</a>
        @endcan
    </section>
    <section class="br-panel overflow-hidden">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-5">
            <div>
                <h3 class="font-bold">{{ __('app.inventory_ui.category_list') }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.category_list_help') }}</p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold tabular-nums text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ number_format($categories->total()) }}</span>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse($categories as $category)
                <div class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <div class="min-w-0">
                        <p class="font-bold text-slate-900 dark:text-white">{{ $localized($category->name) }}</p>
                        @if($localized($category->description ?? []) !== '—')
                            <p class="mt-1 text-sm text-slate-500">{{ $localized($category->description) }}</p>
                        @endif
                        <p class="mt-2 text-xs text-slate-500">{{ trans_choice('app.inventory_ui.products_count', $category->products_count, ['count' => number_format($category->products_count)]) }} · {{ __('app.inventory_ui.sort_order') }}: {{ $category->sort_order }}</p>
                    </div>
                    @can('inventory.categories.manage')
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('inventory.categories.edit', ['tenant' => $tenant->slug, 'category' => $category]) }}" class="inline-flex min-h-10 items-center rounded-xl border border-slate-200 px-3.5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.edit') }}</a>
                            @if($category->products_count === 0)
                                <form method="POST" action="{{ route('inventory.categories.destroy', ['tenant' => $tenant->slug, 'category' => $category]) }}" onsubmit="return confirm(@js(__('app.inventory_ui.delete_category_confirm', ['name' => $localized($category->name)])))">
                                    @csrf
                                    @method('DELETE')
                                    <button class="inline-flex min-h-10 items-center rounded-xl border border-rose-200 px-3.5 text-sm font-semibold text-rose-700 dark:border-rose-900/60 dark:text-rose-300">{{ __('app.inventory_ui.delete') }}</button>
                                </form>
                            @else
                                <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-500 dark:bg-slate-800">{{ __('app.inventory_ui.category_in_use') }}</span>
                            @endif
                        </div>
                    @endcan
                </div>
            @empty
                <div class="px-5 py-14 text-center">
                    <p class="font-bold">{{ __('app.inventory_ui.no_categories') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.no_categories_help') }}</p>
                    @can('inventory.categories.manage')
                        <a href="{{ route('inventory.categories.create', ['tenant' => $tenant->slug]) }}" class="mt-4 inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">+ {{ __('app.inventory_ui.new_category') }}</a>
                    @endcan
                </div>
            @endforelse
        </div>
        @if($categories->hasPages())
            <div class="border-t border-slate-200 px-4 py-4 dark:border-slate-800">{{ $categories->links() }}</div>
        @endif
    </section>
</div>
@endsection
