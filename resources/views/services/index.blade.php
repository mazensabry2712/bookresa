@extends('layouts.dashboard')

@section('title', (request()->boolean('create') && (auth()->user()?->can('services.create') ?? false) ? __('app.service_ui.create_service') : __('app.service_ui.services')).' — '.config('app.name', 'BookResa'))
@section('heading', request()->boolean('create') && (auth()->user()?->can('services.create') ?? false) ? __('app.service_ui.create_service') : __('app.service_ui.services'))

@section('content')
    <x-onboarding-progress :current="2" />

    @php
        $localized = static fn (?array $values): string => (string) (
            data_get($values, app()->getLocale())
            ?? data_get($values, 'en')
            ?? data_get($values, 'ar')
            ?? '—'
        );

        $isEditing = $editingService !== null;
        $canCreateService = auth()->user()?->can('services.create') ?? false;
        $canUpdateService = auth()->user()?->can('services.update') ?? false;
        $isCreating = ! $isEditing && $canCreateService && request()->boolean('create');
        $showServiceForm = $isEditing ? $canUpdateService : $isCreating;
    @endphp

    <div class="space-y-6">
        <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-brand-indigo">{{ __('app.service_ui.workspace_operations') }}</p>
                <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-950 dark:text-white">
                    {{ $isCreating ? __('app.service_ui.create_service') : __('app.service_ui.services') }}
                </h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
                    {{ $isCreating ? __('app.service_ui.form_help') : __('app.service_ui.page_help') }}
                </p>
            </div>

            @if ($isCreating)
                <a href="{{ route('services.index', ['tenant' => $tenant->slug]) }}"
                   class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                    {{ __('app.service_ui.service_list') }}
                </a>
            @elseif ($isEditing)
                <a href="{{ $canCreateService ? route('services.index', ['tenant' => $tenant->slug, 'create' => 1]).'#service-form' : route('services.index', ['tenant' => $tenant->slug]) }}"
                   class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                    {{ $canCreateService ? __('app.service_ui.create_new') : __('app.cancel') }}
                </a>
            @elseif ($canCreateService)
                <a href="{{ route('services.index', ['tenant' => $tenant->slug, 'create' => 1]) }}#service-form"
                   class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-indigo px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/>
                    </svg>
                    {{ __('app.service_ui.new_service') }}
                </a>
            @endif
        </section>

        @if ($isEditing && ! $canUpdateService)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200" role="alert">
                {{ __('app.service_ui.edit_unavailable') }}
            </div>
        @elseif (! $isEditing && ! $canCreateService && ! $canUpdateService)
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300" role="status">
                {{ __('app.service_ui.view_only') }}
            </div>
        @elseif (! $isEditing && ! $canCreateService && $canUpdateService)
            <div class="rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm font-medium text-indigo-900 dark:border-indigo-900 dark:bg-indigo-950/30 dark:text-indigo-200" role="status">
                {{ __('app.service_ui.create_unavailable') }}
            </div>
        @endif

        <div class="{{ $isCreating ? 'mx-auto w-full max-w-4xl' : ($showServiceForm ? 'grid min-w-0 gap-6 2xl:grid-cols-[minmax(0,0.95fr)_minmax(0,1.45fr)]' : 'grid min-w-0 grid-cols-1 gap-6') }}">
            @if ($showServiceForm)
            <section id="service-form"
                     tabindex="-1"
                     aria-labelledby="service-form-title"
                     style="scroll-margin-top: 5.5rem;"
                     class="br-panel min-w-0 p-5 sm:p-6">
                @if ($isEditing)
                    <div class="mb-5 flex items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.service_ui.editing') }}</p>
                            <h3 id="service-form-title" class="mt-2 text-xl font-bold text-slate-950 dark:text-white">{{ __('app.service_ui.edit_service') }}</h3>
                        </div>
                        <span class="rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-bold text-indigo-700 dark:border-indigo-900 dark:bg-indigo-950/30 dark:text-indigo-300">
                            #{{ $editingService->id }}
                        </span>
                    </div>
                @else
                    <h3 id="service-form-title" class="sr-only">{{ __('app.service_ui.create_service') }}</h3>
                @endif

                <form method="POST"
                      action="{{ $isEditing ? route('services.update', ['tenant' => $tenant->slug, 'service' => $editingService]) : route('services.store', ['tenant' => $tenant->slug, 'create' => 1]) }}"
                      class="mt-5 space-y-5">
                    @csrf

                    @if ($isEditing)
                        @method('PUT')
                    @endif

                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.service_ui.name_english') }}</span>
                            <input name="name_en" dir="ltr"
                                   value="{{ old('name_en', data_get($editingService?->name, 'en')) }}"
                                   required maxlength="160"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                            @error('name_en')
                                <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                            @enderror
                        </label>

                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.service_ui.name_arabic') }}</span>
                            <input name="name_ar"
                                   value="{{ old('name_ar', data_get($editingService?->name, 'ar')) }}"
                                   maxlength="160" dir="rtl"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                            @error('name_ar')
                                <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                            @enderror
                        </label>

                        <label class="space-y-1.5 text-sm sm:col-span-2">
                            <span class="font-semibold">{{ __('app.service_ui.description_english') }}</span>
                            <textarea name="description_en" dir="ltr" rows="2" maxlength="5000"
                                      class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">{{ old('description_en', data_get($editingService?->description, 'en')) }}</textarea>
                            @error('description_en')
                                <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                            @enderror
                        </label>

                        <label class="space-y-1.5 text-sm sm:col-span-2">
                            <span class="font-semibold">{{ __('app.service_ui.description_arabic') }}</span>
                            <textarea name="description_ar" rows="2" maxlength="5000" dir="rtl"
                                      class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">{{ old('description_ar', data_get($editingService?->description, 'ar')) }}</textarea>
                            @error('description_ar')
                                <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                            @enderror
                        </label>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.service_ui.price') }}</span>
                            <input name="price" dir="ltr"
                                   value="{{ old('price', $isEditing ? number_format($editingService->price_minor / 100, 2, '.', '') : '0.00') }}"
                                   type="number" min="0" max="9999999999.99" step="0.01"
                                   inputmode="decimal" required
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                            <span class="block text-xs leading-5 text-slate-500">{{ __('app.service_ui.price_help') }}</span>
                            @error('price')<span class="block text-sm text-rose-600">{{ $message }}</span>@enderror
                        </label>

                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.service_ui.currency') }}</span>
                            <input name="currency" dir="ltr"
                                   value="{{ old('currency', $editingService?->currency ?? 'EGP') }}"
                                   maxlength="3" minlength="3" required
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 uppercase outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                            @error('currency')
                                <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                            @enderror
                        </label>

                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.service_ui.duration') }}</span>
                            <input type="number" dir="ltr" min="1" max="1440" name="duration_minutes"
                                   value="{{ old('duration_minutes', $editingService?->duration_minutes ?? 30) }}"
                                   required
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                            @error('duration_minutes')
                                <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                            @enderror
                        </label>

                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.service_ui.buffer') }}</span>
                            <input type="number" dir="ltr" min="0" max="1440" name="buffer_minutes"
                                   value="{{ old('buffer_minutes', $editingService?->buffer_minutes ?? 0) }}"
                                   required
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                            @error('buffer_minutes')
                                <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                            @enderror
                        </label>
                    </div>

                    <label class="flex items-start gap-3 rounded-xl br-surface-soft p-4 text-sm">
                        <input type="checkbox" name="is_active" value="1"
                               @checked(old('is_active', $editingService?->is_active ?? true))
                               class="mt-0.5 rounded border-slate-300">
                        <span>
                            <span class="block font-semibold">{{ __('app.service_ui.active_service') }}</span>
                            <span class="mt-1 block text-xs leading-5 text-slate-500">{{ __('app.service_ui.active_service_help') }}</span>
                        </span>
                    </label>

                    <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                        <button type="submit"
                                class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 sm:w-auto sm:min-w-48">
                            {{ $isEditing ? __('app.service_ui.update_service') : __('app.service_ui.create_service') }}
                        </button>

                        @if ($isEditing)
                            <a href="{{ route('services.index', ['tenant' => $tenant->slug]) }}"
                               class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                {{ __('app.cancel') }}
                            </a>
                        @endif
                    </div>
                </form>
            </section>
            @endif

            @if (! $isCreating)
            <section class="br-panel min-w-0 overflow-hidden">
                <div class="flex min-w-0 flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:px-5 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                    <div>
                        <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.service_ui.service_list') }}</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ trans_choice('app.service_ui.service_count', $services->total(), ['count' => $services->total()]) }}</p>
                    </div>
                    <form method="GET" action="{{ route('services.index', ['tenant' => $tenant->slug]) }}" class="flex w-full min-w-0 flex-col gap-2 sm:w-full sm:flex-1 sm:flex-row sm:flex-wrap sm:items-center xl:flex-nowrap">
                        <label class="sr-only" for="service-search">{{ __('app.service_ui.search') }}</label>
                        <input id="service-search" name="search" value="{{ $search }}" type="search" autocomplete="off" enterkeyhint="search"
                               placeholder="{{ __('app.service_ui.search_placeholder') }}"
                               class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950 sm:w-56 sm:min-w-[12rem]">
                        <label>
                            <span class="sr-only">{{ __('app.service_ui.status') }}</span>
                            <select name="status" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950 sm:w-36 sm:shrink-0">
                                <option value="">{{ __('app.service_ui.all_statuses') }}</option>
                                <option value="active" @selected($statusFilter === 'active')>{{ __('app.service_ui.active') }}</option>
                                <option value="inactive" @selected($statusFilter === 'inactive')>{{ __('app.service_ui.inactive') }}</option>
                            </select>
                        </label>
                        <button type="submit" class="inline-flex min-h-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                            {{ __('app.service_ui.search') }}
                        </button>
                        @if ($search !== '' || $statusFilter !== '')
                            <a href="{{ route('services.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-500 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800">
                                {{ __('app.service_ui.reset') }}
                            </a>
                        @endif
                    </form>
                </div>

                <div class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($services as $service)
                        @php
                            $serviceName = $localized($service->name);
                            $serviceDescription = $localized($service->description);
                        @endphp

                        <article class="group px-4 py-5 transition duration-200 hover:bg-slate-50/80 sm:px-5 dark:hover:bg-slate-950/35">
                            <div class="flex min-w-0 flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h4 class="truncate font-semibold text-slate-950 dark:text-white">{{ $serviceName }}</h4>
                                        <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-bold {{ $service->is_active ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300' : 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300' }}">
                                            {{ $service->is_active ? __('app.service_ui.active') : __('app.service_ui.inactive') }}
                                        </span>
                                    </div>

                                    @if ($serviceDescription !== '—')
                                        <p class="mt-1 max-w-3xl break-words text-sm leading-6 text-slate-500">{{ $serviceDescription }}</p>
                                    @endif

                                    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                                        <span class="font-bold text-slate-950 dark:text-white">{{ number_format($service->price_minor / 100, 2) }} {{ $service->currency }}</span>
                                        <span>{{ $service->duration_minutes }} {{ __('app.service_ui.minutes') }}</span>
                                        <span>{{ trans_choice('app.service_ui.assigned_staff_count', $service->staff_count, ['count' => $service->staff_count]) }}</span>
                                        @if ($service->buffer_minutes > 0)
                                            <span>{{ $service->buffer_minutes }} {{ __('app.service_ui.buffer_short') }}</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-wrap gap-2">
                                    @can('services.update')
                                        <a href="{{ route('services.index', ['tenant' => $tenant->slug, 'edit' => $service->id]) }}"
                                           aria-label="{{ __('app.service_ui.edit') }}: {{ $serviceName }}"
                                           class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-3.5 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                            {{ __('app.service_ui.edit') }}
                                        </a>
                                    @endcan

                                    @can('services.delete')
                                        <form method="POST"
                                              action="{{ route('services.destroy', ['tenant' => $tenant->slug, 'service' => $service]) }}"
                                              onsubmit="return confirm(@json(__('app.service_ui.delete_confirm', ['name' => $serviceName])))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    aria-label="{{ __('app.service_ui.delete') }}: {{ $serviceName }}"
                                                    class="inline-flex min-h-10 items-center justify-center rounded-xl border border-rose-200 px-3.5 py-2 text-sm font-bold text-rose-700 transition hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/30">
                                                {{ __('app.service_ui.delete') }}
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="px-5 py-12">
                            <div class="mx-auto max-w-md text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-soft text-brand-navy dark:bg-slate-800 dark:text-indigo-300" aria-hidden="true">
                                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" d="M6 6h12M6 10h12M6 14h8M6 18h6"/>
                                    </svg>
                                </div>
                                <h4 class="mt-4 font-semibold text-slate-950 dark:text-white">{{ __('app.service_ui.no_services') }}</h4>
                                <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.service_ui.no_services_help') }}</p>
                                @if ($canCreateService)
                                    <a href="{{ route('services.index', ['tenant' => $tenant->slug, 'create' => 1]) }}#service-form"
                                       class="mt-5 inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-brand-indigo px-4 py-2.5 text-sm font-bold text-white transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/>
                                        </svg>
                                        {{ __('app.service_ui.create_service') }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforelse
                </div>
            </section>
            @endif
        </div>

        @if ($services->hasPages() && ! $isCreating)
            <div>
                {{ $services->links() }}
            </div>
        @endif
    </div>
@endsection