@extends('layouts.admin')

@section('title', (app()->isLocale('ar') ? 'حوكمة الأسعار العامة' : 'Global Module Pricing Governance').' — BookResa')
@section('heading', app()->isLocale('ar') ? 'حوكمة الأسعار العامة' : 'Global Module Pricing Governance')

@section('content')
@php
    $isArabic = app()->isLocale('ar');
    $statusLabels = [
        'draft' => $isArabic ? 'مسودة' : 'Draft',
        'validated' => $isArabic ? 'تم التحقق' : 'Validated',
        'pending_approval' => $isArabic ? 'بانتظار المراجعة' : 'Pending approval',
        'approved' => $isArabic ? 'معتمد · بانتظار النشر' : 'Approved · awaiting publication',
        'published' => $isArabic ? 'منشور' : 'Published',
        'superseded' => $isArabic ? 'إصدار سابق' : 'Superseded',
        'rejected' => $isArabic ? 'مرفوض' : 'Rejected',
    ];
    $modeLabels = [
        'included_only' => $isArabic ? 'مشمولة فقط' : 'Included only',
        'free' => $isArabic ? 'كتالوج مجاني' : 'Free catalog',
        'paid' => $isArabic ? 'إضافة مدفوعة' : 'Paid add-on',
        'admin_only' => $isArabic ? 'لإدارة المنصة فقط' : 'Admin only',
    ];
    $periodLabels = [
        'monthly' => $isArabic ? 'شهري' : 'Monthly',
        '3_months' => $isArabic ? 'كل 3 أشهر' : 'Every 3 months',
        '6_months' => $isArabic ? 'كل 6 أشهر' : 'Every 6 months',
        'yearly' => $isArabic ? 'سنوي' : 'Yearly',
    ];
    $activeGlobalPrices = $modules->sum(fn ($module) => $module->prices->where('is_active', true)->count());
    $paidGlobalModules = $modules->where('pricing_mode.value', 'paid')->count();
    $pendingVersions = $versions->where('status.value', 'pending_approval')->count();
    $statusColors = [
        'draft' => 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200',
        'validated' => 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200',
        'pending_approval' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
        'approved' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200',
        'published' => 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-200',
        'superseded' => 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
        'rejected' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200',
    ];
@endphp

