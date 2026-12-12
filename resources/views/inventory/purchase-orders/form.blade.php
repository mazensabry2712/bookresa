@extends('layouts.dashboard')
@section('title', ($purchaseOrder ? __('app.inventory_ui.edit_purchase_order') : __('app.inventory_ui.new_purchase_order')).' — '.config('app.name', 'BookResa'))
@section('heading', $purchaseOrder ? __('app.inventory_ui.edit_purchase_order') : __('app.inventory_ui.new_purchase_order'))
@section('content')
@php
$isEditing = $purchaseOrder !== null;
$action = $isEditing
    ? route('inventory.purchase-orders.update', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder])
    : route('inventory.purchase-orders.store', ['tenant' => $tenant->slug]);
$localized = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
$initialLines = old('lines');
if (!is_array($initialLines)) {
    $initialLines = $purchaseOrder
        ? $purchaseOrder->lines->map(fn ($line) => [
            'product_id' => $line->product_id,
            'supplier_sku' => $line->supplier_sku,
            'quantity' => $line->ordered_quantity,
            'unit_cost' => number_format($line->unit_cost_minor / 100, 2, '.', ''),
        ])->all()
        : [['product_id' => '', 'supplier_sku' => '', 'quantity' => '', 'unit_cost' => '']];
}
@endphp
<div class="mx-auto max-w-6xl space-y-6">
    @include('inventory.partials.navigation')
    @if($suppliers->isEmpty() || $products->isEmpty())
        <section class="br-panel p-6">
            <h2 class="text-xl font-extrabold">{{ __('app.inventory_ui.new_purchase_order') }}</h2>
            <p class="mt-2 text-sm text-slate-500">{{ $suppliers->isEmpty() ? __('app.inventory_ui.purchase_order_no_supplier') : __('app.inventory_ui.purchase_order_no_products') }}</p>
            <div class="mt-4 flex flex-wrap gap-2">
                @if($suppliers->isEmpty())
                    <a href="{{ route('inventory.suppliers.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 items-center rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">+ {{ __('app.inventory_ui.new_supplier') }}</a>
                @endif
                <a href="{{ route('inventory.products.create', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 items-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">+ {{ __('app.inventory_ui.new_product') }}</a>
            </div>
        </section>
    @else
        <section class="br-panel p-5 sm:p-7">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.purchase_orders') }}</p>
                    <h2 class="mt-2 text-2xl font-extrabold">{{ $isEditing ? __('app.inventory_ui.edit_purchase_order') : __('app.inventory_ui.new_purchase_order') }}</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.purchase_order_form_help') }}</p>
                </div>
                <a href="{{ $isEditing ? route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) : route('inventory.purchase-orders.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
            </div>

            <form method="POST" action="{{ $action }}" class="mt-7 space-y-7">
                @csrf
                @if($isEditing) @method('PUT') @endif
                <section>
                    <h3 class="text-sm font-extrabold">{{ __('app.inventory_ui.purchase_order_details') }}</h3>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <label class="space-y-1.5 text-sm xl:col-span-2">
                            <span class="font-semibold">{{ __('app.inventory_ui.supplier') }} *</span>
                            <select name="supplier_id" required class="min-h-11 w-full rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                                <option value="">—</option>
                                @foreach($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $purchaseOrder?->supplier_id) === (string) $supplier->id)>{{ $supplier->code }} — {{ $supplier->name }}</option>
                                @endforeach
                            </select>
                            @error('supplier_id')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                        </label>
                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.inventory_ui.order_date') }} *</span>
                            <input name="order_date" type="date" required value="{{ old('order_date', $purchaseOrder?->order_date?->format('Y-m-d') ?? now()->toDateString()) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                            @error('order_date')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                        </label>
                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.inventory_ui.expected_at') }}</span>
                            <input name="expected_at" type="date" value="{{ old('expected_at', $purchaseOrder?->expected_at?->format('Y-m-d')) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950">
                            @error('expected_at')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                        </label>
                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.inventory_ui.currency') }} *</span>
                            <input name="currency" required minlength="3" maxlength="3" dir="ltr" value="{{ old('currency', $purchaseOrder?->currency ?? 'EGP') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 uppercase dark:border-slate-700 dark:bg-slate-950">
                            @error('currency')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">{{ __('app.inventory_ui.purchase_order_currency_help') }}</p>
                </section>

                <section class="border-t border-slate-200 pt-6 dark:border-slate-800">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h3 class="font-extrabold">{{ __('app.inventory_ui.purchase_order_lines') }}</h3>
                            <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.purchase_order_form_help') }}</p>
                        </div>
                        <button type="button" data-add-purchase-line class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-bold dark:border-slate-700">+ {{ __('app.inventory_ui.add_order_line') }}</button>
                    </div>
                    <div class="mt-4 space-y-3" data-purchase-lines>
                        @foreach($initialLines as $index => $line)
                            <div class="rounded-2xl border border-slate-200 p-4 dark:border-slate-800" data-purchase-line>
                                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                                    <label class="space-y-1 text-xs font-semibold">
                                        <span>{{ __('app.inventory_ui.product') }} *</span>
                                        <select name="lines[{{ $index }}][product_id]" required class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                                            <option value="">—</option>
                                            @foreach($products as $product)
                                                <option value="{{ $product->id }}" @selected((string) ($line['product_id'] ?? '') === (string) $product->id)>{{ $product->sku }} — {{ $localized($product->name) }} ({{ $product->currency }})</option>
                                            @endforeach
                                        </select>
                                        @error("lines.$index.product_id")<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                                    </label>
                                    <label class="space-y-1 text-xs font-semibold">
                                        <span>{{ __('app.inventory_ui.ordered_quantity') }} *</span>
                                        <input name="lines[{{ $index }}][quantity]" required type="number" min="0.001" max="1000000" step="0.001" value="{{ $line['quantity'] ?? '' }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                                        @error("lines.$index.quantity")<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                                    </label>
                                    <label class="space-y-1 text-xs font-semibold">
                                        <span>{{ __('app.inventory_ui.purchase_unit_cost') }} *</span>
                                        <input name="lines[{{ $index }}][unit_cost]" required type="number" min="0" max="999999.99" step="0.01" value="{{ $line['unit_cost'] ?? '' }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                                        @error("lines.$index.unit_cost")<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                                    </label>
                                    <label class="space-y-1 text-xs font-semibold">
                                        <span>{{ __('app.inventory_ui.supplier_sku') }}</span>
                                        <input name="lines[{{ $index }}][supplier_sku]" maxlength="64" dir="ltr" value="{{ $line['supplier_sku'] ?? '' }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                                    </label>
                                    <div class="flex items-end">
                                        <button type="button" data-remove-purchase-line class="inline-flex min-h-10 w-full items-center justify-center rounded-xl border border-rose-200 px-3 text-xs font-bold text-rose-700 dark:border-rose-900/60 dark:text-rose-300">{{ __('app.inventory_ui.remove_order_line') }}</button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @error('lines')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    @error('currency')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    <template id="purchase-line-template">
                        <div class="rounded-2xl border border-slate-200 p-4 dark:border-slate-800" data-purchase-line>
                            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                                <label class="space-y-1 text-xs font-semibold">
                                    <span>{{ __('app.inventory_ui.product') }} *</span>
                                    <select name="lines[__INDEX__][product_id]" required class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                                        <option value="">—</option>
                                        @foreach($products as $product)
                                            <option value="{{ $product->id }}">{{ $product->sku }} — {{ $localized($product->name) }} ({{ $product->currency }})</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.ordered_quantity') }} *</span><input name="lines[__INDEX__][quantity]" required type="number" min="0.001" max="1000000" step="0.001" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                                <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.purchase_unit_cost') }} *</span><input name="lines[__INDEX__][unit_cost]" required type="number" min="0" max="999999.99" step="0.01" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                                <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.supplier_sku') }}</span><input name="lines[__INDEX__][supplier_sku]" maxlength="64" dir="ltr" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                                <div class="flex items-end"><button type="button" data-remove-purchase-line class="inline-flex min-h-10 w-full items-center justify-center rounded-xl border border-rose-200 px-3 text-xs font-bold text-rose-700 dark:border-rose-900/60 dark:text-rose-300">{{ __('app.inventory_ui.remove_order_line') }}</button></div>
                            </div>
                        </div>
                    </template>
                </section>

                <section class="border-t border-slate-200 pt-6 dark:border-slate-800">
                    <label class="block space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.notes') }}</span>
                        <textarea name="notes" rows="3" maxlength="2000" class="w-full rounded-xl border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('notes', $purchaseOrder?->notes) }}</textarea>
                    </label>
                </section>
                <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:justify-end">
                    <a href="{{ $isEditing ? route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder]) : route('inventory.purchase-orders.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
                    <button class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ __('app.inventory_ui.save_purchase_order') }}</button>
                </div>
            </form>
        </section>
    @endif
</div>
<script>
(() => {
    const container = document.querySelector('[data-purchase-lines]');
    const addButton = document.querySelector('[data-add-purchase-line]');
    const template = document.getElementById('purchase-line-template');
    if (!container || !addButton || !template) return;
    let nextIndex = {{ count($initialLines) }};
    addButton.addEventListener('click', () => {
        if (container.querySelectorAll('[data-purchase-line]').length >= 50) return;
        const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        container.append(wrapper.firstElementChild);
    });
    container.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-purchase-line]');
        if (!button) return;
        const rows = container.querySelectorAll('[data-purchase-line]');
        if (rows.length <= 1) {
            rows[0].querySelectorAll('input').forEach(input => input.value = '');
            rows[0].querySelectorAll('select').forEach(select => select.selectedIndex = 0);
            return;
        }
        button.closest('[data-purchase-line]').remove();
    });
})();
</script>
@endsection
