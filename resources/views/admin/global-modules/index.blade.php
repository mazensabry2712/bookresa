@extends('layouts.admin')

@section('title', __('Global Modules').' — BookResa')
@section('heading', __('Global Modules'))

@section('content')
<div class="space-y-6">
    <section class="br-panel p-5 sm:p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-3xl">
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-indigo">{{ __('Platform catalog') }}</p>
                <h2 class="mt-2 text-2xl font-bold tracking-tight">{{ __('Global Modules') }}</h2>
                <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('Manage module identity and availability here. Global pricing modes and price rows use a separate versioned approval workflow.') }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:min-w-64">
                <div class="rounded-2xl border border-slate-200 p-3 dark:border-slate-800">
                    <p class="text-xs text-slate-500">{{ __('Registered modules') }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums">{{ $modules->count() }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-3 dark:border-slate-800">
                    <p class="text-xs text-slate-500">{{ __('Business types') }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums">{{ $businessTypes->count() }}</p>
                </div>
            </div>
        </div>
    </section>

    <div class="rounded-2xl border border-amber-300/70 bg-amber-50/70 px-4 py-3 text-sm leading-6 text-amber-950 dark:border-amber-900 dark:bg-amber-950/20 dark:text-amber-100">
        <p class="font-semibold">{{ __('Commercial activation safeguard') }}</p>
        <p class="mt-1">{{ __('Module names, descriptions and availability remain managed here. Commercial pricing changes are captured in detached global proposals, validated against the live baseline and independently reviewed. Approval does not publish or activate prices.') }}</p>
    </div>

    <section class="space-y-5">
        @foreach($modules as $module)
            @php
                $mode = $module->pricing_mode?->value ?? 'included_only';
                $selectedBusinessTypeIds = old('business_type_ids', $module->businessTypes->pluck('id')->all());
            @endphp
            <article class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="font-mono text-xs text-slate-400">{{ $module->key }}</p>
                            <h3 class="mt-1 text-lg font-bold">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') }}</h3>
                            <p class="mt-1 max-w-3xl text-sm text-slate-500">{{ data_get($module->description, app()->getLocale()) }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2 sm:justify-end">
                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ $module->is_core ? __('Core') : __('Optional') }}</span>
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $module->is_active ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' : 'bg-rose-100 text-rose-800 dark:bg-rose-950/40 dark:text-rose-200' }}">{{ $module->is_active ? __('Globally active') : __('Globally disabled') }}</span>
                            <span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-200">{{ number_format($module->enabled_tenants_count) }} {{ __('active workspaces') }}</span>
                        </div>
                    </div>
                </div>

                <div class="grid gap-6 p-5 sm:p-6 xl:grid-cols-[minmax(0,1fr)_minmax(18rem,0.85fr)]">
                    <div class="min-w-0">
                        <div class="mb-4 flex items-center justify-between gap-3">
                            <div>
                                <h4 class="font-semibold">{{ __('Catalog configuration') }}</h4>
                                <p class="mt-1 text-xs text-slate-500">{{ __('Changes are validated against existing workspace access before saving.') }}</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold dark:bg-slate-800">{{ match($mode) { 'free' => __('Free'), 'paid' => __('Paid'), 'admin_only' => __('Admin only'), default => __('Included only') } }}</span>
                        </div>

                        <form method="POST" action="{{ route('admin.modules.update', $module) }}" class="grid gap-4 md:grid-cols-2">
                            @csrf
                            @method('PUT')
                            <label class="block text-sm">
                                <span class="mb-1.5 block font-medium">{{ __('English name') }}</span>
                                <input name="name_en" required maxlength="120" value="{{ old('name_en', data_get($module->name, 'en')) }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 dark:border-slate-700 dark:bg-slate-950">
                            </label>
                            <label class="block text-sm">
                                <span class="mb-1.5 block font-medium">{{ __('Arabic name') }}</span>
                                <input name="name_ar" required maxlength="120" value="{{ old('name_ar', data_get($module->name, 'ar')) }}" dir="rtl" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 dark:border-slate-700 dark:bg-slate-950">
                            </label>
                            <label class="block text-sm">
                                <span class="mb-1.5 block font-medium">{{ __('English description') }}</span>
                                <textarea name="description_en" rows="3" maxlength="1000" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 dark:border-slate-700 dark:bg-slate-950">{{ old('description_en', data_get($module->description, 'en')) }}</textarea>
                            </label>
                            <label class="block text-sm">
                                <span class="mb-1.5 block font-medium">{{ __('Arabic description') }}</span>
                                <textarea name="description_ar" rows="3" maxlength="1000" dir="rtl" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 dark:border-slate-700 dark:bg-slate-950">{{ old('description_ar', data_get($module->description, 'ar')) }}</textarea>
                            </label>

                            <div class="rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-900/60 dark:bg-indigo-950/20 md:col-span-2">

                                <p class="text-sm font-semibold">{{ __('Commercial pricing mode') }}</p>
                                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ match($mode) { 'free' => __('Free catalog'), 'paid' => __('Paid add-on'), 'admin_only' => __('Admin only'), default => __('Included only') } }}</p>
                                <p class="mt-1 text-xs leading-5 text-slate-500">{{ $module->is_core ? __('Core modules stay included and available to every business type.') : __('Pricing mode changes require a new global pricing draft and an independent reviewer. This form cannot change commercial pricing.') }}</p>
                                <a href="{{ route('admin.global-module-pricing.index') }}" class="mt-3 inline-flex items-center gap-2 text-xs font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Open Global Pricing Governance') }} <span aria-hidden="true">→</span></a>
                            </div>

                            <div class="rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-900/60 dark:bg-indigo-950/20 md:col-span-2">
                                <p class="text-sm font-semibold">{{ __('Commercial availability is governed') }}</p>
                                <p class="mt-1 text-xs leading-5 text-slate-600 dark:text-slate-300">{{ __('Global active state, pricing mode and supported industries cannot be changed from this metadata editor. Create a detached Global Pricing Governance draft and obtain an independent review before publication.') }}</p>
                                <a href="{{ route('admin.global-module-pricing.index') }}" class="mt-3 inline-flex text-xs font-bold text-indigo-700 hover:underline dark:text-indigo-300">{{ __('Open Global Pricing Governance') }}</a>
                            </div>
                            <button type="submit" class="rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 md:col-span-2">{{ __('Save descriptive metadata') }}</button>
                        </form>
                    </div>

                    <aside class="min-w-0 rounded-2xl bg-slate-50 p-4 dark:bg-slate-900/70 sm:p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4 class="font-semibold">{{ __('Global price history') }}</h4>
                                <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('Historical live records are read-only here. New prices and deactivation proposals must pass independent review.') }}</p>
                            </div>
                            <span class="rounded-full bg-white px-2 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $module->prices->count() }}</span>
                        </div>

                        @if($module->is_core)
                            <p class="mt-4 rounded-xl border border-slate-200 bg-white p-3 text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-950">{{ __('Core modules do not have separate add-on prices.') }}</p>
                        @elseif($module->prices->isNotEmpty())
                            <div class="mt-4 space-y-2">
                                @foreach($module->prices as $price)
                                    <div class="rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-950">
                                        <div class="flex items-start justify-between gap-3">
                                            <div>
                                                <p class="font-semibold tabular-nums">{{ $price->currency }} {{ number_format($price->amount_minor / 100, 2) }}</p>
                                                <p class="mt-0.5 text-xs text-slate-500">{{ __(ucfirst(str_replace('_', ' ', $price->billing_period))) }}</p>
                                            </div>
                                            <span class="rounded-full px-2 py-1 text-[11px] font-semibold {{ $price->isEffectiveAt() ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' : ($price->is_active ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200' : 'bg-slate-100 text-slate-500 dark:bg-slate-800') }}">{{ $price->isEffectiveAt() ? __('Effective') : ($price->is_active ? __('Scheduled') : __('Inactive')) }}</span>
                                        </div>
                                        <p class="mt-2 text-xs text-slate-500">{{ __('Starts') }}: {{ $price->starts_at?->format('Y-m-d H:i') ?? '—' }}</p>
                                        <p class="text-xs text-slate-500">{{ __('Ends') }}: {{ $price->ends_at?->format('Y-m-d H:i') ?? __('No end date') }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="mt-4 rounded-xl border border-dashed border-slate-300 bg-white/70 p-3 text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-950/40">{{ __('No global prices configured yet.') }}</p>
                        @endif

                        <a href="{{ route('admin.global-module-pricing.index') }}" class="mt-5 flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-4 py-3 text-sm font-semibold text-white transition hover:opacity-90">
                            {{ __('Manage through governed pricing drafts') }}
                        </a>
                    </aside>
                </div>
            </article>
        @endforeach
    </section>
</div>
@endsection
