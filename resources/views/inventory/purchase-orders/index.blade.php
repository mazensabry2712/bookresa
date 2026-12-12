@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.purchase_orders').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.purchase_orders'))
@section('content')
@php
$statusLabels = [
    'draft' => __('app.inventory_ui.purchase_order_draft'),
    'approved' => __('app.inventory_ui.purchase_order_approved_status'),
    'partially_received' => __('app.inventory_ui.purchase_order_partially_received'),
    'received' => __('app.inventory_ui.purchase_order_received'),
    'cancelled' => __('app.inventory_ui.purchase_order_cancelled_status'),
];
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.title') }}</p>
            <h2 class="mt-2 text-2xl font-extrabold tracking-tight">{{ __('app.inventory_ui.purchase_orders') }}</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.purchase_orders_help') }}</p>
        </div>
        @can('inventory.purchases.manage')
            <a href="{{ route('inventory.purchase-orders.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white shadow-sm">+ {{ __('app.inventory_ui.new_purchase_order') }}</a>
        @endcan
    </section>

    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            ['label' => __('app.inventory_ui.purchase_order_draft'), 'value' => $counts['draft']],
            ['label' => __('app.inventory_ui.purchase_order_approved_status'), 'value' => $counts['approved']],
            ['label' => __('app.inventory_ui.purchase_order_partially_received'), 'value' => $counts['partially_received']],
            ['label' => __('app.inventory_ui.purchase_order_received'), 'value' => $counts['received']],
        ] as $stat)
            <article class="br-panel p-4">
                <p class="text-sm font-medium text-slate-500">{{ $stat['label'] }}</p>
                <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ number_format($stat['value']) }}</p>
            </article>
        @endforeach
    </section>

    <section class="br-panel overflow-hidden">
        <div class="space-y-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h3 class="font-bold">{{ __('app.inventory_ui.purchase_orders') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.purchase_orders_help') }}</p>
                </div>
                <p class="text-xs font-semibold tabular-nums text-slate-500">{{ __('app.inventory_ui.results_found', ['count' => number_format($orders->total())]) }}</p>
            </div>
            <form method="GET" action="{{ route('inventory.purchase-orders.index', ['tenant' => $tenant->slug]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_14rem_auto_auto]">
                <label class="sr-only" for="purchase-order-search">{{ __('app.inventory_ui.search') }}</label>
                <input id="purchase-order-search" type="search" name="search" value="{{ $search }}" placeholder="{{ __('app.inventory_ui.search_purchase_orders') }}" class="min-h-11 rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                <label class="sr-only" for="purchase-order-status">{{ __('app.inventory_ui.purchase_order_status') }}</label>
                <select id="purchase-order-status" name="status" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="all" @selected($statusFilter === 'all')>{{ __('app.inventory_ui.all_purchase_order_statuses') }}</option>
                    @foreach($statusLabels as $key => $label)
                        <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="min-h-11 rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.apply_filters') }}</button>
                <a href="{{ route('inventory.purchase-orders.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.clear_filters') }}</a>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[860px] w-full text-start text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 dark:bg-slate-900/70">
                    <tr>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.purchase_order_number') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.supplier') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.order_date') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.purchase_order_lines') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.purchase_order_total') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.purchase_order_status') }}</th>
                        <th class="px-4 py-3 text-end">{{ __('app.inventory_ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($orders as $order)
                        <tr class="transition hover:bg-slate-50/80 dark:hover:bg-slate-900/50">
                            <td class="px-4 py-4">
                                <a href="{{ route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]) }}" class="font-bold text-brand-indigo">{{ $order->order_number }}</a>
                                @if($order->expected_at)
                                    <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.expected_at') }}: {{ $order->expected_at->format('Y-m-d') }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-4 font-semibold">{{ $order->supplier?->name ?? '—' }}</td>
                            <td class="px-4 py-4 tabular-nums">{{ $order->order_date->format('Y-m-d') }}</td>
                            <td class="px-4 py-4 tabular-nums">{{ number_format($order->lines_count) }}</td>
                            <td class="px-4 py-4 font-bold tabular-nums">{{ $order->currency }} {{ number_format($order->subtotal_minor / 100, 2) }}</td>
                            <td class="px-4 py-4">
                                <span @class([
                                    'inline-flex rounded-full px-2.5 py-1 text-xs font-bold',
                                    'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' => $order->status->value === 'draft',
                                    'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300' => $order->status->value === 'approved',
                                    'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300' => $order->status->value === 'partially_received',
                                    'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' => $order->status->value === 'received',
                                    'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300' => $order->status->value === 'cancelled',
                                ])>{{ $statusLabels[$order->status->value] }}</span>
                            </td>
                            <td class="px-4 py-4 text-end">
                                <a href="{{ route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]) }}" class="font-semibold text-brand-indigo">{{ __('app.inventory_ui.view') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-14 text-center">
                                <p class="font-semibold">{{ __('app.inventory_ui.purchase_order_empty') }}</p>
                                <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.purchase_order_empty_help') }}</p>
                                @can('inventory.purchases.manage')
                                    <a href="{{ route('inventory.purchase-orders.create', ['tenant' => $tenant->slug]) }}" class="mt-4 inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">+ {{ __('app.inventory_ui.new_purchase_order') }}</a>
                                @endcan
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($orders->hasPages())
            <div class="border-t border-slate-200 px-4 py-4 dark:border-slate-800">{{ $orders->links() }}</div>
        @endif
    </section>
</div>
@endsection
