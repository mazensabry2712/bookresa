@extends('layouts.dashboard')
@section('title', $supplier->name.' — '.config('app.name', 'BookResa'))
@section('heading', $supplier->name)
@section('content')
@php
$localizedProduct = static fn (?array $value): string => (string) (data_get($value, app()->getLocale()) ?? data_get($value, 'en') ?? data_get($value, 'ar') ?? '—');
@endphp
<div class="space-y-6">
    @include('inventory.partials.navigation')

    <section class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <a href="{{ route('inventory.suppliers.index', ['tenant' => $tenant->slug]) }}" class="text-sm font-semibold text-brand-indigo">← {{ __('app.inventory_ui.back_to_suppliers') }}</a>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <h2 class="text-2xl font-extrabold tracking-tight">{{ $supplier->name }}</h2>
                <span @class([
                    'inline-flex rounded-full px-3 py-1 text-xs font-bold',
                    'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' => $supplier->is_active,
                    'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => !$supplier->is_active,
                ])>{{ $supplier->is_active ? __('app.inventory_ui.active') : __('app.inventory_ui.inactive') }}</span>
            </div>
            <p class="mt-2 text-sm text-slate-500">{{ $supplier->code }}@if($supplier->legal_name) · {{ $supplier->legal_name }}@endif</p>
        </div>
        @can('inventory.products.manage')
            <a href="{{ route('inventory.suppliers.edit', ['tenant' => $tenant->slug, 'supplier' => $supplier]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.edit_supplier') }}</a>
        @endcan
    </section>

    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            ['label' => __('app.inventory_ui.supplier_contacts'), 'value' => $supplier->contacts->count()],
            ['label' => __('app.inventory_ui.supplier_price_history'), 'value' => $supplier->prices->count()],
            ['label' => __('app.inventory_ui.city'), 'value' => $supplier->city ?: '—'],
            ['label' => __('app.inventory_ui.country_code'), 'value' => $supplier->country_code],
        ] as $stat)
            <article class="br-panel p-4">
                <p class="text-xs font-semibold text-slate-500">{{ $stat['label'] }}</p>
                <p class="mt-2 text-lg font-extrabold tabular-nums">{{ is_numeric($stat['value']) ? number_format($stat['value']) : $stat['value'] }}</p>
            </article>
        @endforeach
    </section>

    <section class="br-panel p-5 sm:p-6">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-extrabold">{{ __('app.inventory_ui.supplier_details') }}</h3>
            @if($supplier->website)
                <a href="{{ $supplier->website }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-brand-indigo">{{ __('app.inventory_ui.website') }} ↗</a>
            @endif
        </div>
        <dl class="mt-5 grid gap-x-8 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach([
                [__('app.inventory_ui.email'), $supplier->email],
                [__('app.inventory_ui.phone'), $supplier->phone],
                [__('app.inventory_ui.whatsapp'), $supplier->whatsapp],
                [__('app.inventory_ui.tax_registration_number'), $supplier->tax_registration_number],
                [__('app.inventory_ui.city'), $supplier->city],
                [__('app.inventory_ui.address'), $supplier->address],
            ] as [$label, $value])
                <div class="min-w-0">
                    <dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt>
                    <dd class="mt-1 break-words text-sm font-medium">{{ $value ?: '—' }}</dd>
                </div>
            @endforeach
        </dl>
        @if($supplier->notes)
            <div class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
                <p class="text-xs font-semibold text-slate-500">{{ __('app.inventory_ui.supplier_notes') }}</p>
                <p class="mt-1 whitespace-pre-line text-sm leading-6">{{ $supplier->notes }}</p>
            </div>
        @endif
    </section>

    <section class="grid gap-6 xl:grid-cols-[minmax(0,1.2fr)_minmax(19rem,0.8fr)]">
        <div class="br-panel overflow-hidden">
            <div class="border-b border-slate-200 p-5 dark:border-slate-800">
                <h3 class="font-extrabold">{{ __('app.inventory_ui.supplier_contacts') }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.supplier_contacts_help') }}</p>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($supplier->contacts as $contact)
                    <div class="p-4 sm:p-5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-bold">{{ $contact->name }}</p>
                                    @if($contact->is_primary)
                                        <span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-bold text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300">{{ __('app.inventory_ui.primary_contact') }}</span>
                                    @endif
                                    @unless($contact->is_active)
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-500 dark:bg-slate-800">{{ __('app.inventory_ui.inactive') }}</span>
                                    @endunless
                                </div>
                                @if($contact->job_title)<p class="mt-1 text-sm text-slate-500">{{ $contact->job_title }}</p>@endif
                                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-600 dark:text-slate-300">
                                    @if($contact->phone)<a href="tel:{{ $contact->phone }}" dir="ltr">{{ $contact->phone }}</a>@endif
                                    @if($contact->whatsapp)<span dir="ltr">WhatsApp: {{ $contact->whatsapp }}</span>@endif
                                    @if($contact->email)<a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a>@endif
                                </div>
                            </div>
                            @can('inventory.products.manage')
                                <div class="flex flex-wrap gap-2">
                                    <details class="group">
                                        <summary class="inline-flex min-h-9 cursor-pointer list-none items-center rounded-lg border border-slate-200 px-3 text-xs font-bold dark:border-slate-700">{{ __('app.inventory_ui.edit') }}</summary>
                                        <div class="fixed inset-0 z-40 hidden bg-slate-950/40 group-open:block" aria-hidden="true"></div>
                                        <div class="absolute z-50 mt-2 w-[min(88vw,28rem)] rounded-2xl border border-slate-200 bg-white p-4 text-start shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                            <form method="POST" action="{{ route('inventory.suppliers.contacts.update', ['tenant' => $tenant->slug, 'supplier' => $supplier, 'contact' => $contact]) }}" class="space-y-3">
                                                @csrf @method('PUT')
                                                <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.contact_name') }}</span><input name="name" required maxlength="160" value="{{ $contact->name }}" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                                                <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.job_title') }}</span><input name="job_title" maxlength="120" value="{{ $contact->job_title }}" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                                                <div class="grid grid-cols-2 gap-2">
                                                    <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.phone') }}</span><input name="phone" dir="ltr" value="{{ $contact->phone }}" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                                                    <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.whatsapp') }}</span><input name="whatsapp" dir="ltr" value="{{ $contact->whatsapp }}" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                                                </div>
                                                <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.email') }}</span><input name="email" type="email" value="{{ $contact->email }}" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                                                <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.notes') }}</span><textarea name="notes" rows="2" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">{{ $contact->notes }}</textarea></label>
                                                <div class="flex flex-wrap gap-4 text-xs font-semibold">
                                                    <label class="flex items-center gap-2"><input type="hidden" name="is_primary" value="0"><input type="checkbox" name="is_primary" value="1" @checked($contact->is_primary)> {{ __('app.inventory_ui.primary_contact') }}</label>
                                                    <label class="flex items-center gap-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($contact->is_active)> {{ __('app.inventory_ui.active') }}</label>
                                                </div>
                                                <button class="min-h-10 rounded-lg bg-brand-indigo px-4 text-xs font-bold text-white">{{ __('app.inventory_ui.update_supplier') }}</button>
                                            </form>
                                        </div>
                                    </details>
                                    <form method="POST" action="{{ route('inventory.suppliers.contacts.destroy', ['tenant' => $tenant->slug, 'supplier' => $supplier, 'contact' => $contact]) }}" onsubmit="return confirm(@js(__('app.inventory_ui.contact_deleted')))">
                                        @csrf @method('DELETE')
                                        <button class="inline-flex min-h-9 items-center rounded-lg border border-rose-200 px-3 text-xs font-bold text-rose-700 dark:border-rose-900/60 dark:text-rose-300">{{ __('app.inventory_ui.delete') }}</button>
                                    </form>
                                </div>
                            @endcan
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('app.inventory_ui.no_supplier_contacts') }}</p>
                @endforelse
            </div>
            @can('inventory.products.manage')
                <div class="border-t border-slate-200 p-5 dark:border-slate-800">
                    <h4 class="font-bold">{{ __('app.inventory_ui.add_supplier_contact') }}</h4>
                    <p class="mt-1 text-xs text-slate-500">{{ __('app.inventory_ui.contact_form_help') }}</p>
                    <form method="POST" action="{{ route('inventory.suppliers.contacts.store', ['tenant' => $tenant->slug, 'supplier' => $supplier]) }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                        @csrf
                        <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.contact_name') }} *</span><input name="name" required maxlength="160" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                        <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.job_title') }}</span><input name="job_title" maxlength="120" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                        <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.phone') }}</span><input name="phone" dir="ltr" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                        <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.whatsapp') }}</span><input name="whatsapp" dir="ltr" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                        <label class="space-y-1 text-xs font-semibold sm:col-span-2"><span>{{ __('app.inventory_ui.email') }}</span><input name="email" type="email" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                        <label class="space-y-1 text-xs font-semibold sm:col-span-2"><span>{{ __('app.inventory_ui.notes') }}</span><textarea name="notes" rows="2" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"></textarea></label>
                        <label class="flex items-center gap-2 text-xs font-semibold sm:col-span-2"><input type="checkbox" name="is_primary" value="1" class="rounded border-slate-300 text-brand-indigo"> {{ __('app.inventory_ui.primary_contact') }}</label>
                        <div class="sm:col-span-2"><button class="min-h-10 rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">{{ __('app.inventory_ui.add_supplier_contact') }}</button></div>
                    </form>
                </div>
            @endcan
        </div>

        <aside class="br-panel h-fit p-5 sm:p-6">
            <h3 class="font-extrabold">{{ __('app.inventory_ui.add_supplier_price') }}</h3>
            <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.price_form_help') }}</p>
            @can('inventory.products.manage')
                @if($products->isNotEmpty())
                    <form method="POST" action="{{ route('inventory.suppliers.prices.store', ['tenant' => $tenant->slug, 'supplier' => $supplier]) }}" class="mt-5 space-y-3">
                        @csrf
                        <label class="block space-y-1 text-xs font-semibold">
                            <span>{{ __('app.inventory_ui.product') }} *</span>
                            <select name="product_id" required class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                                <option value="">—</option>
                                @foreach($products as $product)
                                    <option value="{{ $product->id }}">{{ $product->sku }} — {{ $localizedProduct($product->name) }}</option>
                                @endforeach
                            </select>
                            @error('product_id')<span class="text-rose-600">{{ $message }}</span>@enderror
                        </label>
                        <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.supplier_sku') }}</span><input name="supplier_sku" maxlength="64" dir="ltr" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                        <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-2">
                            <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.purchase_unit_cost') }} *</span><input name="unit_cost" required inputmode="decimal" placeholder="0.00" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                            <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.currency') }}</span><input name="currency" required minlength="3" maxlength="3" value="EGP" dir="ltr" class="min-h-10 w-full rounded-lg border border-slate-300 px-2 text-sm uppercase dark:border-slate-700 dark:bg-slate-950"></label>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.minimum_order_quantity') }}</span><input name="minimum_order_quantity" required value="1" inputmode="decimal" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                            <label class="space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.lead_time_days') }}</span><input name="lead_time_days" type="number" min="0" max="65535" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                        </div>
                        <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.effective_from') }} *</span><input name="effective_from" type="date" required value="{{ now()->toDateString() }}" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-950"></label>
                        <label class="block space-y-1 text-xs font-semibold"><span>{{ __('app.inventory_ui.notes') }}</span><textarea name="notes" rows="2" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"></textarea></label>
                        <button class="min-h-11 w-full rounded-xl bg-brand-indigo px-4 text-sm font-bold text-white">{{ __('app.inventory_ui.add_supplier_price') }}</button>
                    </form>
                @else
                    <p class="mt-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-500 dark:bg-slate-900">{{ __('app.inventory_ui.supplier_no_products') }}</p>
                @endif
            @endcan
        </aside>
    </section>

    <section class="br-panel overflow-hidden">
        <div class="border-b border-slate-200 p-5 dark:border-slate-800">
            <h3 class="font-extrabold">{{ __('app.inventory_ui.supplier_price_history') }}</h3>
            <p class="mt-1 text-sm text-slate-500">{{ __('app.inventory_ui.supplier_price_history_help') }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[820px] w-full text-start text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 dark:bg-slate-900/70">
                    <tr>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.effective_from') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.product') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.purchase_unit_cost') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.minimum_order_quantity') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.lead_time_days') }}</th>
                        <th class="px-4 py-3">{{ __('app.inventory_ui.recorded_by') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($supplier->prices as $price)
                        <tr>
                            <td class="px-4 py-3 tabular-nums">{{ $price->effective_from->format('Y-m-d') }}</td>
                            <td class="px-4 py-3">
                                <p class="font-semibold">{{ $localizedProduct($price->product?->name) }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $price->product?->sku ?? '—' }} @if($price->supplier_sku) · {{ $price->supplier_sku }}@endif</p>
                            </td>
                            <td class="px-4 py-3 font-bold tabular-nums">{{ $price->currency }} {{ number_format($price->unit_cost_minor / 100, 2) }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ rtrim(rtrim(number_format((float) $price->minimum_order_quantity, 3), '0'), '.') }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $price->lead_time_days === null ? '—' : $price->lead_time_days }}</td>
                            <td class="px-4 py-3">{{ $price->recorder?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-10 text-center text-sm text-slate-500">{{ __('app.inventory_ui.no_supplier_prices') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="border-t border-slate-200 px-5 py-4 text-xs leading-5 text-slate-500 dark:border-slate-800">{{ __('app.inventory_ui.price_history_immutable') }}</p>
    </section>
</div>
@endsection
