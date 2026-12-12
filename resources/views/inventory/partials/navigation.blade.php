@php
$inventoryLinks = [
    ['route' => 'inventory.index', 'patterns' => ['inventory.index'], 'label' => __('app.inventory_ui.overview'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.products.index', 'patterns' => ['inventory.products.*'], 'label' => __('app.inventory_ui.products'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.categories.index', 'patterns' => ['inventory.categories.*'], 'label' => __('app.inventory_ui.categories'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.suppliers.index', 'patterns' => ['inventory.suppliers.*'], 'label' => __('app.inventory_ui.suppliers'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.movements.index', 'patterns' => ['inventory.movements.*'], 'label' => __('app.inventory_ui.movement_history'), 'permission' => 'inventory.reports.view'],
    ['route' => 'inventory.reports.index', 'patterns' => ['inventory.reports.*'], 'label' => __('app.inventory_ui.reports'), 'permission' => 'inventory.reports.view'],
];
@endphp
<nav aria-label="{{ __('app.inventory_ui.title') }}" class="flex gap-2 overflow-x-auto border-b border-slate-200 pb-3 dark:border-slate-800">
    @foreach($inventoryLinks as $link)
        @can($link['permission'])
            @php($active = request()->routeIs(...$link['patterns']))
            <a href="{{ route($link['route'], ['tenant' => $tenant->slug]) }}"
               @class([
                   'inline-flex min-h-10 shrink-0 items-center rounded-xl px-4 text-sm font-semibold transition-colors',
                   'bg-brand-indigo text-white shadow-sm' => $active,
                   'border border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-900' => !$active,
               ])
               @if($active) aria-current="page" @endif>
                {{ $link['label'] }}
            </a>
        @endcan
    @endforeach
</nav>
