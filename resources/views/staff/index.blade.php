@extends('layouts.dashboard')

@php
    $canManageStaffPage = auth()->user()?->can('staff.manage') ?? false;
    $isCreatingStaffPage = (request()->boolean('create') || old('_form') === 'staff-create') && $canManageStaffPage;
    $isEditingStaffPage = request()->filled('edit') && $canManageStaffPage;
    $staffPageHeading = $isCreatingStaffPage
        ? __('app.staff_ui.add_staff_member')
        : ($isEditingStaffPage ? __('app.staff_ui.edit_below') : __('app.staff_ui.staff'));
@endphp

@section('title', $staffPageHeading.' — '.config('app.name', 'BookResa'))
@section('heading', $staffPageHeading)

@section('content')
    <x-onboarding-progress :current="4" />

    @php
        $localized = static fn (?array $values): string => (string) (
            data_get($values, app()->getLocale())
            ?? data_get($values, 'en')
            ?? data_get($values, 'ar')
            ?? '—'
        );

        $roleLabels = [
            'manager' => __('app.staff_ui.role_manager'),
            'receptionist' => __('app.staff_ui.role_receptionist'),
            'staff' => __('app.staff_ui.role_staff'),
        ];

        $statusLabels = [
            'active' => __('app.staff_ui.active'),
            'inactive' => __('app.staff_ui.inactive'),
        ];

        $canManageStaff = auth()->user()?->can('staff.manage') ?? false;
        $isEditing = $editingStaff !== null && $canManageStaff;
        $createFormOld = old('_form') === 'staff-create';
        $editFormKey = $editingStaff ? 'staff-update-'.$editingStaff->id : null;
        $editFormOld = $isEditing && old('_form') === $editFormKey;
        $isCreating = ! $isEditing && $canManageStaff && (request()->boolean('create') || $createFormOld);
        $showStaffForm = $isCreating || $isEditing;

        $editingCurrentRole = $editingStaff?->user->getRoleNames()->first() ?? 'staff';
        $editingStatus = $editingStaff?->status->value ?? 'active';
        $editingAssignedServiceIds = $editingStaff?->services
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all() ?? [];
    @endphp

    <div class="space-y-6">
        <section class="flex min-w-0 flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-brand-indigo">{{ __('app.staff_ui.workspace_operations') }}</p>
                <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-950 dark:text-white">
                    {{ $isCreating ? __('app.staff_ui.add_staff_member') : ($isEditing ? __('app.staff_ui.edit_below') : __('app.staff_ui.staff')) }}
                </h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
                    {{ $isCreating ? __('app.staff_ui.add_help') : ($isEditing ? __('app.staff_ui.availability_help') : __('app.staff_ui.page_help')) }}
                </p>
            </div>

            <div class="flex w-full min-w-0 flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:justify-end">
                @if ($showStaffForm)
                    <a href="{{ route('staff.index', ['tenant' => $tenant->slug]) }}"
                       class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                        {{ __('app.staff_ui.staff_members') }}
                    </a>
                @else
                    @can('staff.manage')
                        <a href="{{ route('staff.index', ['tenant' => $tenant->slug, 'create' => 1]) }}#staff-form"
                           class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-indigo px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/>
                            </svg>
                            {{ __('app.staff_ui.new_member') }}
                        </a>
                    @endcan

                    @can('calendar.view')
                        <a href="{{ route('scheduling.index', ['tenant' => $tenant->slug]) }}"
                           class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                            {{ __('app.staff_ui.configure_availability') }}
                        </a>
                    @endcan
                @endif
            </div>
        </section>

        @if ($editUnavailable)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200" role="status">
                {{ __('app.staff_ui.edit_unavailable') }}
            </div>
        @endif

        @if (! $showStaffForm)
            <section class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-3" aria-label="{{ __('app.staff_ui.team_overview') }}">
                <a href="{{ route('staff.index', ['tenant' => $tenant->slug]) }}"
                   aria-current="{{ $statusFilter === '' ? 'page' : 'false' }}"
                   class="group flex min-w-0 items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-md sm:p-5 dark:border-slate-800 dark:bg-slate-900/70 dark:hover:border-indigo-900">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300" aria-hidden="true">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="9" cy="8" r="3"/><path stroke-linecap="round" d="M3.5 20a5.5 5.5 0 0 1 11 0M16 5.5a3 3 0 0 1 0 5.8M17 15a4.5 4.5 0 0 1 3.5 4.4"/>
                        </svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-bold text-slate-500 dark:text-slate-400">{{ __('app.staff_ui.total_members') }}</span>
                        <span class="mt-1 block text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white" data-staff-total>{{ number_format($totalStaffCount) }}</span>
                    </span>
                    <span class="text-slate-300 transition group-hover:text-indigo-500 dark:text-slate-700" aria-hidden="true">↗</span>
                </a>

                <a href="{{ route('staff.index', ['tenant' => $tenant->slug, 'status' => 'active']) }}"
                   aria-current="{{ $statusFilter === 'active' ? 'page' : 'false' }}"
                   class="group flex min-w-0 items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-emerald-200 hover:shadow-md sm:p-5 dark:border-slate-800 dark:bg-slate-900/70 dark:hover:border-emerald-900">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300" aria-hidden="true">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/>
                            <circle cx="12" cy="12" r="9"/>
                        </svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-bold text-slate-500 dark:text-slate-400">{{ __('app.staff_ui.active_members') }}</span>
                        <span class="mt-1 block text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white" data-staff-active>{{ number_format($activeStaffCount) }}</span>
                    </span>
                    <span class="text-slate-300 transition group-hover:text-emerald-600 dark:text-slate-700" aria-hidden="true">↗</span>
                </a>

                <a href="{{ route('staff.index', ['tenant' => $tenant->slug, 'status' => 'inactive']) }}"
                   aria-current="{{ $statusFilter === 'inactive' ? 'page' : 'false' }}"
                   class="group flex min-w-0 items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-md sm:p-5 dark:border-slate-800 dark:bg-slate-900/70 dark:hover:border-slate-700">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M9 12h6"/>
                        </svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-bold text-slate-500 dark:text-slate-400">{{ __('app.staff_ui.inactive_members') }}</span>
                        <span class="mt-1 block text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white" data-staff-inactive>{{ number_format($inactiveStaffCount) }}</span>
                    </span>
                    <span class="text-slate-300 transition group-hover:text-slate-500 dark:text-slate-700" aria-hidden="true">↗</span>
                </a>
            </section>
        @endif

        @if ($showStaffForm)
            <section id="staff-form"
                     tabindex="-1"
                     aria-labelledby="staff-form-title"
                     style="scroll-margin-top: 5.5rem;"
                     class="br-panel mx-auto w-full max-w-4xl min-w-0 p-5 sm:p-6 lg:p-8">
                @if ($isCreating)
                    <div class="mb-6">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.staff_ui.new_member') }}</p>
                        <h3 id="staff-form-title" class="sr-only">{{ __('app.staff_ui.add_staff_member') }}</h3>
                    </div>

                    <form method="POST"
                          action="{{ route('staff.store', ['tenant' => $tenant->slug, 'create' => 1]) }}"
                          class="space-y-6">
                        @csrf
                        <input type="hidden" name="_form" value="staff-create">

                        <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                            <label class="min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold">{{ __('app.staff_ui.account_email') }}</span>
                                <input name="email" type="email" dir="ltr" autocomplete="email"
                                       value="{{ $createFormOld ? old('email') : '' }}"
                                       required placeholder="{{ __('app.staff_ui.email_placeholder') }}"
                                       class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                <span class="block text-xs leading-5 text-slate-500">{{ __('app.staff_ui.account_email_help') }}</span>
                                @error('email')
                                    <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                @enderror
                            </label>

                            <label class="min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold">{{ __('app.staff_ui.display_name') }}</span>
                                <input name="display_name" value="{{ $createFormOld ? old('display_name') : '' }}"
                                       maxlength="120" placeholder="{{ __('app.staff_ui.display_name_placeholder') }}"
                                       class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                @error('display_name')
                                    <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                @enderror
                            </label>

                            <label class="min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold">{{ __('app.staff_ui.phone') }}</span>
                                <input name="phone" type="tel" dir="ltr" inputmode="tel"
                                       value="{{ $createFormOld ? old('phone') : '' }}"
                                       class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                @error('phone')
                                    <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                @enderror
                            </label>

                            <label class="min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold">{{ __('app.staff_ui.job_title') }}</span>
                                <input name="job_title" value="{{ $createFormOld ? old('job_title') : '' }}"
                                       maxlength="120" placeholder="{{ __('app.staff_ui.job_title_placeholder') }}"
                                       class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                @error('job_title')
                                    <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                @enderror
                            </label>

                            <label class="min-w-0 space-y-1.5 text-sm sm:col-span-2">
                                <span class="font-semibold">{{ __('app.staff_ui.role') }}</span>
                                <select name="role" required
                                        class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                    @foreach ($roles as $role)
                                        <option value="{{ $role }}" @selected(($createFormOld ? old('role', 'staff') : 'staff') === $role)>
                                            {{ $roleLabels[$role] ?? str($role)->headline() }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('role')
                                    <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                @enderror
                            </label>
                        </div>

                        <div class="border-t border-slate-200 pt-5 dark:border-slate-800">
                            <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <p class="text-sm font-semibold text-slate-950 dark:text-white">{{ __('app.staff_ui.service_assignments') }}</p>
                                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.staff_ui.service_assignments_help') }}</p>
                                </div>
                                @if ($services->isEmpty())
                                    <span class="text-xs font-semibold text-amber-700 dark:text-amber-300">{{ __('app.staff_ui.no_services') }}</span>
                                @endif
                            </div>

                            @if ($services->isNotEmpty())
                                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                                    @foreach ($services as $service)
                                        <label class="flex min-w-0 cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm transition hover:border-indigo-300 dark:border-slate-800 dark:hover:border-indigo-800">
                                            <input type="checkbox" name="services[]" value="{{ $service->id }}"
                                                   @checked(collect($createFormOld ? old('services', []) : [])->map(fn ($id) => (int) $id)->contains((int) $service->id))
                                                   class="mt-0.5 shrink-0 rounded border-slate-300">
                                            <span class="min-w-0">
                                                <span class="block break-words font-semibold text-slate-900 dark:text-white">{{ $localized($service->name) }}</span>
                                                <span class="mt-0.5 block text-xs text-slate-500">
                                                    {{ number_format($service->price_minor / 100, 2) }} {{ $service->currency }}
                                                    · {{ $service->duration_minutes }} {{ __('app.staff_ui.minutes') }}
                                                    @unless ($service->is_active)
                                                        · {{ __('app.staff_ui.inactive') }}
                                                    @endunless
                                                </span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif

                            @if ($createFormOld)
                                @foreach ($errors->getMessages() as $field => $messages)
                                    @if ($field === 'services' || str_starts_with($field, 'services.'))
                                        @foreach ($messages as $message)
                                            <p class="mt-2 text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</p>
                                        @endforeach
                                    @endif
                                @endforeach
                            @endif
                        </div>

                        @if ($errors->has('staff'))
                            <p class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">{{ $errors->first('staff') }}</p>
                        @endif

                        <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 sm:flex-row sm:justify-end dark:border-slate-800">
                            <a href="{{ route('staff.index', ['tenant' => $tenant->slug]) }}"
                               class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                {{ __('app.cancel') }}
                            </a>
                            <button type="submit"
                                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 sm:w-auto sm:min-w-48">
                                {{ __('app.staff_ui.add_staff_member') }}
                            </button>
                        </div>
                    </form>
                @elseif ($isEditing)
                    @php
                        $assignedServiceIds = $editingAssignedServiceIds;
                    @endphp

                    <div class="mb-6 flex min-w-0 flex-col gap-2 border-b border-slate-200 pb-5 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.staff_ui.edit_below') }}</p>
                            <h3 id="staff-form-title" class="mt-2 break-words text-xl font-bold text-slate-950 dark:text-white">{{ $editingStaff->display_name }}</h3>
                            <p class="mt-1 break-all text-sm text-slate-500" dir="ltr">{{ $editingStaff->user->email }}</p>
                        </div>
                        <span class="inline-flex w-fit shrink-0 rounded-full border px-2.5 py-1 text-xs font-bold {{ $editingStatus === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300' : 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300' }}">
                            {{ $statusLabels[$editingStatus] ?? str($editingStatus)->headline() }}
                        </span>
                    </div>

                    <form method="POST"
                          action="{{ route('staff.update', ['tenant' => $tenant->slug, 'staff' => $editingStaff, 'edit' => $editingStaff->id]) }}"
                          class="space-y-6">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="_form" value="{{ $editFormKey }}">

                        <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                            <label class="min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold">{{ __('app.staff_ui.display_name') }}</span>
                                <input name="display_name" value="{{ $editFormOld ? old('display_name', $editingStaff->display_name) : $editingStaff->display_name }}"
                                       required maxlength="120"
                                       class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                @if ($editFormOld)
                                    @error('display_name')
                                        <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                    @enderror
                                @endif
                            </label>

                            <label class="min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold">{{ __('app.staff_ui.phone') }}</span>
                                <input name="phone" type="tel" dir="ltr" inputmode="tel"
                                       value="{{ $editFormOld ? old('phone', $editingStaff->phone) : $editingStaff->phone }}"
                                       class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                @if ($editFormOld)
                                    @error('phone')
                                        <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                    @enderror
                                @endif
                            </label>

                            <label class="min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold">{{ __('app.staff_ui.job_title') }}</span>
                                <input name="job_title" value="{{ $editFormOld ? old('job_title', $editingStaff->job_title) : $editingStaff->job_title }}"
                                       maxlength="120"
                                       class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                @if ($editFormOld)
                                    @error('job_title')
                                        <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                    @enderror
                                @endif
                            </label>

                            <label class="min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold">{{ __('app.staff_ui.role') }}</span>
                                <select name="role" required
                                        class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                    @foreach ($roles as $role)
                                        <option value="{{ $role }}" @selected(($editFormOld ? old('role', $editingCurrentRole) : $editingCurrentRole) === $role)>
                                            {{ $roleLabels[$role] ?? str($role)->headline() }}
                                        </option>
                                    @endforeach
                                </select>
                                @if ($editFormOld)
                                    @error('role')
                                        <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                    @enderror
                                @endif
                            </label>

                            <label class="min-w-0 space-y-1.5 text-sm sm:col-span-2">
                                <span class="font-semibold">{{ __('app.staff_ui.status') }}</span>
                                <select name="status" required
                                        class="w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3.5 py-3 outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950">
                                    @foreach ($statusLabels as $value => $label)
                                        <option value="{{ $value }}" @selected(($editFormOld ? old('status', $editingStatus) : $editingStatus) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @if ($editFormOld)
                                    @error('status')
                                        <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                                    @enderror
                                @endif
                            </label>
                        </div>

                        <div class="border-t border-slate-200 pt-5 dark:border-slate-800">
                            <p class="text-sm font-semibold text-slate-950 dark:text-white">{{ __('app.staff_ui.assigned_services') }}</p>
                            @if ($services->isEmpty())
                                <p class="mt-2 text-xs text-slate-500">{{ __('app.staff_ui.no_services') }}</p>
                            @else
                                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                                    @foreach ($services as $service)
                                        <label class="flex min-w-0 cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm transition hover:border-indigo-300 dark:border-slate-800 dark:hover:border-indigo-800">
                                            <input type="checkbox" name="services[]" value="{{ $service->id }}"
                                                   @checked(collect($editFormOld ? old('services', $assignedServiceIds) : $assignedServiceIds)->map(fn ($id) => (int) $id)->contains((int) $service->id))
                                                   class="mt-0.5 shrink-0 rounded border-slate-300">
                                            <span class="min-w-0">
                                                <span class="block break-words font-semibold text-slate-900 dark:text-white">{{ $localized($service->name) }}</span>
                                                <span class="mt-0.5 block text-xs text-slate-500">
                                                    {{ $service->is_active ? __('app.staff_ui.active') : __('app.staff_ui.inactive') }}
                                                </span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif

                            @if ($editFormOld)
                                @foreach ($errors->getMessages() as $field => $messages)
                                    @if ($field === 'services' || str_starts_with($field, 'services.'))
                                        @foreach ($messages as $message)
                                            <p class="mt-2 text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</p>
                                        @endforeach
                                    @endif
                                @endforeach
                            @endif
                        </div>

                        @if ($errors->has('staff'))
                            <p class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">{{ $errors->first('staff') }}</p>
                        @endif

                        <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                            @can('calendar.view')
                                <a href="{{ route('scheduling.index', ['tenant' => $tenant->slug]) }}"
                                   class="inline-flex min-h-10 items-center justify-center text-sm font-bold text-brand-indigo transition hover:underline">
                                    {{ __('app.staff_ui.configure_availability') }}
                                </a>
                            @endcan
                            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <a href="{{ route('staff.index', ['tenant' => $tenant->slug]) }}"
                                   class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                    {{ __('app.cancel') }}
                                </a>
                                <button type="submit"
                                        class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                                    {{ __('app.staff_ui.save_changes') }}
                                </button>
                            </div>
                        </div>
                    </form>
                @endif
            </section>
        @else
            @if (! $canManageStaff)
                <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300" role="status">
                    {{ __('app.staff_ui.view_only') }}
                </div>
            @endif

            <section class="br-panel min-w-0 overflow-hidden">
                <div class="flex min-w-0 flex-col gap-4 border-b border-slate-200 px-4 py-4 sm:px-5 lg:flex-row lg:items-center lg:justify-between dark:border-slate-800">
                    <div class="min-w-0">
                        <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.staff_ui.staff_members') }}</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ trans_choice('app.staff_ui.staff_count', $staffMembers->total(), ['count' => $staffMembers->total()]) }}</p>
                    </div>

                    <form method="GET"
                          action="{{ route('staff.index', ['tenant' => $tenant->slug]) }}"
                          class="flex w-full min-w-0 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center lg:w-auto lg:flex-1 lg:justify-end">
                        <label class="sr-only" for="staff-search">{{ __('app.staff_ui.search') }}</label>
                        <input id="staff-search" name="search" value="{{ $search }}" type="search" autocomplete="off" enterkeyhint="search"
                               placeholder="{{ __('app.staff_ui.search_placeholder') }}"
                               class="w-full min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950 sm:w-56 sm:min-w-[12rem]">
                        <label class="min-w-0">
                            <span class="sr-only">{{ __('app.staff_ui.status') }}</span>
                            <select name="status"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm outline-none transition focus:border-brand-indigo focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950 sm:w-36">
                                <option value="">{{ __('app.staff_ui.all_statuses') }}</option>
                                @foreach ($statusLabels as $value => $label)
                                    <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit"
                                class="inline-flex min-h-10 w-full shrink-0 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800 sm:w-auto">
                            {{ __('app.staff_ui.search') }}
                        </button>
                        @if ($search !== '' || $statusFilter !== '')
                            <a href="{{ route('staff.index', ['tenant' => $tenant->slug]) }}"
                               class="inline-flex min-h-10 w-full shrink-0 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-500 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 sm:w-auto">
                                {{ __('app.staff_ui.reset') }}
                            </a>
                        @endif
                    </form>

                    @if ($staffMembers->hasPages())
                        <span class="text-xs font-semibold text-slate-400">{{ __('app.staff_ui.showing_page', ['page' => $staffMembers->currentPage()]) }}</span>
                    @endif
                </div>

                <div class="grid min-w-0 grid-cols-1 gap-3 p-3 sm:gap-4 sm:p-4 xl:grid-cols-2 2xl:grid-cols-3">
                    @forelse ($staffMembers as $staffMember)
                        @php
                            $currentRole = $staffMember->user->getRoleNames()->first() ?? 'staff';
                            $status = $staffMember->status->value;
                        @endphp

                        <article class="group flex min-w-0 flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-md sm:p-5 dark:border-slate-800 dark:bg-slate-900/70 dark:hover:border-indigo-900 dark:hover:bg-slate-900">
                            <div class="flex min-w-0 flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex min-w-0 items-start gap-3 sm:gap-4">
                                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-600 to-violet-700 text-base font-extrabold text-white shadow-sm shadow-indigo-900/15" aria-hidden="true">
                                        {{ str($staffMember->display_name)->substr(0, 1)->upper() }}
                                    </div>

                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h4 class="break-words text-base font-bold text-slate-950 dark:text-white">{{ $staffMember->display_name }}</h4>
                                            <span class="inline-flex rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-bold text-indigo-700 dark:border-indigo-900 dark:bg-indigo-950/30 dark:text-indigo-300">
                                                {{ $roleLabels[$currentRole] ?? str($currentRole)->headline() }}
                                            </span>
                                            <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-bold {{ $status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300' : 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300' }}">
                                                <span class="h-1.5 w-1.5 rounded-full {{ $status === 'active' ? 'bg-emerald-500' : 'bg-slate-400' }}" aria-hidden="true"></span>
                                                {{ $statusLabels[$status] ?? str($status)->headline() }}
                                            </span>
                                        </div>

                                        <p class="mt-1 break-all text-sm text-slate-500" dir="ltr">{{ $staffMember->user->email }}</p>
                                        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                                            @if ($staffMember->phone)
                                                <span dir="ltr">{{ $staffMember->phone }}</span>
                                            @endif
                                            @if ($staffMember->job_title)
                                                <span>{{ $staffMember->job_title }}</span>
                                            @endif
                                            <span>{{ trans_choice('app.staff_ui.assigned_service_count', $staffMember->services->count(), ['count' => $staffMember->services->count()]) }}</span>
                                        </div>
                                        <div class="mt-3 flex min-w-0 flex-wrap gap-1.5" aria-label="{{ __('app.staff_ui.assigned_services') }}">
                                            @forelse ($staffMember->services->take(3) as $assignedService)
                                                <span class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] font-semibold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                                    <span class="truncate">{{ $localized($assignedService->name) }}</span>
                                                    @unless ($assignedService->is_active)
                                                        <span class="shrink-0 text-[10px] font-bold text-amber-700 dark:text-amber-300">{{ __('app.staff_ui.inactive') }}</span>
                                                    @endunless
                                                </span>
                                            @empty
                                                <span class="text-xs text-slate-400">{{ __('app.staff_ui.no_assigned_services') }}</span>
                                            @endforelse
                                            @if ($staffMember->services->count() > 3)
                                                <span class="inline-flex items-center rounded-lg bg-indigo-50 px-2 py-1 text-[11px] font-bold text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300"
                                                      aria-label="{{ trans_choice('app.staff_ui.assigned_service_count', $staffMember->services->count(), ['count' => $staffMember->services->count()]) }}">
                                                    +{{ $staffMember->services->count() - 3 }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                            </div>

                            @can('staff.manage')
                                <div class="mt-4 flex min-w-0 flex-col gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                                    <a href="{{ route('staff.index', ['tenant' => $tenant->slug, 'edit' => $staffMember->id]) }}#staff-form"
                                       aria-label="{{ __('app.staff_ui.edit_below') }}: {{ $staffMember->display_name }}"
                                       class="inline-flex min-h-10 w-full items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 transition hover:border-indigo-200 hover:bg-indigo-50 hover:text-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:border-indigo-900 dark:hover:bg-indigo-950/30 dark:hover:text-indigo-200 sm:flex-1">
                                        {{ __('app.staff_ui.edit_below') }}
                                    </a>

                                    <form method="POST"
                                          action="{{ route('staff.status', ['tenant' => $tenant->slug, 'staff' => $staffMember]) }}"
                                          class="w-full sm:w-auto"
                                          onsubmit="return confirm(@json($status === 'active' ? __('app.staff_ui.deactivate_confirm', ['name' => $staffMember->display_name]) : __('app.staff_ui.activate_confirm', ['name' => $staffMember->display_name])))">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $status === 'active' ? 'inactive' : 'active' }}">
                                        <button type="submit"
                                                aria-label="{{ $status === 'active' ? __('app.staff_ui.deactivate_staff') : __('app.staff_ui.activate_staff') }}: {{ $staffMember->display_name }}"
                                                class="inline-flex min-h-10 w-full items-center justify-center rounded-xl border px-4 py-2 text-sm font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 {{ $status === 'active' ? 'border-rose-200 text-rose-700 hover:bg-rose-50 focus-visible:ring-rose-500 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/30' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50 focus-visible:ring-emerald-500 dark:border-emerald-900 dark:text-emerald-300 dark:hover:bg-emerald-950/30' }} sm:w-auto">
                                            {{ $status === 'active' ? __('app.staff_ui.deactivate_staff') : __('app.staff_ui.activate_staff') }}
                                        </button>
                                    </form>
                                </div>
                            @endcan
                        </article>
                    @empty
                        <div class="col-span-full px-5 py-12">
                            <div class="mx-auto max-w-md text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-soft text-brand-navy dark:bg-slate-800 dark:text-indigo-300" aria-hidden="true">
                                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <circle cx="12" cy="8" r="3"/>
                                        <path stroke-linecap="round" d="M5.5 20a6.5 6.5 0 0 1 13 0"/>
                                    </svg>
                                </div>
                                <h4 class="mt-4 font-semibold text-slate-950 dark:text-white">
                                    {{ ($search !== '' || $statusFilter !== '') ? __('app.staff_ui.no_results') : __('app.staff_ui.no_staff') }}
                                </h4>
                                <p class="mt-1 text-sm leading-6 text-slate-500">
                                    {{ ($search !== '' || $statusFilter !== '') ? __('app.staff_ui.no_results_help') : __('app.staff_ui.no_staff_help') }}
                                </p>
                                @if ($search !== '' || $statusFilter !== '')
                                    <a href="{{ route('staff.index', ['tenant' => $tenant->slug]) }}"
                                       class="mt-4 inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                        {{ __('app.staff_ui.reset') }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforelse
                </div>

                @if ($staffMembers->hasPages())
                    <div class="border-t border-slate-200 px-4 py-4 sm:px-5 dark:border-slate-800">
                        {{ $staffMembers->links() }}
                    </div>
                @endif
            </section>
        @endif
    </div>
@endsection
