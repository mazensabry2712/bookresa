@extends('layouts.dashboard')
@section('title', ($supplier ? __('app.inventory_ui.edit_supplier') : __('app.inventory_ui.new_supplier')).' — '.config('app.name', 'BookResa'))
@section('heading', $supplier ? __('app.inventory_ui.edit_supplier') : __('app.inventory_ui.new_supplier'))
@section('content')
@php
$isEditing = $supplier !== null;
$action = $isEditing
    ? route('inventory.suppliers.update', ['tenant' => $tenant->slug, 'supplier' => $supplier])
    : route('inventory.suppliers.store', ['tenant' => $tenant->slug]);
@endphp
<div class="mx-auto max-w-5xl space-y-6">
    @include('inventory.partials.navigation')
    <section class="br-panel p-5 sm:p-7">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">{{ __('app.inventory_ui.suppliers') }}</p>
                <h2 class="mt-2 text-2xl font-extrabold">{{ $isEditing ? __('app.inventory_ui.edit_supplier') : __('app.inventory_ui.new_supplier') }}</h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.inventory_ui.supplier_form_help') }}</p>
            </div>
            <a href="{{ $isEditing ? route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier]) : route('inventory.suppliers.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
        </div>

        <form method="POST" action="{{ $action }}" class="mt-7 space-y-7">
            @csrf
            @if($isEditing) @method('PUT') @endif
            <section>
                <h3 class="text-sm font-extrabold">{{ __('app.inventory_ui.supplier_details') }}</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.supplier_code') }} *</span>
                        <input name="code" required maxlength="40" dir="ltr" value="{{ old('code', $supplier?->code) }}" placeholder="SUP-0001" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 uppercase dark:border-slate-700 dark:bg-slate-950">
                        @error('code')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.supplier_name') }} *</span>
                        <input name="name" required maxlength="180" value="{{ old('name', $supplier?->name) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @error('name')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.legal_name') }}</span>
                        <input name="legal_name" maxlength="180" value="{{ old('legal_name', $supplier?->legal_name) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.tax_registration_number') }}</span>
                        <input name="tax_registration_number" maxlength="80" dir="ltr" value="{{ old('tax_registration_number', $supplier?->tax_registration_number) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                    </label>
                </div>
            </section>

            <section class="border-t border-slate-200 pt-6 dark:border-slate-800">
                <h3 class="text-sm font-extrabold">{{ __('app.inventory_ui.supplier_contact') }}</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.email') }}</span>
                        <input name="email" type="email" maxlength="180" dir="ltr" value="{{ old('email', $supplier?->email) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @error('email')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.phone') }}</span>
                        <input name="phone" type="tel" maxlength="40" dir="ltr" value="{{ old('phone', $supplier?->phone) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @error('phone')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.whatsapp') }}</span>
                        <input name="whatsapp" type="tel" maxlength="40" dir="ltr" value="{{ old('whatsapp', $supplier?->whatsapp) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @error('whatsapp')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.website') }}</span>
                        <input name="website" type="url" maxlength="255" dir="ltr" value="{{ old('website', $supplier?->website) }}" placeholder="https://example.com" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                        @error('website')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                </div>
            </section>

            <section class="border-t border-slate-200 pt-6 dark:border-slate-800">
                <h3 class="text-sm font-extrabold">{{ __('app.inventory_ui.address') }}</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.city') }}</span>
                        <input name="city" maxlength="120" value="{{ old('city', $supplier?->city) }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 dark:border-slate-700 dark:bg-slate-950">
                    </label>
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.inventory_ui.country_code') }}</span>
                        <input name="country_code" required minlength="2" maxlength="2" dir="ltr" value="{{ old('country_code', $supplier?->country_code ?? 'EG') }}" class="min-h-11 w-full rounded-xl border border-slate-300 px-3.5 uppercase dark:border-slate-700 dark:bg-slate-950">
                        @error('country_code')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="space-y-1.5 text-sm sm:col-span-2">
                        <span class="font-semibold">{{ __('app.inventory_ui.address') }}</span>
                        <textarea name="address" rows="2" maxlength="2000" class="w-full rounded-xl border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('address', $supplier?->address) }}</textarea>
                    </label>
                </div>
            </section>

            <section class="border-t border-slate-200 pt-6 dark:border-slate-800">
                <label class="block space-y-1.5 text-sm">
                    <span class="font-semibold">{{ __('app.inventory_ui.supplier_notes') }}</span>
                    <textarea name="notes" rows="3" maxlength="4000" class="w-full rounded-xl border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">{{ old('notes', $supplier?->notes) }}</textarea>
                </label>
                <label class="mt-4 flex items-start gap-3 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $supplier?->is_active ?? true)) class="mt-0.5 rounded border-slate-300 text-brand-indigo">
                    <span><span class="block font-semibold">{{ __('app.inventory_ui.supplier_active') }}</span><span class="mt-1 block text-xs text-slate-500">{{ __('app.inventory_ui.supplier_inactive') }}: {{ __('app.inventory_ui.inactive') }}</span></span>
                </label>
            </section>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:justify-end">
                <a href="{{ $isEditing ? route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier]) : route('inventory.suppliers.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 text-sm font-semibold dark:border-slate-700">{{ __('app.inventory_ui.cancel') }}</a>
                <button class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 text-sm font-bold text-white">{{ $isEditing ? __('app.inventory_ui.update_supplier') : __('app.inventory_ui.save_supplier') }}</button>
            </div>
        </form>
    </section>
</div>
@endsection
