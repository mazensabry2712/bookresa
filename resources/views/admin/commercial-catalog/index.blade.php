@extends('layouts.admin')

@section('title', (app()->isLocale('ar') ? 'كتالوج التسعير التجاري' : 'Commercial Catalog Studio').' — BookResa')
@section('heading', app()->isLocale('ar') ? 'كتالوج التسعير التجاري' : 'Commercial Catalog Studio')

@section('content')
@php
    $isArabic = app()->isLocale('ar');
    $labels = [
        'base' => $isArabic ? 'الاشتراك الأساسي الإلزامي' : 'Mandatory industry base',
        'modules' => $isArabic ? 'سياسة الموديولات' : 'Module availability',
        'rules' => $isArabic ? 'تسعير التكوينات والعروض' : 'Configuration pricing rules',
        'included' => $isArabic ? 'مشمولة في الأساس' : 'Included in base',
        'optional_paid' => $isArabic ? 'إضافة مدفوعة' : 'Optional paid',
        'optional_free' => $isArabic ? 'إضافة مجانية' : 'Optional free',
        'admin_only' => $isArabic ? 'لإدارة المنصة فقط' : 'Admin only',
        'unavailable' => $isArabic ? 'غير متاحة' : 'Unavailable',
        'both' => $isArabic ? 'العملاء الجدد والتجديدات' : 'New workspaces & renewals',
        'new_workspaces' => $isArabic ? 'مساحات جديدة فقط' : 'New workspaces only',
        'renewals' => $isArabic ? 'التجديدات فقط' : 'Renewals only',
        'monthly' => $isArabic ? 'شهري' : 'Monthly',
        '3_months' => $isArabic ? 'كل 3 أشهر' : 'Every 3 months',
        '6_months' => $isArabic ? 'كل 6 أشهر' : 'Every 6 months',
        'yearly' => $isArabic ? 'سنوي' : 'Yearly',
    ];
    $configuredBaseCount = $businessTypes->filter(fn ($type) => $type->prices->contains(fn ($price) => $price->is_active))->count();
    $moduleRuleCount = $businessTypes->sum(fn ($type) => $type->moduleRules->count());
    $groupRuleCount = $businessTypes->sum(fn ($type) => $type->priceRules->where('is_active', true)->count());
@endphp

