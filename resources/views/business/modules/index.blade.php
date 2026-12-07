@extends('layouts.dashboard')

@section('title', __('app.module_ui.modules').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.module_ui.modules'))

@section('content')
    @php
        $savedEnabledIds = $tenant->modules
            ->filter(fn ($module) => (bool) ($module->pivot->enabled ?? false))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $selectedModuleIds = collect(old('module_ids', $savedEnabledIds))
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $coreModules = $modules->where('is_core', true)->values();
        $allOptionalModules = $modules->where('is_core', false)->values();
        $freeCatalogModuleIds = $freeCatalogModules
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values();
        $paidCatalogModuleIds = $paidCatalogModules
            ->pluck('module.id')
            ->map(static fn ($id): int => (int) $id)
            ->values();
        $optionalModules = $allOptionalModules
            ->reject(fn ($module) => $freeCatalogModuleIds->contains((int) $module->id))
            ->values();
        $availableOptionalModules = $optionalModules
            ->filter(fn ($module) => $manageableModuleKeys->contains($module->key))
            ->values();
        $lockedOptionalModules = $optionalModules
            ->reject(fn ($module) => $manageableModuleKeys->contains($module->key)
                || $paidCatalogModuleIds->contains((int) $module->id))
            ->values();

        $selectedOptionalCount = $availableOptionalModules
            ->filter(fn ($module) => $selectedModuleIds->contains((int) $module->id))
            ->count();

        $businessName = data_get($tenant->profile?->name, app()->getLocale())
            ?? data_get($tenant->profile?->name, 'en')
            ?? $tenant->slug;

        $trialEndsAt = $featureBillingAccount?->trial_ends_at
            ?? ($subscription?->status?->value === 'trial' ? $subscription?->end_at : null);

        $hasActiveFeatureSelection = $featureSelections->contains(
            static fn ($selection): bool => $selection->status !== \\App\\Domain\\Billing\\Enums\\WorkspaceFeatureSelectionStatus::Cancelled,
        );

        $featureBillingStatus = match (true) {
            $featureBillingAccount?->status?->value === 'past_due' => __('app.module_ui.feature_billing_past_due'),
            $trialEndsAt?->isFuture() === true => __('app.module_ui.feature_billing_trial', [
                'date' => $trialEndsAt->setTimezone($tenant->profile?->timezone ?? config('app.timezone'))->format('Y-m-d H:i'),
            ]),
            $hasActiveFeatureSelection => __('app.module_ui.feature_billing_active'),
            default => __('app.module_ui.feature_billing_no_selection'),
        };
    @endphp

    <div class="space-y-6" data-bookresa-modules-page>
        @if (session('status'))
            <div role="status" class="flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-sm text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200">
                <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-200" aria-hidden="true">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                </span>
                <p class="min-w-0 pt-1 font-semibold">{{ session('status') }}</p>
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-4 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200">
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-rose-100 text-rose-700 dark:bg-rose-900/60 dark:text-rose-200" aria-hidden="true">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13.1a2 2 0 0 0-3.4 0Z"/></svg>
                    </span>
                    <div class="min-w-0">
                        <p class="font-bold">{{ __('app.module_ui.validation_title') }}</p>
                        <ul class="mt-1.5 list-inside list-disc space-y-1 text-rose-700 dark:text-rose-200">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        <section class="relative isolate overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-slate-950 via-brand-navy to-indigo-950 px-5 py-6 text-white shadow-sm sm:px-7 sm:py-8">
            <div class="pointer-events-none absolute -end-16 -top-24 h-72 w-72 rounded-full bg-indigo-400/15 blur-3xl" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-32 start-1/3 h-64 w-64 rounded-full bg-cyan-300/10 blur-3xl" aria-hidden="true"></div>

            <div class="relative grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(16rem,20rem)] lg:items-end">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.16em] text-indigo-100">
                            {{ __('app.module_ui.page_eyebrow') }}
                        </span>
                        <span class="rounded-full border border-emerald-300/20 bg-emerald-300/10 px-3 py-1 text-xs font-semibold text-emerald-100">
                            {{ __('app.module_ui.core_count', ['count' => $coreModules->count()]) }}
                        </span>
                    </div>

                    <h2 class="mt-4 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('app.module_ui.modules') }}</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-7 text-indigo-100/80 sm:text-base">{{ __('app.module_ui.page_help') }}</p>

                    <div class="mt-5 flex min-w-0 items-center gap-3 border-t border-white/10 pt-4">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-white/10 text-sm font-bold" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr($businessName, 0, 1)) }}
                        </span>
                        <div class="min-w-0">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-indigo-200/70">{{ __('app.business') }}</p>
                            <p class="truncate text-sm font-bold text-white">{{ $businessName }}</p>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-white/15 bg-white/[0.08] p-4 shadow-lg shadow-slate-950/10 backdrop-blur sm:p-5">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-100/70">{{ __('app.module_ui.feature_billing_overview') }}</p>
                    <div class="mt-2 flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-base font-extrabold leading-6 text-white">{{ $featureBillingStatus }}</p>
                            <p class="mt-2 text-xs leading-5 text-indigo-100/70">{{ __('app.module_ui.feature_billing_help') }}</p>
                            @if ($featureBillingAccount?->next_invoice_at)
                                <p class="mt-3 text-xs font-semibold text-indigo-100">
                                    {{ __('app.module_ui.feature_billing_next_invoice', ['date' => $featureBillingAccount->next_invoice_at->setTimezone($tenant->profile?->timezone ?? config('app.timezone'))->format('Y-m-d')]) }}
                                </p>
                            @endif
                        </div>
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/10 text-indigo-100" aria-hidden="true">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="3"/><path stroke-linecap="round" d="M8 8h8M8 12h8M8 16h5"/></svg>
                        </span>
                    </div>
                </div>
            </div>
        </section>

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="br-panel flex items-center gap-3 px-4 py-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-brand-indigo dark:bg-indigo-950/50 dark:text-indigo-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.module_ui.core') }}</p>
                    <p class="mt-0.5 text-xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $coreModules->count() }}</p>
                </div>
            </div>

            <div class="br-panel flex items-center gap-3 px-4 py-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700 dark:bg-cyan-950/40 dark:text-cyan-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5v17M3.5 12h17"/><circle cx="12" cy="12" r="9"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.module_ui.available_addons') }}</p>
                    <p class="mt-0.5 text-xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $availableOptionalModules->count() }}</p>
                </div>
            </div>

            <div class="br-panel flex items-center gap-3 px-4 py-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.module_ui.enabled_addons') }}</p>
                    <p class="mt-0.5 text-xl font-extrabold tabular-nums text-slate-950 dark:text-white" data-bookresa-modules-count data-selected-template="{{ __('app.module_ui.selected_count', ['count' => '__COUNT__']) }}">{{ __('app.module_ui.selected_count', ['count' => $selectedOptionalCount]) }}</p>
                </div>
            </div>
        </div>

        <form method="POST"
              action="{{ route('business.modules.update', ['tenant' => $tenant->slug]) }}"
              class="space-y-6"
              data-bookresa-modules-form>
            @csrf
            @method('PUT')

            <section class="br-panel overflow-hidden">
                <div class="flex flex-col gap-3 border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.module_ui.included_section') }}</p>
                        <h3 class="mt-1.5 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.core') }}</h3>
                        <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.core_help') }}</p>
                    </div>
                    <span class="inline-flex w-fit shrink-0 items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                        {{ __('app.module_ui.always_included') }}
                    </span>
                </div>

                @if ($coreModules->isNotEmpty())
                    <div class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-3">
                        @foreach ($coreModules as $module)
                            <div class="flex min-w-0 items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50/80 p-4 dark:border-slate-800 dark:bg-slate-900/50">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-brand-indigo shadow-sm dark:bg-slate-800 dark:text-indigo-300" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="3"/><path stroke-linecap="round" d="M8 12h8M12 8v8"/></svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-bold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</p>
                                    <p class="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{{ $module->key }}</p>
                                </div>
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300" aria-label="{{ __('app.module_ui.always_included') }}">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">{{ __('app.module_ui.no_core_modules') }}</p>
                @endif
            </section>

            <section class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.module_ui.customize') }}</p>
                            <h3 class="mt-1.5 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.add_ons') }}</h3>
                            <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.add_ons_help') }}</p>
                        </div>
                        <span class="inline-flex w-fit shrink-0 items-center rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                            {{ __('app.module_ui.available_addons', ['count' => $availableOptionalModules->count() + $freeCatalogModules->count()]) }}
                        </span>
                    </div>
                </div>

                @if ($optionalModules->isEmpty())
                    <div class="px-5 py-10 text-center sm:px-6">
                        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="3.5" width="17" height="17" rx="3"/><path stroke-linecap="round" d="M8 12h8"/></svg>
                        </span>
                        <p class="mt-3 font-bold text-slate-950 dark:text-white">{{ __('app.module_ui.no_optional_modules') }}</p>
                    </div>
                @else
                    <div class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-3">
                        @foreach ($optionalModules as $module)
                            @php
                                $isEntitled = $manageableModuleKeys->contains($module->key);
                                $savedEnabled = in_array((int) $module->id, $savedEnabledIds, true);
                            @endphp

                            @if ($isEntitled)
                                <label class="group relative block min-w-0 cursor-pointer">
                                    <input type="checkbox"
                                           name="module_ids[]"
                                           value="{{ $module->id }}"
                                           @checked($selectedModuleIds->contains((int) $module->id))
                                           data-bookresa-module-toggle
                                           data-saved-checked="{{ $savedEnabled ? '1' : '0' }}"
                                           class="peer sr-only">
                                    <span class="relative flex h-full min-h-[9.5rem] flex-col rounded-2xl border border-slate-200 bg-white p-4 transition duration-200 hover:-translate-y-0.5 hover:border-brand-indigo/50 hover:shadow-md peer-checked:border-brand-indigo peer-checked:bg-indigo-50/60 peer-checked:shadow-sm peer-focus-visible:outline-none peer-focus-visible:ring-2 peer-focus-visible:ring-brand-indigo peer-focus-visible:ring-offset-2 dark:border-slate-800 dark:bg-slate-950 dark:hover:border-indigo-500/50 dark:peer-checked:border-indigo-500 dark:peer-checked:bg-indigo-950/30 dark:peer-focus-visible:ring-offset-slate-950">
                                        <span class="flex items-start justify-between gap-3">
                                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600 transition group-hover:bg-indigo-50 group-hover:text-brand-indigo dark:bg-slate-800 dark:text-slate-300 dark:group-hover:bg-indigo-950/60 dark:group-hover:text-indigo-200">
                                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3"/><path stroke-linecap="round" d="M8 12h8M12 8v8"/></svg>
                                            </span>
                                        </span>

                                        <span class="mt-4 block min-w-0">
                                            <span class="block truncate text-sm font-extrabold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</span>
                                            <span class="mt-1 block line-clamp-2 min-h-10 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ data_get(__('app.module_descriptions'), $module->key, __('app.module_ui.add_ons_help')) }}</span>
                                        </span>

                                        <span class="mt-auto inline-flex w-fit items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300">
                                            <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                                            {{ match($moduleAccessSources[$module->key] ?? 'included') {
                                                'free_catalog' => __('app.module_ui.free_active'),
                                                'admin_grant' => __('app.module_ui.admin_granted'),
                                                'paid_addon' => __('app.module_ui.paid_addon_active'),
                                                'trial_addon' => __('app.module_ui.trial_addon_active'),
                                                default => __('app.module_ui.included_in_plan'),
                                            } }}
                                        </span>
                                    </span>
                                    <span class="pointer-events-none absolute end-4 top-4 flex h-7 w-7 items-center justify-center rounded-full bg-brand-indigo text-white opacity-0 shadow-sm transition peer-checked:opacity-100 dark:bg-indigo-600" aria-hidden="true">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                                    </span>
                                </label>
                            @else
                                <article class="flex min-h-[9.5rem] min-w-0 flex-col rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 p-4 dark:border-slate-700 dark:bg-slate-900/40">
                                    <div class="flex items-start justify-between gap-3">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-200/70 text-slate-500 dark:bg-slate-800 dark:text-slate-400" aria-hidden="true">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="10" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                                        </span>
                                        <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                                            {{ __('app.module_ui.not_in_plan') }}
                                        </span>
                                    </div>
                                    <div class="mt-4 min-w-0">
                                        <p class="truncate text-sm font-extrabold text-slate-700 dark:text-slate-200">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</p>
                                        <p class="mt-1 line-clamp-2 min-h-10 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ data_get(__('app.module_descriptions'), $module->key, __('app.module_ui.add_ons_help')) }}</p>
                                    </div>
                                </article>
                            @endif
                        @endforeach
                    </div>
                @endif

                @if ($lockedOptionalModules->isNotEmpty())
                    <div class="border-t border-slate-200 bg-slate-50/70 px-5 py-5 dark:border-slate-800 dark:bg-slate-900/40 sm:px-6">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-slate-500 shadow-sm dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 10V7a6 6 0 0 1 12 0v3"/><rect x="4" y="10" width="16" height="11" rx="2"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900 dark:text-white">{{ __('app.module_ui.locked_title') }}</p>
                                    <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500 dark:text-slate-400">
                                        {{ $hasSubscription ? __('app.module_ui.locked_help') : __('app.module_ui.unlock_message') }}
                                    </p>
                                </div>
                            </div>
                            <a href="{{ route('billing.subscription', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 w-full shrink-0 items-center justify-center rounded-xl bg-brand-navy px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2 dark:bg-brand-indigo sm:w-auto">
                                {{ __('app.module_ui.view_plans') }}
                                <svg class="ms-2 h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/></svg>
                            </a>
                        </div>
                    </div>
                @endif

                @if ($availableOptionalModules->isNotEmpty())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-6">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-slate-900 dark:text-white" data-bookresa-modules-status
                                   data-clean-text="{{ __('app.module_ui.no_changes') }}"
                                   data-dirty-text="{{ __('app.module_ui.unsaved_changes') }}"
                                   aria-live="polite">{{ __('app.module_ui.no_changes') }}</p>
                                <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.save_help') }}</p>
                            </div>
                            <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row sm:items-center">
                                <button type="button"
                                        data-bookresa-modules-reset
                                        class="hidden min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-600 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800 sm:w-auto">
                                    {{ __('app.module_ui.reset_changes') }}
                                </button>
                                <button type="submit"
                                        data-bookresa-modules-save
                                        data-saving-text="{{ __('app.module_ui.saving') }}"
                                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:bg-indigo-600 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0 disabled:hover:shadow-sm dark:focus-visible:ring-offset-slate-950 sm:w-auto">
                                    {{ __('app.module_ui.save') }}
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
            </section>
        </form>

        @if ($freeCatalogModules->isNotEmpty())
            <section class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-emerald-700 dark:text-emerald-300">{{ __('app.module_ui.free_catalog_eyebrow') }}</p>
                    <div class="mt-1.5 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                        <div class="min-w-0">
                            <h3 class="text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.free_catalog_title') }}</h3>
                            <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.free_catalog_help') }}</p>
                        </div>
                        <span class="inline-flex w-fit shrink-0 items-center rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300">
                            {{ __('app.module_ui.free_catalog_count', ['count' => $freeCatalogModules->count()]) }}
                        </span>
                    </div>
                </div>

                <div class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-3">
                    @foreach ($freeCatalogModules as $module)
                        <article class="flex min-w-0 flex-col rounded-2xl border border-emerald-200/80 bg-white p-4 dark:border-emerald-900/60 dark:bg-slate-950">
                            <div class="flex items-start justify-between gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="3"/><path stroke-linecap="round" d="M8 12h8M12 8v8"/></svg>
                                </span>
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300">{{ __('app.module_ui.free_catalog_badge') }}</span>
                            </div>
                            <div class="mt-4 min-w-0 flex-1">
                                <h4 class="truncate text-sm font-extrabold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</h4>
                                <p class="mt-1 line-clamp-2 min-h-10 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ data_get(__('app.module_descriptions'), $module->key, __('app.module_ui.add_ons_help')) }}</p>
                            </div>
                            <form method="POST" action="{{ route('business.modules.free.activate', ['tenant' => $tenant->slug, 'module' => $module]) }}" class="mt-4">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:bg-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 dark:bg-emerald-600 dark:hover:bg-emerald-500">
                                    {{ __('app.module_ui.activate_free') }}
                                </button>
                            </form>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($featureInvoices->isNotEmpty())
            <section class="br-panel overflow-hidden" aria-labelledby="feature-invoices-heading">
                <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-700 dark:text-indigo-300">{{ __('app.module_ui.feature_invoice_history') }}</p>
                    <h3 id="feature-invoices-heading" class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.feature_invoice_history') }}</h3>
                    <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.feature_invoice_history_help') }}</p>
                </div>
                <div class="divide-y divide-slate-200 dark:divide-slate-800">
                    @foreach ($featureInvoices as $invoice)
                        @php
                            $invoiceStatusLabel = match ($invoice->status->value) {
                                'open' => __('app.module_ui.feature_invoice_open'),
                                'paid' => __('app.module_ui.feature_invoice_paid'),
                                'refunded' => __('app.module_ui.feature_invoice_refunded'),
                                'void' => __('app.module_ui.feature_invoice_void'),
                                'uncollectible' => __('app.module_ui.feature_invoice_uncollectible'),
                                default => str($invoice->status->value)->headline()->toString(),
                            };
                            $invoiceStatusClass = match ($invoice->status->value) {
                                'paid' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300',
                                'open' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200',
                                'refunded' => 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
                                default => 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400',
                            };
                        @endphp
                        <article class="grid gap-4 px-5 py-5 sm:px-6 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-sm font-extrabold text-slate-950 dark:text-white">{{ $invoice->invoice_number }}</h4>
                                    <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-bold {{ $invoiceStatusClass }}">{{ $invoiceStatusLabel }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                    {{ __('app.module_ui.feature_invoice_period') }}:
                                    {{ $invoice->period_start->setTimezone($tenant->profile?->timezone ?? config('app.timezone'))->format('Y-m-d') }}
                                    —
                                    {{ $invoice->period_end->setTimezone($tenant->profile?->timezone ?? config('app.timezone'))->format('Y-m-d') }}
                                    @if ($invoice->due_at && $invoice->status->value === 'open')
                                        <span class="mx-1">·</span>
                                        {{ __('app.module_ui.feature_invoice_due', ['date' => $invoice->due_at->setTimezone($tenant->profile?->timezone ?? config('app.timezone'))->format('Y-m-d')]) }}
                                    @endif
                                </p>
                                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1">
                                    @foreach ($invoice->lines as $line)
                                        <span class="text-xs text-slate-600 dark:text-slate-300">
                                            {{ data_get($line->module_name, app()->getLocale()) ?? data_get($line->module_name, 'en') ?? $line->module_key }}
                                            <span class="text-slate-400">·</span>
                                            {{ number_format($line->amount_minor / 100, 2) }} {{ strtoupper($line->currency) }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center lg:justify-end">
                                <div class="text-start sm:text-end">
                                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">{{ __('app.module_ui.feature_invoice_total') }}</p>
                                    <p class="text-lg font-extrabold tabular-nums text-slate-950 dark:text-white">{{ number_format($invoice->total_minor / 100, 2) }} {{ strtoupper($invoice->currency) }}</p>
                                </div>
                                @if ($invoice->status->value === 'open' && auth()->user()?->can('subscription.manage'))
                                    <form method="POST" action="{{ route('billing.features.invoices.checkout', ['tenant' => $tenant->slug, 'invoice' => $invoice]) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:bg-indigo-500 dark:hover:bg-indigo-400 sm:w-auto">
                                            {{ __('app.module_ui.feature_invoice_pay') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($paidCatalogModules->isNotEmpty())
            <section class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-700 dark:text-indigo-300">{{ __('app.module_ui.feature_catalog_eyebrow') }}</p>
                    <h3 class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.feature_catalog_title') }}</h3>
                    <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.feature_catalog_help') }}</p>
                    @if ($featureBillingPeriod && $featureBillingCurrency)
                        <p class="mt-3 inline-flex rounded-xl border border-indigo-100 bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-800 dark:border-indigo-900/60 dark:bg-indigo-950/30 dark:text-indigo-200">
                            {{ __('app.module_ui.feature_billing_terms_locked', [
                                'period' => __('app.module_ui.billing_periods.'.$featureBillingPeriod),
                                'currency' => strtoupper($featureBillingCurrency),
                            ]) }}
                        </p>
                    @endif
                </div>
                <div class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-3">
                    @foreach ($paidCatalogModules as $catalogItem)
                        @php
                            $module = $catalogItem['module'];
                            $activePaidEntitlement = $catalogItem['active_entitlement'];
                            $featureSelection = $featureSelectionsByModule->get($module->id);
                            $featureSelectionStatus = $featureSelection?->status?->value;
                            $featureSelectionLabel = match ($featureSelectionStatus) {
                                'pending_invoice' => __('app.module_ui.feature_pending_invoice'),
                                'active' => __('app.module_ui.feature_active'),
                                'past_due' => __('app.module_ui.feature_past_due'),
                                'cancel_at_period_end' => __('app.module_ui.feature_cancel_at_period_end'),
                                default => null,
                            };
                        @endphp
                        <article class="flex min-w-0 flex-col rounded-2xl border border-indigo-200/80 bg-white p-4 dark:border-indigo-900/60 dark:bg-slate-950">
                            <div class="flex items-start justify-between gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="3"/><path stroke-linecap="round" d="M8 12h8M12 8v8"/></svg>
                                </span>
                                <span class="rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-[11px] font-bold text-indigo-700 dark:border-indigo-900/60 dark:bg-indigo-950/40 dark:text-indigo-300">{{ __('app.module_ui.paid_badge') }}</span>
                            </div>
                            <div class="mt-4 min-w-0 flex-1">
                                <h4 class="truncate text-sm font-extrabold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</h4>
                                <p class="mt-1 line-clamp-2 min-h-10 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ data_get(__('app.module_descriptions'), $module->key, __('app.module_ui.add_ons_help')) }}</p>
                            </div>

                            @if ($featureSelection)
                                <div class="mt-4 rounded-xl border {{ $featureSelectionStatus === 'past_due' ? 'border-amber-200 bg-amber-50/70 text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200' : 'border-emerald-200 bg-emerald-50/70 text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200' }} px-3 py-2.5 text-xs">
                                    <p class="font-bold">{{ $featureSelectionLabel }}</p>
                                    @if ($featureSelection->current_period_end)
                                        <p class="mt-1">{{ __('app.module_ui.feature_access_until', ['date' => $featureSelection->current_period_end->setTimezone($tenant->profile?->timezone ?? config('app.timezone'))->format('Y-m-d H:i')]) }}</p>
                                    @endif
                                </div>
                                @if ($featureSelectionStatus !== 'cancel_at_period_end' && auth()->user()?->can('subscription.manage'))
                                    <form method="POST" action="{{ route('business.modules.features.cancel', ['tenant' => $tenant->slug, 'module' => $module]) }}" class="mt-3">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-10 w-full items-center justify-center rounded-xl border border-rose-200 px-3 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 dark:border-rose-900/60 dark:text-rose-300 dark:hover:bg-rose-950/30">
                                            {{ __('app.module_ui.feature_cancel') }}
                                        </button>
                                    </form>
                                @endif
                            @elseif ($activePaidEntitlement)
                                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                                    <p class="font-bold">{{ __('app.module_ui.feature_legacy_access') }}</p>
                                    @if ($activePaidEntitlement->ends_at)
                                        <p class="mt-1">{{ __('app.module_ui.feature_access_until', ['date' => $activePaidEntitlement->ends_at->setTimezone($tenant->profile?->timezone ?? config('app.timezone'))->format('Y-m-d H:i')]) }}</p>
                                    @endif
                                </div>
                            @elseif ($catalogItem['prices']->isNotEmpty() && auth()->user()?->can('subscription.manage'))
                                <form method="POST" action="{{ route('business.modules.features.select', ['tenant' => $tenant->slug, 'module' => $module]) }}" class="mt-4 space-y-3">
                                    @csrf
                                    <div>
                                        <label for="feature-price-{{ $module->id }}" class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-300">{{ __('app.module_ui.choose_term') }}</label>
                                        <select id="feature-price-{{ $module->id }}" name="module_price_id" required class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                            @foreach ($catalogItem['prices'] as $price)
                                                <option value="{{ $price->id }}" @selected((string) old('module_price_id') === (string) $price->id)>
                                                    {{ __('app.module_ui.billing_periods.'.$price->billing_period) }} · {{ number_format($price->amount_minor / 100, 2) }} {{ strtoupper($price->currency) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <p class="text-[11px] leading-5 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.feature_catalog_help') }}</p>
                                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                        {{ __('app.module_ui.feature_select') }}
                                    </button>
                                </form>
                            @elseif ($catalogItem['prices']->isEmpty())
                                <p class="mt-4 rounded-xl bg-slate-50 px-3 py-2.5 text-xs leading-5 text-slate-500 dark:bg-slate-900 dark:text-slate-400">{{ __('app.module_ui.feature_no_matching_price') }}</p>
                            @else
                                <p class="mt-4 rounded-xl bg-slate-50 px-3 py-2.5 text-xs text-slate-500 dark:bg-slate-900 dark:text-slate-400">{{ __('app.module_ui.billing_permission_required') }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
