@extends('layouts.guest')

@section('title', $isArabic = app()->isLocale('ar') ? 'مراجعة العرض التجاري — BookResa' : 'Review commercial offer — BookResa')

@section('content')
    @php($isArabic = app()->isLocale('ar'))
    <div class="space-y-6">
        <div>
            <p class="text-sm font-semibold text-brand-indigo">{{ $isArabic ? 'إعداد مساحة عملك · الخطوة 2 من 2' : 'Workspace setup · Step 2 of 2' }}</p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-3xl">{{ $isArabic ? 'راجع عرض السعر' : 'Review your commercial offer' }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ $isArabic ? 'تم احتساب العرض من كتالوج الصناعة الحالي على الخادم. سنعيد التحقق منه عند قبولك.' : 'This offer was calculated server-side from the current industry catalog. It will be checked again when you accept.' }}</p>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="rounded-2xl border border-slate-200 p-5 dark:border-slate-800">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $isArabic ? 'المنشأة' : 'Workspace' }}</p>
                    <h2 class="mt-1 text-lg font-bold text-slate-950 dark:text-white">{{ $details['name'] }}</h2>
                    <p class="text-sm text-slate-500">{{ data_get($quote, 'business_type.name.'.app()->getLocale()) ?? data_get($quote, 'business_type.name.en') ?? data_get($quote, 'business_type.slug') }}</p>
                </div>
                <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-bold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">{{ $isArabic ? 'تجربة 14 يومًا' : '14-day trial' }}</span>
            </div>

            <div class="mt-5 divide-y divide-slate-100 dark:divide-slate-800">
                <div class="flex items-center justify-between gap-4 py-3 text-sm">
                    <span class="text-slate-600 dark:text-slate-300">{{ $isArabic ? 'الاشتراك الأساسي للصناعة' : 'Mandatory industry base' }}</span>
                    <strong class="tabular-nums text-slate-950 dark:text-white">{{ $quote['currency'] }} {{ number_format($quote['base_price']['amount_minor'] / 100, 2) }}</strong>
                </div>
                @foreach ($quote['selected_modules'] as $module)
                    <div class="flex items-center justify-between gap-4 py-3 text-sm">
                        <span class="text-slate-600 dark:text-slate-300">{{ data_get($module['name'], app()->getLocale()) ?? data_get($module['name'], 'en') ?? $module['key'] }}</span>
                        <strong class="tabular-nums text-slate-950 dark:text-white">{{ $quote['currency'] }} {{ number_format($module['amount_minor'] / 100, 2) }}</strong>
                    </div>
                @endforeach
                @if ($quote['discount_minor'] > 0)
                    <div class="flex items-center justify-between gap-4 py-3 text-sm">
                        <span class="text-emerald-700 dark:text-emerald-300">{{ $isArabic ? 'خصم الكتالوج' : 'Catalog discount' }}</span>
                        <strong class="tabular-nums text-emerald-700 dark:text-emerald-300">−{{ $quote['currency'] }} {{ number_format($quote['discount_minor'] / 100, 2) }}</strong>
                    </div>
                @endif
            </div>

            <div class="mt-4 rounded-xl bg-slate-50 p-4 dark:bg-slate-900">
                <div class="flex items-end justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $isArabic ? 'إجمالي الدورة بعد التجربة' : 'Recurring total after trial' }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $quote['billing_period'] }}</p>
                    </div>
                    <p class="text-2xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $quote['currency'] }} {{ number_format($quote['final_total_minor'] / 100, 2) }}</p>
                </div>
            </div>

            <p class="mt-4 text-xs leading-5 text-slate-500">
                {{ $isArabic ? 'لن يتم تحصيل هذا المبلغ الآن. تبدأ أول فاتورة بعد انتهاء التجربة، ويتم تفعيل الإضافات المدفوعة بعد تأكيد الدفع من مزود الخدمة فقط.' : 'Nothing is charged now. The first invoice is due after the trial. Paid add-ons are activated only after verified provider payment.' }}
            </p>
        </div>

        <form method="POST" action="{{ route('onboarding.business.store') }}" class="space-y-4">
            @csrf
            @foreach (['name','slug','business_type_id','name_en','name_ar','description_en','description_ar','phone','email','timezone','locale'] as $key)
                @if (array_key_exists($key, $details) && $details[$key] !== null)
                    <input type="hidden" name="{{ $key }}" value="{{ $details[$key] }}">
                @endif
            @endforeach
            @foreach (($details['module_ids'] ?? []) as $moduleId)
                <input type="hidden" name="module_ids[]" value="{{ $moduleId }}">
            @endforeach
            <input type="hidden" name="quote_fingerprint" value="{{ $quoteFingerprint }}">
            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-4 text-sm leading-6 dark:border-slate-800">
                <input type="checkbox" name="terms_accepted" value="1" required class="mt-1 rounded border-slate-300 text-brand-indigo focus:ring-brand-indigo">
                <span>{{ $isArabic ? 'أوافق على إنشاء مساحة العمل وبدء التجربة المجانية لمدة 14 يومًا. أقرّ بأن سعر الصناعة والإضافات وفترة الفوترة الظاهرة أعلاه هي التي قبلتها، وأن أول فاتورة تستحق بعد التجربة وفقًا للكتالوج المعتمد وقت القبول.' : 'I agree to create this workspace and start the 14-day free trial. I accept the industry base, selected add-ons and billing period shown above. The first invoice is due after the trial based on the approved catalog accepted here.' }}</span>
            </label>
            <input type="hidden" name="terms_version" value="{{ $termsVersion }}">
            <p class="text-xs text-slate-500">{{ $isArabic ? 'رقم نسخة الشروط: ' : 'Terms version: ' }}{{ $termsVersion }}</p>
            <button type="submit" class="w-full rounded-xl bg-brand-navy px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:shadow-md dark:bg-brand-indigo">
                {{ $isArabic ? 'أوافق وأنشئ مساحة العمل' : 'Accept and create workspace' }}
            </button>
        </form>

        <a href="{{ route('onboarding.business.create') }}" class="block text-center text-sm font-semibold text-brand-indigo hover:underline">{{ $isArabic ? 'العودة لتعديل الاختيارات' : 'Back to change selections' }}</a>
    </div>
@endsection
