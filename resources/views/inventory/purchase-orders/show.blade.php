@extends('layouts.dashboard')
@section('title', $purchaseOrder->order_number.' — '.config('app.name', 'BookResa'))
@section('heading', $purchaseOrder->order_number)
@section('content')
@php
$statusLabel = match($purchaseOrder->status->value) {
    'draft' => __('app.inventory_ui.purchase_order_draft'),
    'approved' => __('app.inventory_ui.purchase_order_approved_status'),
    'partially_received' => __('app.inventory_ui.purchase_order_partially_received'),
    'received' => __('app.inventory_ui.purchase_order_received'),
    default => __('app.inventory_ui.purchase_order_cancelled_status'),
};
$receivedTotal = $purchaseOrder->lines->sum(fn ($line) => (float) $line->received_quantity);
$orderedTotal = $purchaseOrder->lines->sum(fn ($line) => (float) $line->ordered_quantity);
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')
    <section class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <a href="{{ route('inventory.purchase-orders.index', ['tenant' => $tenant->slug]) }}" class="text-sm font-semibold text-brand-indigo">← {{ __('app.inventory_ui.purchase_orders') }}</a>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <h2 class="text-2xl font-extrabold tracking-tight">{{ $purchaseOrder->order_number }}</h2>
                <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $statusLabel }}</span>
            </div>
            <p class="mt-2 text-sm text-slate-500">{{ $purchaseOrder->supplier?->name }} · {{ __('app.inventory_ui.order_date') }} {{ $purchaseOrder->order_date->format('Y-m-d') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($purchaseOrder->status->value === 'draft')
                @can('inventory.purchases.manage')
                    <a href="{{ route('inventory.purchase-orders.edit', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) }}" class="inline-flex min-h-10 items-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.edit_purchase_order') }}</a>
                    <form method="POST" action="{{ route('inventory.purchase-orders.approve', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) }}" onsubmit="return confirm(@js(__('app.inventory_ui.purchase_order_approved')))">
                        @csrf
                        <button class="inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">{{ __('app.inventory_ui.approve_purchase_order') }}</button>
                    </form>
                @endcan
            @elseif(in_array($purchaseOrder->status->value, ['approved', 'partially_received'], true))
                @can('inventory.stock.receive')
                    <a href="{{ route('inventory.purchase-orders.receive', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) }}" class="inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">{{ __('app.inventory_ui.receive_purchase_order') }}</a>
                @endcan
                @can('inventory.purchases.manage')
                    <form method="POST" action="{{ route('inventory.purchase-orders.cancel', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) }}" onsubmit="return confirm(@js(__('app.inventory_ui.purchase_order_no_cancel_after_receipt')))">
                        @csrf
                        <button class="inline-flex min-h-10 items-center rounded-xl border border-rose-200 px-4 text-sm font-semibold text-rose-700 dark:border-rose-900/60 dark:text-rose-300">{{ __('app.inventory_ui.cancel_purchase_order') }}</button>
                    </form>
                @endcan
            @endif
        </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            ['label' => __('app.inventory_ui.supplier'), 'value' => $purchaseOrder->supplier?->name ?? '—'],
            ['label' => __('app.inventory_ui.purchase_order_total'), 'value' => $purchaseOrder->currency.' '.number_format($purchaseOrder->subtotal_minor / 100, 2)],
            ['label' => __('app.inventory_ui.received_quantity'), 'value' => rtrim(rtrim(number_format($receivedTotal, 3), '0'), '.').' / '.rtrim(rtrim(number_format($orderedTotal, 3), '0'), '.')],
            ['label' => __('app.inventory_ui.expected_at'), 'value' => $purchaseOrder->expected_at?->format('Y-m-d') ?? '—'],
        ] as $stat)
            <article class="br-panel p-4">
                <p class="text-xs font-semibold text-slate-500">{{ $stat['label'] }}</p>
                <p class="mt-2 text-lg font-extrabold">{{ $stat['value'] }}</p>
            </article>
        @endforeach
    </section>

    <section class="br-panel overflow-hidden">
        <div class="border-b border-slate-200 p-5 dark:border-slate-800">
            <h3 class="font-extrabold">{{ __('app.inventory_ui.purchase_order_lines') }}</h3>
            <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.purchase_order_progress') }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[850px] w-full text-start text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 dark:bg-slate-900/70">
                    <tr>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.product') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.ordered_quantity') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.received_quantity') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.outstanding_quantity') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.purchase_unit_cost') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.line_total') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach($purchaseOrder->lines as $line)
                        @php($remaining = max(0, (float) $line->ordered_quantity - (float) $line->received_quantity))
                        <tr>
                            <td class="px-4 py-4">
                                <p class="font-bold">{{ data_get($line->product_name_snapshot, app()->getLocale()) ?? data_get($line->product_name_snapshot, 'en') ?? data_get($line->product_name_snapshot, 'ar') }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $line->sku_snapshot }} · {{ __('app.inventory_ui.'.$line->unit_snapshot) }}</p>
                            </td>
                            <td class="px-4 py-4 tabular-nums">{{ number_format((float) $line->ordered_quantity, 3) }}</td>
                            <td class="px-4 py-4 font-bold tabular-nums">{{ number_format((float) $line->received_quantity, 3) }}</td>
                            <td class="px-4 py-4 tabular-nums">{{ number_format($remaining, 3) }}</td>
                            <td class="px-4 py-4 tabular-nums">{{ $purchaseOrder->currency }} {{ number_format($line->unit_cost_minor / 100, 2) }}</td>
                            <td class="px-4 py-4 font-bold tabular-nums">{{ $purchaseOrder->currency }} {{ number_format($line->line_total_minor / 100, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($purchaseOrder->notes)
            <p class="border-t border-slate-200 px-5 py-4 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-300">{{ $purchaseOrder->notes }}</p>
        @endif
    </section>

    <section class="br-panel overflow-hidden">
        <div class="border-b border-slate-200 p-5 dark:border-slate-800">
            <h3 class="font-extrabold">{{ __('app.inventory_ui.goods_receipt_history') }}</h3>
            <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.purchase_order_receipt_help') }}</p>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse($purchaseOrder->receipts as $receipt)
                <details class="group p-4 sm:p-5">
                    <summary class="flex cursor-pointer list-none flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="font-bold">{{ $receipt->receipt_number }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $receipt->received_at->format('Y-m-d H:i') }} · {{ __('app.inventory_ui.receipt_recorded_by') }}: {{ $receipt->receiver?->name ?? '—' }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.warehouse') }}: {{ data_get($receipt->warehouse?->name, app()->getLocale()) ?? data_get($receipt->warehouse?->name, 'en') ?? '—' }}</p>
                            @if($receipt->supplier_delivery_reference)
                                <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.delivery_reference') }}: {{ $receipt->supplier_delivery_reference }}</p>
                            @endif
                        </div>
                        <span class="text-sm font-semibold text-brand-indigo">{{ $receipt->lines->count() }} {{ __('app.inventory_ui.purchase_order_lines') }}</span>
                    </summary>
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-[600px] w-full text-start text-sm">
                            <thead class="text-xs font-bold text-slate-500"><tr><th class="py-2">{{ __('app.inventory_ui.product') }}</th><th class="py-2">{{ __('app.inventory_ui.receipt_quantity') }}</th><th class="py-2">{{ __('app.inventory_ui.receipt_movement_reference') }}</th></tr></thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach($receipt->lines as $receiptLine)
                                    <tr>
                                        <td class="py-2">{{ $receiptLine->product?->sku ?? '—' }}</td>
                                        <td class="py-2 tabular-nums">{{ number_format((float) $receiptLine->quantity, 3) }}</td>
                                        <td class="py-2 font-mono text-xs">{{ $receiptLine->movement?->reference ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($receipt->notes)<p class="mt-3 text-sm text-slate-500">{{ $receipt->notes }}</p>@endif
                </details>
            @empty
                <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('app.inventory_ui.no_receipts_yet') }}</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