<div class="space-y-6">
    <section class="relative overflow-hidden rounded-3xl border border-slate-200 bg-gradient-to-br from-slate-950 via-slate-900 to-indigo-950 px-5 py-7 text-white shadow-sm sm:px-7 sm:py-8">
        <div class="pointer-events-none absolute -right-16 -top-24 h-72 w-72 rounded-full bg-indigo-500/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-28 left-1/3 h-64 w-64 rounded-full bg-cyan-400/10 blur-3xl"></div>
        <div class="relative grid gap-6 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
            <div class="max-w-3xl">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-cyan-200">{{ $isArabic ? 'منصة التسعير والتحكم التجاري' : 'Commercial control plane' }}</p>
                <h2 class="mt-3 text-2xl font-bold tracking-tight sm:text-3xl">{{ $isArabic ? 'ابنِ كتالوجًا مختلفًا لكل مجال.' : 'Shape a distinct catalog for every industry.' }}</h2>
                <p class="mt-3 max-w-2xl text-sm leading-7 text-slate-300">
                    {{ $isArabic
                        ? 'تحكم في السعر الأساسي، وما يدخل ضمن الاشتراك، والإضافات، والتسعير المخصص للتكوينات — من مصدر مركزي واحد.'
                        : 'Configure the mandatory base, included capabilities, optional modules and configuration-level pricing from one governed catalog.' }}
                </p>
            </div>
            <div class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-2 text-xs font-semibold text-cyan-100">
                <span class="h-2 w-2 rounded-full bg-cyan-300"></span>
                {{ $isArabic ? 'المرحلة الأولى — كتالوج المجالات' : 'Phase 1 · Industry catalog' }}
            </div>
        </div>
        <div class="relative mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach([
                [$businessTypes->count(), $isArabic ? 'مجال أعمال' : 'Industries'],
                [$configuredBaseCount, $isArabic ? 'مجالات لها سعر أساسي' : 'Base prices configured'],
                [$moduleRuleCount, $isArabic ? 'قاعدة موديول' : 'Module rules'],
                [$groupRuleCount, $isArabic ? 'قاعدة سعر مجموعة' : 'Group price rules'],
            ] as [$value, $label])
                <div class="rounded-2xl border border-white/10 bg-white/[0.06] px-4 py-3 backdrop-blur">
                    <p class="text-2xl font-bold tabular-nums">{{ number_format($value) }}</p>
                    <p class="mt-1 text-xs text-slate-300">{{ $label }}</p>
                </div>
            @endforeach
        </div>
    </section>

    @if($errors->any())
        <section class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-100" role="alert">
            <p class="font-semibold">{{ $isArabic ? 'لم يتم حفظ التغييرات' : 'The catalog change was not saved' }}</p>
            <ul class="mt-2 list-inside list-disc space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="rounded-2xl border border-amber-300/70 bg-amber-50/70 px-4 py-4 text-sm leading-6 text-amber-950 dark:border-amber-900 dark:bg-amber-950/20 dark:text-amber-100">
        <div class="flex items-start gap-3">
            <span class="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-200/70 font-bold dark:bg-amber-900/60">!</span>
            <div>
                <p class="font-semibold">{{ $isArabic ? 'حماية التفعيل والتحصيل' : 'Commercial activation safeguard' }}</p>
                <p class="mt-1">
                    {{ $isArabic
                        ? 'الفاتورة الموحدة أصبحت تدعم الاشتراك الأساسي الإلزامي والإضافات المدفوعة في مسار واحد مختبر داخل الكود. التعديلات في هذه الشاشة تُحفظ كسجلات بتاريخ سريان وليست مسودات؛ وعند حلول تاريخها قد تؤثر في عروض المساحات الجديدة أو التجديدات المطابقة. الفواتير الصادرة ولقطات الأسعار المحفوظة تظل تاريخية. ما زالت موافقات المسودة والنشر والتراجع، واعتماد أسعار الإنتاج، وتطبيق الميجريشنز والتحقق من Kashier مطلوبة قبل الإطلاق.'
                        : 'The source now supports one tested invoice lifecycle for the mandatory industry base and paid add-ons. Changes made here are saved as effective-dated records, not drafts; when effective, they may affect new-workspace quotes or matching future renewals. Issued invoices and captured price snapshots remain historical. Draft approval, published-version rollback, approved production prices, reviewed migrations and Kashier end-to-end verification are still required before launch.' }}
                </p>
            </div>
        </div>
    </section>

    <section class="space-y-5">
        @forelse($businessTypes as $businessType)
            @php
                $industryName = data_get($businessType->name, app()->getLocale()) ?? data_get($businessType->name, 'en') ?? $businessType->slug;
                $activeBasePrice = $businessType->prices->first(fn ($price) => $price->isEffectiveAt());
            @endphp
            <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-950">
                <details @if($loop->first) open @endif>
                    <summary class="flex cursor-pointer list-none flex-col gap-3 px-5 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-6 [&::-webkit-details-marker]:hidden">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 text-sm font-bold text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-200">{{ str_pad((string) $businessType->id, 2, '0', STR_PAD_LEFT) }}</span>
                            <div class="min-w-0">
                                <h3 class="truncate text-lg font-bold">{{ $industryName }}</h3>
                                <p class="mt-0.5 truncate font-mono text-xs text-slate-400">{{ $businessType->slug }}</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $businessType->is_active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-200' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' }}">
                                {{ $businessType->is_active ? ($isArabic ? 'نشط' : 'Active') : ($isArabic ? 'متوقف' : 'Inactive') }}
                            </span>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $businessType->moduleRules->count() }} {{ $isArabic ? 'قاعدة موديول' : 'module rules' }}</span>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $businessType->prices->where('is_active', true)->count() }} {{ $isArabic ? 'سعر أساسي' : 'base price versions' }}</span>
                            <span class="ml-1 text-slate-400" aria-hidden="true">⌄</span>
                        </div>
                    </summary>

                    <div class="space-y-6 border-t border-slate-200 p-4 dark:border-slate-800 sm:p-6">
                        @php
                            $catalogVersions = $businessType->commercialCatalogVersions;
                            $validationState = session('commercial_catalog_validation');
                            $validationForIndustry = is_array($validationState)
                                && (int) ($validationState['business_type_id'] ?? 0) === (int) $businessType->id;
                            $validationReport = $validationForIndustry ? ($validationState['report'] ?? null) : null;
                            $renewalState = session('commercial_catalog_renewal_preview');
                            $renewalForIndustry = is_array($renewalState)
                                && (int) ($renewalState['business_type_id'] ?? 0) === (int) $businessType->id;
                            $renewalForVersion = $renewalForIndustry
                                ? $catalogVersions->firstWhere('id', (int) ($renewalState['version_id'] ?? 0))
                                : null;
                            $renewalPreview = $renewalForVersion ? ($renewalState['preview'] ?? null) : null;
                            $publishedBaseline = $catalogVersions->first(fn ($version) => $version->status->value === 'published');
                            $latestPublishedBaseline = $publishedBaseline;
                        @endphp

                        <section class="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-800">
                            <div class="flex flex-col gap-4 border-b border-slate-200 bg-slate-50/80 p-4 dark:border-slate-800 dark:bg-slate-900/60 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-300">{{ $isArabic ? 'حوكمة النسخ' : 'Catalog version governance' }}</p>
                                        <span class="rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-[10px] font-semibold text-indigo-700 dark:border-indigo-900 dark:bg-indigo-950/50 dark:text-indigo-200">{{ $isArabic ? 'Capture · Validate · Preview' : 'Capture · Validate · Preview' }}</span>
                                    </div>
                                    <h4 class="mt-1 text-base font-bold">{{ $isArabic ? 'نسخ الكتالوج وأثر التجديد' : 'Catalog versions & renewal impact' }}</h4>
                                    <p class="mt-1 max-w-2xl text-xs leading-5 text-slate-500">
                                        {{ $isArabic
                                            ? 'التقط نسخة منفصلة من الأسعار، تحقق من سلامتها، ثم احسب أثرها على دورة التجديد القادمة دون إنشاء فواتير أو تغيير أي اشتراك.'
                                            : 'Capture a detached catalog version, validate it, then calculate its next-cycle renewal impact without issuing invoices or changing subscriptions.' }}
                                    </p>
                                </div>
                                @if($latestPublishedBaseline)
                                    <form method="POST" action="{{ route('admin.commercial-catalog.versions.store', $businessType) }}" class="flex w-full flex-col gap-2 sm:w-auto sm:min-w-72">
                                        @csrf
                                        <input name="change_summary" maxlength="500" placeholder="{{ $isArabic ? 'ملخص التغيير (اختياري)' : 'Change summary (optional)' }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs dark:border-slate-700 dark:bg-slate-950">
                                        <button class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-slate-700 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                            {{ $isArabic ? 'التقاط نسخة Draft' : 'Capture draft version' }}
                                        </button>
                                        <p class="text-[10px] text-slate-500">{{ $isArabic ? 'المصدر المنشور الحالي: الإصدار' : 'Current published source: version' }} v{{ $latestPublishedBaseline->version }}</p>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.commercial-catalog.baseline', $businessType) }}" class="flex w-full flex-col gap-2 sm:w-auto sm:min-w-72">
                                        @csrf
                                        <input name="reason" required minlength="8" maxlength="1000" placeholder="{{ $isArabic ? 'سبب تسجيل خط الأساس الأولي (مطلوب)' : 'Reason for initial live baseline (required)' }}" class="w-full rounded-xl border border-amber-300 bg-white px-3 py-2.5 text-xs dark:border-amber-800 dark:bg-slate-950">
                                        <button class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-xs font-semibold text-amber-900 transition hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100 dark:hover:bg-amber-950/70">
                                            {{ $isArabic ? 'تسجيل Live Baseline أولي' : 'Record initial live baseline' }}
                                        </button>
                                        <p class="text-[10px] leading-5 text-slate-500">{{ $isArabic ? 'يسجل الحالة الحالية فقط؛ لا ينشئ أسعارًا ولا يغيّر أي جدول فوترة.' : 'Attests the current live state only; it creates no prices and writes no billing rows.' }}</p>
                                    </form>
                                @endif
                            </div>

                            <div class="grid gap-4 p-4 sm:p-5 xl:grid-cols-[minmax(0,1fr)_minmax(280px,0.7fr)]">
                                <div class="space-y-3">
                                    @forelse($catalogVersions as $catalogVersion)
                                        @php
                                            $versionStatus = $catalogVersion->status->value;
                                            $statusLabel = match ($versionStatus) {
                                                'draft' => $isArabic ? 'مسودة' : 'Draft',
                                                'validated' => $isArabic ? 'تم التحقق' : 'Validated',
                                                'pending_approval' => $isArabic ? 'بانتظار الموافقة' : 'Pending approval',
                                                'approved' => $isArabic ? 'معتمدة' : 'Approved',
                                                'published' => $isArabic ? 'منشورة' : 'Published',
                                                'superseded' => $isArabic ? 'مستبدلة' : 'Superseded',
                                                'rejected' => $isArabic ? 'مرفوضة' : 'Rejected',
                                                default => $versionStatus,
                                            };
                                            $statusClasses = match ($versionStatus) {
                                                'published' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-200',
                                                'validated', 'approved' => 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-200',
                                                'draft', 'pending_approval' => 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200',
                                                'rejected' => 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-200',
                                                default => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
                                            };
                                            $previewEvidence = data_get($catalogVersion->metadata, 'renewal_impact_preview');
                                            $hasCurrentRenewalPreview = is_array($previewEvidence)
                                                && (bool) ($previewEvidence['source_live_alignment_verified'] ?? false)
                                                && hash_equals((string) $catalogVersion->snapshot_checksum, (string) ($previewEvidence['candidate_checksum'] ?? ''));
                                        @endphp
                                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                                <div class="min-w-0">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <p class="text-sm font-bold">v{{ $catalogVersion->version }}</p>
                                                        <span class="rounded-full px-2.5 py-1 text-[10px] font-semibold {{ $statusClasses }}">{{ $statusLabel }}</span>
                                                        @if($catalogVersion->sourceVersion)
                                                            <span class="text-[10px] text-slate-500">{{ $isArabic ? 'المصدر' : 'Source' }} v{{ $catalogVersion->sourceVersion->version }}</span>
                                                        @endif
                                                    </div>
                                                    <p class="mt-1 text-xs text-slate-500">{{ $catalogVersion->change_summary ?: ($isArabic ? 'بدون ملخص تغيير' : 'No change summary') }}</p>
                                                    <p class="mt-1 break-all font-mono text-[10px] text-slate-400">{{ $catalogVersion->snapshot_checksum }}</p>
                                                    <p class="mt-1 text-[10px] text-slate-400">
                                                        {{ $isArabic ? 'أُنشئت بواسطة' : 'Captured by' }}:
                                                        {{ $catalogVersion->createdBy?->name ?? '—' }}
                                                        · {{ $catalogVersion->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}
                                                    </p>
                                                    @if($catalogVersion->submittedBy)
                                                        <p class="mt-1 text-[10px] text-slate-400">{{ $isArabic ? 'أرسلها للمراجعة' : 'Submitted by' }}: {{ $catalogVersion->submittedBy->name }}</p>
                                                    @endif
                                                    @if($catalogVersion->approvedBy)
                                                        <p class="mt-1 text-[10px] text-slate-400">{{ $isArabic ? 'اعتمدها' : 'Approved by' }}: {{ $catalogVersion->approvedBy->name }}</p>
                                                    @endif
                                                    @if($catalogVersion->publishedBy)
                                                        <p class="mt-1 text-[10px] text-emerald-700 dark:text-emerald-300">{{ $isArabic ? 'نشرها' : 'Published by' }}: {{ $catalogVersion->publishedBy->name }} · {{ $catalogVersion->published_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</p>
                                                        @if($catalogVersion->publicationEvent?->reason)
                                                            <p class="mt-1 text-[10px] text-slate-400">{{ $isArabic ? 'سبب النشر' : 'Publication reason' }}: {{ $catalogVersion->publicationEvent->reason }}</p>
                                                        @endif
                                                    @endif
                                                    @if($versionStatus === 'pending_approval')
                                                        @php
                                                            $reviewEvidence = data_get($catalogVersion->metadata, 'renewal_impact_preview', []);
                                                            $reviewTotals = is_array($reviewEvidence) ? ($reviewEvidence['currency_totals'] ?? []) : [];
                                                            $reviewRefreshRequired = filled(data_get($catalogVersion->metadata, 'review_refresh_required_at'));
                                                        @endphp
                                                        <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-900">
                                                            @if($reviewRefreshRequired)
                                                                <p class="text-[11px] font-semibold text-amber-800 dark:text-amber-200">
                                                                    {{ $isArabic ? 'تغيّر أثر التجديد منذ آخر معاينة. راجع الأرقام المحدثة قبل الاعتماد.' : 'Renewal impact changed since the last preview. Review the refreshed figures before approval.' }}
                                                                </p>
                                                            @else
                                                                <p class="text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                                    {{ $isArabic ? 'ملخص الأثر المالي محل المراجعة' : 'Financial impact currently under review' }}
                                                                </p>
                                                            @endif
                                                            <div class="mt-2 flex flex-wrap gap-2">
                                                                @foreach($reviewTotals as $currency => $total)
                                                                    <span class="rounded-md bg-white px-2 py-1 text-[10px] text-slate-600 dark:bg-slate-950 dark:text-slate-300">
                                                                        {{ $currency }}:
                                                                        {{ number_format(($total['before_total_minor'] ?? 0) / 100, 2) }}
                                                                        →
                                                                        {{ number_format(($total['after_total_minor'] ?? 0) / 100, 2) }}
                                                                        ({{ ($total['delta_minor'] ?? 0) > 0 ? '+' : '' }}{{ number_format(($total['delta_minor'] ?? 0) / 100, 2) }})
                                                                    </span>
                                                                @endforeach
                                                            </div>
                                                            <p class="mt-2 text-[10px] text-slate-400">
                                                                {{ $isArabic ? 'المعاينة' : 'Previewed' }}:
                                                                {{ isset($reviewEvidence['generated_at']) ? \Carbon\CarbonImmutable::parse($reviewEvidence['generated_at'])->timezone(config('app.timezone'))->format('Y-m-d H:i') : '—' }}
                                                            </p>
                                                        </div>
                                                    @endif
                                                </div>
                                                <div class="flex shrink-0 flex-wrap gap-2">
                                                    @if($versionStatus === 'draft')
                                                        <form method="POST" action="{{ route('admin.commercial-catalog.versions.validate', [$businessType, $catalogVersion]) }}">
                                                            @csrf
                                                            <button class="rounded-lg border border-indigo-200 px-3 py-2 text-[11px] font-semibold text-indigo-700 transition hover:bg-indigo-50 dark:border-indigo-900 dark:text-indigo-200 dark:hover:bg-indigo-950/50">
                                                                {{ $isArabic ? 'تحقق من النسخة' : 'Validate draft' }}
                                                            </button>
                                                        </form>
                                                    @elseif($versionStatus === 'validated' && $catalogVersion->source_version_id !== null)
                                                        @if($hasCurrentRenewalPreview)
                                                            <form method="POST" action="{{ route('admin.commercial-catalog.versions.submit', [$businessType, $catalogVersion]) }}">
                                                                @csrf
                                                                <button class="rounded-lg bg-indigo-700 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-indigo-600 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                                                    {{ $isArabic ? 'إرسال لمراجع مستقل' : 'Submit for approval' }}
                                                                </button>
                                                            </form>
                                                        @else
                                                            <form method="POST" action="{{ route('admin.commercial-catalog.versions.renewal-preview', [$businessType, $catalogVersion]) }}">
                                                                @csrf
                                                                <button class="rounded-lg bg-indigo-700 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-indigo-600 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                                                    {{ $isArabic ? 'احسب أثر التجديد' : 'Run renewal preview' }}
                                                                </button>
                                                            </form>
                                                        @endif
                                                    @elseif($versionStatus === 'validated')
                                                        <span class="rounded-lg bg-amber-50 px-3 py-2 text-[10px] font-medium text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                                            {{ $isArabic ? 'تحتاج نسخة Published مصدرًا' : 'Published source required' }}
                                                        </span>
                                                    @elseif($versionStatus === 'pending_approval')
                                                        @if((int) $catalogVersion->submitted_by_user_id === (int) auth()->id())
                                                            <span class="rounded-lg bg-amber-50 px-3 py-2 text-[10px] font-medium text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                                                {{ $isArabic ? 'بانتظار مراجع مستقل' : 'Awaiting independent reviewer' }}
                                                            </span>
                                                        @else
                                                            <form method="POST" action="{{ route('admin.commercial-catalog.versions.approve', [$businessType, $catalogVersion]) }}">
                                                                @csrf
                                                                <button class="rounded-lg bg-emerald-700 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-emerald-600 dark:bg-emerald-600">
                                                                    {{ $isArabic ? 'اعتماد' : 'Approve' }}
                                                                </button>
                                                            </form>
                                                            <details class="rounded-lg border border-rose-200 px-3 py-2 dark:border-rose-900">
                                                                <summary class="cursor-pointer text-[11px] font-semibold text-rose-700 dark:text-rose-200">{{ $isArabic ? 'رفض' : 'Reject' }}</summary>
                                                                <form method="POST" action="{{ route('admin.commercial-catalog.versions.reject', [$businessType, $catalogVersion]) }}" class="mt-2 flex min-w-48 flex-col gap-2">
                                                                    @csrf
                                                                    <input name="reason" required minlength="8" maxlength="1000" placeholder="{{ $isArabic ? 'سبب الرفض مطلوب' : 'Required rejection reason' }}" class="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-[11px] dark:border-slate-700 dark:bg-slate-950">
                                                                    <button class="rounded-lg bg-rose-700 px-3 py-2 text-[11px] font-semibold text-white">{{ $isArabic ? 'تأكيد الرفض' : 'Confirm rejection' }}</button>
                                                                </form>
                                                            </details>
                                                        @endif
                                                    @elseif($versionStatus === 'approved')
                                                        <span class="rounded-lg bg-indigo-50 px-3 py-2 text-[10px] font-medium text-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-200">
                                                            {{ $isArabic ? 'معتمدة — لم تُنشر بعد' : 'Approved · not published' }}
                                                        </span>
                                                        @if((int) $catalogVersion->created_by_user_id === (int) auth()->id() || (int) $catalogVersion->submitted_by_user_id === (int) auth()->id())
                                                            <span class="rounded-lg bg-amber-50 px-3 py-2 text-[10px] font-medium text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                                                {{ $isArabic ? 'بانتظار ناشر مستقل' : 'Awaiting independent publisher' }}
                                                            </span>
                                                        @else
                                                            <details class="rounded-lg border border-emerald-200 bg-emerald-50/50 px-3 py-2 dark:border-emerald-900 dark:bg-emerald-950/20">
                                                                <summary class="cursor-pointer text-[11px] font-semibold text-emerald-800 dark:text-emerald-200">{{ $isArabic ? 'نشر الإصدار المعتمد' : 'Publish approved version' }}</summary>
                                                                <form method="POST" action="{{ route('admin.commercial-catalog.versions.publish', [$businessType, $catalogVersion]) }}" class="mt-2 flex min-w-56 flex-col gap-2">
                                                                    @csrf
                                                                    <p class="text-[10px] leading-5 text-slate-500">{{ $isArabic ? 'سيتم فحص المصدر والأثر مرة أخيرة، ثم تحديث جداول الصناعة في Transaction واحدة.' : 'The source and financial impact are checked again before all industry tables are projected in one transaction.' }}</p>
                                                                    <input name="reason" required minlength="8" maxlength="1000" placeholder="{{ $isArabic ? 'سبب النشر (مطلوب)' : 'Publication reason (required)' }}" class="rounded-lg border border-emerald-200 bg-white px-2.5 py-2 text-[11px] dark:border-emerald-900 dark:bg-slate-950">
                                                                    <button class="rounded-lg bg-emerald-700 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-emerald-600">{{ $isArabic ? 'تأكيد النشر الذري' : 'Confirm atomic publish' }}</button>
                                                                </form>
                                                            </details>
                                                        @endif
                                                    @elseif($versionStatus === 'published')
                                                        <span class="rounded-lg bg-emerald-50 px-3 py-2 text-[10px] font-medium text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                                                            {{ $isArabic ? 'الإصدار المنشور الحالي' : 'Published live version' }}
                                                        </span>
                                                    @elseif($versionStatus === 'superseded')
                                                        <span class="rounded-lg bg-slate-100 px-3 py-2 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                            {{ $isArabic ? 'إصدار تاريخي — مستبدل' : 'Historical · superseded' }}
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>
                                            @if($versionStatus === 'draft')
                                                @php
                                                    $replaceableBasePrices = collect($catalogVersion->snapshot['base_prices'] ?? [])
                                                        ->filter(fn ($price) => is_array($price) && (bool) ($price['is_active'] ?? false) && blank($price['ends_at'] ?? null) && (filled($price['draft_key'] ?? null) || (int) ($price['id'] ?? 0) > 0))
                                                        ->values();
                                                @endphp
                                                @if($replaceableBasePrices->isNotEmpty())
                                                    <details class="mt-3 rounded-lg border border-dashed border-indigo-200 bg-indigo-50/40 p-3 dark:border-indigo-900 dark:bg-indigo-950/20">
                                                        <summary class="cursor-pointer text-xs font-semibold text-indigo-700 dark:text-indigo-200">
                                                            {{ $isArabic ? 'تعديل سعر الأساس داخل الـ Draft' : 'Change base price in this draft' }}
                                                        </summary>
                                                        <form method="POST" action="{{ route('admin.commercial-catalog.versions.base-prices.store', [$businessType, $catalogVersion]) }}" class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                                            @csrf
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'السعر الذي سيتم استبداله' : 'Price row to replace' }}</span>
                                                                <select name="source_price_key" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                                    @foreach($replaceableBasePrices as $basePrice)
                                                                        <option value="{{ filled($basePrice['draft_key'] ?? null) ? 'draft:'.$basePrice['draft_key'] : 'id:'.$basePrice['id'] }}">
                                                                            {{ $basePrice['currency'] }} · {{ $labels[$basePrice['billing_period']] ?? $basePrice['billing_period'] }} · {{ number_format(((int) $basePrice['amount_minor']) / 100, 2) }}
                                                                        </option>
                                                                    @endforeach
                                                                </select>
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'السعر الجديد' : 'New amount' }}</span>
                                                                <input name="amount" required inputmode="decimal" placeholder="650.00" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'يبدأ في' : 'Effective from' }}</span>
                                                                <input type="datetime-local" name="starts_at" required value="{{ now()->format('Y-m-d\\TH:i') }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'سبب التغيير' : 'Change reason' }}</span>
                                                                <input name="reason" maxlength="500" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <div class="sm:col-span-2 xl:col-span-4">
                                                                <button class="rounded-lg bg-indigo-700 px-4 py-2 text-[11px] font-semibold text-white transition hover:bg-indigo-600 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                                                    {{ $isArabic ? 'حفظ التغيير داخل Draft فقط' : 'Save change to draft only' }}
                                                                </button>
                                                                <p class="mt-2 text-[10px] leading-5 text-slate-500">
                                                                    {{ $isArabic ? 'لن تتغير أسعار الفوترة الحية. التعديل سيُبطل التحقق السابق ويتطلب Validate جديد.' : 'Live billing prices are untouched. This edit clears the previous validation and requires a fresh validation pass.' }}
                                                                </p>
                                                            </div>
                                                        </form>
                                                    </details>
                                                @endif
                                                <details class="mt-3 rounded-lg border border-dashed border-cyan-200 bg-cyan-50/40 p-3 dark:border-cyan-900 dark:bg-cyan-950/20">
                                                    <summary class="cursor-pointer text-xs font-semibold text-cyan-800 dark:text-cyan-200">
                                                        {{ $isArabic ? 'إضافة قاعدة سعر داخل الـ Draft' : 'Add a group-price rule to this draft' }}
                                                    </summary>
                                                    <p class="mt-2 text-[10px] leading-5 text-slate-500">
                                                        {{ $isArabic ? 'القاعدة تُحفظ داخل النسخة فقط. لن يتغير أي سعر حي أو قاعدة فوترة قبل مسار نشر مستقل.' : 'The rule is stored in this version only. No live price or billing rule changes before a separate publication workflow.' }}
                                                    </p>
                                                    @php
                                                        $draftPriceRules = collect($catalogVersion->snapshot['price_rules'] ?? [])
                                                            ->filter(fn ($rule) => is_array($rule))
                                                            ->values();
                                                    @endphp
                                                    @if($draftPriceRules->isNotEmpty())
                                                        <div class="mt-3 space-y-2">
                                                            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $isArabic ? 'قواعد الأسعار الموجودة في هذه النسخة' : 'Pricing rules in this draft' }}</p>
                                                            @foreach($draftPriceRules as $draftPriceRule)
                                                                @php
                                                                    $draftRuleSourceKey = filled($draftPriceRule['id'] ?? null)
                                                                        ? 'id:'.(int) $draftPriceRule['id']
                                                                        : (filled($draftPriceRule['draft_key'] ?? null) ? 'draft:'.(string) $draftPriceRule['draft_key'] : null);
                                                                    $draftRuleIsActive = (bool) ($draftPriceRule['is_active'] ?? false);
                                                                    $draftRuleIsPercentage = ($draftPriceRule['rule_type'] ?? '') === 'percentage_discount';
                                                                @endphp
                                                                <div class="space-y-2 rounded-lg border border-slate-200 bg-white/80 px-3 py-2 dark:border-slate-800 dark:bg-slate-950/70">
                                                                    <div class="min-w-0">
                                                                        <p class="truncate text-[11px] font-semibold">{{ $draftPriceRule['name'] ?? ($isArabic ? 'قاعدة بدون اسم' : 'Unnamed rule') }}</p>
                                                                        <p class="mt-0.5 text-[10px] text-slate-500">
                                                                            {{ ($draftPriceRule['configuration_key'] ?? '*') === '*' ? ($isArabic ? 'كل التكوينات' : 'Industry default') : implode(' + ', (array) ($draftPriceRule['module_keys'] ?? [])) }}
                                                                            · {{ $draftPriceRule['currency'] ?? '' }}
                                                                            · {{ $labels[$draftPriceRule['billing_period'] ?? ''] ?? ($draftPriceRule['billing_period'] ?? '') }}
                                                                            · {{ $labels[$draftPriceRule['application_scope'] ?? ''] ?? ($draftPriceRule['application_scope'] ?? '') }}
                                                                        </p>
                                                                    </div>
                                                                    <div class="flex shrink-0 items-center gap-2">
                                                                        <span class="text-[11px] font-bold tabular-nums">
                                                                            @if($draftRuleIsPercentage)
                                                                                {{ number_format(((int) ($draftPriceRule['percentage_basis_points'] ?? 0)) / 100, 2) }}%
                                                                            @else
                                                                                {{ number_format(((int) ($draftPriceRule['value_minor'] ?? 0)) / 100, 2) }} {{ $draftPriceRule['currency'] ?? '' }}
                                                                            @endif
                                                                        </span>
                                                                        <span class="rounded-full px-2 py-1 text-[9px] font-semibold {{ $draftRuleIsActive ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300' }}">
                                                                            {{ $draftRuleIsActive ? ($isArabic ? 'نشطة' : 'Active') : ($isArabic ? 'متوقفة' : 'Inactive') }}
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                                @if($draftRuleSourceKey !== null && $draftRuleIsActive)
                                                                    <details class="rounded-lg border border-dashed border-slate-200 px-3 py-2 dark:border-slate-700">
                                                                        <summary class="cursor-pointer text-[10px] font-semibold text-slate-600 dark:text-slate-300">
                                                                            {{ $isArabic ? 'تعديل السريان أو إيقاف القاعدة' : 'Revise or deactivate this rule' }}
                                                                        </summary>
                                                                        <div class="mt-3 grid gap-3 lg:grid-cols-2">
                                                                            <form method="POST" action="{{ route('admin.commercial-catalog.versions.price-rules.replace', [$businessType, $catalogVersion]) }}" class="space-y-2 rounded-lg bg-slate-50 p-3 dark:bg-slate-900">
                                                                                @csrf
                                                                                <input type="hidden" name="source_rule_key" value="{{ $draftRuleSourceKey }}">
                                                                                <p class="text-[10px] font-semibold">{{ $isArabic ? 'استبدال بسريان جديد' : 'Schedule a replacement' }}</p>
                                                                                <label class="block text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $draftRuleIsPercentage ? ($isArabic ? 'نسبة الخصم الجديدة %' : 'New discount %') : ($isArabic ? 'القيمة الجديدة' : 'New amount') }}</span>
                                                                                    @if($draftRuleIsPercentage)
                                                                                        <input name="percentage" required inputmode="decimal" placeholder="15.00" value="{{ number_format(((int) ($draftPriceRule['percentage_basis_points'] ?? 0)) / 100, 2, '.', '') }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                                                    @else
                                                                                        <input name="amount" required inputmode="decimal" placeholder="450.00" value="{{ number_format(((int) ($draftPriceRule['value_minor'] ?? 0)) / 100, 2, '.', '') }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                                                    @endif
                                                                                </label>
                                                                                <label class="block text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'يبدأ الاستبدال في' : 'Replacement effective from' }}</span>
                                                                                    <input type="datetime-local" name="starts_at" required value="{{ now()->addMinute()->format('Y-m-d\\TH:i') }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                                                </label>
                                                                                <label class="block text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'سبب التغيير' : 'Reason' }}</span>
                                                                                    <input name="reason" maxlength="1000" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                                                </label>
                                                                                <button class="w-full rounded-lg bg-cyan-800 px-3 py-2 text-[10px] font-semibold text-white transition hover:bg-cyan-700 dark:bg-cyan-700 dark:hover:bg-cyan-600">
                                                                                    {{ $isArabic ? 'إضافة الاستبدال إلى Draft' : 'Add replacement to draft' }}
                                                                                </button>
                                                                            </form>
                                                                            <form method="POST" action="{{ route('admin.commercial-catalog.versions.price-rules.deactivate', [$businessType, $catalogVersion]) }}" class="flex flex-col gap-2 rounded-lg border border-rose-100 bg-rose-50/60 p-3 dark:border-rose-950 dark:bg-rose-950/20">
                                                                                @csrf
                                                                                <input type="hidden" name="source_rule_key" value="{{ $draftRuleSourceKey }}">
                                                                                <p class="text-[10px] font-semibold text-rose-800 dark:text-rose-200">{{ $isArabic ? 'إيقاف القاعدة داخل المسودة' : 'Deactivate in this draft' }}</p>
                                                                                <label class="block text-[10px] font-medium text-slate-700 dark:text-slate-300">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'سبب الإيقاف (مطلوب)' : 'Deactivation reason (required)' }}</span>
                                                                                    <input name="reason" required minlength="5" maxlength="1000" class="w-full rounded-lg border border-rose-200 bg-white px-2.5 py-2 text-xs dark:border-rose-900 dark:bg-slate-950">
                                                                                </label>
                                                                                <div class="mt-auto">
                                                                                    <button class="w-full rounded-lg border border-rose-300 px-3 py-2 text-[10px] font-semibold text-rose-800 transition hover:bg-rose-100 dark:border-rose-800 dark:text-rose-200 dark:hover:bg-rose-950/60">
                                                                                        {{ $isArabic ? 'تعطيل القاعدة في Draft' : 'Deactivate rule in draft' }}
                                                                                    </button>
                                                                                </div>
                                                                            </form>
                                                                        </div>
                                                                    </details>
                                                                @endif
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    <form method="POST" action="{{ route('admin.commercial-catalog.versions.price-rules.store', [$businessType, $catalogVersion]) }}" class="mt-3 space-y-3">
                                                        @csrf
                                                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                                            <label class="text-[11px] font-medium sm:col-span-2">
                                                                <span class="mb-1 block">{{ $isArabic ? 'اسم العرض' : 'Rule name' }}</span>
                                                                <input name="name" required maxlength="160" value="{{ old('name', $isArabic ? 'عرض خاص للمجموعة' : 'Configuration offer') }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'نوع القاعدة' : 'Rule type' }}</span>
                                                                <select name="rule_type" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                                    <option value="fixed_final_price">{{ $isArabic ? 'سعر نهائي ثابت' : 'Fixed final price' }}</option>
                                                                    <option value="fixed_discount">{{ $isArabic ? 'خصم ثابت' : 'Fixed discount' }}</option>
                                                                    <option value="percentage_discount">{{ $isArabic ? 'خصم بنسبة مئوية' : 'Percentage discount' }}</option>
                                                                </select>
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'السعر / الخصم الثابت' : 'Fixed amount' }}</span>
                                                                <input name="amount" inputmode="decimal" placeholder="450.00" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'نسبة الخصم %' : 'Discount percentage %' }}</span>
                                                                <input name="percentage" inputmode="decimal" placeholder="10.00" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'العملة' : 'Currency' }}</span>
                                                                <input name="currency" required maxlength="3" value="EGP" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs uppercase dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'دورة الفوترة' : 'Billing period' }}</span>
                                                                <select name="billing_period" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                                    @foreach($billingPeriods as $period)
                                                                        <option value="{{ $period->value }}">{{ $labels[$period->value] ?? $period->value }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'نطاق التطبيق' : 'Applies to' }}</span>
                                                                <select name="application_scope" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                                    <option value="both">{{ $labels['both'] }}</option>
                                                                    <option value="new_workspaces">{{ $labels['new_workspaces'] }}</option>
                                                                    <option value="renewals">{{ $labels['renewals'] }}</option>
                                                                </select>
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'الأولوية' : 'Priority' }}</span>
                                                                <input type="number" name="priority" min="0" max="65535" required value="100" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <label class="text-[11px] font-medium">
                                                                <span class="mb-1 block">{{ $isArabic ? 'يبدأ في' : 'Effective from' }}</span>
                                                                <input type="datetime-local" name="starts_at" required value="{{ now()->format('Y-m-d\\TH:i') }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                            <label class="text-[11px] font-medium sm:col-span-2">
                                                                <span class="mb-1 block">{{ $isArabic ? 'سبب أو مرجع الموافقة' : 'Reason / approval reference' }}</span>
                                                                <input name="reason" maxlength="1000" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            </label>
                                                        </div>

                                                        <div class="rounded-lg border border-slate-200 bg-white/80 p-3 dark:border-slate-800 dark:bg-slate-950/70">
                                                            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                                                <p class="text-[11px] font-semibold">{{ $isArabic ? 'تكوين الموديولات المدفوعة' : 'Optional paid module configuration' }}</p>
                                                                <p class="text-[10px] text-slate-500">{{ $isArabic ? 'اترك كل المربعات فارغة لقاعدة المجال الافتراضية.' : 'Leave all boxes clear for an industry-wide default rule.' }}</p>
                                                            </div>
                                                            <div class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                                                @php
                                                                    $draftModuleRules = collect($catalogVersion->snapshot['module_rules'] ?? []);
                                                                    $draftDefaultModules = (array) data_get($catalogVersion->snapshot, 'business_type.default_modules', []);
                                                                @endphp
                                                                @foreach(($catalogVersion->snapshot['modules'] ?? []) as $moduleEntry)
                                                                    @php
                                                                        $moduleSnapshot = is_array($moduleEntry) ? (array) ($moduleEntry['module'] ?? []) : [];
                                                                        $moduleKey = trim((string) ($moduleSnapshot['key'] ?? ''));
                                                                        $explicitDraftRule = $draftModuleRules->first(
                                                                            fn ($entry) => (string) data_get($entry, 'module.key') === $moduleKey,
                                                                        );
                                                                        $draftAvailability = $explicitDraftRule !== null
                                                                            ? (string) data_get($explicitDraftRule, 'rule.availability', '')
                                                                            : match ((string) ($moduleSnapshot['pricing_mode'] ?? 'included_only')) {
                                                                                'paid' => 'optional_paid',
                                                                                'free' => 'optional_free',
                                                                                'admin_only' => 'admin_only',
                                                                                default => 'unavailable',
                                                                            };
                                                                    @endphp
                                                                    @if($moduleKey !== '' && (bool) ($moduleSnapshot['is_active'] ?? false) && !(bool) ($moduleSnapshot['is_core'] ?? false) && !in_array($moduleKey, $draftDefaultModules, true) && $draftAvailability === 'optional_paid')
                                                                        <label class="flex min-w-0 items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-[11px] dark:bg-slate-900">
                                                                            <input type="checkbox" name="module_keys[]" value="{{ $moduleKey }}" class="h-4 w-4 rounded border-slate-300">
                                                                            <span class="truncate">{{ data_get($moduleSnapshot, 'name.'.app()->getLocale()) ?? data_get($moduleSnapshot, 'name.en') ?? $moduleKey }}</span>
                                                                        </label>
                                                                    @endif
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                        <button class="rounded-lg bg-cyan-800 px-4 py-2 text-[11px] font-semibold text-white transition hover:bg-cyan-700 dark:bg-cyan-700 dark:hover:bg-cyan-600">
                                                            {{ $isArabic ? 'إضافة القاعدة إلى Draft' : 'Add rule to draft' }}
                                                        </button>
                                                        <p class="text-[10px] leading-5 text-slate-500">
                                                            {{ $isArabic ? 'بعد الحفظ يلزم Validate جديد ثم Renewal Preview جديد؛ القواعد الحية لن تتغير.' : 'After saving, run validation and a fresh renewal preview. Live pricing rules remain unchanged.' }}
                                                        </p>
                                                    </form>
                                                </details>
                                                <details class="mt-3 rounded-lg border border-dashed border-violet-200 bg-violet-50/40 p-3 dark:border-violet-900 dark:bg-violet-950/20">
                                                    <summary class="cursor-pointer text-xs font-semibold text-violet-800 dark:text-violet-200">
                                                        {{ $isArabic ? 'تعديل إتاحة الموديولات داخل الـ Draft' : 'Change module availability in this draft' }}
                                                    </summary>
                                                    <p class="mt-2 text-[10px] leading-5 text-slate-500">
                                                        {{ $isArabic ? 'هذه التغييرات تخص النسخة المحددة فقط. الموديولات الأساسية تظل إلزامية، ولا تتغير قواعد الإتاحة الحية قبل النشر.' : 'Changes apply to this version only. Essential modules stay mandatory, and live availability rules remain untouched before publication.' }}
                                                    </p>
                                                    @php
                                                        $draftAvailabilityRows = collect($catalogVersion->snapshot['module_rules'] ?? []);
                                                        $draftEssentialModuleKeys = (array) data_get($catalogVersion->snapshot, 'business_type.default_modules', []);
                                                    @endphp
                                                    <div class="mt-3 space-y-2">
                                                        @foreach(($catalogVersion->snapshot['modules'] ?? []) as $draftModuleEntry)
                                                            @php
                                                                $draftModuleSnapshot = is_array($draftModuleEntry) ? (array) ($draftModuleEntry['module'] ?? []) : [];
                                                                $draftModuleId = (int) ($draftModuleSnapshot['id'] ?? 0);
                                                                $draftModuleKey = trim((string) ($draftModuleSnapshot['key'] ?? ''));
                                                                $draftAvailabilityEntry = $draftAvailabilityRows->first(
                                                                    fn ($entry) => (int) data_get($entry, 'module.id') === $draftModuleId,
                                                                );
                                                                $draftModuleRule = (array) data_get($draftAvailabilityEntry, 'rule', []);
                                                                $draftModuleIsEssential = (bool) ($draftModuleSnapshot['is_core'] ?? false)
                                                                    || in_array($draftModuleKey, $draftEssentialModuleKeys, true);
                                                                $draftModuleAvailability = $draftModuleIsEssential
                                                                    ? 'included'
                                                                    : ($draftAvailabilityEntry !== null
                                                                        ? (string) ($draftModuleRule['availability'] ?? 'unavailable')
                                                                        : match ((string) ($draftModuleSnapshot['pricing_mode'] ?? 'included_only')) {
                                                                            'paid' => 'optional_paid',
                                                                            'free' => 'optional_free',
                                                                            'admin_only' => 'admin_only',
                                                                            default => 'unavailable',
                                                                        });
                                                            @endphp
                                                            @if($draftModuleId > 0 && $draftModuleKey !== '' && (bool) ($draftModuleSnapshot['is_active'] ?? false))
                                                                <div class="rounded-lg border border-slate-200 bg-white/80 p-3 dark:border-slate-800 dark:bg-slate-950/70">
                                                                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                                                        <div class="min-w-0">
                                                                            <p class="truncate text-xs font-semibold">{{ data_get($draftModuleSnapshot, 'name.'.app()->getLocale()) ?? data_get($draftModuleSnapshot, 'name.en') ?? $draftModuleKey }}</p>
                                                                            <p class="mt-0.5 font-mono text-[10px] text-slate-400">{{ $draftModuleKey }}</p>
                                                                        </div>
                                                                        @if($draftModuleIsEssential)
                                                                            <span class="shrink-0 rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-200">
                                                                                {{ $isArabic ? 'أساسي · Included' : 'Essential · Included' }}
                                                                            </span>
                                                                        @else
                                                                            <form method="POST" action="{{ route('admin.commercial-catalog.versions.modules.rule', [$businessType, $catalogVersion, $draftModuleId]) }}" class="grid w-full gap-2 sm:w-auto sm:min-w-[min(100%,28rem)] sm:grid-cols-2">
                                                                                @csrf
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'الإتاحة في هذا المجال' : 'Industry availability' }}</span>
                                                                                    <select name="availability" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                        @foreach($availabilityOptions as $option)
                                                                                            <option value="{{ $option->value }}" @selected($draftModuleAvailability === $option->value)>{{ $labels[$option->value] ?? $option->value }}</option>
                                                                                        @endforeach
                                                                                    </select>
                                                                                </label>
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'ترتيب العرض' : 'Display order' }}</span>
                                                                                    <input type="number" name="display_order" min="0" max="65535" value="{{ (int) ($draftModuleRule['display_order'] ?? 0) }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                </label>
                                                                                <label class="flex items-center gap-2 rounded-lg bg-slate-50 px-2.5 py-2 text-[10px] dark:bg-slate-900">
                                                                                    <input type="checkbox" name="trial_access_enabled" value="1" @checked((bool) ($draftModuleRule['trial_access_enabled'] ?? false)) class="h-4 w-4 rounded border-slate-300">
                                                                                    <span>{{ $isArabic ? 'السماح أثناء التجربة (للموديولات المدفوعة فقط)' : 'Allow during trial (optional paid only)' }}</span>
                                                                                </label>
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'سبب التغيير' : 'Change reason' }}</span>
                                                                                    <input name="reason" maxlength="500" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                </label>
                                                                                <div class="sm:col-span-2">
                                                                                    <button class="rounded-lg bg-violet-700 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-violet-600 dark:bg-violet-600 dark:hover:bg-violet-500">
                                                                                        {{ $isArabic ? 'حفظ داخل المسودة فقط' : 'Save to draft only' }}
                                                                                    </button>
                                                                                </div>
                                                                            </form>
                                                                        @endif
                                                                    </div>
                                                                    @if(!$draftModuleIsEssential && $draftModuleAvailability === 'optional_paid')
                                                                        @php
                                                                            $draftModulePrices = collect($catalogVersion->snapshot['module_prices'] ?? [])
                                                                                ->filter(fn ($entry) => is_array($entry) && (int) data_get($entry, 'module.id') === $draftModuleId && is_array($entry['price'] ?? null) && (bool) data_get($entry, 'price.is_active'))
                                                                                ->values();
                                                                        @endphp
                                                                        <div class="mt-3 rounded-lg border border-dashed border-amber-200 bg-amber-50/40 p-3 dark:border-amber-900 dark:bg-amber-950/20">
                                                                            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                                                                <p class="text-[11px] font-semibold">{{ $isArabic ? 'أسعار الإضافة داخل المسودة' : 'Industry prices in this draft' }}</p>
                                                                                <span class="text-[10px] text-slate-500">{{ $draftModulePrices->count() }} {{ $isArabic ? 'سعر نشط' : 'active price rows' }}</span>
                                                                            </div>
                                                                            @if($draftModulePrices->isNotEmpty())
                                                                                <div class="mt-2 space-y-2">
                                                                                    @foreach($draftModulePrices as $draftModulePriceEntry)
                                                                                        @php
                                                                                            $draftModulePrice = (array) ($draftModulePriceEntry['price'] ?? []);
                                                                                            $draftModulePriceKey = filled($draftModulePrice['draft_key'] ?? null)
                                                                                                ? 'draft:'.$draftModulePrice['draft_key']
                                                                                                : 'id:'.($draftModulePrice['id'] ?? 0);
                                                                                        @endphp
                                                                                        <details class="rounded-lg border border-slate-200 bg-white/80 p-2 dark:border-slate-800 dark:bg-slate-950/70">
                                                                                            <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2 text-[10px]">
                                                                                                <span class="font-semibold">{{ $draftModulePrice['currency'] ?? '' }} {{ number_format(((int) ($draftModulePrice['amount_minor'] ?? 0)) / 100, 2) }} · {{ $labels[$draftModulePrice['billing_period'] ?? ''] ?? ($draftModulePrice['billing_period'] ?? '') }} · {{ $labels[$draftModulePrice['application_scope'] ?? ''] ?? ($draftModulePrice['application_scope'] ?? '') }}</span>
                                                                                                <span class="text-slate-500">{{ $isArabic ? 'استبدال بسعر جديد' : 'Replace effective price' }}</span>
                                                                                            </summary>
                                                                                            <form method="POST" action="{{ route('admin.commercial-catalog.versions.modules.prices.replace', [$businessType, $catalogVersion, $draftModuleId]) }}" class="mt-2 grid gap-2 sm:grid-cols-3">
                                                                                                @csrf
                                                                                                <input type="hidden" name="source_price_key" value="{{ $draftModulePriceKey }}">
                                                                                                <label class="text-[10px] font-medium">
                                                                                                    <span class="mb-1 block">{{ $isArabic ? 'السعر الجديد' : 'Replacement amount' }}</span>
                                                                                                    <input name="amount" required inputmode="decimal" placeholder="85.00" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                                </label>
                                                                                                <label class="text-[10px] font-medium">
                                                                                                    <span class="mb-1 block">{{ $isArabic ? 'يسري من' : 'Effective from' }}</span>
                                                                                                    <input type="datetime-local" name="starts_at" required value="{{ now()->format('Y-m-d\\TH:i') }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                                </label>
                                                                                                <label class="text-[10px] font-medium">
                                                                                                    <span class="mb-1 block">{{ $isArabic ? 'سبب التعديل' : 'Change reason' }}</span>
                                                                                                    <input name="reason" maxlength="500" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                                </label>
                                                                                                <div class="sm:col-span-3">
                                                                                                    <button class="rounded-lg border border-amber-300 px-3 py-2 text-[10px] font-semibold text-amber-900 dark:border-amber-900 dark:text-amber-200">{{ $isArabic ? 'استبدال داخل Draft' : 'Replace in draft only' }}</button>
                                                                                                </div>
                                                                                            </form>
                                                                                        </details>
                                                                                    @endforeach
                                                                                </div>
                                                                            @endif
                                                                            <form method="POST" action="{{ route('admin.commercial-catalog.versions.modules.prices.store', [$businessType, $catalogVersion, $draftModuleId]) }}" class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                                                                @csrf
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'السعر' : 'Amount' }}</span>
                                                                                    <input name="amount" required inputmode="decimal" placeholder="85.00" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                </label>
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'العملة' : 'Currency' }}</span>
                                                                                    <input name="currency" required maxlength="3" value="EGP" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs uppercase dark:border-slate-700 dark:bg-slate-900">
                                                                                </label>
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'دورة الفوترة' : 'Billing period' }}</span>
                                                                                    <select name="billing_period" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                        @foreach($billingPeriods as $period)
                                                                                            <option value="{{ $period->value }}">{{ $labels[$period->value] ?? $period->value }}</option>
                                                                                        @endforeach
                                                                                    </select>
                                                                                </label>
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'نطاق التطبيق' : 'Applies to' }}</span>
                                                                                    <select name="application_scope" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                        <option value="both">{{ $labels['both'] }}</option>
                                                                                        <option value="new_workspaces">{{ $labels['new_workspaces'] }}</option>
                                                                                        <option value="renewals">{{ $labels['renewals'] }}</option>
                                                                                    </select>
                                                                                </label>
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'يبدأ في' : 'Starts at' }}</span>
                                                                                    <input type="datetime-local" name="starts_at" required value="{{ now()->format('Y-m-d\\TH:i') }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                </label>
                                                                                <label class="text-[10px] font-medium">
                                                                                    <span class="mb-1 block">{{ $isArabic ? 'ينتهي في (اختياري)' : 'Ends at (optional)' }}</span>
                                                                                    <input type="datetime-local" name="ends_at" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                                                </label>
                                                                                <div class="sm:col-span-2 xl:col-span-4">
                                                                                    <button class="rounded-lg bg-amber-700 px-3 py-2 text-[10px] font-semibold text-white dark:bg-amber-600">{{ $isArabic ? 'إضافة سعر إلى Draft فقط' : 'Add price to draft only' }}</button>
                                                                                </div>
                                                                            </form>
                                                                        </div>
                                                                    @endif
                                                                </div>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                    <p class="mt-2 text-[10px] leading-5 text-slate-500">
                                                        {{ $isArabic ? 'بعد التعديل، أعد Validate ثم Renewal Preview. لا يتم تعديل قواعد الصلاحيات الحية أو تفعيل أي موديول بهذا الإجراء.' : 'After editing, validate again and refresh the renewal preview. This action does not change live access rules or activate a module.' }}
                                                    </p>
                                                </details>
                                            @endif
                                        </div>
                                    @empty
                                        <div class="rounded-xl border border-dashed border-slate-300 px-4 py-8 text-center dark:border-slate-700">
                                            <p class="text-sm font-semibold">{{ $isArabic ? 'لم يتم التقاط أي نسخ بعد' : 'No catalog versions captured yet' }}</p>
                                            <p class="mt-1 text-xs text-slate-500">{{ $isArabic ? 'ابدأ بالتقاط نسخة منفصلة لمراجعتها والتحقق منها.' : 'Capture a detached version to begin validation and review.' }}</p>
                                        </div>
                                    @endforelse
                                </div>

                                <div class="space-y-3">
                                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                                        <p class="text-xs font-semibold">{{ $isArabic ? 'حالة خط الأساس المنشور' : 'Published baseline status' }}</p>
                                        @if($publishedBaseline)
                                            <div class="mt-2 flex items-center gap-2">
                                                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                                                <p class="text-sm font-bold">v{{ $publishedBaseline->version }} · {{ $isArabic ? 'منشورة' : 'Published' }}</p>
                                            </div>
                                            <p class="mt-1 break-all font-mono text-[10px] text-slate-400">{{ $publishedBaseline->snapshot_checksum }}</p>
                                        @else
                                            <p class="mt-2 text-xs leading-5 text-amber-800 dark:text-amber-200">
                                                {{ $isArabic
                                                    ? 'لا توجد نسخة Published لهذا المجال. يمكن التقاط النسخ والتحقق منها، لكن إعادة التسعير المالي ستظل متوقفة حتى إنشاء خط أساس منشور عبر مسار موافقات مستقل.'
                                                    : 'No Published version exists for this industry. Draft capture and validation are available, but financial replay remains blocked until a published baseline exists through a separate approval workflow.' }}
                                            </p>
                                        @endif
                                        <p class="mt-3 border-t border-slate-200 pt-3 text-[10px] leading-5 text-slate-500 dark:border-slate-800">
                                            {{ $isArabic
                                                ? 'لا يوجد زر نشر في هذه المرحلة. لا يتم تعديل الاشتراكات أو الفواتير أو أسعار الإنتاج من خلال هذه العمليات.'
                                                : 'Publishing is deliberately unavailable in this phase. These actions do not change subscriptions, invoices or production prices.' }}
                                        </p>
                                    </div>
                                    @if($validationForIndustry && (int) ($validationState['version_id'] ?? 0) > 0)
                                        <div class="rounded-xl border {{ data_get($validationReport, 'valid') ? 'border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/20' : 'border-rose-200 bg-rose-50/70 dark:border-rose-900 dark:bg-rose-950/20' }} p-3">
                                            <p class="text-xs font-semibold">{{ $isArabic ? 'نتيجة التحقق للنسخة' : 'Validation result for version' }} #{{ $validationState['version_id'] }}</p>
                                            <p class="mt-1 text-sm font-bold">{{ data_get($validationReport, 'valid') ? ($isArabic ? 'النسخة سليمة بنيويًا' : 'Snapshot validation passed') : ($isArabic ? 'النسخة تحتاج تصحيحًا' : 'Snapshot validation failed') }}</p>
                                            <p class="mt-1 text-xs text-slate-500">{{ count(data_get($validationReport, 'errors', [])) }} {{ $isArabic ? 'أخطاء' : 'errors' }} · {{ count(data_get($validationReport, 'warnings', [])) }} {{ $isArabic ? 'تحذيرات' : 'warnings' }}</p>
                                            @if(count(data_get($validationReport, 'errors', [])) > 0)
                                                <ul class="mt-2 space-y-1 text-xs text-rose-800 dark:text-rose-200">
                                                    @foreach(data_get($validationReport, 'errors', []) as $error)
                                                        <li>• {{ $error['path'] }} — {{ $error['message'] }}</li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>

                            @if($renewalForVersion && is_array($renewalPreview))
                                @php
                                    $replayReport = $renewalPreview['renewal_replay'] ?? [];
                                    $replaySummary = $replayReport['summary'] ?? [];
                                    $currencyTotals = $replayReport['currency_totals'] ?? [];
                                @endphp
                                <div class="border-t border-slate-200 p-4 dark:border-slate-800 sm:p-5">
                                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                        <div>
                                            <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-300">{{ $isArabic ? 'نتيجة إعادة التسعير' : 'Renewal impact replay' }}</p>
                                            <h5 class="mt-1 text-base font-bold">{{ $isArabic ? 'مقارنة دورة التجديد القادمة · النسخة' : 'Next consolidated renewal cycle · version' }} {{ $renewalForVersion->version }}</h5>
                                            <p class="mt-1 text-xs text-slate-500">{{ $isArabic ? 'تم التحقق من تطابق خط الأساس المنشور مع أسعار الأساس وقواعد المجموعة الحية.' : 'Published baseline alignment with live base prices and group rules was verified.' }}</p>
                                        </div>
                                        <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-200">{{ $isArabic ? 'قراءة فقط' : 'Read-only' }}</span>
                                    </div>

                                    <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                        @foreach([
                                            [$replaySummary['accounts_scanned'] ?? 0, $isArabic ? 'حسابات تمت مراجعتها' : 'Accounts scanned'],
                                            [$replaySummary['evaluated_accounts'] ?? 0, $isArabic ? 'تم تقييمها' : 'Evaluated'],
                                            [$replaySummary['excluded_accounts'] ?? 0, $isArabic ? 'مستبعدة' : 'Excluded'],
                                            [$replaySummary['increased_accounts'] ?? 0, $isArabic ? 'زيادة' : 'Increased'],
                                        ] as [$value, $label])
                                            <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-900">
                                                <p class="text-xl font-bold tabular-nums">{{ number_format($value) }}</p>
                                                <p class="mt-1 text-[10px] text-slate-500">{{ $label }}</p>
                                            </div>
                                        @endforeach
                                    </div>

                                    @if(count($currencyTotals) > 0)
                                        <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                            @foreach($currencyTotals as $currency => $totals)
                                                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                                                    <p class="text-xs font-bold">{{ $currency }} · {{ $totals['accounts'] }} {{ $isArabic ? 'حساب' : 'accounts' }}</p>
                                                    <div class="mt-3 space-y-2 text-xs">
                                                        <div class="flex justify-between gap-3"><span class="text-slate-500">{{ $isArabic ? 'قبل' : 'Before' }}</span><strong class="tabular-nums">{{ number_format($totals['before_total_minor'] / 100, 2) }}</strong></div>
                                                        <div class="flex justify-between gap-3"><span class="text-slate-500">{{ $isArabic ? 'بعد' : 'After' }}</span><strong class="tabular-nums">{{ number_format($totals['after_total_minor'] / 100, 2) }}</strong></div>
                                                        <div class="flex justify-between gap-3 border-t border-slate-200 pt-2 dark:border-slate-800"><span class="text-slate-500">{{ $isArabic ? 'الفرق' : 'Delta' }}</span><strong class="tabular-nums {{ $totals['delta_minor'] > 0 ? 'text-amber-700 dark:text-amber-300' : ($totals['delta_minor'] < 0 ? 'text-emerald-700 dark:text-emerald-300' : '') }}">{{ $totals['delta_minor'] > 0 ? '+' : '' }}{{ number_format($totals['delta_minor'] / 100, 2) }} {{ $currency }}</strong></div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="mt-4 rounded-xl bg-slate-50 px-3 py-4 text-xs text-slate-500 dark:bg-slate-900">{{ $isArabic ? 'لا توجد حسابات قابلة للمقارنة في نطاق هذه النسخة.' : 'No billable workspace accounts were available in this replay scope.' }}</p>
                                    @endif

                                    @if(!empty($replayReport['exclusions']['counts_by_reason']))
                                        <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50/70 p-3 dark:border-amber-900 dark:bg-amber-950/20">
                                            <p class="text-xs font-semibold">{{ $isArabic ? 'أسباب الاستبعاد' : 'Exclusion reasons' }}</p>
                                            <div class="mt-2 flex flex-wrap gap-2">
                                                @foreach($replayReport['exclusions']['counts_by_reason'] as $reason => $count)
                                                    <span class="rounded-full bg-white px-2.5 py-1 text-[10px] text-amber-900 dark:bg-slate-900 dark:text-amber-200">{{ str_replace('_', ' ', $reason) }} · {{ $count }}</span>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    <p class="mt-4 text-[10px] leading-5 text-slate-500">
                                        {{ $isArabic
                                            ? 'الإجماليات لدورة واحدة فقط وبأصغر وحدة للعملة. لا تمثل MRR أو إيرادًا محققًا أو تحصيلًا نقديًا. تفاصيل كل الحسابات الكاملة غير معروضة هنا، والعينات محدودة لحماية استجابة الصفحة.'
                                            : 'Totals cover one cycle in currency minor units only. They are not MRR, recognized revenue or cash collection. Full per-account detail is not rendered here; response samples are bounded.' }}
                                    </p>
                                </div>
                            @endif
                        </section>

                        <section class="grid gap-5 xl:grid-cols-[0.9fr_1.1fr]">
                            <div class="rounded-2xl border border-slate-200 p-4 dark:border-slate-800 sm:p-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-300">{{ $labels['base'] }}</p>
                                        <h4 class="mt-1 text-base font-bold">{{ $isArabic ? 'حدد المبلغ الذي لا يسقط باختيار صفر إضافات' : 'Set the subscription floor before add-ons' }}</h4>
                                    </div>
                                    @if($activeBasePrice)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-200">{{ $activeBasePrice->currency }} {{ number_format($activeBasePrice->amount_minor / 100, 2) }}</span>
                                    @else
                                        <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">{{ $isArabic ? 'غير مضبوط' : 'Not configured' }}</span>
                                    @endif
                                </div>

                                <form method="POST" action="{{ route('admin.commercial-catalog.base-prices.store', $businessType) }}" class="mt-4 space-y-3">
                                    @csrf
                                    <div class="grid grid-cols-2 gap-3">
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'السعر' : 'Amount' }}</span>
                                            <input name="amount" required inputmode="decimal" placeholder="500.00" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                                        </label>
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'العملة' : 'Currency' }}</span>
                                            <input name="currency" required maxlength="3" minlength="3" value="EGP" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm uppercase dark:border-slate-700 dark:bg-slate-900">
                                        </label>
                                    </div>
                                    <div class="grid grid-cols-2 gap-3">
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'دورة الفوترة' : 'Billing period' }}</span>
                                            <select name="billing_period" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                                                @foreach($billingPeriods as $period)
                                                    <option value="{{ $period->value }}">{{ $labels[$period->value] ?? $period->value }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'نطاق التطبيق' : 'Applies to' }}</span>
                                            <select name="application_scope" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                                                <option value="both">{{ $labels['both'] }}</option>
                                                <option value="new_workspaces">{{ $labels['new_workspaces'] }}</option>
                                                <option value="renewals">{{ $labels['renewals'] }}</option>
                                            </select>
                                        </label>
                                    </div>
                                    <label class="flex items-start gap-2 rounded-xl bg-slate-50 p-3 text-xs dark:bg-slate-900">
                                        <input type="checkbox" name="is_complimentary" value="1" class="mt-0.5 h-4 w-4 rounded">
                                        <span>
                                            <span class="block font-semibold">{{ $isArabic ? 'سعر أساسي مجاني بموافقة إدارية' : 'Explicitly approve a complimentary base' }}</span>
                                            <span class="mt-0.5 block text-slate-500">{{ $isArabic ? 'يتطلب مبلغًا صفرًا وسببًا موثقًا.' : 'Requires a zero amount and a documented reason.' }}</span>
                                        </span>
                                    </label>
                                    <label class="block text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'سبب الموافقة / ملاحظة إدارية' : 'Administrative reason / note' }}</span>
                                        <input name="reason" maxlength="1000" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                                    </label>
                                    <div class="grid grid-cols-2 gap-3">
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'يبدأ في' : 'Starts at' }}</span>
                                            <input type="datetime-local" name="starts_at" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                                        </label>
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'ينتهي في (اختياري)' : 'Ends at (optional)' }}</span>
                                            <input type="datetime-local" name="ends_at" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                                        </label>
                                    </div>
                                    <button class="w-full rounded-xl bg-brand-indigo px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90">{{ $isArabic ? 'إضافة إصدار سعر أساسي' : 'Add base price version' }}</button>
                                </form>

                                <div class="mt-5 border-t border-slate-200 pt-4 dark:border-slate-800">
                                    <h5 class="text-sm font-semibold">{{ $isArabic ? 'سجل أسعار الأساس' : 'Base price history' }}</h5>
                                    <div class="mt-3 space-y-2">
                                        @forelse($businessType->prices as $price)
                                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-3 text-sm dark:bg-slate-900">
                                                <div>
                                                    <p class="font-semibold tabular-nums">{{ $price->currency }} {{ number_format($price->amount_minor / 100, 2) }} <span class="text-xs font-normal text-slate-500">/ {{ $labels[$price->billing_period] ?? $price->billing_period }}</span></p>
                                                    <p class="mt-1 text-xs text-slate-500">{{ $labels[$price->application_scope] ?? $price->application_scope }} · {{ $price->starts_at?->format('Y-m-d') }}{{ $price->ends_at ? ' → '.$price->ends_at->format('Y-m-d') : '' }}</p>
                                                    @if($price->is_complimentary)
                                                        <p class="mt-1 text-xs text-amber-700 dark:text-amber-300">{{ $isArabic ? 'مجاني بموافقة: ' : 'Complimentary: ' }}{{ $price->reason }}</p>
                                                    @endif
                                                </div>
                                                <div class="flex items-center gap-2">
                                                    <span class="rounded-full px-2 py-1 text-[11px] font-semibold {{ $price->isEffectiveAt() ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' : ($price->is_active ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200' : 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400') }}">{{ $price->isEffectiveAt() ? ($isArabic ? 'ساري' : 'Effective') : ($price->is_active ? ($isArabic ? 'مجدول' : 'Scheduled') : ($isArabic ? 'متوقف' : 'Inactive')) }}</span>
                                                    @if($price->is_active)
                                                        <form method="POST" action="{{ route('admin.commercial-catalog.base-prices.destroy', [$businessType, $price]) }}">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button class="text-xs font-semibold text-rose-600 hover:underline">{{ $isArabic ? 'تعطيل' : 'Deactivate' }}</button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </div>
                                        @empty
                                            <p class="rounded-xl border border-dashed border-slate-300 px-3 py-4 text-xs text-slate-500 dark:border-slate-700">{{ $isArabic ? 'لم يتم تحديد سعر أساسي لهذا المجال بعد.' : 'No industry base price has been configured yet.' }}</p>
                                        @endforelse
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-slate-200 p-4 dark:border-slate-800 sm:p-5">
                                <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-300">{{ $labels['modules'] }}</p>
                                <h4 class="mt-1 text-base font-bold">{{ $isArabic ? 'قرر ما يراه كل نشاط' : 'Define what each industry can use' }}</h4>
                                <p class="mt-1 text-xs leading-5 text-slate-500">{{ $isArabic ? 'القواعد هنا تتقدم على إعدادات التقييد القديمة عند حساب التسعير الجديد.' : 'Explicit industry rules take precedence over legacy global restrictions when producing new quotes.' }}</p>

                                <div class="mt-4 space-y-3">
                                    @foreach($modules as $module)
                                        @php
                                            $existingRule = $businessType->moduleRules->firstWhere('module_id', $module->id);
                                            $defaultAvailability = $module->is_core || in_array($module->key, $businessType->default_modules ?? [], true)
                                                ? 'included'
                                                : match($module->pricing_mode->value) {
                                                    'free' => 'optional_free',
                                                    'paid' => 'optional_paid',
                                                    'admin_only' => 'admin_only',
                                                    default => 'unavailable',
                                                };
                                            $availability = $existingRule?->availability?->value ?? $defaultAvailability;
                                            $industryPrices = $businessType->modulePrices->where('module_id', $module->id);
                                        @endphp
                                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                                <div class="min-w-0">
                                                    <p class="truncate text-sm font-semibold">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') }}</p>
                                                    <p class="mt-0.5 truncate font-mono text-[11px] text-slate-400">{{ $module->key }}</p>
                                                </div>
                                                <form method="POST" action="{{ route('admin.commercial-catalog.modules.rule', [$businessType, $module]) }}" class="flex flex-wrap items-center gap-2">
                                                    @csrf
                                                    @method('PUT')
                                                    <select name="availability" required @disabled($module->is_core) class="min-w-36 rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900">
                                                        @foreach($availabilityOptions as $option)
                                                            <option value="{{ $option->value }}" @selected($availability === $option->value)>{{ $labels[$option->value] ?? $option->value }}</option>
                                                        @endforeach
                                                    </select>
                                                    <input type="number" name="display_order" min="0" max="65535" value="{{ $existingRule?->display_order ?? 0 }}" aria-label="{{ $isArabic ? 'ترتيب العرض' : 'Display order' }}" class="w-16 rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                    @if($availability === 'optional_paid' && ! $module->is_core)
                                                        <label class="inline-flex items-center gap-2 rounded-lg bg-indigo-50 px-2.5 py-2 text-xs font-semibold text-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-200">
                                                            <input type="checkbox" name="trial_access_enabled" value="1" @checked($existingRule?->trial_access_enabled === true) class="rounded border-indigo-300 text-indigo-600 focus:ring-indigo-500 dark:border-indigo-700">
                                                            <span>{{ $isArabic ? 'السماح بتجربته خلال الـ 14 يومًا' : 'Allow during 14-day trial' }}</span>
                                                        </label>
                                                    @endif
                                                    <button class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-900">{{ $isArabic ? 'حفظ' : 'Save' }}</button>
                                                    @error('trial_access_enabled')
                                                        <p class="basis-full text-xs text-rose-600">{{ $message }}</p>
                                                    @enderror
                                                </form>
                                            </div>

                                            @if($availability === 'optional_paid' && ! $module->is_core)
                                                <div class="mt-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <p class="text-xs font-semibold">{{ $isArabic ? 'أسعار مخصصة لهذا المجال' : 'Industry-specific price overrides' }}</p>
                                                        <span class="text-[11px] text-slate-500">{{ $industryPrices->count() }} {{ $isArabic ? 'إصدار' : 'versions' }}</span>
                                                    </div>
                                                    @if($industryPrices->isNotEmpty())
                                                        <div class="mt-2 space-y-1.5">
                                                            @foreach($industryPrices as $price)
                                                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs dark:bg-slate-900">
                                                                    <span class="font-semibold tabular-nums">{{ $price->currency }} {{ number_format($price->amount_minor / 100, 2) }} / {{ $labels[$price->billing_period] ?? $price->billing_period }} <span class="font-normal text-slate-500">· {{ $labels[$price->application_scope] ?? $price->application_scope }}</span></span>
                                                                    @if($price->is_active)
                                                                        <form method="POST" action="{{ route('admin.commercial-catalog.modules.prices.destroy', [$businessType, $price]) }}">
                                                                            @csrf
                                                                            @method('DELETE')
                                                                            <button class="font-semibold text-rose-600 hover:underline">{{ $isArabic ? 'تعطيل' : 'Deactivate' }}</button>
                                                                        </form>
                                                                    @else
                                                                        <span class="text-slate-400">{{ $isArabic ? 'متوقف' : 'Inactive' }}</span>
                                                                    @endif
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    <form method="POST" action="{{ route('admin.commercial-catalog.modules.prices.store', [$businessType, $module]) }}" class="mt-3 grid gap-2 sm:grid-cols-[1fr_0.7fr_1fr]">
                                                        @csrf
                                                        <input name="amount" required inputmode="decimal" placeholder="{{ $isArabic ? 'السعر مثل 100.00' : 'Amount e.g. 100.00' }}" class="min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                        <input name="currency" required maxlength="3" value="EGP" class="min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs uppercase dark:border-slate-700 dark:bg-slate-950">
                                                        <select name="billing_period" required class="min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            @foreach($billingPeriods as $period)
                                                                <option value="{{ $period->value }}">{{ $labels[$period->value] ?? $period->value }}</option>
                                                            @endforeach
                                                        </select>
                                                        <select name="application_scope" required class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950 sm:col-span-2">
                                                            <option value="both">{{ $labels['both'] }}</option>
                                                            <option value="new_workspaces">{{ $labels['new_workspaces'] }}</option>
                                                            <option value="renewals">{{ $labels['renewals'] }}</option>
                                                        </select>
                                                        <button class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-700 dark:bg-indigo-600 dark:hover:bg-indigo-500">{{ $isArabic ? 'إضافة سعر مخصص' : 'Add override price' }}</button>
                                                    </form>
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </section>

                        <section class="rounded-2xl border border-slate-200 p-4 dark:border-slate-800 sm:p-5">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-300">{{ $labels['rules'] }}</p>
                                    <h4 class="mt-1 text-base font-bold">{{ $isArabic ? 'سعر نهائي للتكوين — بدون تكديس خصومات' : 'Configuration-level pricing — no stacked discounts' }}</h4>
                                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ $isArabic ? 'السعر الثابت النهائي يتقدم على الخصم، والتكوين المحدد يتقدم على قاعدة المجال العامة.' : 'An exact configuration rule wins over the industry default. Only one rule applies to a quote.' }}</p>
                                </div>
                                <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-200">{{ $businessType->priceRules->where('is_active', true)->count() }} {{ $isArabic ? 'قاعدة نشطة' : 'active rules' }}</span>
                            </div>

                            <div class="mt-4 space-y-2">
                                @forelse($businessType->priceRules as $rule)
                                    <div class="flex flex-col gap-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
                                        <div class="min-w-0">
                                            <p class="font-semibold">{{ $rule->name }}</p>
                                            <p class="mt-1 text-xs text-slate-500">
                                                {{ $rule->configuration_key === '*' ? ($isArabic ? 'قاعدة افتراضية للمجال' : 'Industry default configuration') : implode(' + ', $rule->module_keys ?? []) }}
                                                · {{ $rule->currency }} / {{ $labels[$rule->billing_period] ?? $rule->billing_period }}
                                                · {{ $isArabic ? 'أولوية' : 'Priority' }} {{ $rule->priority }}
                                            </p>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="rounded-lg bg-white px-3 py-2 text-xs font-bold tabular-nums dark:bg-slate-950">
                                                @if($rule->rule_type->value === 'percentage_discount')
                                                    {{ number_format(($rule->percentage_basis_points ?? 0) / 100, 2) }}%
                                                @else
                                                    {{ $rule->currency }} {{ number_format(($rule->value_minor ?? 0) / 100, 2) }}
                                                @endif
                                                <span class="font-normal text-slate-500">· {{ str_replace('_', ' ', $rule->rule_type->value) }}</span>
                                            </span>
                                            @if($rule->is_active)
                                                <form method="POST" action="{{ route('admin.commercial-catalog.price-rules.destroy', [$businessType, $rule]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="text-xs font-semibold text-rose-600 hover:underline">{{ $isArabic ? 'تعطيل القاعدة' : 'Deactivate rule' }}</button>
                                                </form>
                                            @else
                                                <span class="text-xs text-slate-400">{{ $isArabic ? 'متوقفة' : 'Inactive' }}</span>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <p class="rounded-xl border border-dashed border-slate-300 px-3 py-4 text-xs text-slate-500 dark:border-slate-700">{{ $isArabic ? 'لم تُضف قواعد أسعار للمجموعات بعد.' : 'No configuration pricing rules have been added yet.' }}</p>
                                @endforelse
                            </div>

                            <form method="POST" action="{{ route('admin.commercial-catalog.price-rules.store', $businessType) }}" class="mt-5 border-t border-slate-200 pt-5 dark:border-slate-800">
                                @csrf
                                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                                    <label class="text-xs font-medium xl:col-span-2">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'اسم القاعدة' : 'Rule name' }}</span>
                                        <input name="name" required maxlength="160" placeholder="{{ $isArabic ? 'مثال: عرض الفروع والمخزون' : 'e.g. Inventory + branches offer' }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                    </label>
                                    <label class="text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'نوع التسعير' : 'Pricing rule type' }}</span>
                                        <select name="rule_type" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                            <option value="fixed_final_price">{{ $isArabic ? 'سعر نهائي ثابت' : 'Fixed final price' }}</option>
                                            <option value="fixed_discount">{{ $isArabic ? 'خصم ثابت' : 'Fixed discount' }}</option>
                                            <option value="percentage_discount">{{ $isArabic ? 'خصم بالنسبة المئوية' : 'Percentage discount' }}</option>
                                        </select>
                                    </label>
                                    <label class="text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'المبلغ' : 'Amount' }}</span>
                                        <input name="amount" inputmode="decimal" placeholder="500.00" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                    </label>
                                    <label class="text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'النسبة %' : 'Percentage %' }}</span>
                                        <input name="percentage" inputmode="decimal" placeholder="15.00" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                    </label>
                                    <label class="text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'العملة' : 'Currency' }}</span>
                                        <input name="currency" required maxlength="3" value="EGP" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm uppercase dark:border-slate-700 dark:bg-slate-950">
                                    </label>
                                    <label class="text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'دورة الفوترة' : 'Billing period' }}</span>
                                        <select name="billing_period" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                            @foreach($billingPeriods as $period)
                                                <option value="{{ $period->value }}">{{ $labels[$period->value] ?? $period->value }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'الأولوية' : 'Priority' }}</span>
                                        <input type="number" name="priority" required min="0" max="65535" value="100" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                    </label>
                                    <label class="text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'نطاق التطبيق' : 'Applies to' }}</span>
                                        <select name="application_scope" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                            <option value="both">{{ $labels['both'] }}</option>
                                            <option value="new_workspaces">{{ $labels['new_workspaces'] }}</option>
                                            <option value="renewals">{{ $labels['renewals'] }}</option>
                                        </select>
                                    </label>
                                </div>

                                <div class="mt-4 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                                    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                        <p class="text-sm font-semibold">{{ $isArabic ? 'الموديولات التي تكوّن هذا العرض' : 'Modules in this configuration' }}</p>
                                        <p class="text-xs text-slate-500">{{ $isArabic ? 'اتركها فارغة لقاعدة المجال الافتراضية.' : 'Leave empty to create an industry-wide default rule.' }}</p>
                                    </div>
                                    <div class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                        @foreach($modules as $module)
                                            @php
                                                $industryRule = $businessType->moduleRules->firstWhere('module_id', $module->id);
                                                $moduleAvailability = $industryRule?->availability?->value
                                                    ?? ($module->is_core || in_array($module->key, $businessType->default_modules ?? [], true)
                                                        ? 'included'
                                                        : match($module->pricing_mode->value) {
                                                            'free' => 'optional_free',
                                                            'paid' => 'optional_paid',
                                                            'admin_only' => 'admin_only',
                                                            default => 'unavailable',
                                                        });
                                            @endphp
                                            @if($moduleAvailability === 'optional_paid' && ! $module->is_core)
                                                <label class="flex min-w-0 items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs dark:bg-slate-900">
                                                    <input type="checkbox" name="module_ids[]" value="{{ $module->id }}" class="h-4 w-4 rounded border-slate-300">
                                                    <span class="truncate">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') }}</span>
                                                </label>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>

                                <div class="mt-4 grid gap-3 md:grid-cols-2">
                                    <label class="text-xs font-medium">
                                        <span class="mb-1.5 block">{{ $isArabic ? 'سبب العرض / مرجع الموافقة' : 'Offer reason / approval reference' }}</span>
                                        <input name="reason" maxlength="1000" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                    </label>
                                    <div class="grid grid-cols-2 gap-3">
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'يبدأ في' : 'Starts at' }}</span>
                                            <input type="datetime-local" name="starts_at" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                        </label>
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'ينتهي في' : 'Ends at (optional)' }}</span>
                                            <input type="datetime-local" name="ends_at" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                        </label>
                                    </div>
                                </div>
                                <button class="mt-4 rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90">{{ $isArabic ? 'إنشاء قاعدة سعر' : 'Create pricing rule' }}</button>
                            </form>

                            @php
                                $previewState = session('commercial_catalog_preview');
                                $previewForIndustry = is_array($previewState) && (int) ($previewState['business_type_id'] ?? 0) === (int) $businessType->id;
                                $previewQuote = $previewForIndustry ? ($previewState['quote'] ?? null) : null;
                                $previewModuleIds = $previewForIndustry ? ($previewState['module_ids'] ?? []) : [];
                            @endphp
                            <div class="mt-6 rounded-2xl border border-indigo-200 bg-gradient-to-br from-indigo-50/80 via-white to-cyan-50/60 p-4 dark:border-indigo-900/70 dark:from-indigo-950/30 dark:via-slate-950 dark:to-cyan-950/20 sm:p-5">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700 dark:text-indigo-300">{{ $isArabic ? 'محاكي الأسعار' : 'Quote simulator' }}</p>
                                        <h5 class="mt-1 text-base font-bold">{{ $isArabic ? 'اختبر التكوين قبل طرحه' : 'Preview a workspace configuration' }}</h5>
                                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ $isArabic ? 'محاكاة قراءة فقط. لا تنشئ فاتورة ولا تغيّر اشتراكًا.' : 'Read-only simulation. It does not create an invoice or change a subscription.' }}</p>
                                    </div>
                                    <span class="rounded-full border border-indigo-200 bg-white/80 px-3 py-1 text-xs font-semibold text-indigo-700 dark:border-indigo-900 dark:bg-slate-900 dark:text-indigo-200">{{ $isArabic ? 'Server-side quote' : 'Server-side quote' }}</span>
                                </div>

                                <form method="POST" action="{{ route('admin.commercial-catalog.preview', $businessType) }}" class="mt-4 space-y-4">
                                    @csrf
                                    <div class="grid gap-3 sm:grid-cols-3">
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'العملة' : 'Currency' }}</span>
                                            <input name="currency" required maxlength="3" value="EGP" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm uppercase dark:border-slate-700 dark:bg-slate-950">
                                        </label>
                                        <label class="text-xs font-medium">
                                            <span class="mb-1.5 block">{{ $isArabic ? 'دورة الفوترة' : 'Billing period' }}</span>
                                            <select name="billing_period" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950">
                                                @foreach($billingPeriods as $period)
                                                    <option value="{{ $period->value }}">{{ $labels[$period->value] ?? $period->value }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs dark:border-slate-800 dark:bg-slate-950">
                                            <input type="checkbox" name="for_renewal" value="1" class="h-4 w-4 rounded border-slate-300">
                                            <span>{{ $isArabic ? 'اختبار سعر التجديد' : 'Preview renewal pricing' }}</span>
                                        </label>
                                    </div>
                                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                        @foreach($modules as $module)
                                            @php
                                                $previewRule = $businessType->moduleRules->firstWhere('module_id', $module->id);
                                                $previewAvailability = $previewRule?->availability?->value
                                                    ?? ($module->is_core || in_array($module->key, $businessType->default_modules ?? [], true)
                                                        ? 'included'
                                                        : match($module->pricing_mode->value) {
                                                            'free' => 'optional_free',
                                                            'paid' => 'optional_paid',
                                                            'admin_only' => 'admin_only',
                                                            default => 'unavailable',
                                                        });
                                            @endphp
                                            @if(in_array($previewAvailability, ['optional_paid', 'optional_free'], true) && ! $module->is_core)
                                                <label class="flex min-w-0 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs dark:border-slate-800 dark:bg-slate-950">
                                                    <input type="checkbox" name="module_ids[]" value="{{ $module->id }}" @checked(in_array((int) $module->id, array_map('intval', $previewModuleIds))) class="h-4 w-4 rounded border-slate-300">
                                                    <span class="min-w-0 flex-1 truncate">{{ data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') }}</span>
                                                    <span class="shrink-0 text-[10px] text-slate-400">{{ $previewAvailability === 'optional_free' ? ($isArabic ? 'مجاني' : 'Free') : ($isArabic ? 'مدفوع' : 'Paid') }}</span>
                                                </label>
                                            @endif
                                        @endforeach
                                    </div>
                                    <button class="rounded-xl bg-indigo-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-600 dark:bg-indigo-500 dark:hover:bg-indigo-400">{{ $isArabic ? 'احسب السعر النهائي' : 'Calculate final price' }}</button>
                                </form>

                                @if(is_array($previewQuote))
                                    <div class="mt-5 border-t border-indigo-200 pt-5 dark:border-indigo-900">
                                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                            <div class="rounded-xl bg-white p-3 dark:bg-slate-900">
                                                <p class="text-xs text-slate-500">{{ $isArabic ? 'الاشتراك الأساسي' : 'Industry base' }}</p>
                                                <p class="mt-1 text-lg font-bold tabular-nums">{{ $previewQuote['currency'] }} {{ number_format(($previewQuote['base_price']['amount_minor'] ?? 0) / 100, 2) }}</p>
                                            </div>
                                            <div class="rounded-xl bg-white p-3 dark:bg-slate-900">
                                                <p class="text-xs text-slate-500">{{ $isArabic ? 'الإضافات' : 'Selected add-ons' }}</p>
                                                <p class="mt-1 text-lg font-bold tabular-nums">{{ $previewQuote['currency'] }} {{ number_format(($previewQuote['addon_total_minor'] ?? 0) / 100, 2) }}</p>
                                            </div>
                                            <div class="rounded-xl bg-white p-3 dark:bg-slate-900">
                                                <p class="text-xs text-slate-500">{{ $isArabic ? 'السعر قبل العرض' : 'Regular total' }}</p>
                                                <p class="mt-1 text-lg font-bold tabular-nums">{{ $previewQuote['currency'] }} {{ number_format(($previewQuote['regular_total_minor'] ?? 0) / 100, 2) }}</p>
                                            </div>
                                            <div class="rounded-xl bg-indigo-700 p-3 text-white dark:bg-indigo-600">
                                                <p class="text-xs text-indigo-100">{{ $isArabic ? 'المبلغ النهائي' : 'Final amount' }}</p>
                                                <p class="mt-1 text-xl font-bold tabular-nums">{{ $previewQuote['currency'] }} {{ number_format(($previewQuote['final_total_minor'] ?? 0) / 100, 2) }}</p>
                                            </div>
                                        </div>
                                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white px-3 py-3 text-xs dark:bg-slate-900">
                                            <span class="text-slate-500">{{ $isArabic ? 'الخصم' : 'Discount' }}: <strong class="text-emerald-700 dark:text-emerald-300">{{ $previewQuote['currency'] }} {{ number_format(($previewQuote['discount_minor'] ?? 0) / 100, 2) }}</strong></span>
                                            <span class="text-slate-500">{{ $isArabic ? 'تعديل السعر' : 'Price adjustment' }}: <strong>{{ $previewQuote['currency'] }} {{ number_format(($previewQuote['adjustment_minor'] ?? 0) / 100, 2) }}</strong></span>
                                            <span class="text-slate-500">{{ $isArabic ? 'التوفير' : 'Customer savings' }}: <strong class="text-emerald-700 dark:text-emerald-300">{{ $previewQuote['currency'] }} {{ number_format(($previewQuote['savings_minor'] ?? 0) / 100, 2) }}</strong></span>
                                        </div>
                                        @if(!empty($previewQuote['matched_price_rule']))
                                            <p class="mt-3 text-xs text-indigo-700 dark:text-indigo-300">{{ $isArabic ? 'القاعدة المطبقة:' : 'Applied rule:' }} {{ $previewQuote['matched_price_rule']['name'] }} · {{ str_replace('_', ' ', $previewQuote['matched_price_rule']['rule_type']) }}</p>
                                        @endif
                                        @if(!empty($previewQuote['selected_modules']))
                                            <div class="mt-3 flex flex-wrap gap-2">
                                                @foreach($previewQuote['selected_modules'] as $selectedModule)
                                                    <span class="rounded-full bg-white px-3 py-1.5 text-xs dark:bg-slate-900">{{ data_get($selectedModule['name'], app()->getLocale()) ?? data_get($selectedModule['name'], 'en') }} · {{ $previewQuote['currency'] }} {{ number_format($selectedModule['amount_minor'] / 100, 2) }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </section>
                    </div>
                </details>
            </article>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 px-5 py-12 text-center dark:border-slate-700">
                <p class="font-semibold">{{ $isArabic ? 'لا توجد مجالات معرفة' : 'No business industries found' }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $isArabic ? 'أضف مجالًا من إدارة أنواع الأنشطة أولًا.' : 'Create a business type before configuring its commercial catalog.' }}</p>
            </div>
        @endforelse
    </section>
</div>
@endsection
