@extends('layouts.dashboard')

@section('title', __('app.business_ui.business_profile').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.business_ui.business_profile'))

@section('content')
    @php
        $localized = static fn (?array $values): string => (string) (
            data_get($values, app()->getLocale())
            ?? data_get($values, 'en')
            ?? data_get($values, 'ar')
            ?? '—'
        );

        $customerLimitPolicy = old('customer_limit_policy', data_get($profile->booking_settings, 'customer_limit_policy', 'allow_overage'));
        $paymentMethodMode = old(
            'payment_method_mode',
            data_get($profile->booking_settings, 'payment_method_mode', 'both'),
        );
        if (! in_array($paymentMethodMode, ['offline_only', 'online_only', 'both'], true)) {
            $paymentMethodMode = 'both';
        }
        $workspaceAcceptsOnlinePayments = in_array($paymentMethodMode, ['online_only', 'both'], true);
        $canUpdateBusiness = auth()->user()?->can('business.update') ?? false;
        $bookingUrl = route('public.booking.canonical.show', ['tenant' => $tenant->slug]);
    @endphp

    <div class="mx-auto w-full max-w-6xl space-y-5 sm:space-y-6">
        <section class="relative isolate overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-[#17243D] via-[#24365B] to-[#4F46E5] shadow-[0_18px_48px_rgba(30,42,68,0.18)]">
            <div class="absolute inset-0">
                @if ($profile->cover_path)
                    <img src="{{ Storage::disk('public')->url($profile->cover_path) }}"
                         alt=""
                         aria-hidden="true"
                         class="h-full w-full object-cover opacity-35">
                @endif
                <div class="absolute inset-0 bg-gradient-to-br from-[#17243D]/95 via-[#24365B]/85 to-[#4F46E5]/75"></div>
                <div class="pointer-events-none absolute -end-16 -top-24 h-72 w-72 rounded-full border-[42px] border-white/5"></div>
                <div class="pointer-events-none absolute -bottom-32 start-1/3 h-72 w-72 rounded-full bg-indigo-300/10 blur-3xl"></div>
            </div>

            <div class="relative flex flex-col gap-6 px-5 py-6 sm:px-8 sm:py-8 lg:flex-row lg:items-end lg:justify-between">
                <div class="flex min-w-0 items-center gap-4 sm:gap-5">
                    <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-[1.35rem] border border-white/25 bg-white/10 text-2xl font-extrabold text-white shadow-xl shadow-slate-950/15 backdrop-blur-sm sm:h-24 sm:w-24">
                        @if ($profile->logo_path)
                            <img src="{{ Storage::disk('public')->url($profile->logo_path) }}"
                                 alt="{{ __('app.business_ui.logo') }}"
                                 class="h-full w-full object-cover">
                        @else
                            {{ str($localized($profile->name))->substr(0, 1)->upper() }}
                        @endif
                    </div>

                    <div class="min-w-0">
                        <span class="inline-flex max-w-full items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-[11px] font-extrabold uppercase tracking-[0.14em] text-indigo-100">
                            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-300"></span>
                            {{ __('app.business_ui.business_profile') }}
                        </span>
                        <h2 class="mt-3 break-words text-xl font-extrabold tracking-tight text-white sm:text-2xl lg:text-3xl">
                            {{ $localized($profile->name) }}
                        </h2>
                        <p class="mt-1 break-all text-sm font-medium text-indigo-100/75">{{ $tenant->slug }}</p>
                    </div>
                </div>

                <a href="{{ $bookingUrl }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-extrabold text-[#1E2A44] shadow-lg shadow-slate-950/15 transition hover:-translate-y-0.5 hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:w-auto">
                    {{ __('app.business_ui.open_booking_page') }}
                    <svg class="h-4 w-4 rtl-flip" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 5h5v5M19 5l-9 9"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 13v5a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>
                    </svg>
                </a>
            </div>
        </section>

        <form method="POST" action="{{ route('business.profile.update', ['tenant' => $tenant->slug]) }}" enctype="multipart/form-data" class="space-y-6" data-business-profile-editable="{{ $canUpdateBusiness ? 'true' : 'false' }}">
            @csrf
            @method('PUT')

            @if (session('status'))
                <div role="status" class="flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-200">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/>
                    </svg>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            @if ($errors->any())
                <div role="alert" aria-labelledby="business-profile-errors-title" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-4 text-sm text-rose-800 dark:border-rose-900/70 dark:bg-rose-950/25 dark:text-rose-200 sm:px-5">
                    <div class="flex items-start gap-3">
                        <svg class="mt-0.5 h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13.1a2 2 0 0 0-3.4 0Z"/>
                        </svg>
                        <div class="min-w-0">
                            <h3 id="business-profile-errors-title" class="font-extrabold">{{ __('app.business_ui.validation_title') }}</h3>
                            <p class="mt-1 text-xs leading-5 text-rose-700/90 dark:text-rose-200/80">{{ __('app.business_ui.validation_help') }}</p>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                @foreach ($errors->all() as $error)
                                    <li class="break-words">{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            @endif

            @cannot('business.update')
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200" role="status">
                    {{ __('app.business_ui.read_only_help') }}
                </div>
            @endcannot

            <section class="br-panel p-5 sm:p-6">
                <div>
                    <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.business_ui.basic_information') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.business_ui.basic_information_help') }}</p>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.business_ui.name_english') }}</span>
                        <input name="name_en" value="{{ old('name_en', data_get($profile->name, 'en')) }}" required maxlength="160" @disabled(! $canUpdateBusiness)
                               class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                    </label>

                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.business_ui.name_arabic') }}</span>
                        <input name="name_ar" value="{{ old('name_ar', data_get($profile->name, 'ar')) }}" maxlength="160" dir="rtl" @disabled(! $canUpdateBusiness)
                               class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                    </label>

                    <label class="space-y-1.5 text-sm sm:col-span-2">
                        <span class="font-semibold">{{ __('app.business_ui.description_english') }}</span>
                        <textarea name="description_en" rows="3" maxlength="5000" @disabled(! $canUpdateBusiness)
                                  class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">{{ old('description_en', data_get($profile->description, 'en')) }}</textarea>
                    </label>

                    <label class="space-y-1.5 text-sm sm:col-span-2">
                        <span class="font-semibold">{{ __('app.business_ui.description_arabic') }}</span>
                        <textarea name="description_ar" rows="3" maxlength="5000" dir="rtl" @disabled(! $canUpdateBusiness)
                                  class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">{{ old('description_ar', data_get($profile->description, 'ar')) }}</textarea>
                    </label>
                </div>
            </section>

            <section class="br-panel p-5 sm:p-6">
                <div>
                    <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.business_ui.branding') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.business_ui.branding_help') }}</p>
                </div>

                <div class="mt-5 grid gap-6 lg:grid-cols-2">
                    <div>
                        <p class="text-sm font-semibold">{{ __('app.business_ui.logo') }}</p>
                        <div class="mt-3 flex items-center gap-4">
                            <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-brand-soft text-xl font-extrabold text-brand-navy dark:bg-slate-800 dark:text-indigo-300">
                                @if ($profile->logo_path)
                                    <img src="{{ Storage::disk('public')->url($profile->logo_path) }}" alt="{{ __('app.business_ui.logo') }}" class="h-full w-full object-cover">
                                @else
                                    {{ str($localized($profile->name))->substr(0, 1)->upper() }}
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-3">
                                    <input id="business-logo-upload" type="file" name="logo" accept="image/jpeg,image/png,image/webp"
                                           data-bookresa-file-input data-file-name-target="business-logo-file-name"
                                           data-no-file-text="{{ __('app.business_ui.no_file_chosen') }}" @disabled(! $canUpdateBusiness)
                                           class="peer sr-only">
                                    <label for="business-logo-upload"
                                           class="inline-flex min-h-10 cursor-pointer items-center justify-center rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-semibold hover:bg-slate-50 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-indigo dark:border-slate-700 dark:hover:bg-slate-800">
                                        {{ __('app.business_ui.choose_file') }}
                                    </label>
                                    <span id="business-logo-file-name" class="break-all text-sm text-slate-500" aria-live="polite">{{ __('app.business_ui.no_file_chosen') }}</span>
                                </div>
                                <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.business_ui.logo_help') }}</p>
                            </div>
                        </div>
                        @if ($profile->logo_path)
                            <label class="mt-4 flex items-center gap-2 text-sm">
                                <input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo')) @disabled(! $canUpdateBusiness) class="rounded border-slate-300">
                                {{ __('app.business_ui.remove_logo') }}
                            </label>
                        @endif
                    </div>

                    <div>
                        <p class="text-sm font-semibold">{{ __('app.business_ui.cover_image') }}</p>
                        <div class="mt-3 overflow-hidden rounded-2xl bg-brand-soft dark:bg-slate-800">
                            @if ($profile->cover_path)
                                <img src="{{ Storage::disk('public')->url($profile->cover_path) }}" alt="{{ __('app.business_ui.cover_image') }}" class="h-28 w-full object-cover">
                            @else
                                <div class="flex h-28 items-center justify-center text-sm font-medium text-slate-500">{{ __('app.business_ui.no_cover') }}</div>
                            @endif
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <input id="business-cover-upload" type="file" name="cover" accept="image/jpeg,image/png,image/webp"
                                   data-bookresa-file-input data-file-name-target="business-cover-file-name"
                                   data-no-file-text="{{ __('app.business_ui.no_file_chosen') }}" @disabled(! $canUpdateBusiness)
                                   class="peer sr-only">
                            <label for="business-cover-upload"
                                   class="inline-flex min-h-10 cursor-pointer items-center justify-center rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-semibold hover:bg-slate-50 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-indigo dark:border-slate-700 dark:hover:bg-slate-800">
                                {{ __('app.business_ui.choose_file') }}
                            </label>
                            <span id="business-cover-file-name" class="break-all text-sm text-slate-500" aria-live="polite">{{ __('app.business_ui.no_file_chosen') }}</span>
                        </div>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.business_ui.cover_help') }}</p>
                        @if ($profile->cover_path)
                            <label class="mt-3 flex items-center gap-2 text-sm">
                                <input type="checkbox" name="remove_cover" value="1" @checked(old('remove_cover')) @disabled(! $canUpdateBusiness) class="rounded border-slate-300">
                                {{ __('app.business_ui.remove_cover') }}
                            </label>
                        @endif
                    </div>
                </div>
            </section>

            <section class="br-panel p-5 sm:p-6">
                <div>
                    <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.business_ui.contact_location') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.business_ui.contact_location_help') }}</p>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.business_ui.phone') }}</span>
                        <input name="phone" value="{{ old('phone', $profile->phone) }}" maxlength="40" inputmode="tel" @disabled(! $canUpdateBusiness)
                               class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                    </label>

                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.business_ui.email') }}</span>
                        <input type="email" name="email" value="{{ old('email', $profile->email) }}" maxlength="255" @disabled(! $canUpdateBusiness)
                               class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                    </label>

                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.business_ui.location') }}</span>
                        <input name="location" value="{{ old('location', $profile->location) }}" maxlength="255" @disabled(! $canUpdateBusiness)
                               class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                    </label>

                    <label class="space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.business_ui.timezone') }}</span>
                        <select name="timezone" required @disabled(! $canUpdateBusiness) class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                            @foreach (DateTimeZone::listIdentifiers() as $timezone)
                                <option value="{{ $timezone }}" @selected(old('timezone', $profile->timezone) === $timezone)>{{ $timezone }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="space-y-1.5 text-sm sm:col-span-2">
                        <span class="font-semibold">{{ __('app.business_ui.address') }}</span>
                        <textarea name="address" rows="3" maxlength="2000" @disabled(! $canUpdateBusiness)
                                  class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">{{ old('address', $profile->address) }}</textarea>
                    </label>
                </div>
            </section>

            <section class="br-panel p-5 sm:p-6">
                <div>
                    <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.business_ui.booking_settings') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.business_ui.booking_settings_help') }}</p>
                </div>

                <div class="mt-5 space-y-6">
                    <label class="block max-w-2xl space-y-1.5 text-sm">
                        <span class="font-semibold">{{ __('app.business_ui.payment_method_mode') }}</span>
                        <select name="payment_method_mode" required @disabled(! $canUpdateBusiness)
                                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                            <option value="offline_only" @selected($paymentMethodMode === 'offline_only')>{{ __('app.business_ui.payment_method_offline_only') }}</option>
                            <option value="online_only" @selected($paymentMethodMode === 'online_only')>{{ __('app.business_ui.payment_method_online_only') }}</option>
                            <option value="both" @selected($paymentMethodMode === 'both')>{{ __('app.business_ui.payment_method_both') }}</option>
                        </select>
                        <span class="block text-xs leading-5 text-slate-500">{{ __('app.business_ui.payment_method_mode_help') }}</span>
                        @if (! $centralizedPaymentsEnabled && $workspaceAcceptsOnlinePayments)
                            <span class="block text-xs leading-5 text-amber-700 dark:text-amber-300">{{ __('app.business_ui.online_payments_platform_disabled') }}</span>
                        @endif
                    </label>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.business_ui.minimum_notice') }}</span>
                            <input type="number" name="minimum_notice_minutes" min="0" max="43200" required @disabled(! $canUpdateBusiness)
                                   value="{{ old('minimum_notice_minutes', data_get($profile->booking_settings, 'minimum_notice_minutes', 0)) }}"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                            <span class="block text-xs leading-5 text-slate-500">{{ __('app.business_ui.minimum_notice_help') }}</span>
                        </label>

                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.business_ui.maximum_advance') }}</span>
                            <input type="number" name="maximum_advance_days" min="1" max="730" @disabled(! $canUpdateBusiness)
                                   value="{{ old('maximum_advance_days', data_get($profile->booking_settings, 'maximum_advance_days')) }}"
                                   placeholder="{{ __('app.business_ui.no_limit') }}"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                            <span class="block text-xs leading-5 text-slate-500">{{ __('app.business_ui.maximum_advance_help') }}</span>
                        </label>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        @if ($centralizedPaymentsEnabled && $workspaceAcceptsOnlinePayments)
                            <div class="rounded-xl br-surface-soft p-4 text-sm">
                                <p class="font-semibold">{{ __('Customer email required') }}</p>
                                <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('A valid customer email is required for secure online payment and payment receipts.') }}</p>
                                <input type="hidden" name="customer_email_required" value="1" @disabled(! $canUpdateBusiness)>
                            </div>
                        @else
                            <label class="flex items-start gap-3 rounded-xl br-surface-soft p-4 text-sm">
                                <input type="checkbox" name="customer_email_required" value="1"
                                       @checked(old('customer_email_required', data_get($profile->booking_settings, 'customer_email_required', false)))
                                       @disabled(! $canUpdateBusiness)
                                       class="mt-0.5 rounded border-slate-300">
                                <span>
                                    <span class="block font-semibold">{{ __('app.business_ui.require_email') }}</span>
                                    <span class="mt-1 block text-xs leading-5 text-slate-500">{{ __('app.business_ui.require_email_help') }}</span>
                                </span>
                            </label>
                        @endif

                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ __('app.business_ui.customer_limit_policy') }}</span>
                            <select name="customer_limit_policy" required @disabled(! $canUpdateBusiness) class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                                <option value="allow_overage" @selected($customerLimitPolicy === 'allow_overage')>{{ __('app.business_ui.allow_overage') }}</option>
                                <option value="block_new_customers" @selected($customerLimitPolicy === 'block_new_customers')>{{ __('app.business_ui.block_new_customers') }}</option>
                            </select>
                        </label>
                    </div>
                </div>
            </section>

            <section class="br-panel p-5 sm:p-6">
                <div>
                    <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.business_ui.language_appearance') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.business_ui.language_appearance_help') }}</p>
                </div>

                <div class="mt-5 grid gap-4 lg:grid-cols-2">
                    <div class="rounded-xl br-surface-soft p-4">
                        <p class="text-sm font-semibold">{{ __('app.business_ui.interface_language') }}</p>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.business_ui.interface_language_help') }}</p>
                        <div class="mt-4 w-fit">
                            <x-locale-switcher />
                        </div>
                        <select name="locale" required @disabled(! $canUpdateBusiness) class="mt-4 w-full max-w-xs rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                            @foreach (config('bookresa.locales', ['en', 'ar']) as $locale)
                                <option value="{{ $locale }}" @selected(old('locale', $profile->locale ?? app()->getLocale()) === $locale)>
                                    {{ $locale === 'ar' ? __('app.arabic') : __('app.english') }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="rounded-xl br-surface-soft p-4">
                        <p class="text-sm font-semibold">{{ __('app.business_ui.theme') }}</p>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('app.business_ui.theme_help') }}</p>
                        <div class="mt-4 w-fit">
                            <x-theme-toggle />
                        </div>
                    </div>
                </div>
            </section>

            <section class="br-panel p-5 sm:p-6">
                <div>
                    <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.business_ui.public_presence') }}</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.business_ui.public_presence_help') }}</p>
                </div>

                <div class="mt-5 rounded-xl border border-indigo-100 bg-indigo-50/60 p-4 dark:border-indigo-900/50 dark:bg-indigo-950/20">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-600 dark:text-indigo-300">{{ __('app.business_ui.booking_url') }}</p>
                    <div class="mt-2 flex flex-col gap-3 sm:flex-row">
                        <input value="{{ $bookingUrl }}" readonly class="min-w-0 flex-1 rounded-xl border border-indigo-200 bg-white px-3.5 py-3 text-sm text-slate-700 dark:border-indigo-900 dark:bg-slate-950 dark:text-slate-200" data-bookresa-booking-url>
                        <button type="button"
                                data-bookresa-copy-booking-url
                                data-copy-success-text="{{ __('app.business_ui.url_copied') }}"
                                data-copy-fallback-text="{{ __('app.business_ui.copy_fallback') }}"
                                class="min-h-11 w-full shrink-0 rounded-xl border border-indigo-200 bg-white px-4 py-2.5 text-sm font-bold text-indigo-700 transition hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 dark:border-indigo-900 dark:bg-slate-950 dark:text-indigo-300 dark:hover:bg-indigo-950/40 sm:w-auto">
                            {{ __('app.business_ui.copy_url') }}
                        </button>
                    </div>
                    <p class="mt-2 text-xs text-indigo-700 dark:text-indigo-300" data-bookresa-copy-feedback aria-live="polite"></p>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-3">
                    @foreach ([
                        'website' => __('app.business_ui.website'),
                        'facebook' => __('app.business_ui.facebook'),
                        'instagram' => __('app.business_ui.instagram'),
                    ] as $key => $label)
                        <label class="space-y-1.5 text-sm">
                            <span class="font-semibold">{{ $label }}</span>
                            <input type="url" name="{{ $key }}" value="{{ old($key, data_get($profile->social_links, $key)) }}"
                                   placeholder="https://" maxlength="500" @disabled(! $canUpdateBusiness)
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-950">
                        </label>
                    @endforeach
                </div>
            </section>

            <section class="br-panel p-5 sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="font-semibold text-slate-950 dark:text-white">{{ __('app.business_ui.team_roles') }}</h3>
                        <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('app.business_ui.team_roles_help') }}</p>
                    </div>
                    @can('staff.view')
                        <a href="{{ route('staff.index', ['tenant' => $tenant->slug]) }}"
                           class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                            {{ __('app.business_ui.manage_team') }}
                        </a>
                    @endcan
                </div>
            </section>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs leading-5 text-slate-500">{{ __('app.business_ui.save_help') }}</p>
                @can('business.update')
                    <button type="submit"
                            data-bookresa-profile-save
                            data-saving-text="{{ __('app.business_ui.saving_changes') }}"
                            class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 sm:w-auto">
                        {{ __('app.business_ui.save_changes') }}
                    </button>
                @endcan
            </div>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-bookresa-file-input]').forEach((fileInput) => {
                const fileName = document.getElementById(fileInput.dataset.fileNameTarget || '');

                if (!fileName) {
                    return;
                }

                fileInput.addEventListener('change', () => {
                    fileName.textContent = fileInput.files?.[0]?.name || fileInput.dataset.noFileText || '';
                });
            });

            const button = document.querySelector('[data-bookresa-copy-booking-url]');
            const input = document.querySelector('[data-bookresa-booking-url]');
            const feedback = document.querySelector('[data-bookresa-copy-feedback]');

            if (!button || !input || !feedback) {
                return;
            }

            button.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(input.value);
                    feedback.textContent = @json(__('app.business_ui.url_copied'));
                } catch {
                    input.select();
                    feedback.textContent = @json(__('app.business_ui.copy_fallback'));
                }
            });
        });
    </script>
@endsection
