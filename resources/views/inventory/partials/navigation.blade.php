@php
$inventoryLinks = [
    ['route' => 'inventory.index', 'patterns' => ['inventory.index'], 'label' => __('app.inventory_ui.overview'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.products.index', 'patterns' => ['inventory.products.*'], 'label' => __('app.inventory_ui.products'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.warehouses.index', 'patterns' => ['inventory.warehouses.*'], 'label' => __('app.inventory_ui.warehouses'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.categories.index', 'patterns' => ['inventory.categories.*'], 'label' => __('app.inventory_ui.categories'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.suppliers.index', 'patterns' => ['inventory.suppliers.*'], 'label' => __('app.inventory_ui.suppliers'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.transfers.index', 'patterns' => ['inventory.transfers.*'], 'label' => __('app.inventory_ui.transfers'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.stock-counts.index', 'patterns' => ['inventory.stock-counts.*'], 'label' => __('app.inventory_ui.stock_counts'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.purchase-orders.index', 'patterns' => ['inventory.purchase-orders.*'], 'label' => __('app.inventory_ui.purchase_orders'), 'permission' => 'inventory.view'],
    ['route' => 'inventory.movements.index', 'patterns' => ['inventory.movements.*'], 'label' => __('app.inventory_ui.movement_history'), 'permission' => 'inventory.reports.view'],
    ['route' => 'inventory.reports.index', 'patterns' => ['inventory.reports.*'], 'label' => __('app.inventory_ui.reports'), 'permission' => 'inventory.reports.view'],
];

@endphp

<nav class="br-panel p-2" aria-label="{{ __('app.inventory_ui.title') }}">
    <div class="flex items-center gap-2 overflow-x-auto pb-1">
        @foreach ($inventoryLinks as $link)
            @can($link['permission'])
                @php
                    $isActive = request()->routeIs(...$link['patterns']);
                @endphp
                <a href="{{ route($link['route'], ['tenant' => $tenant->slug]) }}"
                   @if ($isActive) aria-current="page" @endif
                   @class([
                       'inline-flex min-h-10 shrink-0 items-center rounded-lg px-3.5 text-xs font-bold transition',
                       'bg-brand-indigo/10 text-brand-indigo dark:bg-indigo-400/10 dark:text-indigo-300' => $isActive,
                       'text-slate-600 hover:bg-slate-100 hover:text-slate-950 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' => ! $isActive,
                   ])>
                    {{ $link['label'] }}
                </a>
            @endcan
        @endforeach
    </div>
</nav>
