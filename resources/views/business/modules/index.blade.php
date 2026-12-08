@extends('layouts.dashboard')

@section('title', __('app.module_ui.feature_billing_nav').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.module_ui.feature_billing_nav'))

@section('content')
    @php
        $coreModules = $modules->where('is_core', true)->values();

        $adminGrantedModules = $modules
            ->filter(static fn ($module): bool => ($moduleAccessSources[$module->key] ?? null) === 'admin_grant')
            ->values();

        $legacyIncludedModules = $modules
            ->filter(static fn ($module): bool => ($moduleAccessSources[$module->key] ?? null) === 'included')
            ->values();

        $isDemoWorkspace = (bool) data_get($tenant->settings, 'demo.enabled', false);
        $demoFeatureModules = $isDemoWorkspace
            ? $tenant->modules
                ->filter(static fn ($module): bool => ! $module->is_core && (bool) ($module->pivot->enabled ?? false))
                ->values()
            : collect();

        $businessName = data_get($tenant->profile?->name, app()->getLocale())
            ?? data_get($tenant->profile?->name, 'en')
            ?? $tenant->slug;

        $trialEndsAt = $featureBillingAccount?->trial_ends_at
            ?? ($subscription?->status?->value === 'trial' ? $subscription?->end_at : null);

        $hasActiveFeatureSelection = $featureSelections->contains(
            static fn ($selection): bool => $selection->status !== \App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus::Cancelled,
        );

        $featureBillingStatus = match (true) {
            $featureBillingAccount?->status?->value === 'past_due' => __('app.module_ui.feature_billing_past_due'),
            in_array($featureBillingAccount?->status?->value, ['suspended', 'closed'], true) => __('app.module_ui.feature_billing_suspended'),
            $trialEndsAt?->isFuture() === true => __('app.module_ui.feature_billing_trial', [
                'date' => $trialEndsAt->setTimezone($tenant->profile?->timezone ?? config('app.timezone'))->format('Y-m-d H:i'),
            ]),
            $hasActiveFeatureSelection => __('app.module_ui.feature_billing_active'),
            default => __('app.module_ui.feature_billing_no_selection'),
        };

        $catalogIsConfigured = $demoFeatureModules->isNotEmpty()
            || $freeCatalogModules->isNotEmpty()
            || $paidCatalogModules->isNotEmpty()
            || $adminGrantedModules->isNotEmpty()
            || $legacyIncludedModules->isNotEmpty();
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
                            {{ __('app.module_ui.feature_catalog_eyebrow') }}
                        </span>
                        <span class="rounded-full border border-emerald-300/20 bg-emerald-300/10 px-3 py-1 text-xs font-semibold text-emerald-100">
                            {{ __('app.module_ui.core_count', ['count' => $coreModules->count()]) }}
                        </span>
                    </div>

                    <h2 class="mt-4 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('app.module_ui.feature_catalog_title') }}</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-7 text-indigo-100/80 sm:text-base">{{ __('app.module_ui.feature_catalog_help') }}</p>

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
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M12 3.5v17M3.5 12h17"/><circle cx="12" cy="12" r="9"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.module_ui.free_catalog_title') }}</p>
                    <p class="mt-0.5 text-xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $freeCatalogModules->count() }}</p>
                </div>
            </div>

            <div class="br-panel flex items-center gap-3 px-4 py-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M6 7V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2M6 7l1 14h10l1-14"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('app.module_ui.paid_catalog_title') }}</p>
                    <p class="mt-0.5 text-xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $paidCatalogModules->count() }}</p>
                </div>
            </div>
        </div>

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



        @if ($demoFeatureModules->isNotEmpty())
            <section class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-700 dark:text-indigo-300">{{ __('app.module_ui.demo_catalog_eyebrow') }}</p>
                    <h3 class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.feature_catalog_title') }}</h3>
                    <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.demo_catalog_help') }}</p>
                </div>
                <div class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-3">
                    @foreach ($demoFeatureModules as $module)
                        <article class="rounded-2xl border border-indigo-200/80 bg-white p-4 dark:border-indigo-900/60 dark:bg-slate-950">
                            <h4 class="text-sm font-extrabold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</h4>
                            <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ data_get(__('app.module_descriptions'), $module->key, __('app.module_ui.demo_catalog_help')) }}</p>
                            <span class="mt-3 inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">{{ __('app.module_ui.demo_feature_available') }}</span>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($adminGrantedModules->isNotEmpty())
            <section class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-emerald-700 dark:text-emerald-300">{{ __('app.module_ui.admin_granted_eyebrow') }}</p>
                    <h3 class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.admin_granted_features') }}</h3>
                    <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.admin_granted_features_help') }}</p>
                </div>
                <div class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-3">
                    @foreach ($adminGrantedModules as $module)
                        <article class="rounded-2xl border border-emerald-200/80 bg-white p-4 dark:border-emerald-900/60 dark:bg-slate-950">
                            <h4 class="text-sm font-extrabold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</h4>
                            <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ data_get(__('app.module_descriptions'), $module->key, __('app.module_ui.admin_granted_features_help')) }}</p>
                            <span class="mt-3 inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">{{ __('app.module_ui.admin_granted') }}</span>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($legacyIncludedModules->isNotEmpty())
            <section class="br-panel overflow-hidden">
                <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.module_ui.retained_access_eyebrow') }}</p>
                    <h3 class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">
                        {{ $subscription?->status?->value === 'trial' ? __('app.module_ui.trial_feature_access_title') : __('app.module_ui.retained_feature_access_title') }}
                    </h3>
                    <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">
                        {{ $subscription?->status?->value === 'trial' ? __('app.module_ui.trial_feature_access_help') : __('app.module_ui.retained_feature_access_help') }}
                    </p>
                </div>
                <div class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-3">
                    @foreach ($legacyIncludedModules as $module)
                        <article class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4 dark:border-slate-800 dark:bg-slate-900/50">
                            <h4 class="text-sm font-extrabold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</h4>
                            <span class="mt-3 inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('app.module_ui.retained_feature_access_badge') }}</span>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if (! $catalogIsConfigured && $demoFeatureModules->isEmpty())
            <section class="br-panel px-5 py-10 text-center sm:px-8">
                <h3 class="text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.feature_catalog_empty_title') }}</h3>
                <p class="mx-auto mt-2 max-w-2xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.feature_catalog_empty_help') }}</p>
            </section>
        @endif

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
                            @php $freeFeatureIsActive = ($moduleAccessSources[$module->key] ?? null) === 'free_catalog'; @endphp
                            <div class="flex items-start justify-between gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="3"/><path stroke-linecap="round" d="M8 12h8M12 8v8"/></svg>
                                </span>
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300">{{ $freeFeatureIsActive ? __('app.module_ui.free_active') : __('app.module_ui.free_catalog_badge') }}</span>
                            </div>
                            <div class="mt-4 min-w-0 flex-1">
                                <h4 class="truncate text-sm font-extrabold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</h4>
                                <p class="mt-1 line-clamp-2 min-h-10 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ data_get(__('app.module_descriptions'), $module->key, __('app.module_ui.add_ons_help')) }}</p>
                            </div>
                            @if (! $freeFeatureIsActive && auth()->user()?->can('subscription.manage'))
                                <form method="POST" action="{{ route('business.modules.free.activate', ['tenant' => $tenant->slug, 'module' => $module]) }}" class="mt-4">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:bg-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 dark:bg-emerald-600 dark:hover:bg-emerald-500">
                                        {{ __('app.module_ui.activate_free') }}
                                    </button>
                                </form>
                            @elseif ($freeFeatureIsActive)
                                <p class="mt-4 rounded-xl bg-emerald-50 px-3 py-2.5 text-xs font-bold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">{{ __('app.module_ui.free_active') }}</p>
                            @else
                                <p class="mt-4 text-xs text-slate-500">{{ __('app.module_ui.billing_permission_required') }}</p>
                            @endif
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
                                        <select id="feature-price-{{ $module->id }}" name="price_selection" required class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                            @foreach ($catalogItem['prices'] as $price)
                                                @php
                                                    $priceSelectionValue = $price->checkout_price_source.':'.$price->id;
                                                @endphp
                                                <option value="{{ $priceSelectionValue }}" @selected(old('price_selection') === $priceSelectionValue)>
                                                    {{ __('app.module_ui.billing_periods.'.$price->billing_period) }} · {{ number_format($price->amount_minor / 100, 2) }} {{ strtoupper($price->currency) }} · {{ $price->checkout_price_source === 'industry_override' ? __('app.module_ui.industry_price_badge') : __('app.module_ui.global_price_badge') }}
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

        @if (auth()->user()?->can('subscription.manage') && $configurationModules->isNotEmpty())
            @php
                $configurationPreviewState = session('workspace_configuration_preview');
                $configurationPreviewMatches = is_array($configurationPreviewState)
                    && (int) ($configurationPreviewState['business_type_id'] ?? 0) === (int) $tenant->business_type_id;
                $configurationPreviewQuote = $configurationPreviewMatches
                    ? ($configurationPreviewState['quote'] ?? null)
                    : null;
                $configurationPreviewModuleIds = $configurationPreviewMatches
                    ? array_map('intval', $configurationPreviewState['module_ids'] ?? [])
                    : [];
            @endphp

            <section class="relative overflow-hidden rounded-3xl border border-indigo-200/80 bg-gradient-to-br from-indigo-50 via-white to-cyan-50/70 p-5 shadow-sm dark:border-indigo-900/70 dark:from-indigo-950/30 dark:via-slate-950 dark:to-cyan-950/20 sm:p-6">
                <div class="pointer-events-none absolute -end-16 -top-20 h-56 w-56 rounded-full bg-indigo-400/10 blur-3xl" aria-hidden="true"></div>
                <div class="relative flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="max-w-2xl">
                        <p class="text-xs font-bold uppercase tracking-[0.16em] text-indigo-700 dark:text-indigo-300">{{ __('app.module_ui.configuration_preview_title') }}</p>
                        <h3 class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.module_ui.configuration_preview_title') }}</h3>
                        <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('app.module_ui.configuration_preview_help') }}</p>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-2 rounded-full border border-indigo-200 bg-white/80 px-3 py-1.5 text-[11px] font-bold text-indigo-700 dark:border-indigo-900 dark:bg-slate-900 dark:text-indigo-200">
                        <span class="h-2 w-2 rounded-full bg-indigo-500"></span>
                        {{ __('app.module_ui.configuration_preview_server_calculated') }}
                    </span>
                </div>

                <form method="POST" action="{{ route('business.modules.configuration.preview', ['tenant' => $tenant->slug]) }}" class="relative mt-5 space-y-4">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="text-xs font-semibold text-slate-700 dark:text-slate-300">
                            <span class="mb-1.5 block">{{ __('app.module_ui.configuration_preview_currency') }}</span>
                            <input name="currency" required minlength="3" maxlength="3" value="{{ old('currency', $featureBillingCurrency ?? 'EGP') }}" class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm uppercase text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                        </label>
                        <label class="text-xs font-semibold text-slate-700 dark:text-slate-300">
                            <span class="mb-1.5 block">{{ __('app.module_ui.configuration_preview_period') }}</span>
                            <select name="billing_period" required class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                @foreach ($billingPeriods as $period)
                                    <option value="{{ $period->value }}" @selected(old('billing_period', $featureBillingPeriod ?? 'monthly') === $period->value)>
                                        {{ __('app.module_ui.billing_periods.'.$period->value) }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label class="flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
                            <input type="checkbox" name="for_renewal" value="1" @checked((bool) old('for_renewal')) class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span>{{ __('app.module_ui.configuration_preview_renewal') }}</span>
                        </label>
                    </div>

                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($configurationModules as $configurationModule)
                            @php
                                $availability = $configurationModuleAvailability[$configurationModule->id] ?? 'unavailable';
                            @endphp
                            <label class="flex min-w-0 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-3 text-xs dark:border-slate-800 dark:bg-slate-950">
                                <input type="checkbox" name="module_ids[]" value="{{ $configurationModule->id }}" @checked(in_array((int) $configurationModule->id, $configurationPreviewModuleIds, true)) class="h-4 w-4 shrink-0 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-bold text-slate-900 dark:text-white">{{ data_get($configurationModule->name, app()->getLocale()) ?? data_get($configurationModule->name, 'en') ?? $configurationModule->key }}</span>
                                    <span class="mt-0.5 block text-[11px] text-slate-500">{{ $availability === 'optional_free' ? __('app.module_ui.free_catalog_badge') : __('app.module_ui.paid_badge') }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="max-w-2xl text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('app.module_ui.configuration_preview_read_only') }}</p>
                        <button type="submit" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-indigo-700 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                            {{ __('app.module_ui.configuration_preview_submit') }}
                        </button>
                    </div>
                </form>

                @if (is_array($configurationPreviewQuote))
                    <div class="relative mt-5 border-t border-indigo-200 pt-5 dark:border-indigo-900">
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 dark:border-slate-800 dark:bg-slate-900">
                                <p class="text-xs text-slate-500">{{ __('app.module_ui.configuration_preview_base') }}</p>
                                <p class="mt-1 text-lg font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $configurationPreviewQuote['currency'] }} {{ number_format($configurationPreviewQuote['base_price']['amount_minor'] / 100, 2) }}</p>
                            </div>
                            <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 dark:border-slate-800 dark:bg-slate-900">
                                <p class="text-xs text-slate-500">{{ __('app.module_ui.configuration_preview_addons') }}</p>
                                <p class="mt-1 text-lg font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $configurationPreviewQuote['currency'] }} {{ number_format($configurationPreviewQuote['addon_total_minor'] / 100, 2) }}</p>
                            </div>
                            <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 dark:border-slate-800 dark:bg-slate-900">
                                <p class="text-xs text-slate-500">{{ __('app.module_ui.configuration_preview_regular') }}</p>
                                <p class="mt-1 text-lg font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $configurationPreviewQuote['currency'] }} {{ number_format($configurationPreviewQuote['regular_total_minor'] / 100, 2) }}</p>
                            </div>
                            <div class="rounded-2xl border border-indigo-700 bg-indigo-700 p-3.5 text-white shadow-sm dark:border-indigo-500 dark:bg-indigo-600">
                                <p class="text-xs text-indigo-100">{{ __('app.module_ui.configuration_preview_final') }}</p>
                                <p class="mt-1 text-xl font-extrabold tabular-nums">{{ $configurationPreviewQuote['currency'] }} {{ number_format($configurationPreviewQuote['final_total_minor'] / 100, 2) }}</p>
                            </div>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white/90 px-4 py-3 text-xs dark:bg-slate-900">
                            <span class="text-slate-500">{{ __('app.module_ui.configuration_preview_discount') }}: <strong class="text-emerald-700 dark:text-emerald-300">{{ $configurationPreviewQuote['currency'] }} {{ number_format($configurationPreviewQuote['discount_minor'] / 100, 2) }}</strong></span>
                            <span class="text-slate-500">{{ __('app.module_ui.configuration_preview_savings') }}: <strong class="text-emerald-700 dark:text-emerald-300">{{ $configurationPreviewQuote['currency'] }} {{ number_format($configurationPreviewQuote['savings_minor'] / 100, 2) }}</strong></span>
                            @if (($configurationPreviewQuote['adjustment_minor'] ?? 0) > 0)
                                <span class="font-semibold text-indigo-700 dark:text-indigo-300">{{ __('app.module_ui.configuration_preview_custom_price') }} · {{ __('app.module_ui.configuration_preview_final_adjustment') }}: {{ $configurationPreviewQuote['currency'] }} {{ number_format($configurationPreviewQuote['adjustment_minor'] / 100, 2) }}</span>
                            @endif
                            @if (!empty($configurationPreviewQuote['matched_price_rule']))
                                <span class="text-slate-500">{{ $configurationPreviewQuote['matched_price_rule']['name'] }}</span>
                            @endif
                        </div>
                        @if (!empty($configurationPreviewQuote['selected_modules']))
                            <div class="mt-4 rounded-2xl border border-slate-200 bg-white/80 p-3.5 dark:border-slate-800 dark:bg-slate-900/80">
                                <p class="text-xs font-bold text-slate-700 dark:text-slate-200">{{ __('app.module_ui.configuration_preview_selected_modules') }}</p>
                                <div class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach ($configurationPreviewQuote['selected_modules'] as $selectedModule)
                                        <div class="flex flex-wrap items-center justify-between gap-2 py-2 text-xs">
                                            <span class="font-semibold text-slate-700 dark:text-slate-300">{{ data_get($selectedModule['name'], app()->getLocale()) ?? data_get($selectedModule['name'], 'en') ?? $selectedModule['key'] }}</span>
                                            <span class="tabular-nums font-bold text-slate-900 dark:text-white">
                                                {{ $configurationPreviewQuote['currency'] }} {{ number_format($selectedModule['amount_minor'] / 100, 2) }}
                                                @if (($selectedModule['amount_minor'] ?? 0) === 0)
                                                    <span class="font-medium text-emerald-700 dark:text-emerald-300">· {{ __('app.module_ui.configuration_preview_included_free') }}</span>
                                                @endif
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </section>
        @endif
    </div>
@endsection
