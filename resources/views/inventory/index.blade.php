@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.overview').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.overview'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
$quantity = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="br-panel relative overflow-hidden p-5 sm:p-7">
        <div class="pointer-events-none absolute -end-12 -top-16 h-56 w-56 rounded-full bg-brand-indigo/10 blur-3xl"></div>
        <div class="relative flex flex-col gap-6 xl:flex-row xl:items-end xl:justify-between">
            <div class="max-w-2xl">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-brand-indigo">{{ __('app.inventory_ui.title') }}</p>
                <h2 class="mt-3 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-3xl">{{ __('app.inventory_ui.overview') }}</h2>
                <p class="mt-2 max-w-xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.inventory_ui.dashboard_help') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('inventory.products.manage')
                    <a href="{{ route('inventory.products.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white shadow-sm">+ {{ __('app.inventory_ui.new_product') }}</a>
                @endcan
                <a href="{{ route('inventory.products.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200">{{ __('app.inventory_ui.open_products') }}</a>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-2 gap-3 xl:grid-cols-5" aria-label="{{ __('app.inventory_ui.inventory_overview') }}">
        @foreach([
            ['label' => __('app.inventory_ui.total_products'), 'value' => $stats['total']],
            ['label' => __('app.inventory_ui.active_products'), 'value' => $stats['active']],
            ['label' => __('app.inventory_ui.low_stock_products'), 'value' => $stats['low']],
            ['label' => __('app.inventory_ui.out_of_stock_products'), 'value' => $stats['out']],
            ['label' => __('app.inventory_ui.categories'), 'value' => $stats['categories']],
        ] as $stat)
            <article class="br-panel p-4 sm:p-5">
                <p class="text-xs font-semibold leading-5 text-slate-500">{{ $stat['label'] }}</p>
                <p class="mt-3 text-3xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($stat['value']) }}</p>
            </article>
        @endforeach
    </section>

    <section class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(280px,0.72fr)]">
        <div class="br-panel p-5 sm:p-6">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h3 class="font-bold text-slate-900 dark:text-white">{{ __('app.inventory_ui.quick_actions') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.stock_operations_help') }}</p>
                </div>
                <span class="rounded-xl bg-brand-indigo/10 p-2.5 text-brand-indigo" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v18M3 12h18"/></svg>
                </span>
            </div>
            <div class="mt-5 grid gap-3 sm:grid-cols-3">
                @can('inventory.stock.receive')
                    <a href="{{ route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'receipt']) }}" class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 transition hover:-translate-y-0.5 hover:shadow-sm dark:border-emerald-900/60 dark:bg-emerald-950/20">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-100 text-lg font-bold text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300">+</span>
                        <span class="mt-3 block font-bold text-slate-900 dark:text-white">{{ __('app.inventory_ui.new_receipt') }}</span>
                        <span class="mt-1 block text-xs leading-5 text-slate-500">{{ __('app.inventory_ui.receive_stock_help') }}</span>
                    </a>
                @endcan
                @can('inventory.stock.issue')
                    <a href="{{ route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'issue']) }}" class="rounded-2xl border border-rose-200 bg-rose-50/70 p-4 transition hover:-translate-y-0.5 hover:shadow-sm dark:border-rose-900/60 dark:bg-rose-950/20">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-rose-100 text-lg font-bold text-rose-700 dark:bg-rose-900/50 dark:text-rose-300">−</span>
                        <span class="mt-3 block font-bold text-slate-900 dark:text-white">{{ __('app.inventory_ui.new_issue') }}</span>
                        <span class="mt-1 block text-xs leading-5 text-slate-500">{{ __('app.inventory_ui.issue_stock_help') }}</span>
                    </a>
                @endcan
                @can('inventory.stock.adjust')
                    <a href="{{ route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'adjustment']) }}" class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 transition hover:-translate-y-0.5 hover:shadow-sm dark:border-amber-900/60 dark:bg-amber-950/20">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-amber-100 text-lg font-bold text-amber-800 dark:bg-amber-900/50 dark:text-amber-300">±</span>
                        <span class="mt-3 block font-bold text-slate-900 dark:text-white">{{ __('app.inventory_ui.new_adjustment') }}</span>
                        <span class="mt-1 block text-xs leading-5 text-slate-500">{{ __('app.inventory_ui.adjust_stock_help') }}</span>
                    </a>
                @endcan
            </div>
        </div>
        <div class="br-panel p-5 sm:p-6">
            <h3 class="font-bold text-slate-900 dark:text-white">{{ __('app.inventory_ui.stock_value_by_currency') }}</h3>
            <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.stock_value_help') }}</p>
            <div class="mt-4 space-y-3">
                @forelse($stockValueByCurrency as $value)
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-900/70">
                        <span class="text-sm font-semibold text-slate-500">{{ $value->currency }}</span>
                        <strong class="text-lg tabular-nums text-slate-950 dark:text-white">{{ number_format((float) $value->value_minor / 100, 2) }}</strong>
                    </div>
                @empty
                    <p class="rounded-xl border border-dashed border-slate-200 px-4 py-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('app.inventory_ui.no_products_help') }}</p>
                @endforelse
            </div>
        </div>
    </section>

    <section class="grid gap-4 xl:grid-cols-2">
        <div class="br-panel overflow-hidden">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-4 dark:border-slate-800">
                <div>
                    <h3 class="font-bold">{{ __('app.inventory_ui.low_stock_alerts') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.low_stock_help') }}</p>
                </div>
                <a href="{{ route('inventory.reports.index', ['tenant' => $tenant->slug, 'status' => 'low']) }}" class="text-sm font-bold text-brand-indigo">{{ __('app.inventory_ui.view_all') }}</a>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($lowStockProducts as $product)
                    <a href="{{ route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product]) }}" class="flex items-center justify-between gap-3 px-4 py-3 transition hover:bg-slate-50 dark:hover:bg-slate-900/60">
                        <span class="min-w-0">
                            <strong class="block truncate text-sm">{{ $localized($product->name) }}</strong>
                            <span class="mt-1 block text-xs text-slate-500">{{ $product->sku }} · {{ $quantity($product->stock_on_hand) }} / {{ $quantity($product->reorder_level) }} {{ __('app.inventory_ui.units_short') }}</span>
                        </span>
                        <span class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-800">{{ __('app.inventory_ui.low_stock') }}</span>
                    </a>
                @empty
                    <p class="px-4 py-8 text-center text-sm text-slate-500">{{ __('app.inventory_ui.no_products') }}</p>
                @endforelse
            </div>
        </div>
        <div class="br-panel overflow-hidden">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-4 dark:border-slate-800">
                <div>
                    <h3 class="font-bold">{{ __('app.inventory_ui.out_of_stock_products') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.stock_health_help') }}</p>
                </div>
                <a href="{{ route('inventory.reports.index', ['tenant' => $tenant->slug, 'status' => 'out']) }}" class="text-sm font-bold text-brand-indigo">{{ __('app.inventory_ui.view_all') }}</a>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($outOfStockProducts as $product)
                    <a href="{{ route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product]) }}" class="flex items-center justify-between gap-3 px-4 py-3 transition hover:bg-slate-50 dark:hover:bg-slate-900/60">
                        <span class="min-w-0">
                            <strong class="block truncate text-sm">{{ $localized($product->name) }}</strong>
                            <span class="mt-1 block text-xs text-slate-500">{{ $product->sku }} · {{ __('app.inventory_ui.'.$product->unit) }}</span>
                        </span>
                        <span class="shrink-0 rounded-full bg-rose-100 px-2.5 py-1 text-[11px] font-bold text-rose-700">{{ __('app.inventory_ui.out_of_stock') }}</span>
                    </a>
                @empty
                    <p class="px-4 py-8 text-center text-sm text-slate-500">{{ __('app.inventory_ui.no_products') }}</p>
                @endforelse
            </div>
        </div>
    </section>

    @can('inventory.reports.view')
        <section class="br-panel overflow-hidden">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-4 dark:border-slate-800">
                <div>
                    <h3 class="font-bold">{{ __('app.inventory_ui.recent_activity') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.immutable_ledger_note') }}</p>
                </div>
                <a href="{{ route('inventory.movements.index', ['tenant' => $tenant->slug]) }}" class="text-sm font-bold text-brand-indigo">{{ __('app.inventory_ui.view_all') }}</a>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($recentMovements as $movement)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <p class="text-sm font-bold">{{ $movement->reference }} · {{ __('app.inventory_ui.'.$movement->movement_type->value) }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $movement->recorded_at->format('Y-m-d H:i') }} · {{ $movement->recorder?->name ?? '—' }}</p>
                        </div>
                        <p class="font-bold tabular-nums {{ (float) $movement->quantity_delta < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ (float) $movement->quantity_delta > 0 ? '+' : '' }}{{ $quantity($movement->quantity_delta) }}</p>
                    </div>
                @empty
                    <p class="px-4 py-8 text-center text-sm text-slate-500">{{ __('app.inventory_ui.no_movements') }}</p>
                @endforelse
            </div>
        </section>
    @endcan
</div>
@endsection
