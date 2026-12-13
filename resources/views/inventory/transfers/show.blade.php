@extends('layouts.dashboard')
@section('title',$transfer->transfer_number.' — '.config('app.name','BookResa'))
@section('heading',$transfer->transfer_number)
@section('content')
@php
$s=$transfer->status->value;
$status=match($s){'draft'=>__('app.inventory_ui.transfer_draft'),'dispatched'=>__('app.inventory_ui.transfer_dispatched'),'partially_received'=>__('app.inventory_ui.transfer_partially_received'),'received'=>__('app.inventory_ui.transfer_received'),default=>__('app.inventory_ui.transfer_cancelled')};
$groupedQuantities=fn($items,$unit,$quantity)=>$items->groupBy($unit)->map(fn($group)=>$group->sum($quantity))->filter(fn($value)=>$value>0)->sortKeys();
$requestedByUnit=$groupedQuantities($transfer->lines,fn($line)=>$line->unit_snapshot,fn($line)=>(float)$line->requested_quantity);
$dispatchedByUnit=$groupedQuantities($transfer->lines,fn($line)=>$line->unit_snapshot,fn($line)=>(float)$line->dispatched_quantity);
$receivedByUnit=$groupedQuantities($transfer->lines,fn($line)=>$line->unit_snapshot,fn($line)=>(float)$line->received_quantity);
$transitByUnit=$groupedQuantities($transfer->lines,fn($line)=>$line->unit_snapshot,fn($line)=>max(0,(float)$line->dispatched_quantity-(float)$line->received_quantity));
$receiptQuantitiesByUnit=fn($receipt)=>$groupedQuantities($receipt->lines,fn($line)=>$line->transferLine?->unit_snapshot??'piece',fn($line)=>(float)$line->quantity);
$local=fn($w)=>data_get($w?->name,app()->getLocale())??data_get($w?->name,'en')??'—';
@endphp
<div class="space-y-6">@include('inventory.partials.navigation')
<section class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"><div><a href="{{ route('inventory.transfers.index',['tenant'=>$tenant->slug]) }}" class="text-sm font-semibold text-brand-indigo">← {{ __('app.inventory_ui.transfers') }}</a><div class="mt-3 flex flex-wrap items-center gap-3"><h2 class="text-2xl font-extrabold">{{ $transfer->transfer_number }}</h2><span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold dark:bg-slate-800">{{ $status }}</span></div><p class="mt-2 text-sm text-slate-500">{{ $local($transfer->sourceWarehouse) }} → {{ $local($transfer->destinationWarehouse) }}</p></div>
<div class="flex flex-wrap gap-2">
@if($transfer->status===\App\Domain\Inventory\Enums\InventoryStockTransferStatus::Draft)
@can('inventory.stock.transfer')
<form method="POST" action="{{ route('inventory.transfers.dispatch',['tenant'=>$tenant->slug,'transfer'=>$transfer]) }}" onsubmit="return confirm(@js(__('app.inventory_ui.transfer_dispatch_confirm')))">@csrf<input type="hidden" name="idempotency_key" value="{{ $dispatchIdempotencyKey }}"><button class="min-h-10 rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">{{ __('app.inventory_ui.transfer_dispatch') }}</button></form>
<form method="POST" action="{{ route('inventory.transfers.cancel',['tenant'=>$tenant->slug,'transfer'=>$transfer]) }}" onsubmit="return confirm(@js(__('app.inventory_ui.transfer_cancel_confirm')))">@csrf<button class="min-h-10 rounded-xl border border-rose-200 px-4 text-sm font-semibold text-rose-700">{{ __('app.inventory_ui.transfer_cancel') }}</button></form>
@endcan
@elseif($transfer->status->canReceive())
@can('inventory.stock.receive')<a href="{{ route('inventory.transfers.receive',['tenant'=>$tenant->slug,'transfer'=>$transfer]) }}" class="min-h-10 rounded-xl bg-brand-indigo px-4 py-2 text-sm font-bold text-white">{{ __('app.inventory_ui.transfer_receive') }}</a>@endcan
@endif
</div></section>
@if($errors->any())<section class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</section>@endif
<section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
@foreach([['transfer_requested_quantity',$requestedByUnit],['transfer_dispatched_quantity',$dispatchedByUnit],['transfer_received_quantity',$receivedByUnit],['transfer_in_transit_quantity',$transitByUnit]] as [$label,$values])
<article class="br-panel min-w-0 p-4">
<p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.'.$label) }}</p>
<div class="mt-3 flex flex-wrap gap-2">
@forelse($values as $unit=>$value)
<span class="rounded-lg bg-slate-50 px-2.5 py-1.5 text-sm font-extrabold tabular-nums text-slate-800 dark:bg-slate-900 dark:text-slate-100">{{ number_format($value,3) }} {{ __('app.inventory_ui.'.$unit) }}</span>
@empty
<span class="text-sm text-slate-400">—</span>
@endforelse
</div>
</article>
@endforeach
</section>
<section class="grid gap-3 lg:grid-cols-2"><article class="br-panel p-5"><p class="text-xs font-bold text-slate-500">{{ __('app.inventory_ui.transfer_source') }}</p><h3 class="mt-2 text-lg font-extrabold">{{ $local($transfer->sourceWarehouse) }}</h3><p class="mt-1 text-sm text-slate-500">{{ $transfer->sourceWarehouse?->code }} · {{ __('app.inventory_ui.transfer_dispatched_by') }}: {{ $transfer->dispatcher?->name??'—' }}</p></article><article class="br-panel p-5"><p class="text-xs font-bold text-slate-500">{{ __('app.inventory_ui.transfer_destination') }}</p><h3 class="mt-2 text-lg font-extrabold">{{ $local($transfer->destinationWarehouse) }}</h3><p class="mt-1 text-sm text-slate-500">{{ $transfer->destinationWarehouse?->code }} · {{ __('app.inventory_ui.transfer_created_by') }}: {{ $transfer->creator?->name??'—' }}</p></article></section>
<section class="br-panel overflow-hidden"><div class="border-b border-slate-200 p-5 dark:border-slate-800"><h3 class="font-extrabold">{{ __('app.inventory_ui.transfer_lines') }}</h3><p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.transfer_transit_note') }}</p></div><div class="overflow-x-auto"><table class="min-w-[780px] w-full text-start text-sm"><thead class="bg-slate-50 text-xs font-bold text-slate-500"><tr><th class="px-4 py-3">{{ __('app.inventory_ui.product') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_requested_quantity') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_dispatched_quantity') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_received_quantity') }}</th><th class="px-4 py-3">{{ __('app.inventory_ui.transfer_remaining_quantity') }}</th></tr></thead><tbody class="divide-y divide-slate-100 dark:divide-slate-800">
@foreach($transfer->lines as $line)<tr><td class="px-4 py-4"><p class="font-bold">{{ data_get($line->product_name_snapshot,app()->getLocale())??data_get($line->product_name_snapshot,'en') }}</p><p class="mt-1 text-xs text-slate-500">{{ $line->sku_snapshot }} · {{ __('app.inventory_ui.'.$line->unit_snapshot) }}</p></td><td class="px-4 py-4 tabular-nums">{{ number_format((float)$line->requested_quantity,3) }}</td><td class="px-4 py-4 tabular-nums">{{ number_format((float)$line->dispatched_quantity,3) }}</td><td class="px-4 py-4 font-bold tabular-nums">{{ number_format((float)$line->received_quantity,3) }}</td><td class="px-4 py-4 tabular-nums">{{ number_format(max(0,(float)$line->dispatched_quantity-(float)$line->received_quantity),3) }}</td></tr>@endforeach
</tbody></table></div></section>
<section class="br-panel overflow-hidden"><div class="border-b border-slate-200 p-5 dark:border-slate-800"><h3 class="font-extrabold">{{ __('app.inventory_ui.transfer_receipt_history') }}</h3></div>
@forelse($transfer->receipts as $receipt)<article class="space-y-3 border-b border-slate-100 p-5 last:border-0 dark:border-slate-800"><div class="flex flex-wrap items-center justify-between gap-2"><div><p class="font-bold">{{ $receipt->receipt_number }}</p><p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.transfer_received_by') }}: {{ $receipt->receiver?->name??'—' }} · {{ $receipt->received_at?->format('Y-m-d H:i') }}</p></div><div class="flex flex-wrap justify-end gap-2">
@foreach($receiptQuantitiesByUnit($receipt) as $unit=>$quantity)
<span class="rounded-lg bg-slate-50 px-2.5 py-1.5 text-xs font-bold tabular-nums dark:bg-slate-900">{{ number_format($quantity,3) }} {{ __('app.inventory_ui.'.$unit) }}</span>
@endforeach
</div></div><div class="grid gap-2 sm:grid-cols-2">@foreach($receipt->lines as $rl)<div class="rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-900"><p class="font-semibold">{{ data_get($rl->transferLine?->product_name_snapshot,app()->getLocale())??data_get($rl->transferLine?->product_name_snapshot,'en') }}</p><p class="mt-1 text-xs text-slate-500">{{ number_format((float)$rl->quantity,3) }} · {{ __('app.inventory_ui.transfer_movement_reference') }} #{{ $rl->movement_id }}</p></div>@endforeach</div>@if($receipt->notes)<p class="text-sm text-slate-500">{{ $receipt->notes }}</p>@endif</article>
@empty<p class="p-6 text-sm text-slate-500">{{ __('app.inventory_ui.transfer_receipt_empty') }}</p>@endforelse
</section>
@if($transfer->notes)<section class="br-panel p-5"><h3 class="font-extrabold">{{ __('app.inventory_ui.notes') }}</h3><p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $transfer->notes }}</p></section>@endif
</div>
@endsection
