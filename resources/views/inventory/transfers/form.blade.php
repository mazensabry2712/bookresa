@extends('layouts.dashboard')
@section('title', __('app.inventory_ui.new_transfer').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.inventory_ui.new_transfer'))
@section('content')
@php($lines=old('lines',[['product_id'=>'','quantity'=>'']]))
<div class="mx-auto max-w-6xl space-y-6">
@include('inventory.partials.navigation')
@if($warehouses->count()<2 || $products->isEmpty())
<section class="br-panel p-6"><h2 class="text-xl font-extrabold">{{ __('app.inventory_ui.new_transfer') }}</h2><p class="mt-2 text-sm text-slate-500">{{ $warehouses->count()<2 ? __('app.inventory_ui.transfer_no_warehouses') : __('app.inventory_ui.transfer_no_products') }}</p><div class="mt-4 flex flex-wrap gap-2">@if($warehouses->count()<2)<a href="{{ route('inventory.warehouses.create',['tenant'=>$tenant->slug]) }}" class="rounded-xl bg-brand-indigo px-4 py-2 text-sm font-bold text-white">+ {{ __('app.inventory_ui.new_warehouse') }}</a>@endif<a href="{{ route('inventory.products.create',['tenant'=>$tenant->slug]) }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold dark:border-slate-700">+ {{ __('app.inventory_ui.new_product') }}</a></div></section>
@else
<section class="br-panel p-5 sm:p-7">
<div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"><div><p class="text-xs font-bold uppercase tracking-[0.15em] text-brand-indigo">{{ __('app.inventory_ui.warehouses') }}</p><h2 class="mt-2 text-2xl font-extrabold">{{ __('app.inventory_ui.create_transfer') }}</h2><p class="mt-2 text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.transfer_form_help') }}</p></div><a href="{{ route('inventory.transfers.index',['tenant'=>$tenant->slug]) }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a></div>
<form method="POST" action="{{ route('inventory.transfers.store',['tenant'=>$tenant->slug]) }}" class="mt-7 space-y-7" id="stock-transfer-form">@csrf
<section><h3 class="text-sm font-extrabold">{{ __('app.inventory_ui.transfer_details') }}</h3><div class="mt-4 grid gap-4 sm:grid-cols-2">
<label class="space-y-1.5 text-sm"><span class="font-semibold">{{ __('app.inventory_ui.transfer_source') }} *</span><select required name="source_warehouse_id" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950"><option value="">—</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((string)old('source_warehouse_id')===(string)$warehouse->id)>{{ data_get($warehouse->name,app()->getLocale()) ?? data_get($warehouse->name,'en') }} · {{ $warehouse->code }}</option>@endforeach</select>@error('source_warehouse_id')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror</label>
<label class="space-y-1.5 text-sm"><span class="font-semibold">{{ __('app.inventory_ui.transfer_destination') }} *</span><select required name="destination_warehouse_id" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950"><option value="">—</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((string)old('destination_warehouse_id')===(string)$warehouse->id)>{{ data_get($warehouse->name,app()->getLocale()) ?? data_get($warehouse->name,'en') }} · {{ $warehouse->code }}</option>@endforeach</select>@error('destination_warehouse_id')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror</label>
<label class="space-y-1.5 text-sm sm:col-span-2"><span class="font-semibold">{{ __('app.inventory_ui.notes') }}</span><textarea name="notes" rows="2" maxlength="2000" class="w-full rounded-xl border border-slate-300 px-3 py-3 dark:border-slate-700 dark:bg-slate-950">{{ old('notes') }}</textarea></label>
</div></section>
<section class="border-t border-slate-200 pt-6 dark:border-slate-800"><div class="flex items-end justify-between gap-3"><div><h3 class="font-extrabold">{{ __('app.inventory_ui.transfer_lines') }}</h3><p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.transfer_dispatch_help') }}</p></div><button type="button" id="add-transfer-line" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold dark:border-slate-700">+ {{ __('app.inventory_ui.add_order_line') }}</button></div>
<div id="transfer-lines" class="mt-4 space-y-3">
@foreach($lines as $i=>$line)
<div data-transfer-line class="grid gap-3 rounded-2xl border border-slate-200 p-3 dark:border-slate-800 sm:grid-cols-[minmax(0,1fr)_12rem_auto] sm:items-end">
<label class="space-y-1.5 text-sm"><span class="font-semibold">{{ __('app.inventory_ui.product') }} *</span><select data-product-select name="lines[{{ $i }}][product_id]" required class="min-h-11 w-full rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950"><option value="">— {{ __('app.inventory_ui.select_product') }} —</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected((string)($line['product_id']??'')===(string)$product->id)>{{ $product->sku }} — {{ data_get($product->name,app()->getLocale()) ?? data_get($product->name,'en') }}</option>@endforeach</select></label>
<label class="space-y-1.5 text-sm"><span class="font-semibold">{{ __('app.inventory_ui.transfer_requested_quantity') }} *</span><input name="lines[{{ $i }}][quantity]" type="number" min="0.001" max="99999999999.999" step="0.001" required value="{{ $line['quantity']??'' }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 tabular-nums dark:border-slate-700 dark:bg-slate-950"></label>
<button type="button" data-remove-transfer-line class="min-h-11 rounded-xl border border-rose-200 px-4 text-sm font-semibold text-rose-700 dark:border-rose-900/60 dark:text-rose-300">{{ __('app.inventory_ui.remove_order_line') }}</button>
</div>
@endforeach
</div>
@error('lines')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
@foreach(['product_id','quantity'] as $field)@foreach($errors->get('lines.*.'.$field) as $messages)@foreach($messages as $message)<p class="text-sm text-rose-600">{{ $message }}</p>@endforeach @endforeach @endforeach
</section>
<div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:justify-end"><a href="{{ route('inventory.transfers.index',['tenant'=>$tenant->slug]) }}" class="rounded-xl border border-slate-200 px-5 py-3 text-center text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a><button class="rounded-xl bg-brand-indigo px-5 py-3 text-sm font-bold text-white">{{ __('app.inventory_ui.create_transfer') }}</button></div>
</form>
</section>
@endif
</div>
<template id="transfer-line-template"><div data-transfer-line class="grid gap-3 rounded-2xl border border-slate-200 p-3 dark:border-slate-800 sm:grid-cols-[minmax(0,1fr)_12rem_auto] sm:items-end"><label class="space-y-1.5 text-sm"><span class="font-semibold">{{ __('app.inventory_ui.product') }} *</span><select data-product-select required class="min-h-11 w-full rounded-xl border border-slate-300 px-3 dark:border-slate-700 dark:bg-slate-950"><option value="">— {{ __('app.inventory_ui.select_product') }} —</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->sku }} — {{ data_get($product->name,app()->getLocale()) ?? data_get($product->name,'en') }}</option>@endforeach</select></label><label class="space-y-1.5 text-sm"><span class="font-semibold">{{ __('app.inventory_ui.transfer_requested_quantity') }} *</span><input type="number" min="0.001" max="99999999999.999" step="0.001" required class="min-h-11 w-full rounded-xl border border-slate-300 px-3 tabular-nums dark:border-slate-700 dark:bg-slate-950"></label><button type="button" data-remove-transfer-line class="min-h-11 rounded-xl border border-rose-200 px-4 text-sm font-semibold text-rose-700 dark:border-rose-900/60 dark:text-rose-300">{{ __('app.inventory_ui.remove_order_line') }}</button></div></template>
<script>
(() => {
 const container=document.getElementById('transfer-lines'), add=document.getElementById('add-transfer-line'), template=document.getElementById('transfer-line-template');
 if(!container||!add||!template)return;
 const reindex=()=>container.querySelectorAll('[data-transfer-line]').forEach((row,i)=>{row.querySelector('[data-product-select]').name=`lines[${i}][product_id]`;row.querySelector('input[type=number]').name=`lines[${i}][quantity]`;});
 add.addEventListener('click',()=>{if(container.querySelectorAll('[data-transfer-line]').length<100){container.appendChild(template.content.cloneNode(true));reindex();}});
 container.addEventListener('click',e=>{const button=e.target.closest('[data-remove-transfer-line]');if(!button)return;const rows=container.querySelectorAll('[data-transfer-line]');if(rows.length===1){rows[0].querySelector('[data-product-select]').value='';rows[0].querySelector('input[type=number]').value='';return;}button.closest('[data-transfer-line]').remove();reindex();});
 reindex();
})();
</script>
@endsection
