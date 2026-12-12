@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.movement_history').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.movement_history'))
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
            <h2 class="mt-2 text-2xl font-extrabold">{{ __('app.inventory_ui.movement_history') }}</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.movement_page_help') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('inventory.stock.receive')
                <a href="{{ route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'receipt']) }}" class="inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-3.5 text-sm font-bold text-white">{{ __('app.inventory_ui.new_receipt') }}</a>
            @endcan
            <a href="{{ route('inventory.products.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 items-center rounded-xl border border-slate-200 px-3.5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.open_products') }}</a>
        </div>
    </section>
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        @foreach([['receipt', $recentCounts['receipt']], ['issue', $recentCounts['issue']], ['adjustment', $recentCounts['adjustment']]] as [$type, $count])
            <article class="br-panel p-4 sm:p-5">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-400">{{ __('app.inventory_ui.'.$type) }} · {{ __('app.inventory_ui.last_30_days') }}</p>
                <p class="mt-2 text-3xl font-extrabold tabular-nums">{{ number_format($count) }}</p>
            </article>
        @endforeach
    </section>
    <section class="br-panel overflow-hidden">
        <div class="space-y-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h3 class="font-bold">{{ __('app.inventory_ui.movement_list') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.immutable_ledger_note') }}</p>
                </div>
                <p class="text-xs text-slate-500">{{ __('app.inventory_ui.results_found', ['count' => number_format($movements->total())]) }}</p>
            </div>
            <form method="GET" action="{{ route('inventory.movements.index', ['tenant' => $tenant->slug]) }}" class="grid gap-2 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_12rem_10rem_10rem_auto_auto]">
                <label class="sr-only" for="movement-search">{{ __('app.inventory_ui.search') }}</label>
                <input id="movement-search" type="search" name="search" value="{{ $search }}" placeholder="{{ __('app.inventory_ui.movement_search_placeholder') }}" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                <label class="sr-only" for="movement-type-filter">{{ __('app.inventory_ui.movement_type') }}</label>
                <select id="movement-type-filter" name="type" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="all" @selected($typeFilter === 'all')>{{ __('app.inventory_ui.all_movement_types') }}</option>
                    <option value="receipt" @selected($typeFilter === 'receipt')>{{ __('app.inventory_ui.receipt') }}</option>
                    <option value="issue" @selected($typeFilter === 'issue')>{{ __('app.inventory_ui.issue') }}</option>
                    <option value="adjustment" @selected($typeFilter === 'adjustment')>{{ __('app.inventory_ui.adjustment') }}</option>
                </select>
                <label class="sr-only" for="movement-from">{{ __('app.inventory_ui.from') }}</label>
                <input id="movement-from" name="from" type="date" value="{{ $fromFilter }}" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                <label class="sr-only" for="movement-to">{{ __('app.inventory_ui.to') }}</label>
                <input id="movement-to" name="to" type="date" value="{{ $toFilter }}" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                <button class="min-h-11 rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.apply_filters') }}</button>
                <a href="{{ route('inventory.movements.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.clear_filters') }}</a>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[1050px] w-full text-start text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 dark:bg-slate-900/70">
                    <tr>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.movement') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.product') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.warehouse') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.type') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.quantity_change') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.balance_after') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.warehouse_balance_after') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.recorded_by') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.recorded_at') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($movements as $movement)
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-semibold">{{ $movement->reference }}</p>
                                @if($movement->external_reference)<p class="text-xs text-slate-500">{{ $movement->external_reference }}</p>@endif
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $movement->product_id]) }}" class="font-semibold text-brand-indigo">{{ $localized($movement->product_name_snapshot) }}</a>
                                <p class="text-xs text-slate-500">{{ $movement->sku_snapshot }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold">{{ data_get($movement->warehouse?->name, app()->getLocale()) ?? data_get($movement->warehouse?->name, 'en') ?? '—' }}</p>
                                <p class="text-xs text-slate-500">{{ $movement->warehouse?->code ?? '—' }}</p>
                            </td>
                            <td class="px-4 py-3">{{ __('app.inventory_ui.'.$movement->movement_type->value) }}</td>
                            <td class="px-4 py-3 font-bold tabular-nums {{ (float) $movement->quantity_delta < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ (float) $movement->quantity_delta > 0 ? '+' : '' }}{{ $quantity($movement->quantity_delta) }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $quantity($movement->quantity_before) }} → {{ $quantity($movement->quantity_after) }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $quantity($movement->warehouse_quantity_before) }} → {{ $quantity($movement->warehouse_quantity_after) }}</td>
                            <td class="px-4 py-3">{{ $movement->recorder?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $movement->recorded_at->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-6 py-14 text-center"><p class="font-semibold">{{ __('app.inventory_ui.no_movements') }}</p><p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.no_movements_help') }}</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($movements->hasPages())
            <div class="border-t border-slate-200 px-4 py-4 dark:border-slate-800">{{ $movements->links() }}</div>
        @endif
    </section>
</div>
@endsection
