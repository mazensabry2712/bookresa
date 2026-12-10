<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Enums\BusinessTypePriceRuleType;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Business\Models\BusinessTypePriceRule;
use App\Domain\Business\Models\CommercialCatalogVersion;
use App\Domain\Business\Services\CommercialCatalogRenewalImpactReplayService;
use App\Domain\Business\Services\CommercialCatalogVersionService;
use App\Domain\Module\Models\Module;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PlatformCommercialCatalogController
{
    public function index(): View
    {
        return view('admin.commercial-catalog.index', [
            'businessTypes' => BusinessType::query()
                ->with([
                    'prices' => fn ($query) => $query->orderByDesc('starts_at')->orderByDesc('id'),
                    'moduleRules.module' => fn ($query) => $query->orderBy('modules.id'),
                    'modulePrices.module' => fn ($query) => $query->orderBy('modules.id'),
                    'priceRules' => fn ($query) => $query->orderBy('priority')->orderByDesc('starts_at'),
                    'commercialCatalogVersions' => fn ($query) => $query
                        ->with(['sourceVersion', 'createdBy', 'submittedBy', 'approvedBy', 'publishedBy', 'publicationEvent'])
                        ->orderByDesc('version'),
                ])
                ->orderBy('id')
                ->get(),
            'modules' => Module::query()
                ->where('is_active', true)
                ->orderBy('is_core')
                ->orderBy('id')
                ->get(),
            'availabilityOptions' => BusinessTypeModuleAvailability::cases(),
            'priceRuleTypes' => BusinessTypePriceRuleType::cases(),
            'billingPeriods' => PlanBillingPeriod::cases(),
        ]);
    }

    public function captureVersion(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'change_summary' => ['nullable', 'string', 'max:500'],
        ]);

        $actor = $request->user();

        abort_unless($actor instanceof User, 403);

        $version = $catalogs->captureDraft(
            $businessType,
            $actor,
            isset($validated['change_summary']) ? (string) $validated['change_summary'] : null,
        );

        $audit->log('platform.commercial_catalog.version_captured', $version, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $version->getKey(),
            'version_number' => (int) $version->version,
            'source_version_id' => $version->source_version_id,
            'snapshot_checksum' => $version->snapshot_checksum,
        ]);

        return back()->with('status', 'Commercial catalog draft captured successfully.');
    }

    public function bootstrapBaseline(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $baseline = $catalogs->bootstrapPublishedBaseline(
                $businessType,
                $actor,
                (string) $validated['reason'],
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'catalog_baseline' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.baseline_published', $baseline, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $baseline->getKey(),
            'version_number' => (int) $baseline->version,
            'published_by_user_id' => (int) $actor->getKey(),
            'snapshot_checksum' => $baseline->snapshot_checksum,
            'publication_event_id' => (int) $baseline->publicationEvent?->getKey(),
            'live_pricing_mutated' => false,
        ]);

        return back()->with('status', 'The initial live catalog baseline was recorded without changing pricing rows.');
    }

    public function publishVersion(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        CommercialCatalogRenewalImpactReplayService $replay,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $published = $catalogs->publishApproved(
                $version,
                $actor,
                (string) $validated['reason'],
                $replay,
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'catalog_publication' => $exception->getMessage(),
            ]);
        }

        $event = $published->publicationEvent;

        $audit->log('platform.commercial_catalog.version_published', $published, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $published->getKey(),
            'version_number' => (int) $published->version,
            'source_version_id' => $published->source_version_id,
            'approved_by_user_id' => (int) $published->approved_by_user_id,
            'published_by_user_id' => (int) $actor->getKey(),
            'publication_event_id' => (int) $event?->getKey(),
            'approved_candidate_checksum' => data_get($published->metadata, 'publication.approved_candidate_checksum'),
            'published_snapshot_checksum' => $published->snapshot_checksum,
            'source_checksum' => $published->source_checksum,
            'currency_totals' => data_get($published->metadata, 'renewal_impact_preview.currency_totals', []),
        ]);

        return back()->with('status', 'The approved industry catalog was published atomically. Existing invoices and price snapshots were preserved.');
    }

    public function storeDraftBasePrice(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        $validated = $request->validate([
            'source_price_key' => ['required', 'string', 'max:128'],
            'amount' => ['required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'starts_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $amountMinor = $this->moneyToMinor((string) $validated['amount']);

        if ($amountMinor < 1) {
            throw ValidationException::withMessages([
                'amount' => 'A draft mandatory base price must be greater than zero.',
            ]);
        }

        $startsAt = CarbonImmutable::parse((string) $validated['starts_at'])->utc();

        try {
            $updatedVersion = $catalogs->replaceDraftBasePrice(
                $version,
                (string) $validated['source_price_key'],
                $amountMinor,
                $startsAt,
                isset($validated['reason']) ? (string) $validated['reason'] : null,
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'draft_base_price' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.draft_base_price_replaced', $updatedVersion, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $updatedVersion->getKey(),
            'version_number' => (int) $updatedVersion->version,
            'source_price_key' => (string) $validated['source_price_key'],
            'replacement_amount_minor' => $amountMinor,
            'starts_at' => $startsAt->toIso8601String(),
            'snapshot_checksum' => $updatedVersion->snapshot_checksum,
            'live_pricing_mutated' => false,
        ]);

        return back()->with('status', 'Base price updated in the draft snapshot only. Validate the draft again before previewing renewal impact.');
    }

    public function storeDraftModuleRule(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        Module $module,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);
        abort_unless($module->is_active, 404);

        $validated = $request->validate([
            'availability' => ['required', Rule::in($this->availabilityValues())],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'trial_access_enabled' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $availability = BusinessTypeModuleAvailability::from((string) $validated['availability']);
        $displayOrder = (int) ($validated['display_order'] ?? 0);
        $trialAccessEnabled = (bool) ($validated['trial_access_enabled'] ?? false);

        try {
            $updatedVersion = $catalogs->setDraftModuleAvailability(
                $version,
                (string) $module->key,
                $availability,
                $displayOrder,
                $trialAccessEnabled,
                isset($validated['reason']) ? (string) $validated['reason'] : null,
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'draft_module_rule' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.draft_module_rule_replaced', $updatedVersion, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $updatedVersion->getKey(),
            'version_number' => (int) $updatedVersion->version,
            'module_id' => (int) $module->getKey(),
            'module_key' => $module->key,
            'availability' => $availability->value,
            'display_order' => $displayOrder,
            'trial_access_enabled' => $trialAccessEnabled,
            'snapshot_checksum' => $updatedVersion->snapshot_checksum,
            'live_pricing_mutated' => false,
        ]);

        return back()->with('status', 'Module availability updated in the draft snapshot only. Validate the draft again before previewing renewal impact.');
    }

    public function storeDraftModulePrice(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        Module $module,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);
        abort_unless($module->is_active, 404);

        $validated = $request->validate([
            'amount' => ['required', 'regex:/^\\d{1,7}(?:\\.\\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        $amountMinor = $this->moneyToMinor((string) $validated['amount']);
        if ($amountMinor < 1) {
            throw ValidationException::withMessages([
                'amount' => 'An industry module price must be positive.',
            ]);
        }

        $startsAt = CarbonImmutable::parse((string) $validated['starts_at'])->utc();
        $endsAt = filled($validated['ends_at'] ?? null)
            ? CarbonImmutable::parse((string) $validated['ends_at'])->utc()
            : null;

        try {
            $updatedVersion = $catalogs->addDraftModulePrice(
                $version,
                (string) $module->key,
                $amountMinor,
                strtoupper((string) $validated['currency']),
                (string) $validated['billing_period'],
                (string) $validated['application_scope'],
                $startsAt,
                $endsAt,
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'draft_module_price' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.draft_module_price_added', $updatedVersion, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $updatedVersion->getKey(),
            'version_number' => (int) $updatedVersion->version,
            'module_id' => (int) $module->getKey(),
            'module_key' => (string) $module->key,
            'amount_minor' => $amountMinor,
            'currency' => strtoupper((string) $validated['currency']),
            'billing_period' => (string) $validated['billing_period'],
            'application_scope' => (string) $validated['application_scope'],
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'snapshot_checksum' => $updatedVersion->snapshot_checksum,
            'live_pricing_mutated' => false,
        ]);

        return back()->with('status', 'Industry module price added to the draft snapshot only. Validate the draft again before renewal preview.');
    }

    public function replaceDraftModulePrice(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        Module $module,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);
        abort_unless($module->is_active, 404);

        $validated = $request->validate([
            'source_price_key' => ['required', 'string', 'max:128'],
            'amount' => ['required', 'regex:/^\\d{1,7}(?:\\.\\d{1,2})?$/'],
            'starts_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $sourcePriceKey = (string) $validated['source_price_key'];
        $sourceRowExists = collect(data_get($version->snapshot, 'module_prices', []))->contains(
            static function ($entry) use ($module, $sourcePriceKey): bool {
                if (!is_array($entry) || (int) data_get($entry, 'module.id') !== (int) $module->getKey()) {
                    return false;
                }

                $price = (array) ($entry['price'] ?? []);

                return (
                    str_starts_with($sourcePriceKey, 'id:')
                    && (int) ($price['id'] ?? 0) === (int) substr($sourcePriceKey, 3)
                ) || (
                    str_starts_with($sourcePriceKey, 'draft:')
                    && (string) ($price['draft_key'] ?? '') === substr($sourcePriceKey, 6)
                );
            },
        );

        if (!$sourceRowExists) {
            throw ValidationException::withMessages([
                'source_price_key' => 'The selected module price does not belong to this draft module.',
            ]);
        }

        $amountMinor = $this->moneyToMinor((string) $validated['amount']);
        if ($amountMinor < 1) {
            throw ValidationException::withMessages([
                'amount' => 'An industry module draft price must be positive.',
            ]);
        }

        $startsAt = CarbonImmutable::parse((string) $validated['starts_at'])->utc();

        try {
            $updatedVersion = $catalogs->replaceDraftModulePrice(
                $version,
                $sourcePriceKey,
                $amountMinor,
                $startsAt,
                isset($validated['reason']) ? (string) $validated['reason'] : null,
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'draft_module_price' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.draft_module_price_replaced', $updatedVersion, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $updatedVersion->getKey(),
            'version_number' => (int) $updatedVersion->version,
            'module_id' => (int) $module->getKey(),
            'module_key' => (string) $module->key,
            'source_price_key' => $sourcePriceKey,
            'replacement_amount_minor' => $amountMinor,
            'starts_at' => $startsAt->toIso8601String(),
            'snapshot_checksum' => $updatedVersion->snapshot_checksum,
            'live_pricing_mutated' => false,
        ]);

        return back()->with('status', 'Industry module price replaced in the draft snapshot only. Validate the draft again before renewal preview.');
    }

    public function storeDraftPriceRule(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'module_keys' => ['nullable', 'array', 'max:50'],
            'module_keys.*' => ['required', 'string', 'max:64', 'distinct'],
            'rule_type' => ['required', Rule::in($this->priceRuleTypeValues())],
            'amount' => ['nullable', 'regex:/^\\d{1,7}(?:\\.\\d{1,2})?$/', 'required_unless:rule_type,percentage_discount'],
            'percentage' => ['nullable', 'regex:/^\\d{1,3}(?:\\.\\d{1,2})?$/', 'required_if:rule_type,percentage_discount'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'priority' => ['required', 'integer', 'min:0', 'max:65535'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'starts_at' => ['required', 'date'],
        ]);

        $moduleKeys = collect($validated['module_keys'] ?? [])
            ->map(static fn ($key): string => trim((string) $key))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $ruleType = BusinessTypePriceRuleType::from((string) $validated['rule_type']);
        $valueMinor = $ruleType === BusinessTypePriceRuleType::PercentageDiscount
            ? null
            : $this->moneyToMinor((string) $validated['amount']);
        $percentageBasisPoints = $ruleType === BusinessTypePriceRuleType::PercentageDiscount
            ? $this->percentageToBasisPoints((string) $validated['percentage'])
            : null;

        if ($percentageBasisPoints !== null && $percentageBasisPoints > 10000) {
            throw ValidationException::withMessages([
                'percentage' => 'The percentage discount cannot exceed 100%.',
            ]);
        }

        $startsAt = CarbonImmutable::parse((string) $validated['starts_at'])->utc();

        try {
            $updatedVersion = $catalogs->addDraftPriceRule(
                $version,
                trim((string) $validated['name']),
                $moduleKeys,
                $ruleType,
                $valueMinor,
                $percentageBasisPoints,
                strtoupper((string) $validated['currency']),
                (string) $validated['billing_period'],
                (string) $validated['application_scope'],
                (int) $validated['priority'],
                $startsAt,
                isset($validated['reason']) ? (string) $validated['reason'] : null,
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'draft_price_rule' => $exception->getMessage(),
            ]);
        }

        $configurationKey = $moduleKeys === []
            ? '*'
            : WorkspaceConfigurationPricingService::configurationKey($moduleKeys);

        $audit->log('platform.commercial_catalog.draft_price_rule_added', $updatedVersion, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $updatedVersion->getKey(),
            'version_number' => (int) $updatedVersion->version,
            'configuration_key' => $configurationKey,
            'module_keys' => $moduleKeys,
            'rule_type' => $ruleType->value,
            'value_minor' => $valueMinor,
            'percentage_basis_points' => $percentageBasisPoints,
            'currency' => strtoupper((string) $validated['currency']),
            'billing_period' => (string) $validated['billing_period'],
            'application_scope' => (string) $validated['application_scope'],
            'priority' => (int) $validated['priority'],
            'starts_at' => $startsAt->toIso8601String(),
            'snapshot_checksum' => $updatedVersion->snapshot_checksum,
            'live_pricing_mutated' => false,
        ]);

        return back()->with('status', 'Group-price rule added to the draft snapshot only. Validate the draft again before previewing renewal impact.');
    }

    public function replaceDraftPriceRule(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        $validated = $request->validate([
            'source_rule_key' => ['required', 'string', 'max:80', 'regex:/^(?:id:[1-9][0-9]*|draft:[a-f0-9]{64})$/D'],
            'amount' => ['nullable', 'regex:/^\\d{1,7}(?:\\.\\d{1,2})?$/'],
            'percentage' => ['nullable', 'regex:/^\\d{1,3}(?:\\.\\d{1,2})?$/'],
            'starts_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $sourceRuleKey = (string) $validated['source_rule_key'];
        $sourceRule = collect(data_get($version->snapshot, 'price_rules', []))->first(
            static function ($rule) use ($sourceRuleKey): bool {
                if (!is_array($rule)) {
                    return false;
                }

                if (str_starts_with($sourceRuleKey, 'id:')) {
                    return (int) ($rule['id'] ?? 0) === (int) substr($sourceRuleKey, 3);
                }

                return (string) ($rule['draft_key'] ?? '') === substr($sourceRuleKey, 6);
            },
        );

        if (!is_array($sourceRule)) {
            throw ValidationException::withMessages([
                'source_rule_key' => 'The selected group-price rule does not belong to this draft.',
            ]);
        }

        $ruleType = BusinessTypePriceRuleType::tryFrom((string) ($sourceRule['rule_type'] ?? ''));
        if (!$ruleType instanceof BusinessTypePriceRuleType) {
            throw ValidationException::withMessages([
                'source_rule_key' => 'The selected group-price rule has an unsupported type.',
            ]);
        }

        if ($ruleType === BusinessTypePriceRuleType::PercentageDiscount) {
            if (blank($validated['percentage'] ?? null) || filled($validated['amount'] ?? null)) {
                throw ValidationException::withMessages([
                    'percentage' => 'Enter a replacement percentage only for this rule.',
                ]);
            }

            $valueMinor = null;
            $percentageBasisPoints = $this->percentageToBasisPoints((string) $validated['percentage']);

            if ($percentageBasisPoints > 10000) {
                throw ValidationException::withMessages([
                    'percentage' => 'The percentage discount cannot exceed 100%.',
                ]);
            }
        } else {
            if (blank($validated['amount'] ?? null) || filled($validated['percentage'] ?? null)) {
                throw ValidationException::withMessages([
                    'amount' => 'Enter a replacement amount only for this rule.',
                ]);
            }

            $valueMinor = $this->moneyToMinor((string) $validated['amount']);
            $percentageBasisPoints = null;
        }

        $startsAt = CarbonImmutable::parse((string) $validated['starts_at'])->utc();

        try {
            $updatedVersion = $catalogs->replaceDraftPriceRule(
                $version,
                $sourceRuleKey,
                $valueMinor,
                $percentageBasisPoints,
                $startsAt,
                isset($validated['reason']) ? (string) $validated['reason'] : null,
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'draft_price_rule' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.draft_price_rule_replaced', $updatedVersion, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $updatedVersion->getKey(),
            'version_number' => (int) $updatedVersion->version,
            'source_rule_key' => $sourceRuleKey,
            'rule_type' => $ruleType->value,
            'replacement_value_minor' => $valueMinor,
            'replacement_percentage_basis_points' => $percentageBasisPoints,
            'starts_at' => $startsAt->toIso8601String(),
            'snapshot_checksum' => $updatedVersion->snapshot_checksum,
            'live_pricing_mutated' => false,
        ]);

        return back()->with('status', 'Group-price rule replacement added to the draft only. Validate the draft again before renewal preview.');
    }

    public function deactivateDraftPriceRule(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        $validated = $request->validate([
            'source_rule_key' => ['required', 'string', 'max:80', 'regex:/^(?:id:[1-9][0-9]*|draft:[a-f0-9]{64})$/D'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $sourceRuleKey = (string) $validated['source_rule_key'];

        try {
            $updatedVersion = $catalogs->deactivateDraftPriceRule(
                $version,
                $sourceRuleKey,
                (string) $validated['reason'],
            );
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'draft_price_rule' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.draft_price_rule_deactivated', $updatedVersion, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $updatedVersion->getKey(),
            'version_number' => (int) $updatedVersion->version,
            'source_rule_key' => $sourceRuleKey,
            'reason' => (string) $validated['reason'],
            'snapshot_checksum' => $updatedVersion->snapshot_checksum,
            'live_pricing_mutated' => false,
        ]);

        return back()->with('status', 'Group-price rule deactivated in the draft only. Its historical row was retained.');
    }

    public function validateVersion(
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        try {
            $report = $catalogs->validateDraft($version);
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'catalog_validation' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.version_validated', $version, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $version->getKey(),
            'version_number' => (int) $version->version,
            'valid' => (bool) $report['valid'],
            'error_count' => count($report['errors']),
            'warning_count' => count($report['warnings']),
            'snapshot_checksum' => $version->snapshot_checksum,
        ]);

        return back()->with('commercial_catalog_validation', [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $version->getKey(),
            'report' => $report,
        ]);
    }

    public function previewRenewalImpact(
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        CommercialCatalogRenewalImpactReplayService $replay,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        try {
            $preview = $catalogs->renewalImpactPreview($version, $replay);
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'renewal_preview' => $exception->getMessage(),
            ]);
        }

        $replayReport = $preview['renewal_replay'];

        $audit->log('platform.commercial_catalog.renewal_impact_previewed', $version, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $version->getKey(),
            'version_number' => (int) $version->version,
            'source_version_id' => $version->source_version_id,
            'source_live_alignment_verified' => (bool) data_get($replayReport, 'source_live_alignment.verified', false),
            'accounts_scanned' => (int) data_get($replayReport, 'summary.accounts_scanned', 0),
            'evaluated_accounts' => (int) data_get($replayReport, 'summary.evaluated_accounts', 0),
            'excluded_accounts' => (int) data_get($replayReport, 'summary.excluded_accounts', 0),
            'currency_totals' => $replayReport['currency_totals'] ?? [],
        ]);

        return back()->with('commercial_catalog_renewal_preview', [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $version->getKey(),
            'preview' => $preview,
        ]);
    }

    public function submitVersion(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $submitted = $catalogs->submitForApproval($version, $actor);
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'catalog_submission' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.version_submitted', $submitted, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $submitted->getKey(),
            'version_number' => (int) $submitted->version,
            'submitted_by_user_id' => (int) $actor->getKey(),
            'snapshot_checksum' => $submitted->snapshot_checksum,
            'renewal_preview_checksum' => data_get($submitted->metadata, 'renewal_impact_preview.evidence_checksum'),
        ]);

        return back()->with('status', 'Catalog version submitted for independent approval.');
    }

    public function approveVersion(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        CommercialCatalogRenewalImpactReplayService $replay,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $approved = $catalogs->approveForReview($version, $actor, $replay);
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'catalog_approval' => $exception->getMessage(),
            ]);
        }

        $evidence = data_get($approved->metadata, 'renewal_impact_preview', []);

        $audit->log('platform.commercial_catalog.version_approved', $approved, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $approved->getKey(),
            'version_number' => (int) $approved->version,
            'submitted_by_user_id' => (int) $approved->submitted_by_user_id,
            'approved_by_user_id' => (int) $actor->getKey(),
            'snapshot_checksum' => $approved->snapshot_checksum,
            'renewal_preview_checksum' => $evidence['evidence_checksum'] ?? null,
            'currency_totals' => $evidence['currency_totals'] ?? [],
            'publication_status' => 'not_published',
        ]);

        return back()->with('status', 'Catalog version approved. Publication remains a separate controlled step.');
    }

    public function rejectVersion(
        Request $request,
        BusinessType $businessType,
        CommercialCatalogVersion $version,
        CommercialCatalogVersionService $catalogs,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $version->business_type_id === (int) $businessType->getKey(), 404);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $rejected = $catalogs->rejectForReview($version, $actor, (string) $validated['reason']);
        } catch (\LogicException $exception) {
            throw ValidationException::withMessages([
                'catalog_rejection' => $exception->getMessage(),
            ]);
        }

        $audit->log('platform.commercial_catalog.version_rejected', $rejected, [
            'business_type_id' => (int) $businessType->getKey(),
            'version_id' => (int) $rejected->getKey(),
            'version_number' => (int) $rejected->version,
            'submitted_by_user_id' => (int) $rejected->submitted_by_user_id,
            'rejected_by_user_id' => (int) $actor->getKey(),
            'reason' => $validated['reason'],
            'snapshot_checksum' => $rejected->snapshot_checksum,
        ]);

        return back()->with('status', 'Catalog version rejected with an auditable reason.');
    }

    public function previewQuote(
        Request $request,
        BusinessType $businessType,
        WorkspaceConfigurationPricingService $pricing,
    ): RedirectResponse {
        $validated = $request->validate([
            'module_ids' => ['nullable', 'array', 'max:50'],
            'module_ids.*' => ['integer', 'distinct', Rule::exists('modules', 'id')->where('is_active', true)],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'for_renewal' => ['nullable', 'boolean'],
        ]);

        $moduleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $quote = $pricing->quote(
            $businessType,
            $moduleIds,
            strtoupper($validated['currency']),
            $validated['billing_period'],
            now()->toImmutable(),
            (bool) ($validated['for_renewal'] ?? false),
        );

        return back()->with('commercial_catalog_preview', [
            'business_type_id' => (int) $businessType->getKey(),
            'module_ids' => $moduleIds,
            'quote' => $quote,
        ]);
    }

    public function storeBasePrice(
        Request $request,
        BusinessType $businessType,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'is_complimentary' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $amountMinor = $this->moneyToMinor((string) $validated['amount']);
        $isComplimentary = $request->boolean('is_complimentary');
        $reason = trim((string) ($validated['reason'] ?? ''));

        if (
            ($isComplimentary && ($amountMinor !== 0 || $reason === ''))
            || (!$isComplimentary && $amountMinor < 1)
        ) {
            throw ValidationException::withMessages([
                'amount' => $isComplimentary
                    ? 'A complimentary base price must be zero and include an administrative reason.'
                    : 'A mandatory industry base price must be greater than zero unless explicitly approved as complimentary.',
            ]);
        }

        [$startsAt, $endsAt] = $this->dateWindow($validated);
        $currency = strtoupper($validated['currency']);
        $price = DB::transaction(function () use (
            $businessType,
            $currency,
            $validated,
            $startsAt,
            $endsAt,
            $amountMinor,
            $isComplimentary,
            $reason,
            $request,
        ): BusinessTypePrice {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();

            $this->assertNoOverlappingWindow(
                BusinessTypePrice::query()
                    ->where('business_type_id', $businessType->getKey())
                    ->where('currency', $currency)
                    ->where('billing_period', $validated['billing_period'])
                    ->whereIn('application_scope', $this->overlappingScopes($validated['application_scope'])),
                $startsAt,
                $endsAt,
                'A base price already overlaps this currency, billing period and application scope. Deactivate it or choose a non-overlapping effective date.',
            );

            return BusinessTypePrice::query()->create([
                'business_type_id' => $businessType->getKey(),
                'currency' => $currency,
                'billing_period' => $validated['billing_period'],
                'amount_minor' => $amountMinor,
                'is_complimentary' => $isComplimentary,
                'reason' => $reason !== '' ? $reason : null,
                'application_scope' => $validated['application_scope'],
                'is_active' => true,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by_user_id' => $request->user()?->getKey(),
                'metadata' => [
                    'created_via' => 'platform_commercial_catalog',
                ],
            ]);
        });

        $audit->log('platform.industry_base_price_created', $price, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'price_id' => (int) $price->getKey(),
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'billing_period' => $price->billing_period,
            'is_complimentary' => $isComplimentary,
            'reason' => $price->reason,
            'application_scope' => $price->application_scope,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
        ]);

        return back()->with('status', 'Industry base price version created successfully.');
    }

    public function storeModuleRule(
        Request $request,
        BusinessType $businessType,
        Module $module,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'availability' => ['required', Rule::in($this->availabilityValues())],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'trial_access_enabled' => ['nullable', 'boolean'],
        ]);

        abort_unless($module->is_active, 404);

        $availability = BusinessTypeModuleAvailability::from($validated['availability']);
        $trialAccessEnabled = (bool) ($validated['trial_access_enabled'] ?? false);

        if ($trialAccessEnabled && $availability !== BusinessTypeModuleAvailability::OptionalPaid) {
            throw ValidationException::withMessages([
                'trial_access_enabled' => 'Temporary trial access can only be enabled for optional paid modules.',
            ]);
        }

        if ($module->is_core && $availability !== BusinessTypeModuleAvailability::Included) {
            throw ValidationException::withMessages([
                'availability' => 'Core modules must remain included in the industry base subscription.',
            ]);
        }

        $existing = BusinessTypeModuleRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $module->getKey())
            ->first();

        $before = $existing?->only(['availability', 'display_order', 'trial_access_enabled', 'metadata']);

        $rule = DB::transaction(function () use (
            $businessType,
            $module,
            $availability,
            $trialAccessEnabled,
            $validated,
        ): BusinessTypeModuleRule {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();
            Module::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();

            return BusinessTypeModuleRule::query()->updateOrCreate(
                [
                    'business_type_id' => $businessType->getKey(),
                    'module_id' => $module->getKey(),
                ],
                [
                    'availability' => $availability,
                    'display_order' => (int) ($validated['display_order'] ?? 0),
                    'trial_access_enabled' => $trialAccessEnabled,
                ],
            );
        });

        $audit->log('platform.industry_module_rule_updated', $rule, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'module_id' => (int) $module->getKey(),
            'module_key' => $module->key,
            'before' => $before,
            'after' => [
                'availability' => $availability->value,
                'display_order' => (int) ($validated['display_order'] ?? 0),
                'trial_access_enabled' => $trialAccessEnabled,
            ],
        ]);

        return back()->with('status', 'Industry module availability and trial policy updated successfully.');
    }

    public function storeModulePrice(
        Request $request,
        BusinessType $businessType,
        Module $module,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless($module->is_active && !$module->is_core, 404);

        $validated = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $moduleRule = BusinessTypeModuleRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $module->getKey())
            ->first();

        if ($moduleRule?->availability !== BusinessTypeModuleAvailability::OptionalPaid) {
            throw ValidationException::withMessages([
                'amount' => 'Set this module to Optional paid for the selected industry before configuring its price override.',
            ]);
        }

        $amountMinor = $this->moneyToMinor((string) $validated['amount']);

        if ($amountMinor < 1) {
            throw ValidationException::withMessages([
                'amount' => 'An optional paid module must have a positive price.',
            ]);
        }

        [$startsAt, $endsAt] = $this->dateWindow($validated);
        $currency = strtoupper($validated['currency']);

        $price = DB::transaction(function () use (
            $businessType,
            $module,
            $currency,
            $validated,
            $startsAt,
            $endsAt,
            $amountMinor,
            $request,
        ): BusinessTypeModulePrice {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();
            Module::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();

            $this->assertNoOverlappingWindow(
                BusinessTypeModulePrice::query()
                    ->where('business_type_id', $businessType->getKey())
                    ->where('module_id', $module->getKey())
                    ->where('currency', $currency)
                    ->where('billing_period', $validated['billing_period'])
                    ->whereIn('application_scope', $this->overlappingScopes($validated['application_scope'])),
                $startsAt,
                $endsAt,
                'An industry-specific module price already overlaps this currency, billing period and application scope.',
            );

            return BusinessTypeModulePrice::query()->create([
                'business_type_id' => $businessType->getKey(),
                'module_id' => $module->getKey(),
                'currency' => $currency,
                'billing_period' => $validated['billing_period'],
                'amount_minor' => $amountMinor,
                'application_scope' => $validated['application_scope'],
                'is_active' => true,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by_user_id' => $request->user()?->getKey(),
                'metadata' => [
                    'created_via' => 'platform_commercial_catalog',
                ],
            ]);
        });

        $audit->log('platform.industry_module_price_created', $price, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'module_id' => (int) $module->getKey(),
            'module_key' => $module->key,
            'price_id' => (int) $price->getKey(),
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'billing_period' => $price->billing_period,
            'application_scope' => $price->application_scope,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
        ]);

        return back()->with('status', 'Industry-specific module price version created successfully.');
    }

    public function storePriceRule(
        Request $request,
        BusinessType $businessType,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'module_ids' => ['nullable', 'array', 'max:50'],
            'module_ids.*' => ['integer', 'distinct', Rule::exists('modules', 'id')->where('is_active', true)],
            'rule_type' => ['required', Rule::in($this->priceRuleTypeValues())],
            'amount' => ['nullable', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/', 'required_unless:rule_type,percentage_discount'],
            'percentage' => ['nullable', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/', 'required_if:rule_type,percentage_discount'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'priority' => ['required', 'integer', 'min:0', 'max:65535'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $ruleType = BusinessTypePriceRuleType::from($validated['rule_type']);
        $moduleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $selectedModules = $moduleIds === []
            ? collect()
            : Module::query()->whereIn('id', $moduleIds)->orderBy('key')->get();

        if ($selectedModules->count() !== count($moduleIds)) {
            throw ValidationException::withMessages([
                'module_ids' => 'One or more modules are unavailable.',
            ]);
        }

        foreach ($selectedModules as $module) {
            $moduleRule = BusinessTypeModuleRule::query()
                ->where('business_type_id', $businessType->getKey())
                ->where('module_id', $module->getKey())
                ->first();

            if ($module->is_core || $moduleRule?->availability !== BusinessTypeModuleAvailability::OptionalPaid) {
                throw ValidationException::withMessages([
                    'module_ids' => 'Group price rules can only include optional paid modules explicitly enabled for this industry.',
                ]);
            }
        }

        $moduleKeys = $selectedModules->pluck('key')->all();
        sort($moduleKeys);
        $configurationKey = $moduleKeys === []
            ? '*'
            : WorkspaceConfigurationPricingService::configurationKey($moduleKeys);

        $amountMinor = null;
        $percentageBasisPoints = null;

        if ($ruleType === BusinessTypePriceRuleType::PercentageDiscount) {
            $percentageBasisPoints = $this->percentageToBasisPoints((string) $validated['percentage']);

            if ($percentageBasisPoints > 10000) {
                throw ValidationException::withMessages([
                    'percentage' => 'The percentage discount cannot exceed 100%.',
                ]);
            }
        } else {
            $amountMinor = $this->moneyToMinor((string) $validated['amount']);
        }

        $reason = trim((string) ($validated['reason'] ?? ''));

        if (
            $ruleType === BusinessTypePriceRuleType::FixedFinalPrice
            && $amountMinor === 0
            && $reason === ''
        ) {
            throw ValidationException::withMessages([
                'reason' => 'A zero-price group offer requires an explicit administrative reason.',
            ]);
        }

        [$startsAt, $endsAt] = $this->dateWindow($validated);
        $currency = strtoupper($validated['currency']);

        $rule = DB::transaction(function () use (
            $businessType,
            $configurationKey,
            $currency,
            $validated,
            $startsAt,
            $endsAt,
            $moduleKeys,
            $ruleType,
            $amountMinor,
            $percentageBasisPoints,
            $reason,
            $request,
        ): BusinessTypePriceRule {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();

            $this->assertNoOverlappingWindow(
                BusinessTypePriceRule::query()
                    ->where('business_type_id', $businessType->getKey())
                    ->where('configuration_key', $configurationKey)
                    ->where('currency', $currency)
                    ->where('billing_period', $validated['billing_period'])
                    ->where('priority', (int) $validated['priority'])
                    ->whereIn('application_scope', $this->overlappingScopes($validated['application_scope'])),
                $startsAt,
                $endsAt,
                'A group pricing rule with the same configuration and priority already overlaps this effective date range.',
            );

            return BusinessTypePriceRule::query()->create([
                'business_type_id' => $businessType->getKey(),
                'name' => trim($validated['name']),
                'configuration_key' => $configurationKey,
                'module_keys' => $moduleKeys,
                'rule_type' => $ruleType,
                'value_minor' => $amountMinor,
                'percentage_basis_points' => $percentageBasisPoints,
                'currency' => $currency,
                'billing_period' => $validated['billing_period'],
                'application_scope' => $validated['application_scope'],
                'priority' => (int) $validated['priority'],
                'is_active' => true,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by_user_id' => $request->user()?->getKey(),
                'metadata' => [
                    'reason' => $reason !== '' ? $reason : null,
                    'created_via' => 'platform_commercial_catalog',
                ],
            ]);
        });

        $audit->log('platform.industry_group_price_rule_created', $rule, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'price_rule_id' => (int) $rule->getKey(),
            'name' => $rule->name,
            'configuration_key' => $configurationKey,
            'module_keys' => $moduleKeys,
            'rule_type' => $ruleType->value,
            'value_minor' => $amountMinor,
            'percentage_basis_points' => $percentageBasisPoints,
            'currency' => $currency,
            'billing_period' => $rule->billing_period,
            'application_scope' => $rule->application_scope,
            'priority' => (int) $rule->priority,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'reason' => $reason !== '' ? $reason : null,
        ]);

        return back()->with('status', 'Group pricing rule created successfully.');
    }

    public function deactivateBasePrice(
        BusinessType $businessType,
        BusinessTypePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_base_price_deactivated');
    }

    public function deactivateModulePrice(
        BusinessType $businessType,
        BusinessTypeModulePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_module_price_deactivated');
    }

    public function deactivatePriceRule(
        BusinessType $businessType,
        BusinessTypePriceRule $rule,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $rule->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($rule, $audit, 'platform.industry_group_price_rule_deactivated');
    }

    private function deactivate(
        BusinessTypePrice|BusinessTypeModulePrice|BusinessTypePriceRule $record,
        AuditLogger $audit,
        string $event,
    ): RedirectResponse {
        if (!$record->is_active) {
            return back()->with('status', 'Catalog record is already inactive.');
        }

        $before = $record->only([
            'business_type_id',
            'module_id',
            'name',
            'configuration_key',
            'rule_type',
            'amount_minor',
            'value_minor',
            'percentage_basis_points',
            'currency',
            'billing_period',
            'application_scope',
            'priority',
            'is_complimentary',
            'reason',
            'starts_at',
            'ends_at',
        ]);

        $record->forceFill(['is_active' => false])->save();

        $audit->log($event, $record, [
            'before' => $before,
            'after' => ['is_active' => false],
            'record_id' => (int) $record->getKey(),
        ]);

        return back()->with('status', 'Catalog record deactivated. Historical data has been preserved.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function dateWindow(array $validated): array
    {
        throw ValidationException::withMessages([
            'commercial_catalog' => 'Direct live catalog writes are disabled. Create or amend a detached catalog draft, complete validation and independent review, then publish the approved version.',
        ]);
    }

    private function deactivate(
        BusinessTypePrice|BusinessTypeModulePrice|BusinessTypePriceRule $record,
        AuditLogger $audit,
        string $event,
    ): RedirectResponse {
        if (!$record->is_active) {
            return back()->with('status', 'Catalog record is already inactive.');
        }

        $before = $record->only([
            'business_type_id',
            'module_id',
            'name',
            'configuration_key',
            'rule_type',
            'amount_minor',
            'value_minor',
            'percentage_basis_points',
            'currency',
            'billing_period',
            'application_scope',
            'priority',
            'is_complimentary',
            'reason',
            'starts_at',
            'ends_at',
        ]);

        $record->forceFill(['is_active' => false])->save();

        $audit->log($event, $record, [
            'before' => $before,
            'after' => ['is_active' => false],
            'record_id' => (int) $record->getKey(),
        ]);

        return back()->with('status', 'Catalog record deactivated. Historical data has been preserved.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function dateWindow(array $validated): array
    {
        throw ValidationException::withMessages([
            'commercial_catalog' => 'Direct live catalog writes are disabled. Create or amend a detached catalog draft, complete validation and independent review, then publish the approved version.',
        ]);
    }

    public function deactivateBasePrice(
        BusinessType $businessType,
        BusinessTypePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_base_price_deactivated');
    }

    public function deactivateModulePrice(
        BusinessType $businessType,
        BusinessTypeModulePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_module_price_deactivated');
    }

    public function deactivatePriceRule(
        BusinessType $businessType,
        BusinessTypePriceRule $rule,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $rule->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($rule, $audit, 'platform.industry_group_price_rule_deactivated');
    }

    private function deactivate(
        BusinessTypePrice|BusinessTypeModulePrice|BusinessTypePriceRule $record,
        AuditLogger $audit,
        string $event,
    ): RedirectResponse {
        if (!$record->is_active) {
            return back()->with('status', 'Catalog record is already inactive.');
        }

        $before = $record->only([
            'business_type_id',
            'module_id',
            'name',
            'configuration_key',
            'rule_type',
            'amount_minor',
            'value_minor',
            'percentage_basis_points',
            'currency',
            'billing_period',
            'application_scope',
            'priority',
            'is_complimentary',
            'reason',
            'starts_at',
            'ends_at',
        ]);

        $record->forceFill(['is_active' => false])->save();

        $audit->log($event, $record, [
            'before' => $before,
            'after' => ['is_active' => false],
            'record_id' => (int) $record->getKey(),
        ]);

        return back()->with('status', 'Catalog record deactivated. Historical data has been preserved.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function dateWindow(array $validated): array
    {
        throw ValidationException::withMessages([
            'commercial_catalog' => 'Direct live catalog writes are disabled. Create or amend a detached catalog draft, complete validation and independent review, then publish the approved version.',
        ]);
    }

    public function deactivatePriceRule(
        BusinessType $businessType,
        BusinessTypePriceRule $rule,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $rule->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($rule, $audit, 'platform.industry_group_price_rule_deactivated');
    }

    private function deactivate(
        BusinessTypePrice|BusinessTypeModulePrice|BusinessTypePriceRule $record,
        AuditLogger $audit,
        string $event,
    ): RedirectResponse {
        if (!$record->is_active) {
            return back()->with('status', 'Catalog record is already inactive.');
        }

        $before = $record->only([
            'business_type_id',
            'module_id',
            'name',
            'configuration_key',
            'rule_type',
            'amount_minor',
            'value_minor',
            'percentage_basis_points',
            'currency',
            'billing_period',
            'application_scope',
            'priority',
            'is_complimentary',
            'reason',
            'starts_at',
            'ends_at',
        ]);

        $record->forceFill(['is_active' => false])->save();

        $audit->log($event, $record, [
            'before' => $before,
            'after' => ['is_active' => false],
            'record_id' => (int) $record->getKey(),
        ]);

        return back()->with('status', 'Catalog record deactivated. Historical data has been preserved.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function dateWindow(array $validated): array
    {
        throw ValidationException::withMessages([
            'commercial_catalog' => 'Direct live catalog writes are disabled. Create or amend a detached catalog draft, complete validation and independent review, then publish the approved version.',
        ]);
    }

    public function storePriceRule(
        Request $request,
        BusinessType $businessType,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'module_ids' => ['nullable', 'array', 'max:50'],
            'module_ids.*' => ['integer', 'distinct', Rule::exists('modules', 'id')->where('is_active', true)],
            'rule_type' => ['required', Rule::in($this->priceRuleTypeValues())],
            'amount' => ['nullable', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/', 'required_unless:rule_type,percentage_discount'],
            'percentage' => ['nullable', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/', 'required_if:rule_type,percentage_discount'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'priority' => ['required', 'integer', 'min:0', 'max:65535'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $ruleType = BusinessTypePriceRuleType::from($validated['rule_type']);
        $moduleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $selectedModules = $moduleIds === []
            ? collect()
            : Module::query()->whereIn('id', $moduleIds)->orderBy('key')->get();

        if ($selectedModules->count() !== count($moduleIds)) {
            throw ValidationException::withMessages([
                'module_ids' => 'One or more modules are unavailable.',
            ]);
        }

        foreach ($selectedModules as $module) {
            $moduleRule = BusinessTypeModuleRule::query()
                ->where('business_type_id', $businessType->getKey())
                ->where('module_id', $module->getKey())
                ->first();

            if ($module->is_core || $moduleRule?->availability !== BusinessTypeModuleAvailability::OptionalPaid) {
                throw ValidationException::withMessages([
                    'module_ids' => 'Group price rules can only include optional paid modules explicitly enabled for this industry.',
                ]);
            }
        }

        $moduleKeys = $selectedModules->pluck('key')->all();
        sort($moduleKeys);
        $configurationKey = $moduleKeys === []
            ? '*'
            : WorkspaceConfigurationPricingService::configurationKey($moduleKeys);

        $amountMinor = null;
        $percentageBasisPoints = null;

        if ($ruleType === BusinessTypePriceRuleType::PercentageDiscount) {
            $percentageBasisPoints = $this->percentageToBasisPoints((string) $validated['percentage']);

            if ($percentageBasisPoints > 10000) {
                throw ValidationException::withMessages([
                    'percentage' => 'The percentage discount cannot exceed 100%.',
                ]);
            }
        } else {
            $amountMinor = $this->moneyToMinor((string) $validated['amount']);
        }

        $reason = trim((string) ($validated['reason'] ?? ''));

        if (
            $ruleType === BusinessTypePriceRuleType::FixedFinalPrice
            && $amountMinor === 0
            && $reason === ''
        ) {
            throw ValidationException::withMessages([
                'reason' => 'A zero-price group offer requires an explicit administrative reason.',
            ]);
        }

        [$startsAt, $endsAt] = $this->dateWindow($validated);
        $currency = strtoupper($validated['currency']);

        $rule = DB::transaction(function () use (
            $businessType,
            $configurationKey,
            $currency,
            $validated,
            $startsAt,
            $endsAt,
            $moduleKeys,
            $ruleType,
            $amountMinor,
            $percentageBasisPoints,
            $reason,
            $request,
        ): BusinessTypePriceRule {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();

            $this->assertNoOverlappingWindow(
                BusinessTypePriceRule::query()
                    ->where('business_type_id', $businessType->getKey())
                    ->where('configuration_key', $configurationKey)
                    ->where('currency', $currency)
                    ->where('billing_period', $validated['billing_period'])
                    ->where('priority', (int) $validated['priority'])
                    ->whereIn('application_scope', $this->overlappingScopes($validated['application_scope'])),
                $startsAt,
                $endsAt,
                'A group pricing rule with the same configuration and priority already overlaps this effective date range.',
            );

            return BusinessTypePriceRule::query()->create([
                'business_type_id' => $businessType->getKey(),
                'name' => trim($validated['name']),
                'configuration_key' => $configurationKey,
                'module_keys' => $moduleKeys,
                'rule_type' => $ruleType,
                'value_minor' => $amountMinor,
                'percentage_basis_points' => $percentageBasisPoints,
                'currency' => $currency,
                'billing_period' => $validated['billing_period'],
                'application_scope' => $validated['application_scope'],
                'priority' => (int) $validated['priority'],
                'is_active' => true,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by_user_id' => $request->user()?->getKey(),
                'metadata' => [
                    'reason' => $reason !== '' ? $reason : null,
                    'created_via' => 'platform_commercial_catalog',
                ],
            ]);
        });

        $audit->log('platform.industry_group_price_rule_created', $rule, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'price_rule_id' => (int) $rule->getKey(),
            'name' => $rule->name,
            'configuration_key' => $configurationKey,
            'module_keys' => $moduleKeys,
            'rule_type' => $ruleType->value,
            'value_minor' => $amountMinor,
            'percentage_basis_points' => $percentageBasisPoints,
            'currency' => $currency,
            'billing_period' => $rule->billing_period,
            'application_scope' => $rule->application_scope,
            'priority' => (int) $rule->priority,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'reason' => $reason !== '' ? $reason : null,
        ]);

        return back()->with('status', 'Group pricing rule created successfully.');
    }

    public function deactivateBasePrice(
        BusinessType $businessType,
        BusinessTypePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_base_price_deactivated');
    }

    public function deactivateModulePrice(
        BusinessType $businessType,
        BusinessTypeModulePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_module_price_deactivated');
    }

    public function deactivatePriceRule(
        BusinessType $businessType,
        BusinessTypePriceRule $rule,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $rule->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($rule, $audit, 'platform.industry_group_price_rule_deactivated');
    }

    private function deactivate(
        BusinessTypePrice|BusinessTypeModulePrice|BusinessTypePriceRule $record,
        AuditLogger $audit,
        string $event,
    ): RedirectResponse {
        if (!$record->is_active) {
            return back()->with('status', 'Catalog record is already inactive.');
        }

        $before = $record->only([
            'business_type_id',
            'module_id',
            'name',
            'configuration_key',
            'rule_type',
            'amount_minor',
            'value_minor',
            'percentage_basis_points',
            'currency',
            'billing_period',
            'application_scope',
            'priority',
            'is_complimentary',
            'reason',
            'starts_at',
            'ends_at',
        ]);

        $record->forceFill(['is_active' => false])->save();

        $audit->log($event, $record, [
            'before' => $before,
            'after' => ['is_active' => false],
            'record_id' => (int) $record->getKey(),
        ]);

        return back()->with('status', 'Catalog record deactivated. Historical data has been preserved.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function dateWindow(array $validated): array
    {
        throw ValidationException::withMessages([
            'commercial_catalog' => 'Direct live catalog writes are disabled. Create or amend a detached catalog draft, complete validation and independent review, then publish the approved version.',
        ]);
    }

    public function storeModulePrice(
        Request $request,
        BusinessType $businessType,
        Module $module,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless($module->is_active && !$module->is_core, 404);

        $validated = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $moduleRule = BusinessTypeModuleRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $module->getKey())
            ->first();

        if ($moduleRule?->availability !== BusinessTypeModuleAvailability::OptionalPaid) {
            throw ValidationException::withMessages([
                'amount' => 'Set this module to Optional paid for the selected industry before configuring its price override.',
            ]);
        }

        $amountMinor = $this->moneyToMinor((string) $validated['amount']);

        if ($amountMinor < 1) {
            throw ValidationException::withMessages([
                'amount' => 'An optional paid module must have a positive price.',
            ]);
        }

        [$startsAt, $endsAt] = $this->dateWindow($validated);
        $currency = strtoupper($validated['currency']);

        $price = DB::transaction(function () use (
            $businessType,
            $module,
            $currency,
            $validated,
            $startsAt,
            $endsAt,
            $amountMinor,
            $request,
        ): BusinessTypeModulePrice {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();
            Module::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();

            $this->assertNoOverlappingWindow(
                BusinessTypeModulePrice::query()
                    ->where('business_type_id', $businessType->getKey())
                    ->where('module_id', $module->getKey())
                    ->where('currency', $currency)
                    ->where('billing_period', $validated['billing_period'])
                    ->whereIn('application_scope', $this->overlappingScopes($validated['application_scope'])),
                $startsAt,
                $endsAt,
                'An industry-specific module price already overlaps this currency, billing period and application scope.',
            );

            return BusinessTypeModulePrice::query()->create([
                'business_type_id' => $businessType->getKey(),
                'module_id' => $module->getKey(),
                'currency' => $currency,
                'billing_period' => $validated['billing_period'],
                'amount_minor' => $amountMinor,
                'application_scope' => $validated['application_scope'],
                'is_active' => true,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by_user_id' => $request->user()?->getKey(),
                'metadata' => [
                    'created_via' => 'platform_commercial_catalog',
                ],
            ]);
        });

        $audit->log('platform.industry_module_price_created', $price, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'module_id' => (int) $module->getKey(),
            'module_key' => $module->key,
            'price_id' => (int) $price->getKey(),
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'billing_period' => $price->billing_period,
            'application_scope' => $price->application_scope,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
        ]);

        return back()->with('status', 'Industry-specific module price version created successfully.');
    }

    public function storePriceRule(
        Request $request,
        BusinessType $businessType,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'module_ids' => ['nullable', 'array', 'max:50'],
            'module_ids.*' => ['integer', 'distinct', Rule::exists('modules', 'id')->where('is_active', true)],
            'rule_type' => ['required', Rule::in($this->priceRuleTypeValues())],
            'amount' => ['nullable', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/', 'required_unless:rule_type,percentage_discount'],
            'percentage' => ['nullable', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/', 'required_if:rule_type,percentage_discount'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'priority' => ['required', 'integer', 'min:0', 'max:65535'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $ruleType = BusinessTypePriceRuleType::from($validated['rule_type']);
        $moduleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $selectedModules = $moduleIds === []
            ? collect()
            : Module::query()->whereIn('id', $moduleIds)->orderBy('key')->get();

        if ($selectedModules->count() !== count($moduleIds)) {
            throw ValidationException::withMessages([
                'module_ids' => 'One or more modules are unavailable.',
            ]);
        }

        foreach ($selectedModules as $module) {
            $moduleRule = BusinessTypeModuleRule::query()
                ->where('business_type_id', $businessType->getKey())
                ->where('module_id', $module->getKey())
                ->first();

            if ($module->is_core || $moduleRule?->availability !== BusinessTypeModuleAvailability::OptionalPaid) {
                throw ValidationException::withMessages([
                    'module_ids' => 'Group price rules can only include optional paid modules explicitly enabled for this industry.',
                ]);
            }
        }

        $moduleKeys = $selectedModules->pluck('key')->all();
        sort($moduleKeys);
        $configurationKey = $moduleKeys === []
            ? '*'
            : WorkspaceConfigurationPricingService::configurationKey($moduleKeys);

        $amountMinor = null;
        $percentageBasisPoints = null;

        if ($ruleType === BusinessTypePriceRuleType::PercentageDiscount) {
            $percentageBasisPoints = $this->percentageToBasisPoints((string) $validated['percentage']);

            if ($percentageBasisPoints > 10000) {
                throw ValidationException::withMessages([
                    'percentage' => 'The percentage discount cannot exceed 100%.',
                ]);
            }
        } else {
            $amountMinor = $this->moneyToMinor((string) $validated['amount']);
        }

        $reason = trim((string) ($validated['reason'] ?? ''));

        if (
            $ruleType === BusinessTypePriceRuleType::FixedFinalPrice
            && $amountMinor === 0
            && $reason === ''
        ) {
            throw ValidationException::withMessages([
                'reason' => 'A zero-price group offer requires an explicit administrative reason.',
            ]);
        }

        [$startsAt, $endsAt] = $this->dateWindow($validated);
        $currency = strtoupper($validated['currency']);

        $rule = DB::transaction(function () use (
            $businessType,
            $configurationKey,
            $currency,
            $validated,
            $startsAt,
            $endsAt,
            $moduleKeys,
            $ruleType,
            $amountMinor,
            $percentageBasisPoints,
            $reason,
            $request,
        ): BusinessTypePriceRule {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();

            $this->assertNoOverlappingWindow(
                BusinessTypePriceRule::query()
                    ->where('business_type_id', $businessType->getKey())
                    ->where('configuration_key', $configurationKey)
                    ->where('currency', $currency)
                    ->where('billing_period', $validated['billing_period'])
                    ->where('priority', (int) $validated['priority'])
                    ->whereIn('application_scope', $this->overlappingScopes($validated['application_scope'])),
                $startsAt,
                $endsAt,
                'A group pricing rule with the same configuration and priority already overlaps this effective date range.',
            );

            return BusinessTypePriceRule::query()->create([
                'business_type_id' => $businessType->getKey(),
                'name' => trim($validated['name']),
                'configuration_key' => $configurationKey,
                'module_keys' => $moduleKeys,
                'rule_type' => $ruleType,
                'value_minor' => $amountMinor,
                'percentage_basis_points' => $percentageBasisPoints,
                'currency' => $currency,
                'billing_period' => $validated['billing_period'],
                'application_scope' => $validated['application_scope'],
                'priority' => (int) $validated['priority'],
                'is_active' => true,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by_user_id' => $request->user()?->getKey(),
                'metadata' => [
                    'reason' => $reason !== '' ? $reason : null,
                    'created_via' => 'platform_commercial_catalog',
                ],
            ]);
        });

        $audit->log('platform.industry_group_price_rule_created', $rule, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'price_rule_id' => (int) $rule->getKey(),
            'name' => $rule->name,
            'configuration_key' => $configurationKey,
            'module_keys' => $moduleKeys,
            'rule_type' => $ruleType->value,
            'value_minor' => $amountMinor,
            'percentage_basis_points' => $percentageBasisPoints,
            'currency' => $currency,
            'billing_period' => $rule->billing_period,
            'application_scope' => $rule->application_scope,
            'priority' => (int) $rule->priority,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'reason' => $reason !== '' ? $reason : null,
        ]);

        return back()->with('status', 'Group pricing rule created successfully.');
    }

    public function deactivateBasePrice(
        BusinessType $businessType,
        BusinessTypePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_base_price_deactivated');
    }

    public function deactivateModulePrice(
        BusinessType $businessType,
        BusinessTypeModulePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_module_price_deactivated');
    }

    public function deactivatePriceRule(
        BusinessType $businessType,
        BusinessTypePriceRule $rule,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $rule->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($rule, $audit, 'platform.industry_group_price_rule_deactivated');
    }

    private function deactivate(
        BusinessTypePrice|BusinessTypeModulePrice|BusinessTypePriceRule $record,
        AuditLogger $audit,
        string $event,
    ): RedirectResponse {
        if (!$record->is_active) {
            return back()->with('status', 'Catalog record is already inactive.');
        }

        $before = $record->only([
            'business_type_id',
            'module_id',
            'name',
            'configuration_key',
            'rule_type',
            'amount_minor',
            'value_minor',
            'percentage_basis_points',
            'currency',
            'billing_period',
            'application_scope',
            'priority',
            'is_complimentary',
            'reason',
            'starts_at',
            'ends_at',
        ]);

        $record->forceFill(['is_active' => false])->save();

        $audit->log($event, $record, [
            'before' => $before,
            'after' => ['is_active' => false],
            'record_id' => (int) $record->getKey(),
        ]);

        return back()->with('status', 'Catalog record deactivated. Historical data has been preserved.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function dateWindow(array $validated): array
    {
        throw ValidationException::withMessages([
            'commercial_catalog' => 'Direct live catalog writes are disabled. Create or amend a detached catalog draft, complete validation and independent review, then publish the approved version.',
        ]);
    }

    public function deactivateModulePrice(
        BusinessType $businessType,
        BusinessTypeModulePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_module_price_deactivated');
    }

    public function deactivatePriceRule(
        BusinessType $businessType,
        BusinessTypePriceRule $rule,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $rule->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($rule, $audit, 'platform.industry_group_price_rule_deactivated');
    }

    private function deactivate(
        BusinessTypePrice|BusinessTypeModulePrice|BusinessTypePriceRule $record,
        AuditLogger $audit,
        string $event,
    ): RedirectResponse {
        if (!$record->is_active) {
            return back()->with('status', 'Catalog record is already inactive.');
        }

        $before = $record->only([
            'business_type_id',
            'module_id',
            'name',
            'configuration_key',
            'rule_type',
            'amount_minor',
            'value_minor',
            'percentage_basis_points',
            'currency',
            'billing_period',
            'application_scope',
            'priority',
            'is_complimentary',
            'reason',
            'starts_at',
            'ends_at',
        ]);

        $record->forceFill(['is_active' => false])->save();

        $audit->log($event, $record, [
            'before' => $before,
            'after' => ['is_active' => false],
            'record_id' => (int) $record->getKey(),
        ]);

        return back()->with('status', 'Catalog record deactivated. Historical data has been preserved.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function dateWindow(array $validated): array
    {
        throw ValidationException::withMessages([
            'commercial_catalog' => 'Direct live catalog writes are disabled. Create or amend a detached catalog draft, complete validation and independent review, then publish the approved version.',
        ]);
    }

    public function storeModuleRule(
        Request $request,
        BusinessType $businessType,
        Module $module,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'availability' => ['required', Rule::in($this->availabilityValues())],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'trial_access_enabled' => ['nullable', 'boolean'],
        ]);

        abort_unless($module->is_active, 404);

        $availability = BusinessTypeModuleAvailability::from($validated['availability']);
        $trialAccessEnabled = (bool) ($validated['trial_access_enabled'] ?? false);

        if ($trialAccessEnabled && $availability !== BusinessTypeModuleAvailability::OptionalPaid) {
            throw ValidationException::withMessages([
                'trial_access_enabled' => 'Temporary trial access can only be enabled for optional paid modules.',
            ]);
        }

        if ($module->is_core && $availability !== BusinessTypeModuleAvailability::Included) {
            throw ValidationException::withMessages([
                'availability' => 'Core modules must remain included in the industry base subscription.',
            ]);
        }

        $existing = BusinessTypeModuleRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $module->getKey())
            ->first();

        $before = $existing?->only(['availability', 'display_order', 'trial_access_enabled', 'metadata']);

        $rule = DB::transaction(function () use (
            $businessType,
            $module,
            $availability,
            $trialAccessEnabled,
            $validated,
        ): BusinessTypeModuleRule {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();
            Module::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();

            return BusinessTypeModuleRule::query()->updateOrCreate(
                [
                    'business_type_id' => $businessType->getKey(),
                    'module_id' => $module->getKey(),
                ],
                [
                    'availability' => $availability,
                    'display_order' => (int) ($validated['display_order'] ?? 0),
                    'trial_access_enabled' => $trialAccessEnabled,
                ],
            );
        });

        $audit->log('platform.industry_module_rule_updated', $rule, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'module_id' => (int) $module->getKey(),
            'module_key' => $module->key,
            'before' => $before,
            'after' => [
                'availability' => $availability->value,
                'display_order' => (int) ($validated['display_order'] ?? 0),
                'trial_access_enabled' => $trialAccessEnabled,
            ],
        ]);

        return back()->with('status', 'Industry module availability and trial policy updated successfully.');
    }

    public function storeModulePrice(
        Request $request,
        BusinessType $businessType,
        Module $module,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless($module->is_active && !$module->is_core, 404);

        $validated = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $moduleRule = BusinessTypeModuleRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $module->getKey())
            ->first();

        if ($moduleRule?->availability !== BusinessTypeModuleAvailability::OptionalPaid) {
            throw ValidationException::withMessages([
                'amount' => 'Set this module to Optional paid for the selected industry before configuring its price override.',
            ]);
        }

        $amountMinor = $this->moneyToMinor((string) $validated['amount']);

        if ($amountMinor < 1) {
            throw ValidationException::withMessages([
                'amount' => 'An optional paid module must have a positive price.',
            ]);
        }

        [$startsAt, $endsAt] = $this->dateWindow($validated);
        $currency = strtoupper($validated['currency']);

        $price = DB::transaction(function () use (
            $businessType,
            $module,
            $currency,
            $validated,
            $startsAt,
            $endsAt,
            $amountMinor,
            $request,
        ): BusinessTypeModulePrice {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();
            Module::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();

            $this->assertNoOverlappingWindow(
                BusinessTypeModulePrice::query()
                    ->where('business_type_id', $businessType->getKey())
                    ->where('module_id', $module->getKey())
                    ->where('currency', $currency)
                    ->where('billing_period', $validated['billing_period'])
                    ->whereIn('application_scope', $this->overlappingScopes($validated['application_scope'])),
                $startsAt,
                $endsAt,
                'An industry-specific module price already overlaps this currency, billing period and application scope.',
            );

            return BusinessTypeModulePrice::query()->create([
                'business_type_id' => $businessType->getKey(),
                'module_id' => $module->getKey(),
                'currency' => $currency,
                'billing_period' => $validated['billing_period'],
                'amount_minor' => $amountMinor,
                'application_scope' => $validated['application_scope'],
                'is_active' => true,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by_user_id' => $request->user()?->getKey(),
                'metadata' => [
                    'created_via' => 'platform_commercial_catalog',
                ],
            ]);
        });

        $audit->log('platform.industry_module_price_created', $price, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'module_id' => (int) $module->getKey(),
            'module_key' => $module->key,
            'price_id' => (int) $price->getKey(),
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'billing_period' => $price->billing_period,
            'application_scope' => $price->application_scope,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
        ]);

        return back()->with('status', 'Industry-specific module price version created successfully.');
    }

    public function storePriceRule(
        Request $request,
        BusinessType $businessType,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'module_ids' => ['nullable', 'array', 'max:50'],
            'module_ids.*' => ['integer', 'distinct', Rule::exists('modules', 'id')->where('is_active', true)],
            'rule_type' => ['required', Rule::in($this->priceRuleTypeValues())],
            'amount' => ['nullable', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/', 'required_unless:rule_type,percentage_discount'],
            'percentage' => ['nullable', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/', 'required_if:rule_type,percentage_discount'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'billing_period' => ['required', Rule::in($this->billingPeriodValues())],
            'application_scope' => ['required', Rule::in(['both', 'new_workspaces', 'renewals'])],
            'priority' => ['required', 'integer', 'min:0', 'max:65535'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $ruleType = BusinessTypePriceRuleType::from($validated['rule_type']);
        $moduleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $selectedModules = $moduleIds === []
            ? collect()
            : Module::query()->whereIn('id', $moduleIds)->orderBy('key')->get();

        if ($selectedModules->count() !== count($moduleIds)) {
            throw ValidationException::withMessages([
                'module_ids' => 'One or more modules are unavailable.',
            ]);
        }

        foreach ($selectedModules as $module) {
            $moduleRule = BusinessTypeModuleRule::query()
                ->where('business_type_id', $businessType->getKey())
                ->where('module_id', $module->getKey())
                ->first();

            if ($module->is_core || $moduleRule?->availability !== BusinessTypeModuleAvailability::OptionalPaid) {
                throw ValidationException::withMessages([
                    'module_ids' => 'Group price rules can only include optional paid modules explicitly enabled for this industry.',
                ]);
            }
        }

        $moduleKeys = $selectedModules->pluck('key')->all();
        sort($moduleKeys);
        $configurationKey = $moduleKeys === []
            ? '*'
            : WorkspaceConfigurationPricingService::configurationKey($moduleKeys);

        $amountMinor = null;
        $percentageBasisPoints = null;

        if ($ruleType === BusinessTypePriceRuleType::PercentageDiscount) {
            $percentageBasisPoints = $this->percentageToBasisPoints((string) $validated['percentage']);

            if ($percentageBasisPoints > 10000) {
                throw ValidationException::withMessages([
                    'percentage' => 'The percentage discount cannot exceed 100%.',
                ]);
            }
        } else {
            $amountMinor = $this->moneyToMinor((string) $validated['amount']);
        }

        $reason = trim((string) ($validated['reason'] ?? ''));

        if (
            $ruleType === BusinessTypePriceRuleType::FixedFinalPrice
            && $amountMinor === 0
            && $reason === ''
        ) {
            throw ValidationException::withMessages([
                'reason' => 'A zero-price group offer requires an explicit administrative reason.',
            ]);
        }

        [$startsAt, $endsAt] = $this->dateWindow($validated);
        $currency = strtoupper($validated['currency']);

        $rule = DB::transaction(function () use (
            $businessType,
            $configurationKey,
            $currency,
            $validated,
            $startsAt,
            $endsAt,
            $moduleKeys,
            $ruleType,
            $amountMinor,
            $percentageBasisPoints,
            $reason,
            $request,
        ): BusinessTypePriceRule {
            BusinessType::query()->whereKey($businessType->getKey())->lockForUpdate()->firstOrFail();

            $this->assertNoOverlappingWindow(
                BusinessTypePriceRule::query()
                    ->where('business_type_id', $businessType->getKey())
                    ->where('configuration_key', $configurationKey)
                    ->where('currency', $currency)
                    ->where('billing_period', $validated['billing_period'])
                    ->where('priority', (int) $validated['priority'])
                    ->whereIn('application_scope', $this->overlappingScopes($validated['application_scope'])),
                $startsAt,
                $endsAt,
                'A group pricing rule with the same configuration and priority already overlaps this effective date range.',
            );

            return BusinessTypePriceRule::query()->create([
                'business_type_id' => $businessType->getKey(),
                'name' => trim($validated['name']),
                'configuration_key' => $configurationKey,
                'module_keys' => $moduleKeys,
                'rule_type' => $ruleType,
                'value_minor' => $amountMinor,
                'percentage_basis_points' => $percentageBasisPoints,
                'currency' => $currency,
                'billing_period' => $validated['billing_period'],
                'application_scope' => $validated['application_scope'],
                'priority' => (int) $validated['priority'],
                'is_active' => true,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by_user_id' => $request->user()?->getKey(),
                'metadata' => [
                    'reason' => $reason !== '' ? $reason : null,
                    'created_via' => 'platform_commercial_catalog',
                ],
            ]);
        });

        $audit->log('platform.industry_group_price_rule_created', $rule, [
            'business_type_id' => (int) $businessType->getKey(),
            'business_type_slug' => $businessType->slug,
            'price_rule_id' => (int) $rule->getKey(),
            'name' => $rule->name,
            'configuration_key' => $configurationKey,
            'module_keys' => $moduleKeys,
            'rule_type' => $ruleType->value,
            'value_minor' => $amountMinor,
            'percentage_basis_points' => $percentageBasisPoints,
            'currency' => $currency,
            'billing_period' => $rule->billing_period,
            'application_scope' => $rule->application_scope,
            'priority' => (int) $rule->priority,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'reason' => $reason !== '' ? $reason : null,
        ]);

        return back()->with('status', 'Group pricing rule created successfully.');
    }

    public function deactivateBasePrice(
        BusinessType $businessType,
        BusinessTypePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_base_price_deactivated');
    }

    public function deactivateModulePrice(
        BusinessType $businessType,
        BusinessTypeModulePrice $price,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $price->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($price, $audit, 'platform.industry_module_price_deactivated');
    }

    public function deactivatePriceRule(
        BusinessType $businessType,
        BusinessTypePriceRule $rule,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless((int) $rule->business_type_id === (int) $businessType->getKey(), 404);

        return $this->deactivate($rule, $audit, 'platform.industry_group_price_rule_deactivated');
    }

    private function deactivate(
        BusinessTypePrice|BusinessTypeModulePrice|BusinessTypePriceRule $record,
        AuditLogger $audit,
        string $event,
    ): RedirectResponse {
        if (!$record->is_active) {
            return back()->with('status', 'Catalog record is already inactive.');
        }

        $before = $record->only([
            'business_type_id',
            'module_id',
            'name',
            'configuration_key',
            'rule_type',
            'amount_minor',
            'value_minor',
            'percentage_basis_points',
            'currency',
            'billing_period',
            'application_scope',
            'priority',
            'is_complimentary',
            'reason',
            'starts_at',
            'ends_at',
        ]);

        $record->forceFill(['is_active' => false])->save();

        $audit->log($event, $record, [
            'before' => $before,
            'after' => ['is_active' => false],
            'record_id' => (int) $record->getKey(),
        ]);

        return back()->with('status', 'Catalog record deactivated. Historical data has been preserved.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    private function dateWindow(array $validated): array
    {
        $startsAt = isset($validated['starts_at']) && $validated['starts_at'] !== ''
            ? CarbonImmutable::parse((string) $validated['starts_at'])
            : now()->toImmutable();
        $endsAt = isset($validated['ends_at']) && $validated['ends_at'] !== ''
            ? CarbonImmutable::parse((string) $validated['ends_at'])
            : null;

        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'The effective end date must be later than its start date.',
            ]);
        }

        return [$startsAt, $endsAt];
    }

    private function assertNoOverlappingWindow(
        Builder $query,
        CarbonImmutable $startsAt,
        ?CarbonImmutable $endsAt,
        string $message,
    ): void {
        $query
            ->when($endsAt !== null, fn ($builder) => $builder->where('starts_at', '<', $endsAt))
            ->where(static function ($builder) use ($startsAt): void {
                $builder->whereNull('ends_at')->orWhere('ends_at', '>', $startsAt);
            });

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'starts_at' => $message,
            ]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function overlappingScopes(string $scope): array
    {
        return $scope === 'both'
            ? ['both', 'new_workspaces', 'renewals']
            : ['both', $scope];
    }

    private function moneyToMinor(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function percentageToBasisPoints(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    /**
     * @return array<int, string>
     */
    private function availabilityValues(): array
    {
        return array_map(
            static fn (BusinessTypeModuleAvailability $availability): string => $availability->value,
            BusinessTypeModuleAvailability::cases(),
        );
    }

    /**
     * @return array<int, string>
     */
    private function priceRuleTypeValues(): array
    {
        return array_map(
            static fn (BusinessTypePriceRuleType $type): string => $type->value,
            BusinessTypePriceRuleType::cases(),
        );
    }

    /**
     * @return array<int, string>
     */
    private function billingPeriodValues(): array
    {
        return array_map(
            static fn (PlanBillingPeriod $period): string => $period->value,
            PlanBillingPeriod::cases(),
        );
    }
}
