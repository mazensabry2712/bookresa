@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.record_goods_receipt').' — '.$purchaseOrder->order_number)
@section('heading', __('app.inventory_ui.record_goods_receipt'))
@section('content')
@php
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
$statusLabel = $purchaseOrder->status->value === 'partially_received'
    ? __('app.inventory_ui.purchase_order_partially_received')
    : __('app.inventory_ui.purchase_order_approved_status');
@endphp
<div class="mx-auto max-w-5xl space-y-6">
    @include('inventory.partials.navigation')
    <section class="br-panel p-5 sm:p-7">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <a href="{{ route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) }}" class="text-sm font-semibold text-brand-indigo">← {{ $purchaseOrder->order_number }}</a>
                <h2 class="mt-3 text-2xl font-extrabold">{{ __('app.inventory_ui.record_goods_receipt') }}</h2>
                <p class="mt-2 text-sm text-slate-500">{{ $purchaseOrder->supplier?->name }} · {{ $purchaseOrder->currency }}</p>
            </div>
            <span class="inline-flex rounded-full bg-indigo-50 px-3 py-1 text-xs font-bold text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300">{{ $statusLabel }}</span>
        </div>
        <p class="mt-4 rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-600 dark:bg-slate-900 dark:text-slate-300">{{ __('app.inventory_ui.purchase_order_receive_help') }}</p>

        <form method="POST" action="{{ route('inventory.purchase-orders.receipts.store', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) }}" class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.select_warehouse') }} *</span>
                    <select name="warehouse_id" required class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @foreach($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id', $defaultWarehouse->id) === (int) $warehouse->id)>{{ data_get($warehouse->name, app()->getLocale()) ?? data_get($warehouse->name, 'en') }} · {{ $warehouse->code }}</option>
                        @endforeach
                    </select>
                    @error('warehouse_id')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>

                <label class="space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.supplier_delivery_reference') }}</span>
                    <input name="supplier_delivery_reference" maxlength="120" value="{{ old('supplier_delivery_reference') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                </label>
                <label class="space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.notes') }}</span>
                    <input name="notes" maxlength="1500" value="{{ old('notes') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                </label>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-800">
                <table class="min-w-[700px] w-full text-start text-sm">
                    <thead class="bg-slate-50 text-xs font-bold text-slate-500 dark:bg-slate-900/70">
                        <tr>
                            <th class="px-4 py-3">{{ __('app.inventory_ui.product') }}</th>
                            <th class="px-4 py-3">{{ __('app.inventory_ui.ordered_quantity') }}</th>
                            <th class="px-4 py-3">{{ __('app.inventory_ui.received_quantity') }}</th>
                            <th class="px-4 py-3">{{ __('app.inventory_ui.outstanding_quantity') }}</th>
                            <th class="px-4 py-3">{{ __('app.inventory_ui.receipt_quantity') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach($purchaseOrder->lines as $line)
                            @php($outstanding = max(0, (float) $line->ordered_quantity - (float) $line->received_quantity))
                            @if($outstanding > 0)
                                <tr>
                                    <td class="px-4 py-4">
                                        <p class="font-bold">{{ $localized($line->product_name_snapshot) }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ $line->sku_snapshot }}</p>
                                        <input type="hidden" name="lines[{{ $loop->index }}][line_id]" value="{{ $line->id }}">
                                    </td>
                                    <td class="px-4 py-4 tabular-nums">{{ number_format((float) $line->ordered_quantity, 3) }}</td>
                                    <td class="px-4 py-4 tabular-nums">{{ number_format((float) $line->received_quantity, 3) }}</td>
                                    <td class="px-4 py-4 font-bold tabular-nums">{{ number_format($outstanding, 3) }}</td>
                                    <td class="px-4 py-4">
                                        <input name="lines[{{ $loop->index }}][quantity]" type="number" min="0.001" max="{{ number_format($outstanding, 3, '.', '') }}" step="0.001" value="{{ old("lines.$loop->index.quantity") }}" class="min-h-10 w-full max-w-40 rounded-xl border border-slate-300 px-3 tabular-nums dark:border-slate-700 dark:bg-slate-950">
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('lines')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            @error('receipt')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:justify-end">
                <a href="{{ route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
                <button class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.record_goods_receipt') }}</button>
            </div>
        </form>
    </section>
</div>
@endsection
