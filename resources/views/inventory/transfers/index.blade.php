@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.transfers').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.transfers'))
@section('content')
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div><p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.warehouses') }}</p><h2 class="mt-2 text-2xl font-extrabold">{{ __('app.inventory_ui.transfers') }}</h2><p class="mt-2 max-w-2xl text-sm text-slate-500">{{ __('app.inventory_ui.transfers_help') }}</p></div>
        @can('inventory.stock.transfer')<a href="{{ route('inventory.transfers.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">+ {{ __('app.inventory_ui.new_transfer') }}</a>@endcan
    </section>
    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([['transfer_draft','draft'],['transfer_dispatched','dispatched'],['transfer_partially_received','partially_received'],['transfer_received','received']] as [$label,$key])
            <article class="br-panel p-4"><p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.'.$label) }}</p><p class="mt-2 text-2xl font-extrabold tabular-nums">{{ number_format($counts[$key]) }}</p></article>
        @endforeach
    </section>
    <section class="br-panel overflow-hidden">
        <div class="space-y-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
            <div class="flex items-end justify-between gap-3"><div><h3 class="font-extrabold">{{ __('app.inventory_ui.transfer_details') }}</h3><p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.transfer_transit_note') }}</p></div><p class="text-xs text-slate-500">{{ __('app.inventory_ui.results_found', ['count' => number_format($transfers->total())]) }}</p></div>
            <form method="GET" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_14rem_auto_auto]">
                <input type="search" name="search" value="{{ $search }}" placeholder="{{ __('app.inventory_ui.transfer_search_placeholder') }}" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                <select name="status" class="min-h-11 rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950"><option value="all">{{ __('app.inventory_ui.all_transfer_statuses') }}</option>@foreach($statusLabels as $key=>$label)<option value="{{ $key }}" @selected($statusFilter===$key)>{{ $label }}</option>@endforeach</select>
                <button class="min-h-11 rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.apply_filters') }}</button>
                <a href="{{ route('inventory.transfers.index', ['tenant'=>$tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.clear_filters') }}</a>
            </form>
        </div>
        <div class="overflow-x-auto"><table class="min-w-[860px] w-full text-start text-sm">
            <thead class="bg-slate-50 text-xs font-bold text-slate-500 dark:bg-slate-900/70"><tr><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_number') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_source') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_destination') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_lines') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_status') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.recorded_at') }}</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($transfers as $transfer)
                    @php($state=$transfer->status->value)
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-900/50">
                        <td class="px-4 py-4"><a class="font-bold text-brand-indigo" href="{{ route('inventory.transfers.show', ['tenant'=>$tenant->slug,'transfer'=>$transfer]) }}">{{ $transfer->transfer_number }}</a></td>
                        <td class="px-4 py-4 font-semibold">{{ data_get($transfer->sourceWarehouse->name,app()->getLocale()) ?? data_get($transfer->sourceWarehouse->name,'en') }} · {{ $transfer->sourceWarehouse->code }}</td>
                        <td class="px-4 py-4 font-semibold">{{ data_get($transfer->destinationWarehouse->name,app()->getLocale()) ?? data_get($transfer->destinationWarehouse->name,'en') }} · {{ $transfer->destinationWarehouse->code }}</td>
                        <td class="px-4 py-4 tabular-nums">{{ number_format($transfer->lines_count) }}</td>
                        <td class="px-4 py-4"><span @class(['inline-flex rounded-full px-2.5 py-1 text-xs font-bold','bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'=>$state==='draft','bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300'=>$state==='dispatched','bg-indigo-50 text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300'=>$state==='partially_received','bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'=>$state==='received','bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300'=>$state==='cancelled'])>{{ $statusLabels[$state] }}</span></td>
                        <td class="px-4 py-4 tabular-nums text-slate-500">{{ $transfer->created_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-14 text-center"><p class="font-extrabold">{{ __('app.inventory_ui.transfer_empty') }}</p><p class="mt-2 text-sm text-slate-500">{{ __('app.inventory_ui.transfer_empty_help') }}</p></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($transfers->hasPages())<div class="border-t border-slate-200 p-4 dark:border-slate-800">{{ $transfers->links() }}</div>@endif
    </section>
</div>
@endsection
