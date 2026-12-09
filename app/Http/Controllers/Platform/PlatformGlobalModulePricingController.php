<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\GlobalModulePricingVersion;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Services\GlobalModulePricingVersionService;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;

final class PlatformGlobalModulePricingController
{
    public function index(): View
    {
        return view('admin.global-module-pricing.index', [
            'modules' => Module::query()
                ->with(['prices' => fn ($query) => $query->orderByDesc('starts_at')->orderByDesc('id')])
                ->orderBy('is_core')
                ->orderBy('id')
                ->get(),
            'versions' => GlobalModulePricingVersion::query()
                ->with(['sourceVersion', 'createdBy', 'submittedBy', 'approvedBy', 'publishedBy', 'publicationEvent'])
                ->orderByDesc('version')
                ->limit(30)
                ->get(),
            'pricingModes' => ModulePricingMode::cases(),
            'billingPeriods' => PlanBillingPeriod::cases(),
            'actorId' => (int) auth()->id(),
        ]);
    }

    public function captureVersion(
        Request $request,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'change_summary' => ['nullable', 'string', 'max:500'],
        ]);
        $actor = $this->actor($request);

        $version = $catalogs->captureDraft(
            $actor,
            isset($validated['change_summary']) ? (string) $validated['change_summary'] : null,
        );

        $audit->log('platform.global_module_pricing.version_captured', $version, [
            'version_id' => (int) $version->getKey(),
            'version_number' => (int) $version->version,
            'source_version_id' => $version->source_version_id,
            'source_checksum' => $version->source_checksum,
            'snapshot_checksum' => $version->snapshot_checksum,
        ]);

        return back()->with('status', $this->message(
            'A detached global pricing draft was captured. Live prices were not changed.',
            'تم التقاط مسودة مستقلة للأسعار العامة. لم يتم تغيير الأسعار الفعلية.',
        ));
    }

    public function storeDraftPricingMode(
        Request $request,
        GlobalModulePricingVersion $version,
        string $moduleKey,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'pricing_mode' => ['required', Rule::in(array_column(ModulePricingMode::cases(), 'value'))],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->runDraftAction(
            fn () => $catalogs->setDraftPricingMode(
                $version,
                $moduleKey,
                ModulePricingMode::from((string) $validated['pricing_mode']),
                isset($validated['reason']) ? (string) $validated['reason'] : null,
            ),
        );

        $audit->log('platform.global_module_pricing.draft_mode_changed', $updated, [
            'version_id' => (int) $updated->getKey(),
            'module_key' => $moduleKey,
            'pricing_mode' => $validated['pricing_mode'],
            'snapshot_checksum' => $updated->snapshot_checksum,
        ]);

        return back()->with('status', $this->message(
            'The global pricing mode was changed in the draft only.',
            'تم تغيير وضع التسعير العام داخل المسودة فقط.',
        ));
    }

    public function storeDraftPrice(
        Request $request,
        GlobalModulePricingVersion $version,
        string $moduleKey,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in(array_column(PlanBillingPeriod::cases(), 'value'))],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->runDraftAction(fn () => $catalogs->addDraftPrice(
            $version,
            $moduleKey,
            strtoupper((string) $validated['currency']),
            (string) $validated['billing_period'],
            $this->moneyToMinor((string) $validated['amount']),
            CarbonImmutable::parse((string) $validated['starts_at'])->utc(),
            filled($validated['ends_at'] ?? null) ? CarbonImmutable::parse((string) $validated['ends_at'])->utc() : null,
            isset($validated['reason']) ? (string) $validated['reason'] : null,
        ));

        $audit->log('platform.global_module_pricing.draft_price_added', $updated, [
            'version_id' => (int) $updated->getKey(),
            'module_key' => $moduleKey,
            'currency' => strtoupper((string) $validated['currency']),
            'billing_period' => $validated['billing_period'],
            'amount_minor' => $this->moneyToMinor((string) $validated['amount']),
            'snapshot_checksum' => $updated->snapshot_checksum,
        ]);

        return back()->with('status', $this->message(
            'The global price was added to the detached draft only.',
            'تمت إضافة السعر العام إلى المسودة المستقلة فقط.',
        ));
    }

    public function replaceDraftPrice(
        Request $request,
        GlobalModulePricingVersion $version,
        string $moduleKey,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'source_price_key' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $updated = $this->runDraftAction(fn () => $catalogs->replaceDraftPrice(
            $version,
            $moduleKey,
            (string) $validated['source_price_key'],
            $this->moneyToMinor((string) $validated['amount']),
            CarbonImmutable::parse((string) $validated['starts_at'])->utc(),
            filled($validated['ends_at'] ?? null) ? CarbonImmutable::parse((string) $validated['ends_at'])->utc() : null,
            (string) $validated['reason'],
        ));

        $audit->log('platform.global_module_pricing.draft_price_replaced', $updated, [
            'version_id' => (int) $updated->getKey(),
            'module_key' => $moduleKey,
            'source_price_key' => $validated['source_price_key'],
            'amount_minor' => $this->moneyToMinor((string) $validated['amount']),
            'snapshot_checksum' => $updated->snapshot_checksum,
        ]);

        return back()->with('status', $this->message(
            'The replacement price was added to the draft and the previous row was retained.',
            'تمت إضافة السعر البديل إلى المسودة مع الاحتفاظ بالسجل السابق.',
        ));
    }

    public function deactivateDraftPrice(
        Request $request,
        GlobalModulePricingVersion $version,
        string $moduleKey,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'source_price_key' => ['required', 'string', 'max:100'],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $updated = $this->runDraftAction(fn () => $catalogs->deactivateDraftPrice(
            $version,
            $moduleKey,
            (string) $validated['source_price_key'],
            (string) $validated['reason'],
        ));

        $audit->log('platform.global_module_pricing.draft_price_deactivated', $updated, [
            'version_id' => (int) $updated->getKey(),
            'module_key' => $moduleKey,
            'source_price_key' => $validated['source_price_key'],
            'reason' => $validated['reason'],
            'snapshot_checksum' => $updated->snapshot_checksum,
        ]);

        return back()->with('status', $this->message(
            'The price was deactivated in the draft only; historical data was retained.',
            'تم إيقاف السعر داخل المسودة فقط مع الاحتفاظ بالسجل التاريخي.',
        ));
    }

    public function validateVersion(
        GlobalModulePricingVersion $version,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        try {
            $report = $catalogs->validateDraft($version);
        } catch (LogicException $exception) {
            throw ValidationException::withMessages(['global_pricing' => $exception->getMessage()]);
        }

        $version->refresh();
        $audit->log('platform.global_module_pricing.version_validated', $version, [
            'version_id' => (int) $version->getKey(),
            'version_number' => (int) $version->version,
            'valid' => (bool) $report['valid'],
            'error_count' => count($report['errors']),
            'warning_count' => count($report['warnings']),
            'snapshot_checksum' => $version->snapshot_checksum,
            'source_checksum' => $version->source_checksum,
        ]);

        return back()->with('global_module_pricing_validation', [
            'version_id' => (int) $version->getKey(),
            'report' => $report,
        ]);
    }

    public function submitVersion(
        Request $request,
        GlobalModulePricingVersion $version,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $actor = $this->actor($request);

        $submitted = $this->runDraftAction(fn () => $catalogs->submitForApproval($version, $actor));

        $audit->log('platform.global_module_pricing.version_submitted', $submitted, [
            'version_id' => (int) $submitted->getKey(),
            'version_number' => (int) $submitted->version,
            'submitted_by_user_id' => (int) $actor->getKey(),
            'snapshot_checksum' => $submitted->snapshot_checksum,
            'source_checksum' => $submitted->source_checksum,
        ]);

        return back()->with('status', $this->message(
            'The global pricing draft was submitted for independent review. It is not published.',
            'تم إرسال مسودة الأسعار العامة للمراجعة المستقلة. لم يتم نشرها.',
        ));
    }

    public function reviewPreview(
        Request $request,
        GlobalModulePricingVersion $version,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $actor = $this->actor($request);

        try {
            $result = $catalogs->reviewPreview($version, $actor);
        } catch (LogicException $exception) {
            throw ValidationException::withMessages(['global_pricing_review' => $exception->getMessage()]);
        }

        $audit->log('platform.global_module_pricing.review_previewed', $version, [
            'version_id' => (int) $version->getKey(),
            'reviewer_id' => (int) $actor->getKey(),
            'impact_fingerprint' => $result['impact_fingerprint'],
            'changed_module_count' => (int) data_get($result, 'preview.changed_module_count', 0),
        ]);

        return back()
            ->with('status', $this->message(
                'The current global pricing impact preview was saved for this reviewer.',
                'تم حفظ معاينة أثر الأسعار العامة للمراجع الحالي.',
            ))
            ->with('global_module_pricing_review_preview', [
                'version_id' => (int) $version->getKey(),
                'preview' => $result['preview'],
            ]);
    }

    public function approveVersion(
        Request $request,
        GlobalModulePricingVersion $version,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $actor = $this->actor($request);

        try {
            $approved = $catalogs->approveForReview($version, $actor);
        } catch (LogicException $exception) {
            throw ValidationException::withMessages(['global_pricing_approval' => $exception->getMessage()]);
        }

        $audit->log('platform.global_module_pricing.version_approved', $approved, [
            'version_id' => (int) $approved->getKey(),
            'version_number' => (int) $approved->version,
            'submitted_by_user_id' => (int) $approved->submitted_by_user_id,
            'approved_by_user_id' => (int) $actor->getKey(),
            'snapshot_checksum' => $approved->snapshot_checksum,
            'source_checksum' => $approved->source_checksum,
            'publication_status' => 'not_published',
        ]);

        return back()->with('status', $this->message(
            'The global pricing proposal was approved for controlled publication. Live prices remain unchanged.',
            'تم اعتماد مقترح الأسعار العامة للنشر المنضبط لاحقًا. الأسعار الفعلية لم تتغير.',
        ));
    }

    public function publishVersion(
        Request $request,
        GlobalModulePricingVersion $version,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $actor = $this->actor($request);

        try {
            $published = $catalogs->publishApproved($version, $actor, (string) $validated['reason']);
        } catch (LogicException $exception) {
            throw ValidationException::withMessages(['global_pricing_publish' => $exception->getMessage()]);
        }

        $audit->log('platform.global_module_pricing.version_published', $published, [
            'version_id' => (int) $published->getKey(),
            'version_number' => (int) $published->version,
            'approved_by_user_id' => (int) $published->approved_by_user_id,
            'published_by_user_id' => (int) $actor->getKey(),
            'approved_candidate_checksum' => data_get($published->metadata, 'publication.approved_candidate_checksum'),
            'published_snapshot_checksum' => $published->snapshot_checksum,
            'source_checksum' => $published->source_checksum,
            'publication_event_id' => $published->publicationEvent?->getKey(),
            'event_type' => data_get($published->metadata, 'publication.event_type'),
            'reason' => $validated['reason'],
        ]);

        return back()->with('status', $this->message(
            'The approved global pricing version was published atomically. Publication history was recorded.',
            'تم نشر إصدار الأسعار العامة المعتمد داخل معاملة واحدة، وتم تسجيل سجل النشر.',
        ));
    }

    public function rollbackVersion(
        Request $request,
        GlobalModulePricingVersion $version,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $actor = $this->actor($request);

        $draft = $this->runDraftAction(fn () => $catalogs->captureRollbackDraft(
            $version,
            $actor,
            (string) $validated['reason'],
        ));

        $audit->log('platform.global_module_pricing.rollback_draft_captured', $draft, [
            'version_id' => (int) $draft->getKey(),
            'version_number' => (int) $draft->version,
            'rollback_target_version_id' => (int) $version->getKey(),
            'rollback_target_version_number' => (int) $version->version,
            'source_checksum' => $draft->source_checksum,
            'snapshot_checksum' => $draft->snapshot_checksum,
            'reason' => $validated['reason'],
            'publication_status' => 'draft_only',
        ]);

        return back()->with('status', $this->message(
            'A rollback Draft was captured. Validate it, submit it for independent review, and publish it through the normal controlled process.',
            'تم إنشاء مسودة Rollback جديدة. تحقق منها وأرسلها للمراجعة المستقلة ثم انشرها من خلال المسار المعتاد.',
        ));
    }

    public function rejectVersion(
        Request $request,
        GlobalModulePricingVersion $version,
        GlobalModulePricingVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $actor = $this->actor($request);

        try {
            $rejected = $catalogs->rejectForReview($version, $actor, (string) $validated['reason']);
        } catch (LogicException $exception) {
            throw ValidationException::withMessages(['global_pricing_rejection' => $exception->getMessage()]);
        }

        $audit->log('platform.global_module_pricing.version_rejected', $rejected, [
            'version_id' => (int) $rejected->getKey(),
            'version_number' => (int) $rejected->version,
            'submitted_by_user_id' => (int) $rejected->submitted_by_user_id,
            'rejected_by_user_id' => (int) $actor->getKey(),
            'reason' => $validated['reason'],
            'snapshot_checksum' => $rejected->snapshot_checksum,
        ]);

        return back()->with('status', $this->message(
            'The global pricing proposal was rejected with an auditable reason.',
            'تم رفض مقترح الأسعار العامة مع تسجيل سبب المراجعة.',
        ));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    /**
     * @template T of GlobalModulePricingVersion
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function runDraftAction(callable $action): GlobalModulePricingVersion
    {
        try {
            return $action();
        } catch (LogicException $exception) {
            throw ValidationException::withMessages(['global_pricing' => $exception->getMessage()]);
        }
    }

    private function moneyToMinor(string $amount): int
    {
        if (!preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw ValidationException::withMessages(['amount' => 'Enter a valid amount with up to two decimal places.']);
        }

        return ((int) $matches[1] * 100) + (int) str_pad((string) ($matches[2] ?? ''), 2, '0');
    }

    private function message(string $english, string $arabic): string
    {
        return app()->isLocale('ar') ? $arabic : $english;
    }
}