<div class="space-y-6">
    <section class="relative overflow-hidden rounded-3xl border border-slate-800 bg-gradient-to-br from-slate-950 via-indigo-950 to-slate-900 px-5 py-7 text-white shadow-sm sm:px-7 sm:py-8">
        <div class="pointer-events-none absolute -end-16 -top-20 h-72 w-72 rounded-full bg-indigo-400/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-28 start-1/3 h-64 w-64 rounded-full bg-cyan-400/10 blur-3xl"></div>
        <div class="relative grid gap-6 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
            <div class="max-w-3xl">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-200">{{ $isArabic ? 'الكتالوج العام · نطاق المنصة بالكامل' : 'Platform-wide catalog · independent approval boundary' }}</p>
                <h2 class="mt-3 text-2xl font-bold tracking-tight sm:text-3xl">{{ $isArabic ? 'غيّر أسعار الموديولات من خلال مسار محكوم.' : 'Govern global module prices with a controlled workflow.' }}</h2>
                <p class="mt-3 max-w-2xl text-sm leading-7 text-slate-300">
                    {{ $isArabic
                        ? 'هذه النسخ تتحكم في السعر العام الاحتياطي للموديول عبر المجالات. لا تخلطها بمسودة صناعة واحدة. التعديلات هنا منفصلة، قابلة للتدقيق، ولا تكتب في جداول التشغيل.'
                        : 'These versions govern the global fallback price and pricing mode across industries. They are intentionally separate from any one industry draft. Every edit is detached, checksummed and reviewable; no live pricing table is written.' }}
                </p>
            </div>
            <div class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-2 text-xs font-semibold text-cyan-100">
                <span class="h-2 w-2 rounded-full bg-cyan-300"></span>
                {{ $isArabic ? 'Global scope · Maker / Checker' : 'Global scope · Maker / Checker' }}
            </div>
        </div>
        <div class="relative mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach([
                [$modules->count(), $isArabic ? 'موديول مسجل' : 'Registered modules'],
                [$paidGlobalModules, $isArabic ? 'موديول بنظام مدفوع' : 'Paid-mode modules'],
                [$activeGlobalPrices, $isArabic ? 'سعر عام نشط' : 'Active global price rows'],
                [$pendingVersions, $isArabic ? 'نسخة تنتظر المراجعة' : 'Pending review'],
            ] as [$value, $label])
                <div class="rounded-2xl border border-white/10 bg-white/[0.06] px-4 py-3 backdrop-blur">
                    <p class="text-2xl font-bold tabular-nums">{{ number_format($value) }}</p>
                    <p class="mt-1 text-xs text-slate-300">{{ $label }}</p>
                </div>
            @endforeach
        </div>
    </section>

    @if(session('status'))
        <section role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200">{{ session('status') }}</section>
    @endif
    @if($errors->any())
        <section role="alert" class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-100">
            <p class="font-semibold">{{ $isArabic ? 'لم يتم حفظ التغيير' : 'The change was not saved' }}</p>
            <ul class="mt-2 list-inside list-disc space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(260px,0.65fr)]">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-950 sm:p-6">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full bg-indigo-50 px-2.5 py-1 text-[11px] font-bold text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-200">{{ $isArabic ? 'الخطوة الأولى' : 'Start a proposal' }}</span>
                <span class="text-xs text-slate-500">{{ $isArabic ? 'نسخة مستقلة عن كتالوج الصناعات' : 'A separate catalog aggregate' }}</span>
            </div>
            <h3 class="mt-2 text-lg font-bold">{{ $isArabic ? 'التقط نسخة من الأسعار العامة الحالية' : 'Capture the current global pricing baseline' }}</h3>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500">{{ $isArabic ? 'تُسجل النسخة نقطة البداية وبصمة المصدر. يمكنك بعدها تعديل وضع التسعير والأسعار داخل المسودة فقط.' : 'The capture records a canonical source baseline and checksum. Pricing-mode and price edits happen only inside this detached candidate.' }}</p>
            <form method="POST" action="{{ route('admin.global-module-pricing.versions.store') }}" class="mt-4 flex flex-col gap-3 sm:flex-row">
                @csrf
                <input name="change_summary" maxlength="500" placeholder="{{ $isArabic ? 'ملخص التغيير أو سبب المقترح (اختياري)' : 'Proposal summary or reason (optional)' }}" class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
                <button class="rounded-xl bg-indigo-700 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-600 dark:bg-indigo-500 dark:hover:bg-indigo-400">{{ $isArabic ? 'التقاط Draft عام' : 'Capture global draft' }}</button>
            </form>
        </div>

        <aside class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5 dark:border-amber-900 dark:bg-amber-950/20">
            <div class="flex items-center gap-2 text-amber-900 dark:text-amber-100">
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-200/80 font-bold dark:bg-amber-900/50">!</span>
                <h3 class="font-bold">{{ $isArabic ? 'حدود التفعيل' : 'Activation boundary' }}</h3>
            </div>
            <p class="mt-3 text-sm leading-6 text-amber-900/80 dark:text-amber-100/80">
                {{ $isArabic
                    ? 'الاعتماد يسجل قرار المراجع فقط. لا توجد عملية نشر أو تحديث تلقائي للأسعار العامة في هذه المرحلة. الأسعار الحالية تظل كما هي.'
                    : 'Approval records the independent review decision only. This stage has no publish operation and never updates live global prices. Existing live prices remain unchanged.' }}
            </p>
            <div class="mt-4 flex flex-wrap gap-2 text-[11px] font-semibold">
                <span class="rounded-full border border-amber-300 px-2.5 py-1 text-amber-900 dark:border-amber-800 dark:text-amber-100">Draft</span>
                <span class="text-amber-700 dark:text-amber-300">→</span>
                <span class="rounded-full border border-amber-300 px-2.5 py-1 text-amber-900 dark:border-amber-800 dark:text-amber-100">Validate</span>
                <span class="text-amber-700 dark:text-amber-300">→</span>
                <span class="rounded-full border border-amber-300 px-2.5 py-1 text-amber-900 dark:border-amber-800 dark:text-amber-100">Maker / Checker</span>
            </div>
        </aside>
    </section>

    <section class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-indigo-600 dark:text-indigo-300">{{ $isArabic ? 'سجل الإصدارات' : 'Version history' }}</p>
                <h3 class="mt-1 text-xl font-bold">{{ $isArabic ? 'مقترحات التسعير العامة' : 'Global pricing proposals' }}</h3>
            </div>
            <span class="rounded-full border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-500 dark:border-slate-800">{{ $versions->count() }} {{ $isArabic ? 'نسخة أخيرة' : 'recent versions' }}</span>
        </div>

        @forelse($versions as $version)
            @php
                $status = $version->status->value;
                $snapshotModules = is_array($version->snapshot['modules'] ?? null) ? $version->snapshot['modules'] : [];
                $isDraft = $version->status === \App\Domain\Module\Enums\GlobalModulePricingVersionStatus::Draft;
                $isValidated = $version->status === \App\Domain\Module\Enums\GlobalModulePricingVersionStatus::Validated;
                $isPending = $version->status === \App\Domain\Module\Enums\GlobalModulePricingVersionStatus::PendingApproval;
                $reviewMeta = data_get($version->metadata, 'review_preview');
                $decision = data_get($version->metadata, 'review_decision');
                $reviewerOwnsPreview = is_array($reviewMeta) && (int) ($reviewMeta['reviewer_id'] ?? 0) === $actorId;
                $canReview = $isPending && $actorId !== (int) $version->created_by_user_id && $actorId !== (int) $version->submitted_by_user_id;
            @endphp

            <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-950">
                <div class="flex flex-col gap-4 border-b border-slate-200 bg-slate-50/80 p-4 dark:border-slate-800 dark:bg-slate-900/60 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full border px-2.5 py-1 text-[11px] font-bold {{ $statusColors[$status] ?? 'border-slate-200 bg-slate-100 text-slate-700' }}">{{ $statusLabels[$status] ?? $status }}</span>
                            <span class="font-mono text-xs text-slate-500">GLOBAL · V{{ str_pad((string) $version->version, 3, '0', STR_PAD_LEFT) }}</span>
                            @if($version->source_version_id)
                                <span class="text-[11px] text-slate-400">{{ $isArabic ? 'السابق' : 'Previous' }} #{{ $version->sourceVersion?->version ?? '—' }}</span>
                            @else
                                <span class="text-[11px] text-slate-400">{{ $isArabic ? 'خط أساس أولي' : 'Initial baseline' }}</span>
                            @endif
                        </div>
                        <h4 class="mt-2 truncate text-base font-bold">{{ $version->change_summary ?: ($isArabic ? 'مقترح أسعار عامة' : 'Global pricing proposal') }}</h4>
                        <p class="mt-1 text-xs text-slate-500">{{ $isArabic ? 'أنشأها' : 'Created by' }}: {{ $version->createdBy?->name ?? '—' }} · {{ $version->created_at?->format('Y-m-d H:i') }}</p>
                    </div>
                    <div class="grid gap-2 sm:min-w-72">
                        <div class="rounded-xl border border-slate-200 bg-white px-3 py-2 dark:border-slate-800 dark:bg-slate-950">
                            <p class="text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ $isArabic ? 'بصمة المسودة' : 'Candidate checksum' }}</p>
                            <p class="mt-1 break-all font-mono text-[10px] text-slate-600 dark:text-slate-300">{{ $version->snapshot_checksum }}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white px-3 py-2 dark:border-slate-800 dark:bg-slate-950">
                            <p class="text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ $isArabic ? 'بصمة المصدر الحي' : 'Live source checksum' }}</p>
                            <p class="mt-1 break-all font-mono text-[10px] text-slate-600 dark:text-slate-300">{{ $version->source_checksum }}</p>
                        </div>
                    </div>
                </div>

                <div class="space-y-5 p-4 sm:p-5">
                    @if($version->validation_report)
                        <section class="rounded-2xl border {{ data_get($version->validation_report, 'valid') ? 'border-emerald-200 bg-emerald-50/60 dark:border-emerald-900 dark:bg-emerald-950/20' : 'border-rose-200 bg-rose-50/60 dark:border-rose-900 dark:bg-rose-950/20' }} p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-bold">{{ $isArabic ? 'تقرير التحقق' : 'Validation report' }}</p>
                                <span class="text-xs font-semibold">{{ data_get($version->validation_report, 'valid') ? ($isArabic ? 'صالح' : 'Valid') : ($isArabic ? 'يحتاج تصحيحًا' : 'Needs correction') }}</span>
                            </div>
                            <div class="mt-3 grid grid-cols-3 gap-2 text-xs">
                                <div class="rounded-xl bg-white/80 p-3 dark:bg-slate-950/70"><p class="text-slate-500">{{ $isArabic ? 'الموديولات' : 'Modules' }}</p><p class="mt-1 text-lg font-bold tabular-nums">{{ data_get($version->validation_report, 'metrics.modules', 0) }}</p></div>
                                <div class="rounded-xl bg-white/80 p-3 dark:bg-slate-950/70"><p class="text-slate-500">{{ $isArabic ? 'صفوف الأسعار' : 'Price rows' }}</p><p class="mt-1 text-lg font-bold tabular-nums">{{ data_get($version->validation_report, 'metrics.price_rows', 0) }}</p></div>
                                <div class="rounded-xl bg-white/80 p-3 dark:bg-slate-950/70"><p class="text-slate-500">{{ $isArabic ? 'أخطاء' : 'Errors' }}</p><p class="mt-1 text-lg font-bold tabular-nums">{{ count(data_get($version->validation_report, 'errors', [])) }}</p></div>
                            </div>
                            @if(count(data_get($version->validation_report, 'errors', [])))
                                <ul class="mt-3 list-inside list-disc space-y-1 text-xs leading-5 text-rose-800 dark:text-rose-200">
                                    @foreach(data_get($version->validation_report, 'errors', []) as $error)
                                        <li><strong>{{ $error['code'] ?? 'error' }}</strong> · {{ $error['message'] ?? '' }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @if(count(data_get($version->validation_report, 'warnings', [])))
                                <ul class="mt-3 list-inside list-disc space-y-1 text-xs leading-5 text-amber-800 dark:text-amber-200">
                                    @foreach(data_get($version->validation_report, 'warnings', []) as $warning)
                                        <li>{{ $warning['message'] ?? '' }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </section>
                    @endif

                    @if($isDraft)
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h5 class="font-bold">{{ $isArabic ? 'محرر الأسعار داخل المسودة' : 'Detached global pricing editor' }}</h5>
                                <p class="mt-1 text-xs leading-5 text-slate-500">{{ $isArabic ? 'كل حفظ يغيّر بصمة المسودة ويُلغي تقرير التحقق السابق. لا توجد كتابة مباشرة.' : 'Each edit updates the draft checksum and clears the previous validation report. No live write occurs.' }}</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $snapshotModules ? count($snapshotModules) : 0 }} {{ $isArabic ? 'موديول في اللقطة' : 'modules in snapshot' }}</span>
                        </div>

                        <div class="grid gap-4 xl:grid-cols-2">
                            @foreach($snapshotModules as $entry)
                                @php
                                    $moduleKey = (string) data_get($entry, 'module.key', '');
                                    $moduleId = (int) data_get($entry, 'module.id', 0);
                                    $liveModule = $modules->firstWhere('id', $moduleId);
                                    $moduleName = data_get($liveModule?->name, app()->getLocale()) ?? data_get($liveModule?->name, 'en') ?? $moduleKey;
                                    $moduleMode = (string) data_get($entry, 'module.pricing_mode', 'included_only');
                                    $moduleCore = (bool) data_get($entry, 'module.is_core', false);
                                    $moduleActive = (bool) data_get($entry, 'module.is_active', false);
                                    $modulePrices = is_array($entry['global_prices'] ?? null) ? $entry['global_prices'] : [];
                                @endphp
                                <section class="min-w-0 rounded-2xl border border-slate-200 p-4 dark:border-slate-800">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="font-mono text-[10px] text-slate-400">{{ $moduleKey }}</p>
                                            <h6 class="mt-1 truncate font-bold">{{ $moduleName }}</h6>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $modeLabels[$moduleMode] ?? $moduleMode }}</span>
                                            <span class="rounded-full px-2 py-1 text-[10px] font-semibold {{ $moduleActive ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-200' : 'bg-slate-200 text-slate-500 dark:bg-slate-800' }}">{{ $moduleActive ? ($isArabic ? 'نشط' : 'Active') : ($isArabic ? 'غير نشط' : 'Inactive') }}</span>
                                        </div>
                                    </div>

                                    <form method="POST" action="{{ route('admin.global-module-pricing.versions.modules.mode', [$version, $moduleKey]) }}" class="mt-4 grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                                        @csrf
                                        <select name="pricing_mode" @disabled($moduleCore || !$moduleActive) class="min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                                            @foreach($pricingModes as $modeOption)
                                                <option value="{{ $modeOption->value }}" @disabled($modeOption->value === 'paid' && !$moduleActive) @selected($moduleMode === $modeOption->value)>{{ $modeLabels[$modeOption->value] ?? $modeOption->value }}</option>
                                            @endforeach
                                        </select>
                                        <button @disabled($moduleCore || !$moduleActive) class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:hover:bg-slate-800">{{ $isArabic ? 'حفظ الوضع' : 'Save mode' }}</button>
                                    </form>

                                    <div class="mt-4 space-y-2">
                                        @forelse($modulePrices as $price)
                                            @php
                                                $sourcePriceKey = !empty($price['id']) ? 'id:'.$price['id'] : 'draft:'.($price['draft_key'] ?? '');
                                                $priceActive = (bool) ($price['is_active'] ?? false);
                                            @endphp
                                            <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-900">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <p class="text-sm font-bold tabular-nums">{{ $price['currency'] ?? '—' }} {{ number_format(((int) ($price['amount_minor'] ?? 0)) / 100, 2) }} <span class="text-[10px] font-medium text-slate-500">/ {{ $periodLabels[$price['billing_period'] ?? ''] ?? ($price['billing_period'] ?? '') }}</span></p>
                                                    <span class="rounded-full px-2 py-1 text-[10px] font-semibold {{ $priceActive ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-200' : 'bg-slate-200 text-slate-500 dark:bg-slate-800' }}">{{ $priceActive ? ($isArabic ? 'نشط في المسودة' : 'Active in draft') : ($isArabic ? 'غير نشط' : 'Inactive') }}</span>
                                                </div>
                                                <p class="mt-1 break-all font-mono text-[9px] text-slate-400">{{ $sourcePriceKey }}</p>
                                                <p class="mt-1 text-[10px] text-slate-500">{{ $price['starts_at'] ?? '—' }} → {{ $price['ends_at'] ?? ($isArabic ? 'مفتوح' : 'No end') }}</p>

                                                @if($priceActive && $moduleMode === 'paid' && !$moduleCore && $moduleActive)
                                                    <div class="mt-3 grid gap-2 border-t border-slate-200 pt-3 dark:border-slate-700 sm:grid-cols-2">
                                                        <form method="POST" action="{{ route('admin.global-module-pricing.versions.modules.prices.replace', [$version, $moduleKey]) }}" class="space-y-2">
                                                            @csrf
                                                            <input type="hidden" name="source_price_key" value="{{ $sourcePriceKey }}">
                                                            <label class="block text-[10px] font-semibold text-slate-600 dark:text-slate-300">{{ $isArabic ? 'السعر البديل' : 'Replacement amount' }}</label>
                                                            <input name="amount" required inputmode="decimal" placeholder="149.00" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            <input type="datetime-local" name="starts_at" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            <input type="datetime-local" name="ends_at" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            <input name="reason" required minlength="8" placeholder="{{ $isArabic ? 'سبب الاستبدال' : 'Replacement reason' }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            <button class="w-full rounded-lg border border-indigo-300 px-3 py-2 text-[11px] font-bold text-indigo-700 hover:bg-indigo-50 dark:border-indigo-800 dark:text-indigo-200 dark:hover:bg-indigo-950/40">{{ $isArabic ? 'استبدال داخل المسودة' : 'Replace in draft' }}</button>
                                                        </form>
                                                        <form method="POST" action="{{ route('admin.global-module-pricing.versions.modules.prices.deactivate', [$version, $moduleKey]) }}" class="flex flex-col gap-2">
                                                            @csrf
                                                            <input type="hidden" name="source_price_key" value="{{ $sourcePriceKey }}">
                                                            <label class="text-[10px] font-semibold text-slate-600 dark:text-slate-300">{{ $isArabic ? 'إيقاف السعر مع الاحتفاظ به' : 'Deactivate, retain history' }}</label>
                                                            <input name="reason" required minlength="8" placeholder="{{ $isArabic ? 'سبب الإيقاف' : 'Deactivation reason' }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                            <button class="mt-auto w-full rounded-lg border border-rose-300 px-3 py-2 text-[11px] font-bold text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-200 dark:hover:bg-rose-950/30">{{ $isArabic ? 'إيقاف في المسودة' : 'Deactivate in draft' }}</button>
                                                        </form>
                                                    </div>
                                                @endif
                                            </div>
                                        @empty
                                            <p class="rounded-xl border border-dashed border-slate-300 px-3 py-4 text-center text-xs text-slate-500 dark:border-slate-700">{{ $isArabic ? 'لا توجد صفوف أسعار عامة.' : 'No global price rows.' }}</p>
                                        @endforelse
                                    </div>

                                    @if(!$moduleCore && $moduleMode === 'paid' && $moduleActive)
                                        <form method="POST" action="{{ route('admin.global-module-pricing.versions.modules.prices.store', [$version, $moduleKey]) }}" class="mt-4 space-y-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                                            @csrf
                                            <p class="text-xs font-bold">{{ $isArabic ? 'إضافة سعر عام للمسودة' : 'Add a global draft price' }}</p>
                                            <div class="grid grid-cols-2 gap-2">
                                                <input name="amount" required inputmode="decimal" placeholder="149.00" class="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                <input name="currency" required minlength="3" maxlength="3" value="EGP" class="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs uppercase dark:border-slate-700 dark:bg-slate-950">
                                                <select name="billing_period" required class="col-span-2 rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                    @foreach($billingPeriods as $period)
                                                        <option value="{{ $period->value }}">{{ $periodLabels[$period->value] ?? $period->value }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="datetime-local" name="starts_at" required class="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                                <input type="datetime-local" name="ends_at" class="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                            </div>
                                            <input name="reason" placeholder="{{ $isArabic ? 'سبب إضافة السعر (اختياري)' : 'Reason for this price (optional)' }}" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                                            <button class="w-full rounded-lg bg-slate-900 px-3 py-2.5 text-[11px] font-bold text-white hover:bg-slate-700 dark:bg-indigo-500 dark:hover:bg-indigo-400">{{ $isArabic ? 'إضافة إلى Draft فقط' : 'Add to draft only' }}</button>
                                        </form>
                                    @endif
                                </section>
                            @endforeach
                        </div>

                        <div class="flex flex-wrap gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <form method="POST" action="{{ route('admin.global-module-pricing.versions.validate', $version) }}">
                                @csrf
                                <button class="rounded-xl bg-indigo-700 px-4 py-2.5 text-xs font-bold text-white hover:bg-indigo-600 dark:bg-indigo-500 dark:hover:bg-indigo-400">{{ $isArabic ? 'تحقق من المسودة' : 'Validate draft' }}</button>
                            </form>
                        </div>
                    @elseif($isValidated)
                        <section class="rounded-2xl border border-sky-200 bg-sky-50/60 p-4 dark:border-sky-900 dark:bg-sky-950/20">
                            <p class="font-bold text-sky-900 dark:text-sky-100">{{ $isArabic ? 'المسودة اجتازت التحقق' : 'Candidate passed validation' }}</p>
                            <p class="mt-1 text-xs leading-5 text-sky-800/80 dark:text-sky-200/80">{{ $isArabic ? 'تم التحقق من بصمة المصدر والتداخلات وسلامة الأسعار. الإرسال يبدأ المراجعة المستقلة ولا ينشر التغييرات.' : 'Source checksum, effective windows and pricing structure have been checked. Submission starts independent review; it does not publish changes.' }}</p>
                            <form method="POST" action="{{ route('admin.global-module-pricing.versions.submit', $version) }}" class="mt-3">
                                @csrf
                                <button class="rounded-xl bg-sky-700 px-4 py-2.5 text-xs font-bold text-white hover:bg-sky-600">{{ $isArabic ? 'إرسال للمراجعة المستقلة' : 'Submit for independent review' }}</button>
                            </form>
                        </section>
                    @elseif($isPending)
                        <section class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 dark:border-amber-900 dark:bg-amber-950/20">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-bold text-amber-900 dark:text-amber-100">{{ $isArabic ? 'المراجعة المستقلة مطلوبة' : 'Independent review required' }}</p>
                                <span class="text-xs text-amber-800 dark:text-amber-200">{{ $isArabic ? 'أرسلها' : 'Submitted by' }}: {{ $version->submittedBy?->name ?? '—' }}</span>
                            </div>
                            <p class="mt-1 text-xs leading-5 text-amber-900/80 dark:text-amber-100/80">{{ $isArabic ? 'يجب على مراجع مختلف فتح معاينة الأثر قبل اتخاذ قرار. لا يمكن للمنشئ اعتماد مقترحه.' : 'A different reviewer must open the impact preview before deciding. The maker cannot approve their own proposal.' }}</p>
                            @if($canReview)
                                <form method="POST" action="{{ route('admin.global-module-pricing.versions.review-preview', $version) }}" class="mt-3">
                                    @csrf
                                    <button class="rounded-xl border border-amber-300 bg-white px-4 py-2.5 text-xs font-bold text-amber-900 hover:bg-amber-100 dark:border-amber-800 dark:bg-slate-950 dark:text-amber-100 dark:hover:bg-amber-950/40">{{ $isArabic ? 'فتح معاينة الأثر' : 'Open impact preview' }}</button>
                                </form>
                            @endif

                            @if(is_array($reviewMeta) && is_array($reviewMeta['preview'] ?? null))
                                <div class="mt-4 rounded-xl bg-white/80 p-3 dark:bg-slate-950/70">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="text-xs font-bold">{{ $isArabic ? 'ملخص أثر التسعير' : 'Pricing impact summary' }}</p>
                                        <span class="text-[10px] text-slate-500">{{ $isArabic ? 'المراجع' : 'Reviewer' }}: {{ \App\Models\User::query()->find($reviewMeta['reviewer_id'] ?? 0)?->name ?? '—' }}</span>
                                    </div>
                                    <p class="mt-2 text-2xl font-bold tabular-nums">{{ data_get($reviewMeta, 'preview.changed_module_count', 0) }} <span class="text-xs font-medium text-slate-500">{{ $isArabic ? 'موديول متأثر' : 'changed modules' }}</span></p>
                                    <p class="mt-2 text-xs leading-5 text-slate-600 dark:text-slate-300">{{ data_get($reviewMeta, 'preview.note') }}</p>
                                    @if($reviewerOwnsPreview)
                                        <div class="mt-3 flex flex-wrap gap-2">
                                            <form method="POST" action="{{ route('admin.global-module-pricing.versions.approve', $version) }}">
                                                @csrf
                                                <button class="rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-600">{{ $isArabic ? 'اعتماد المراجعة' : 'Approve proposal' }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.global-module-pricing.versions.reject', $version) }}" class="flex flex-wrap gap-2">
                                                @csrf
                                                <input name="reason" required minlength="8" placeholder="{{ $isArabic ? 'سبب الرفض' : 'Rejection reason' }}" class="min-w-44 rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                                                <button class="rounded-xl border border-rose-300 px-4 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-200 dark:hover:bg-rose-950/30">{{ $isArabic ? 'رفض' : 'Reject' }}</button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </section>
                    @elseif($status === 'approved')
                        <section class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 dark:border-emerald-900 dark:bg-emerald-950/20">
                            <p class="font-bold text-emerald-900 dark:text-emerald-100">{{ $isArabic ? 'اجتاز المراجعة المستقلة' : 'Independent approval complete' }}</p>
                            <p class="mt-1 text-xs leading-5 text-emerald-800/80 dark:text-emerald-200/80">{{ $isArabic ? 'المراجع' : 'Checker' }}: {{ $version->approvedBy?->name ?? '—' }} · {{ $version->approved_at?->format('Y-m-d H:i') }}. {{ $isArabic ? 'لم تتغير الأسعار الحية بعد. النشر خطوة منفصلة.' : 'Live prices remain unchanged. Publication is a separate release action.' }}</p>
                            <form method="POST" action="{{ route('admin.global-module-pricing.versions.publish', $version) }}" class="mt-4 flex flex-col gap-2 sm:flex-row">
                                @csrf
                                <input name="reason" required minlength="8" maxlength="1000" placeholder="{{ $isArabic ? 'سبب النشر / مرجع موافقة الإصدار' : 'Publication reason / release approval reference' }}" class="min-w-0 flex-1 rounded-xl border border-emerald-300 bg-white px-3 py-2.5 text-xs dark:border-emerald-800 dark:bg-slate-950">
                                <button class="rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-600">{{ $isArabic ? 'نشر الإصدار المعتمد' : 'Publish approved version' }}</button>
                            </form>
                        </section>
                    @elseif(in_array($status, ['published', 'superseded'], true))
                        <section class="rounded-2xl border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-900 dark:bg-indigo-950/20">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-bold text-indigo-900 dark:text-indigo-100">{{ $status === 'published' ? ($isArabic ? 'الإصدار الفعّال حاليًا' : 'Current published version') : ($isArabic ? 'إصدار منشور سابق' : 'Previously published version') }}</p>
                                <span class="text-xs text-indigo-800 dark:text-indigo-200">{{ $isArabic ? 'نشره' : 'Published by' }}: {{ $version->publishedBy?->name ?? '—' }} · {{ $version->published_at?->format('Y-m-d H:i') }}</span>
                            </div>
                            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                                <div class="rounded-xl bg-white/80 p-3 dark:bg-slate-950/70">
                                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ $isArabic ? 'نوع الحدث' : 'Publication event' }}</p>
                                    <p class="mt-1 text-xs font-semibold">{{ data_get($version->publicationEvent, 'event_type', '—') }}</p>
                                </div>
                                <div class="rounded-xl bg-white/80 p-3 dark:bg-slate-950/70">
                                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ $isArabic ? 'بصمة الإصدار المنشور' : 'Published checksum' }}</p>
                                    <p class="mt-1 break-all font-mono text-[10px]">{{ $version->publicationEvent?->published_snapshot_checksum ?? $version->snapshot_checksum }}</p>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('admin.global-module-pricing.versions.rollback', $version) }}" class="mt-4 flex flex-col gap-2 sm:flex-row">
                                @csrf
                                <input name="reason" required minlength="8" maxlength="1000" placeholder="{{ $isArabic ? 'سبب إنشاء مسودة Rollback' : 'Reason for creating a rollback draft' }}" class="min-w-0 flex-1 rounded-xl border border-indigo-300 bg-white px-3 py-2.5 text-xs dark:border-indigo-800 dark:bg-slate-950">
                                <button class="rounded-xl border border-indigo-400 px-4 py-2.5 text-xs font-bold text-indigo-800 hover:bg-indigo-100 dark:border-indigo-700 dark:text-indigo-200 dark:hover:bg-indigo-950/50">{{ $isArabic ? 'إنشاء مسودة Rollback' : 'Create rollback draft' }}</button>
                            </form>
                            <p class="mt-2 text-[10px] leading-5 text-indigo-800/70 dark:text-indigo-200/70">{{ $isArabic ? 'هذا لا يغيّر الأسعار الآن. ينشئ Draft جديدًا يُراجع ويُنشر بشكل مستقل، ولا يعيد تنشيط أي صف تاريخي.' : 'This does not change live prices. It creates a new Draft for separate review/publication and never reactivates a historical row.' }}</p>
                        </section>
                    @else
                        <section class="rounded-2xl border border-rose-200 bg-rose-50/60 p-4 dark:border-rose-900 dark:bg-rose-950/20">
                            <p class="font-bold text-rose-900 dark:text-rose-100">{{ $isArabic ? 'تم رفض المقترح' : 'Proposal rejected' }}</p>
                            <p class="mt-1 text-xs leading-5 text-rose-800/80 dark:text-rose-200/80">{{ data_get($decision, 'reason') }}</p>
                        </section>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 px-5 py-12 text-center dark:border-slate-700">
                <p class="font-semibold">{{ $isArabic ? 'لا توجد نسخ أسعار عامة بعد' : 'No global pricing versions yet' }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $isArabic ? 'التقط النسخة الأولى لبدء إدارة الأسعار بمراجعة مستقلة.' : 'Capture the first baseline to begin governed global pricing.' }}</p>
            </div>
        @endforelse
    </section>
</div>
@endsection
