@extends('layouts.guest')

@section('title', __('app.create_business').' — BookResa')

@section('content')
    @php($isArabic = app()->isLocale('ar'))
    <div class="space-y-6">
        <div>
            <p class="text-sm font-semibold text-brand-indigo">{{ $isArabic ? 'إعداد مساحة عملك · الخطوة 1 من 2' : 'Workspace setup · Step 1 of 2' }}</p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-3xl">{{ __('app.create_business') }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">
                {{ $isArabic ? 'اختر نشاطك ووحدات الإدارة. سنعرض السعر الفعلي من الكتالوج المعتمد قبل إنشاء مساحة العمل.' : 'Choose your industry and modules. We will show the current approved catalog price before creating your workspace.' }}
            </p>
        </div>

        <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" aria-hidden="true">
            <div class="h-full w-1/2 rounded-full bg-brand-indigo"></div>
        </div>

        <div class="rounded-2xl border border-indigo-100 bg-indigo-50/70 p-4 text-sm leading-6 text-indigo-950 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-100">
            <p class="font-bold">{{ $isArabic ? 'تجربة مجانية لمدة 14 يومًا' : '14-day free trial' }}</p>
            <p class="mt-1">{{ $isArabic ? 'لن يتم تحصيل اشتراك الصناعة أو الإضافات قبل نهاية التجربة. يتم إنشاء الفاتورة ثم تبدأ عملية الدفع المستضافة بعد ذلك.' : 'The industry base and selected add-ons are not charged before the trial ends. An invoice is generated first; hosted checkout is started afterwards.' }}</p>
        </div>

        <form method="POST" action="{{ route('onboarding.business.quote') }}" class="space-y-5">
            @csrf

            <div>
                <label for="name" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.business_name') }}</label>
                <input id="name" name="name" value="{{ old('name') }}" required maxlength="120" autofocus
                       class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 shadow-sm focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                       placeholder="{{ __('app.business_name_placeholder') }}">
                @error('name') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="business_type_id" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.business_type') }}</label>
                <select id="business_type_id" name="business_type_id" required
                        class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 shadow-sm dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <option value="">{{ __('app.select_business_type') }}</option>
                    @foreach ($businessTypes as $type)
                        <option value="{{ $type['id'] }}"
                                data-available="{{ $type['base_price_available'] ? '1' : '0' }}"
                                @selected((string) old('business_type_id') === (string) $type['id'])
                                @disabled(!$type['base_price_available'])>
                            {{ data_get($type['name'], app()->getLocale()) ?? data_get($type['name'], 'en') ?? $type['slug'] }}
                            @if ($type['base_price_available'])
                                — {{ $type['base_price_complimentary'] ? ($isArabic ? 'عرض مجاني معتمد' : 'Approved complimentary offer') : $billingCurrency.' '.number_format($type['base_price_amount_minor'] / 100, 2) }}
                            @else
                                — {{ $isArabic ? 'الأسعار غير معتمدة أو غير متاحة حاليًا' : 'Pricing not yet approved or available' }}
                            @endif
                        </option>
                    @endforeach
                </select>
                @error('business_type_id') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                <p class="mt-2 text-xs text-slate-500">
                    {{ $isArabic ? 'الفوترة الحالية: ' : 'Current billing basis: ' }}{{ $billingCurrency }} · {{ $billingPeriod ?? '—' }}
                </p>
            </div>

            <section class="space-y-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ $isArabic ? 'اختر وحدات إضافية' : 'Choose optional modules' }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $isArabic ? 'الوحدات الأساسية مضمّنة تلقائيًا. الوحدات المدفوعة تضيف قيمتها إلى عرض السعر.' : 'Core modules are included automatically. Paid modules are added to the quote.' }}</p>
                </div>

                @foreach ($businessTypes as $type)
                    <div data-module-group="{{ $type['id'] }}" class="hidden rounded-2xl border border-slate-200 p-4 dark:border-slate-800">
                        @if (count($type['modules']) === 0)
                            <p class="text-sm text-slate-500">{{ $isArabic ? 'لا توجد إضافات ذات سعر معتمد لهذه الصناعة حاليًا.' : 'No optional modules with an approved effective price are available for this industry yet.' }}</p>
                        @else
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach ($type['modules'] as $module)
                                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-brand-indigo dark:border-slate-700">
                                        <input type="checkbox" name="module_ids[]" value="{{ $module['id'] }}"
                                               class="mt-1 rounded border-slate-300 text-brand-indigo focus:ring-brand-indigo"
                                               @checked(in_array((string) $module['id'], array_map('strval', old('module_ids', [])), true))>
                                        <span class="min-w-0">
                                            <span class="block text-sm font-semibold text-slate-900 dark:text-white">{{ data_get($module['name'], app()->getLocale()) ?? data_get($module['name'], 'en') ?? $module['key'] }}</span>
                                            <span class="mt-1 block text-xs text-slate-500">
                                                @if ($module['availability'] === 'optional_free')
                                                    {{ $isArabic ? 'مجاني' : 'Free' }}
                                                @else
                                                    {{ $billingCurrency }} {{ number_format($module['amount_minor'] / 100, 2) }} / {{ $billingPeriod }}
                                                @endif
                                            </span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach

                <p id="module-selection-hint" class="text-xs text-slate-500">{{ $isArabic ? 'اختر الصناعة لعرض الوحدات المتاحة.' : 'Select an industry to view its available modules.' }}</p>
                @error('module_ids') <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
                @error('module_ids.*') <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
            </section>

            <details class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-900/60">
                <summary class="cursor-pointer text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.optional_business_details') }}</summary>
                <div class="mt-4 space-y-5">
                    <div>
                        <label for="slug" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.booking_slug') }}</label>
                        <input id="slug" name="slug" value="{{ old('slug') }}" maxlength="120"
                               class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-950"
                               placeholder="{{ __('app.booking_slug_placeholder') }}">
                        <p class="mt-2 text-xs text-slate-500">{{ __('app.booking_slug_help') }}</p>
                        @error('slug') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="timezone" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.timezone') }}</label>
                            <select id="timezone" name="timezone" required class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                                @foreach (['Africa/Cairo','Asia/Riyadh','Asia/Dubai','Europe/London','Europe/Paris','America/New_York','America/Los_Angeles','UTC'] as $timezone)
                                    <option value="{{ $timezone }}" @selected(old('timezone', 'Africa/Cairo') === $timezone)>{{ $timezone }}</option>
                                @endforeach
                            </select>
                            @error('timezone') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="locale" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.workspace_language') }}</label>
                            <select id="locale" name="locale" class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                                <option value="ar" @selected(old('locale', app()->getLocale()) === 'ar')>{{ __('app.arabic') }}</option>
                                <option value="en" @selected(old('locale', app()->getLocale()) === 'en')>{{ __('app.english') }}</option>
                            </select>
                            @error('locale') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="phone" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.phone') }}</label>
                            <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" maxlength="40" autocomplete="tel"
                                   class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                            @error('phone') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.business_email') }}</label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="255" autocomplete="email"
                                   class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                            @error('email') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </details>

            <button id="quote-submit" type="submit" disabled
                    class="w-full rounded-xl bg-brand-navy px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:shadow-md disabled:cursor-not-allowed disabled:opacity-40 dark:bg-brand-indigo">
                {{ $isArabic ? 'مراجعة السعر والمتابعة' : 'Review price and continue' }}
            </button>
        </form>
    </div>

    <script>
        (() => {
            const industry = document.getElementById('business_type_id');
            const button = document.getElementById('quote-submit');
            const groups = Array.from(document.querySelectorAll('[data-module-group]'));
            const hint = document.getElementById('module-selection-hint');
            const sync = () => {
                const selected = industry.value;
                const option = industry.options[industry.selectedIndex];
                const available = Boolean(selected) && option?.dataset.available === '1';
                groups.forEach((group) => {
                    const visible = group.dataset.moduleGroup === selected && available;
                    group.classList.toggle('hidden', !visible);
                    if (!visible) {
                        group.querySelectorAll('input[type="checkbox"]').forEach((input) => { input.checked = false; });
                    }
                });
                button.disabled = !available;
                hint.textContent = !selected
                    ? @json($isArabic ? 'اختر الصناعة لعرض الوحدات المتاحة.' : 'Select an industry to view its available modules.')
                    : (!available
                        ? @json($isArabic ? 'لا يوجد سعر أساسي فعّال ومعتمد لهذه الصناعة حاليًا.' : 'There is no approved effective base price for this industry yet.')
                        : @json($isArabic ? 'راجع الاختيارات ثم اعرض السعر النهائي قبل الموافقة.' : 'Review your selections and see the final price before accepting.'));
            };
            industry.addEventListener('change', sync);
            sync();
        })();
    </script>
@endsection
