@extends('layouts.admin')

@section('title', __('Workspace modules').' — BookResa')
@section('heading', __('Workspace modules'))

@section('content')
    <div class="space-y-6">
        @if (session('status'))
            <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200">
                {{ session('status') }}
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200">
                <p class="font-semibold">{{ __('app.platform_module_ui.validation_title') }}</p>
                <ul class="mt-2 list-disc space-y-1 ps-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-600 dark:text-indigo-300">{{ __('app.platform_module_ui.eyebrow') }}</p>
                <h2 class="mt-1 truncate text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white">{{ data_get($tenant->profile?->name, app()->getLocale()) ?? data_get($tenant->profile?->name, 'en') ?? $tenant->slug }}</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('app.platform_module_ui.page_help') }}</p>
            </div>
            <a href="{{ route('admin.businesses.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('app.platform_module_ui.back_to_workspaces') }}</a>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('app.platform_module_ui.workspace') }}</p>
                <p class="mt-2 truncate text-base font-bold text-slate-950 dark:text-white">{{ $tenant->slug }}</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('app.platform_module_ui.business_type') }}</p>
                <p class="mt-2 text-base font-bold text-slate-950 dark:text-white">{{ data_get($tenant->businessType?->name, app()->getLocale()) ?? $tenant->businessType?->slug ?? '—' }}</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:col-span-2 xl:col-span-1">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('app.platform_module_ui.subscription') }}</p>
                <p class="mt-2 text-base font-bold text-slate-950 dark:text-white">{{ $subscription?->status?->value ? __('platform.statuses.'.$subscription->status->value) : __('No active subscription') }}</p>
            </article>
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-600 dark:text-indigo-300">{{ __('app.platform_module_ui.access_control') }}</p>
                        <h3 class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.platform_module_ui.modules_title') }}</h3>
                        <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.platform_module_ui.modules_help') }}</p>
                    </div>
                    <span class="inline-flex w-fit items-center rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('app.platform_module_ui.module_count', ['count' => $modules->count()]) }}</span>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.businesses.modules.update', $tenant) }}">
                @csrf
                @method('PUT')
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($modules as $module)
                        @php
                            $explicitEnabled = $tenantModules->has($module->id)
                                ? (bool) $tenantModules->get($module->id)
                                : $module->is_core;
                            $entitled = $manageableModuleIds->contains((int) $module->id);
                            $source = $moduleAccessSources[$module->id] ?? 'unavailable';
                            $sourceLabel = match($source) {
                                'core' => __('app.platform_module_ui.core'),
                                'included' => __('app.platform_module_ui.included'),
                                'admin_grant' => __('app.platform_module_ui.admin_grant'),
                                'free_catalog' => __('app.platform_module_ui.free_catalog'),
                                'paid_addon' => __('app.platform_module_ui.paid_addon'),
                                'trial_addon' => __('app.platform_module_ui.trial_addon'),
                                default => match (true) {
                                    !$module->is_active => __('app.platform_module_ui.inactive'),
                                    !$entitled && $module->business_type_restricted => __('app.platform_module_ui.not_eligible'),
                                    default => __('app.platform_module_ui.not_entitled'),
                                },
                            };
                        @endphp
                        <label class="flex min-w-0 items-center justify-between gap-4 px-5 py-4 transition hover:bg-slate-50/70 dark:hover:bg-slate-800/30 sm:px-6 {{ !$entitled ? 'opacity-75' : '' }}">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $module->is_core ? 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' : 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300' }}" aria-hidden="true">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="3"/><path stroke-linecap="round" d="M8 12h8M12 8v8"/></svg>
                                </span>
                                <span class="min-w-0">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-bold text-slate-950 dark:text-white">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }}</span>
                                        <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[10px] font-bold {{ $module->is_core ? 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' : ($entitled ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300') }}">{{ $sourceLabel }}</span>
                                    </span>
                                    <span class="mt-1 block text-xs text-slate-500 dark:text-slate-400">{{ $module->key }}</span>
                                </span>
                            </div>
                            <input type="checkbox" name="module_ids[]" value="{{ $module->id }}" @checked($explicitEnabled && $entitled) @disabled(!$module->is_active || !$entitled) class="h-4 w-4 shrink-0 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        </label>
                    @endforeach
                </div>
                <div class="flex flex-col gap-3 border-t border-slate-200 bg-slate-50/70 px-5 py-4 dark:border-slate-800 dark:bg-slate-950/40 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('app.platform_module_ui.save_help') }}</p>
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-950 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:bg-white dark:text-slate-950 dark:hover:bg-slate-200">{{ __('app.platform_module_ui.save_modules') }}</button>
                </div>
            </form>
        </section>

        <section class="overflow-hidden rounded-2xl border border-indigo-200/80 bg-white shadow-sm dark:border-indigo-900/60 dark:bg-slate-900">
            <div class="border-b border-indigo-100 bg-indigo-50/70 px-5 py-5 dark:border-indigo-900/60 dark:bg-indigo-950/20 sm:px-6">
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-700 dark:text-indigo-300">{{ __('app.platform_module_ui.grant_eyebrow') }}</p>
                <h3 class="mt-1 text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.platform_module_ui.grant_title') }}</h3>
                <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('app.platform_module_ui.grant_help') }}</p>
            </div>
            <div class="p-5 sm:p-6">
                @if ($grantableModules->isNotEmpty())
                    <form method="POST" action="{{ route('admin.businesses.modules.grants.store', $tenant) }}" class="grid gap-4 md:grid-cols-2">
                        @csrf
                        <div class="md:col-span-2">
                            <label for="module-grant-module" class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-300">{{ __('app.platform_module_ui.select_module') }}</label>
                            <select id="module-grant-module" name="module_id" required class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                <option value="">{{ __('app.platform_module_ui.choose_module') }}</option>
                                @foreach ($grantableModules as $module)
                                    <option value="{{ $module->id }}" @selected((string) old('module_id') === (string) $module->id)>{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? $module->key }} ({{ $module->key }})</option>
                                @endforeach
                            </select>
                            @error('module_id')<p class="mt-1.5 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div class="md:col-span-2">
                            <label for="module-grant-reason" class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-300">{{ __('app.platform_module_ui.grant_reason') }}</label>
                            <textarea id="module-grant-reason" name="reason" required minlength="8" maxlength="1000" rows="3" class="w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white" placeholder="{{ __('app.platform_module_ui.grant_reason_placeholder') }}">{{ old('reason') }}</textarea>
                            @error('reason')<p class="mt-1.5 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="module-grant-starts-at" class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-300">{{ __('app.platform_module_ui.starts_at') }}</label>
                            <input id="module-grant-starts-at" type="datetime-local" name="starts_at" value="{{ old('starts_at') }}" class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div>
                            <label for="module-grant-ends-at" class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-300">{{ __('app.platform_module_ui.ends_at') }}</label>
                            <input id="module-grant-ends-at" type="datetime-local" name="ends_at" value="{{ old('ends_at') }}" class="min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div class="flex flex-col justify-between gap-3 border-t border-slate-100 pt-4 md:col-span-2 dark:border-slate-800 sm:flex-row sm:items-center">
                            <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('app.platform_module_ui.grant_duration_help') }}</p>
                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">{{ __('app.platform_module_ui.grant_button') }}</button>
                        </div>
                    </form>
                @else
                    <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center dark:border-slate-700">
                        <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('app.platform_module_ui.no_grantable_modules') }}</p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __('app.platform_module_ui.no_grantable_modules_help') }}</p>
                    </div>
                @endif
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="border-b border-slate-200 px-5 py-5 dark:border-slate-800 sm:px-6">
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('app.platform_module_ui.audit_eyebrow') }}</p>
                <div class="mt-1 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h3 class="text-lg font-extrabold text-slate-950 dark:text-white">{{ __('app.platform_module_ui.history_title') }}</h3>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('app.platform_module_ui.history_help') }}</p>
                    </div>
                    <span class="inline-flex w-fit items-center rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('app.platform_module_ui.grant_count', ['count' => $adminGrantHistory->count()]) }}</span>
                </div>
            </div>
            @if ($adminGrantHistory->isEmpty())
                <div class="px-5 py-10 text-center sm:px-6">
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('app.platform_module_ui.empty_history') }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __('app.platform_module_ui.empty_history_help') }}</p>
                </div>
            @else
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($adminGrantHistory as $grant)
                        @php
                            $grantIsRevoked = $grant->status === \App\Domain\Module\Enums\ModuleEntitlementStatus::Revoked || $grant->revoked_at !== null;
                            $grantIsExpired = $grant->status === \App\Domain\Module\Enums\ModuleEntitlementStatus::Expired
                                || ($grant->ends_at !== null && $grant->ends_at->lessThanOrEqualTo(now()));
                            $grantIsScheduled = $grant->status === \App\Domain\Module\Enums\ModuleEntitlementStatus::Pending
                                || ($grant->starts_at !== null && $grant->starts_at->isFuture());
                            $grantIsEffective = $grant->isUsableAt();
                        @endphp
                        <article class="grid gap-4 px-5 py-5 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(16rem,0.8fr)]">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="font-bold text-slate-950 dark:text-white">{{ data_get($grant->module?->name, app()->getLocale()) ?? data_get($grant->module?->name, 'en') ?? __('app.platform_module_ui.unknown_module') }}</h4>
                                    @if ($grantIsRevoked)
                                        <span class="rounded-full bg-rose-50 px-2.5 py-1 text-[10px] font-bold text-rose-700 dark:bg-rose-950/40 dark:text-rose-300">{{ __('app.platform_module_ui.revoked') }}</span>
                                    @elseif ($grantIsExpired)
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('app.platform_module_ui.expired') }}</span>
                                    @elseif ($grantIsEffective)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-bold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">{{ __('app.platform_module_ui.effective') }}</span>
                                    @elseif ($grantIsScheduled)
                                        <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[10px] font-bold text-amber-700 dark:bg-amber-950/40 dark:text-amber-300">{{ __('app.platform_module_ui.scheduled') }}</span>
                                    @else
                                        <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[10px] font-bold text-amber-700 dark:bg-amber-950/40 dark:text-amber-300">{{ __('app.platform_module_ui.suspended') }}</span>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $grant->module?->key }} · {{ __('app.platform_module_ui.reference') }}: <span class="font-mono">{{ $grant->reference }}</span></p>
                                <p class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $grant->reason }}</p>
                                <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                                    <span>{{ __('app.platform_module_ui.granted_by') }}: {{ $grant->createdBy?->name ?? '—' }}</span>
                                    <span>{{ __('app.platform_module_ui.starts_at') }}: {{ $grant->starts_at?->format('Y-m-d H:i') ?? '—' }}</span>
                                    <span>{{ __('app.platform_module_ui.ends_at') }}: {{ $grant->ends_at?->format('Y-m-d H:i') ?? __('app.platform_module_ui.no_expiry') }}</span>
                                    @if ($grant->revoked_at)
                                        <span>{{ __('app.platform_module_ui.revoked_by') }}: {{ $grant->revokedBy?->name ?? '—' }}</span>
                                        <span>{{ __('app.platform_module_ui.revoked_at') }}: {{ $grant->revoked_at->format('Y-m-d H:i') }}</span>
                                    @endif
                                </div>
                                @if (data_get($grant->metadata, 'revocation_reason'))
                                    <p class="mt-2 text-xs text-rose-700 dark:text-rose-300">{{ __('app.platform_module_ui.revocation_reason') }}: {{ data_get($grant->metadata, 'revocation_reason') }}</p>
                                @endif
                            </div>
                            @if (!$grantIsRevoked && !$grantIsExpired)
                                <form method="POST" action="{{ route('admin.businesses.modules.grants.destroy', ['tenant' => $tenant, 'entitlement' => $grant->id]) }}" class="rounded-xl border border-rose-100 bg-rose-50/60 p-3 dark:border-rose-900/40 dark:bg-rose-950/20" onsubmit="return confirm(@js(__('app.platform_module_ui.confirm_revoke')))">
                                    @csrf
                                    @method('DELETE')
                                    <label for="grant-revoke-reason-{{ $grant->id }}" class="mb-1.5 block text-xs font-bold text-rose-800 dark:text-rose-200">{{ __('app.platform_module_ui.revoke_reason') }}</label>
                                    <input id="grant-revoke-reason-{{ $grant->id }}" name="reason" required minlength="8" maxlength="1000" class="min-h-10 w-full rounded-lg border-rose-200 bg-white text-sm text-slate-900 focus:border-rose-500 focus:ring-rose-500 dark:border-rose-900/60 dark:bg-slate-950 dark:text-white" placeholder="{{ __('app.platform_module_ui.revoke_reason_placeholder') }}">
                                    <button type="submit" class="mt-2 inline-flex min-h-10 w-full items-center justify-center rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-100 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-300 dark:hover:bg-rose-950/60">{{ __('app.platform_module_ui.revoke_button') }}</button>
                                </form>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
