@extends('layouts.guest')

@section('title', app()->isLocale('ar') ? 'مراجعة العرض التجاري — BookResa' : 'Review commercial offer — BookResa')

@section('content')
    @php($isArabic = app()->isLocale('ar'))
    <div class="space-y-6">
        <div>
            <p class="text-sm font-semibold text-brand-indigo">{{ $isArabic ? 'إعداد مساحة عملك · الخطوة 2 من 2' : 'Workspace setup · Step 2 of 2' }}</p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-3xl">{{ $isArabic ? 'راجع عرض السعر' : 'Review your commercial offer' }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ $isArabic ? 'تم احتساب السعرين من الكتالوج الفعّال على الخادم. سنعيد التحقق منهما عند قبولك.' : 'Both prices were calculated server-side from the effective catalog. We will verify them again when you accept.' }}</p>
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

            <div class="mt-5 rounded-xl bg-slate-50 p-4 dark:bg-slate-900">
                <div class="flex items-end justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $isArabic ? 'تقدير أول فاتورة بعد التجربة' : 'Estimated first invoice after trial' }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $renewalQuote['billing_period'] }}</p>
                    </div>
                    <p class="text-2xl font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $renewalQuote['currency'] }} {{ number_format($renewalQuote['final_total_minor'] / 100, 2) }}</p>
                </div>
            </div>

            <div class="mt-5 divide-y divide-slate-100 dark:divide-slate-800">
                <div class="flex items-center justify-between gap-4 py-3 text-sm">
                    <span class="text-slate-600 dark:text-slate-300">{{ $isArabic ? 'الاشتراك الأساسي للصناعة' : 'Mandatory industry base' }}</span>
                    <strong class="tabular-nums text-slate-950 dark:text-white">{{ $renewalQuote['currency'] }} {{ number_format($renewalQuote['base_price']['amount_minor'] / 100, 2) }}</strong>
                </div>
                @foreach ($renewalQuote['selected_modules'] as $module)
                    <div class="flex items-center justify-between gap-4 py-3 text-sm">
                        <span class="text-slate-600 dark:text-slate-300">{{ data_get($module['name'], app()->getLocale()) ?? data_get($module['name'], 'en') ?? $module['key'] }}</span>
                        <strong class="tabular-nums text-slate-950 dark:text-white">{{ $renewalQuote['currency'] }} {{ number_format($module['amount_minor'] / 100, 2) }}</strong>
                    </div>
                @endforeach
                @if ($renewalQuote['discount_minor'] > 0)
                    <div class="flex items-center justify-between gap-4 py-3 text-sm">
                        <span class="text-emerald-700 dark:text-emerald-300">{{ $isArabic ? 'خصم الكتالوج' : 'Catalog discount' }}</span>
                        <strong class="tabular-nums text-emerald-700 dark:text-emerald-300">−{{ $renewalQuote['currency'] }} {{ number_format($renewalQuote['discount_minor'] / 100, 2) }}</strong>
                    </div>
                @endif
            </div>

            <div class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $isArabic ? 'سعر الانضمام الحالي' : 'Current new-workspace offer' }}</p>
                <p class="mt-1 text-lg font-bold tabular-nums text-slate-950 dark:text-white">{{ $quote['currency'] }} {{ number_format($quote['final_total_minor'] / 100, 2) }} <span class="text-xs font-normal text-slate-500">/ {{ $quote['billing_period'] }}</span></p>
            </div>

            <p class="mt-4 text-xs leading-5 text-slate-500">
                {{ $isArabic ? 'لا يتم تحصيل أي مبلغ أثناء التجربة. الأسعار تقديرية حسب الكتالوج الفعّال وقت المراجعة، وقد تتغير فقط بتغيير منشور ذي تاريخ سريان قبل إصدار الفاتورة. ستراجع الفاتورة النهائية وتبدأ الدفع بنفسك بعد التجربة؛ لا يوجد خصم تلقائي من وسيلة دفع.' : 'Nothing is charged during the trial. These estimates use the catalog effective at review time and may change only through a published price change effective before invoice issuance. You will review the final invoice and initiate payment yourself after the trial; no payment method is charged automatically.' }}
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
            <input type="hidden" name="terms_version" value="{{ $termsVersion }}">
            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-4 text-sm leading-6 dark:border-slate-800">
                <input type="checkbox" name="terms_accepted" value="1" required class="mt-1 rounded border-slate-300 text-brand-indigo focus:ring-brand-indigo">
                <span>{{ $isArabic ? 'أوافق على إنشاء مساحة العمل وبدء التجربة المجانية لمدة 14 يومًا. أقرّ بأن سعر الانضمام الحالي وتقدير أول فاتورة بعد التجربة وفترة الفوترة والاختيارات الظاهرة أعلاه هي التي راجعتها. أعلم أن الفاتورة النهائية ستُصدر وفق الكتالوج المنشور والفعّال وقت استحقاقها، وسأراجعها وأبدأ الدفع بنفسي.' : 'I agree to create this workspace and start the 14-day free trial. I have reviewed the current new-workspace price, estimated first invoice, billing period and selected modules shown above. I understand that the final invoice will use the published catalog effective when it becomes due, and I will review it and initiate payment myself.' }}</span>
            </label>
            <button type="submit" class="w-full rounded-xl bg-brand-navy px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:shadow-md dark:bg-brand-indigo">
                {{ $isArabic ? 'أوافق وأنشئ مساحة العمل' : 'Accept and create workspace' }}
            </button>
        </form>

        <a href="{{ route('onboarding.business.create') }}" class="block text-center text-sm font-semibold text-brand-indigo hover:underline">{{ $isArabic ? 'العودة لتعديل الاختيارات' : 'Back to change selections' }}</a>
    </div>
@endsection
