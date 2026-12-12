@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.suppliers').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.suppliers'))
@section('content')
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.title') }}</p>
            <h2 class="mt-2 text-2xl font-extrabold tracking-tight">{{ __('app.inventory_ui.suppliers') }}</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.suppliers_help') }}</p>
        </div>
        @can('inventory.products.manage')
            <a href="{{ route('inventory.suppliers.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white shadow-sm">+ {{ __('app.inventory_ui.new_supplier') }}</a>
        @endcan
    </section>

    <section class="grid gap-3 sm:grid-cols-3">
        @foreach([
            ['label' => __('app.inventory_ui.suppliers'), 'value' => $stats['total']],
            ['label' => __('app.inventory_ui.active'), 'value' => $stats['active']],
            ['label' => __('app.inventory_ui.supplier_contacts'), 'value' => $stats['withContacts']],
        ] as $stat)
            <article class="br-panel p-4 sm:p-5">
                <p class="text-sm font-medium text-slate-500">{{ $stat['label'] }}</p>
                <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ number_format($stat['value']) }}</p>
            </article>
        @endforeach
    </section>

    <section class="br-panel overflow-hidden">
        <div class="space-y-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h3 class="font-bold">{{ __('app.inventory_ui.supplier_list') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.supplier_list_help') }}</p>
                </div>
                <p class="text-xs font-semibold tabular-nums text-slate-500">{{ __('app.inventory_ui.results_found', ['count' => number_format($suppliers->total())]) }}</p>
            </div>
            <form method="GET" action="{{ route('inventory.suppliers.index', ['tenant' => $tenant->slug]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_12rem_auto_auto]">
                <label class="sr-only" for="supplier-search">{{ __('app.inventory_ui.search') }}</label>
                <input id="supplier-search" name="search" value="{{ $search }}" type="search" placeholder="{{ __('app.inventory_ui.search_suppliers') }}" class="min-h-11 rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                <label class="sr-only" for="supplier-status">{{ __('app.inventory_ui.supplier_status') }}</label>
                <select id="supplier-status" name="status" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="all" @selected($statusFilter === 'all')>{{ __('app.inventory_ui.all_suppliers') }}</option>
                    <option value="active" @selected($statusFilter === 'active')>{{ __('app.inventory_ui.active') }}</option>
                    <option value="inactive" @selected($statusFilter === 'inactive')>{{ __('app.inventory_ui.inactive') }}</option>
                </select>
                <button type="submit" class="min-h-11 rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.apply_filters') }}</button>
                <a href="{{ route('inventory.suppliers.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.clear_filters') }}</a>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[820px] w-full text-start text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 dark:bg-slate-900/70">
                    <tr>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.supplier') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.phone') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.supplier_contacts') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.supplier_price_history') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.status') }}</th>
                        <th class="px-4 py-3 text-end">{{ __('app.inventory_ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($suppliers as $supplier)
                        <tr class="transition hover:bg-slate-50/80 dark:hover:bg-slate-900/50">
                            <td class="px-4 py-4">
                                <a href="{{ route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier]) }}" class="font-bold text-brand-indigo">{{ $supplier->name }}</a>
                                <p class="mt-1 text-xs text-slate-500">{{ $supplier->code }}@if($supplier->city) · {{ $supplier->city }}@endif</p>
                            </td>
                            <td class="px-4 py-4">
                                @if($supplier->phone)
                                    <a href="tel:{{ $supplier->phone }}" dir="ltr" class="font-medium">{{ $supplier->phone }}</a>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                                @if($supplier->email)
                                    <p class="mt-1 text-xs text-slate-500">{{ $supplier->email }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-4 tabular-nums">{{ number_format($supplier->contacts_count) }}</td>
                            <td class="px-4 py-4 tabular-nums">{{ number_format($supplier->prices_count) }}</td>
                            <td class="px-4 py-4">
                                <span @class([
                                    'inline-flex rounded-full px-2.5 py-1 text-xs font-bold',
                                    'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' => $supplier->is_active,
                                    'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => !$supplier->is_active,
                                ])>{{ $supplier->is_active ? __('app.inventory_ui.active') : __('app.inventory_ui.inactive') }}</span>
                            </td>
                            <td class="px-4 py-4 text-end">
                                <a href="{{ route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier]) }}" class="font-semibold text-brand-indigo">{{ __('app.inventory_ui.view_supplier') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-14 text-center">
                                <p class="font-semibold">{{ __('app.inventory_ui.supplier_no_records') }}</p>
                                <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.supplier_no_records_help') }}</p>
                                @can('inventory.products.manage')
                                    <a href="{{ route('inventory.suppliers.create', ['tenant' => $tenant->slug]) }}" class="mt-4 inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">+ {{ __('app.inventory_ui.new_supplier') }}</a>
                                @endcan
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($suppliers->hasPages())
            <div class="border-t border-slate-200 px-4 py-4 dark:border-slate-800">{{ $suppliers->links() }}</div>
        @endif
    </section>
</div>
@endsection
