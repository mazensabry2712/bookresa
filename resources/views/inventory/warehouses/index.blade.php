@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.warehouses').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.warehouses'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.title') }}</p>
            <h2 class="mt-2 text-2xl font-extrabold tracking-tight">{{ __('app.inventory_ui.warehouses') }}</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.warehouses_help') }}</p>
        </div>
        @can('inventory.products.manage')
            <a href="{{ route('inventory.warehouses.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white shadow-sm">+ {{ __('app.inventory_ui.new_warehouse') }}</a>
        @endcan
    </section>

    <section class="br-panel border-brand-indigo/20 bg-brand-indigo/[0.035] p-5 dark:border-brand-indigo/30 dark:bg-brand-indigo/10">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-brand-indigo">{{ __('app.inventory_ui.warehouse_default') }}</p>
                <h3 class="mt-1 text-lg font-extrabold">{{ $localized($defaultWarehouse->name) }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ $defaultWarehouse->code }} · {{ __('app.inventory_ui.default_warehouse_help') }}</p>
            </div>
            <a href="{{ route('inventory.warehouses.show', ['tenant' => $tenant->slug, 'warehouse' => $defaultWarehouse]) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-brand-indigo/30 px-4 text-sm font-semibold text-brand-indigo">{{ __('app.inventory_ui.warehouse_balance') }}</a>
        </div>
    </section>

    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse($warehouses as $warehouse)
            <article class="br-panel flex h-full flex-col p-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-400">{{ $warehouse->code }}</p>
                        <h3 class="mt-1 truncate text-lg font-extrabold">{{ $localized($warehouse->name) }}</h3>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        @if((int) $warehouse->id === (int) $defaultWarehouse->id)
                            <span class="rounded-full bg-brand-indigo/10 px-2.5 py-1 text-[11px] font-bold text-brand-indigo">{{ __('app.inventory_ui.warehouse_default') }}</span>
                        @endif
                        <span @class([
                            'rounded-full px-2.5 py-1 text-[11px] font-bold',
                            'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' => $warehouse->is_active,
                            'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400' => !$warehouse->is_active,
                        ])>{{ $warehouse->is_active ? __('app.inventory_ui.active') : __('app.inventory_ui.inactive') }}</span>
                    </div>
                </div>
                <p class="mt-2 min-h-5 text-sm text-slate-500">{{ collect([$warehouse->city, $warehouse->address])->filter()->join(' · ') ?: '—' }}</p>
                <div class="mt-5 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
                    <div>
                        <p class="text-xs text-slate-500">{{ __('app.inventory_ui.warehouse_stocked_products') }}</p>
                        <p class="mt-1 text-xl font-extrabold tabular-nums">{{ number_format($warehouse->stocked_products_count) }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">{{ __('app.inventory_ui.warehouse_total_units') }}</p>
                        <p class="mt-1 text-xl font-extrabold tabular-nums">{{ number_format((float) ($warehouse->total_units_on_hand ?? 0), 3) }}</p>
                    </div>
                </div>
                <div class="mt-auto flex gap-2 pt-5">
                    <a href="{{ route('inventory.warehouses.show', ['tenant' => $tenant->slug, 'warehouse' => $warehouse]) }}" class="inline-flex min-h-10 flex-1 items-center justify-center rounded-xl bg-brand-indigo px-3 text-sm font-bold text-white">{{ __('app.inventory_ui.view') }} {{ __('app.inventory_ui.warehouse_balance') }}</a>
                    @can('inventory.products.manage')
                        <a href="{{ route('inventory.warehouses.edit', ['tenant' => $tenant->slug, 'warehouse' => $warehouse]) }}" aria-label="{{ __('app.inventory_ui.edit_warehouse') }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-3 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.edit') }}</a>
                    @endcan
                </div>
            </article>
        @empty
            <div class="br-panel px-5 py-12 text-center sm:col-span-2 xl:col-span-3">
                <h3 class="font-bold">{{ __('app.inventory_ui.warehouse_no_products') }}</h3>
                <p class="mt-2 text-sm text-slate-500">{{ __('app.inventory_ui.warehouses_help') }}</p>
            </div>
        @endforelse
    </section>
    @if($warehouses->hasPages())
        <div>{{ $warehouses->links() }}</div>
    @endif
</div>
@endsection
