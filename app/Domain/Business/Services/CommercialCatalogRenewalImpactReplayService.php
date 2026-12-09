<?php

namespace App\Domain\Business\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\CommercialCatalogVersion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use LogicException;

final class CommercialCatalogRenewalImpactReplayService
{
    private const ACCOUNT_CHUNK_SIZE = 100;

    private const SAMPLE_LIMIT = 100;

    public function __construct(
        private readonly WorkspaceConfigurationPricingService $pricing,
        private readonly CommercialCatalogVersionService $catalogVersions,
    ) {
    }

    /**
     * Replay the next consolidated renewal cycle against two detached catalog versions.
     *
     * Existing selected add-ons are deliberately priced from their immutable selection
     * snapshots, matching invoice generation. Only the mandatory base and group-price
     * rules are resolved from each catalog version.
     *
     * @return array<string, mixed>
     */
    public function replay(
        CommercialCatalogVersion $version,
        ?CarbonInterface $evaluatedAt = null,
    ): array {
        $catalogVersion = CommercialCatalogVersion::query()
            ->with('sourceVersion')
            ->findOrFail($version->getKey());

        if (! in_array($catalogVersion->status, [
            CommercialCatalogVersionStatus::Validated,
            CommercialCatalogVersionStatus::PendingApproval,
            CommercialCatalogVersionStatus::Approved,
        ], true)) {
            throw new LogicException('Only a validated, pending-approval or approved commercial catalog version can be replayed.');
        }

        $sourceVersion = $catalogVersion->sourceVersion;

        if (
            !$sourceVersion instanceof CommercialCatalogVersion
            || $sourceVersion->status !== CommercialCatalogVersionStatus::Published
            || (int) $sourceVersion->business_type_id !== (int) $catalogVersion->business_type_id
        ) {
            throw new LogicException('Renewal replay requires a published source catalog for the same industry.');
        }

        $sourceSnapshot = $sourceVersion->snapshot;
        $candidateSnapshot = $catalogVersion->snapshot;

        $this->assertSnapshotIntegrity($sourceVersion, $sourceSnapshot);
        $this->assertSnapshotIntegrity($catalogVersion, $candidateSnapshot);
        $this->assertSnapshotIndustry($sourceSnapshot, (int) $catalogVersion->business_type_id);
        $this->assertSnapshotIndustry($candidateSnapshot, (int) $catalogVersion->business_type_id);

        $liveBusinessType = BusinessType::query()->findOrFail((int) $catalogVersion->business_type_id);
        $liveCatalogSnapshot = $this->catalogVersions->snapshot($liveBusinessType);
        $sourcePricingChecksum = $this->pricingBaselineChecksum($sourceSnapshot);
        $livePricingChecksum = $this->pricingBaselineChecksum($liveCatalogSnapshot);

        if (! hash_equals($sourcePricingChecksum, $livePricingChecksum)) {
            throw new LogicException('The live base-price or group-price tables do not match the published source catalog. Reconcile the live pricing baseline before running a financial renewal replay.');
        }

        $sourceBusinessType = $this->businessTypeFromSnapshot($sourceSnapshot);
        $candidateBusinessType = $this->businessTypeFromSnapshot($candidateSnapshot);
        $evaluatedAt = CarbonImmutable::instance($evaluatedAt ?? now())->utc();

        $candidateTypeId = (int) $catalogVersion->business_type_id;
        $accountQuery = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
            ->join('tenants', 'tenants.id', '=', 'workspace_feature_billing_accounts.tenant_id')
            ->where('tenants.business_type_id', $candidateTypeId)
            ->whereNull('tenants.deleted_at')
            ->select('workspace_feature_billing_accounts.*');

        $accountsScanned = (clone $accountQuery)->count();
        $evaluatedAccounts = 0;
        $excludedAccounts = 0;
        $increasedAccounts = 0;
        $decreasedAccounts = 0;
        $unchangedAccounts = 0;
        $currencyTotals = [];
        $exclusionCounts = [];
        $exclusionSamples = [];
        $workspaceSamples = [];

        $accountQuery
            ->orderBy('workspace_feature_billing_accounts.id')
            ->chunkById(
                self::ACCOUNT_CHUNK_SIZE,
                function (EloquentCollection $accounts) use (
                    $sourceSnapshot,
                    $candidateSnapshot,
                    $sourceBusinessType,
                    $candidateBusinessType,
                    $evaluatedAt,
                    &$evaluatedAccounts,
                    &$excludedAccounts,
                    &$increasedAccounts,
                    &$decreasedAccounts,
                    &$unchangedAccounts,
                    &$currencyTotals,
                    &$exclusionCounts,
                    &$exclusionSamples,
                    &$workspaceSamples,
                ): void {
                    foreach ($accounts as $account) {
                        if (!$account instanceof WorkspaceFeatureBillingAccount) {
                            continue;
                        }

                        try {
                            $result = $this->replayAccount(
                                $account,
                                $sourceSnapshot,
                                $candidateSnapshot,
                                $sourceBusinessType,
                                $candidateBusinessType,
                                $evaluatedAt,
                            );
                        } catch (LogicException $exception) {
                            $result = [
                                'excluded' => true,
                                'reason_code' => 'pricing_configuration_error',
                                'reason' => $exception->getMessage(),
                            ];
                        }

                        if (($result['excluded'] ?? false) === true) {
                            $excludedAccounts++;
                            $reasonCode = (string) $result['reason_code'];
                            $exclusionCounts[$reasonCode] = ($exclusionCounts[$reasonCode] ?? 0) + 1;

                            if (count($exclusionSamples) < self::SAMPLE_LIMIT) {
                                $exclusionSamples[] = [
                                    'tenant_id' => (int) $account->tenant_id,
                                    'billing_account_id' => (int) $account->getKey(),
                                    'reason_code' => $reasonCode,
                                    'reason' => (string) $result['reason'],
                                ];
                            }

                            continue;
                        }

                        $evaluatedAccounts++;
                        $currency = (string) $result['currency'];
                        $before = (int) $result['before_total_minor'];
                        $after = (int) $result['after_total_minor'];
                        $delta = $after - $before;

                        $currencyTotals[$currency] ??= [
                            'accounts' => 0,
                            'before_total_minor' => 0,
                            'after_total_minor' => 0,
                            'delta_minor' => 0,
                            'increased_accounts' => 0,
                            'decreased_accounts' => 0,
                            'unchanged_accounts' => 0,
                        ];

                        $currencyTotals[$currency]['accounts']++;
                        $currencyTotals[$currency]['before_total_minor'] += $before;
                        $currencyTotals[$currency]['after_total_minor'] += $after;
                        $currencyTotals[$currency]['delta_minor'] += $delta;

                        if ($delta > 0) {
                            $increasedAccounts++;
                            $currencyTotals[$currency]['increased_accounts']++;
                        } elseif ($delta < 0) {
                            $decreasedAccounts++;
                            $currencyTotals[$currency]['decreased_accounts']++;
                        } else {
                            $unchangedAccounts++;
                            $currencyTotals[$currency]['unchanged_accounts']++;
                        }

                        if (count($workspaceSamples) < self::SAMPLE_LIMIT) {
                            $workspaceSamples[] = [
                                'tenant_id' => (int) $account->tenant_id,
                                'billing_account_id' => (int) $account->getKey(),
                                'currency' => $currency,
                                'billing_period' => (string) $result['billing_period'],
                                'renewal_at' => (string) $result['renewal_at'],
                                'pricing_effective_at' => (string) $result['pricing_effective_at'],
                                'before_total_minor' => $before,
                                'after_total_minor' => $after,
                                'delta_minor' => $delta,
                                'locked_addon_total_minor' => (int) $result['locked_addon_total_minor'],
                                'base_before_minor' => (int) $result['base_before_minor'],
                                'base_after_minor' => (int) $result['base_after_minor'],
                                'matched_rule_before' => $result['matched_rule_before'],
                                'matched_rule_after' => $result['matched_rule_after'],
                            ];
                        }
                    }
                },
                'workspace_feature_billing_accounts.id',
                'id',
            );

        ksort($currencyTotals);
        ksort($exclusionCounts);

        return [
            'replay_schema_version' => 1,
            'business_type_id' => $candidateTypeId,
            'source_catalog' => [
                'id' => (int) $sourceVersion->getKey(),
                'version' => (int) $sourceVersion->version,
                'checksum' => $sourceVersion->snapshot_checksum,
            ],
            'candidate_catalog' => [
                'id' => (int) $catalogVersion->getKey(),
                'version' => (int) $catalogVersion->version,
                'checksum' => $catalogVersion->snapshot_checksum,
            ],
            'source_live_alignment' => [
                'verified' => true,
                'scope' => ['business_type_id', 'base_prices', 'price_rules'],
                'pricing_checksum' => $livePricingChecksum,
            ],
            'evaluated_at' => $evaluatedAt->toIso8601String(),
            'scope' => 'next_consolidated_renewal_cycle',
            'summary' => [
                'accounts_scanned' => $accountsScanned,
                'evaluated_accounts' => $evaluatedAccounts,
                'excluded_accounts' => $excludedAccounts,
                'increased_accounts' => $increasedAccounts,
                'decreased_accounts' => $decreasedAccounts,
                'unchanged_accounts' => $unchangedAccounts,
            ],
            'currency_totals' => $currencyTotals,
            'exclusions' => [
                'counts_by_reason' => $exclusionCounts,
                'samples' => $exclusionSamples,
                'samples_truncated' => $excludedAccounts > count($exclusionSamples),
            ],
            'workspace_samples' => $workspaceSamples,
            'workspace_samples_truncated' => $evaluatedAccounts > count($workspaceSamples),
            'pricing_policy' => [
                'existing_addons' => 'locked_selection_price_snapshots',
                'base_subscription' => 'effective_renewal_price_from_catalog_snapshot',
                'group_price_rules' => 'matched_only_from_catalog_snapshot',
                'module_catalog_price_changes_reprice_existing_selections' => false,
                'issued_invoices_mutated' => false,
            ],
            'mutation_policy' => [
                'billing_accounts_mutated' => false,
                'feature_selections_mutated' => false,
                'price_snapshots_mutated' => false,
                'invoices_created' => false,
                'invoices_mutated' => false,
                'entitlements_mutated' => false,
            ],
            'financial_interpretation' => 'Currency totals are one-cycle forecast amounts in minor units, not annual recurring revenue, recognized revenue or cash collection.',
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $sourceSnapshot
     * @param  array<string, mixed>  $candidateSnapshot
     * @return array<string, mixed>
     */
    private function replayAccount(
        WorkspaceFeatureBillingAccount $account,
        array $sourceSnapshot,
        array $candidateSnapshot,
        BusinessType $sourceBusinessType,
        BusinessType $candidateBusinessType,
        CarbonImmutable $evaluatedAt,
    ): array {
        if (!in_array($account->status, [
            WorkspaceFeatureBillingAccountStatus::Trialing,
            WorkspaceFeatureBillingAccountStatus::Active,
            WorkspaceFeatureBillingAccountStatus::PastDue,
        ], true)) {
            return $this->excluded('account_not_billable', 'The billing account is suspended, closed or in an unsupported state.');
        }

        $hasOpenInvoice = WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())
            ->where('status', WorkspaceFeatureInvoiceStatus::Open->value)
            ->exists();

        if ($hasOpenInvoice) {
            return $this->excluded('open_invoice_already_issued', 'An open invoice already exists for this billing account and remains governed by its issued price snapshot.');
        }

        if ($account->next_invoice_at === null) {
            return $this->excluded('missing_account_renewal_date', 'The billing account has no next invoice date.');
        }

        $periodStartAt = CarbonImmutable::instance($account->next_invoice_at)->utc();
        $pricingAt = $periodStartAt->lessThan($evaluatedAt) ? $evaluatedAt : $periodStartAt;

        if (
            $account->status === WorkspaceFeatureBillingAccountStatus::Trialing
            && $account->trial_ends_at?->greaterThan($pricingAt)
        ) {
            return $this->excluded('trial_not_ending_by_renewal', 'The workspace trial is still active after the projected invoice date.');
        }

        $baseSnapshot = $account->base_price_snapshot;
        $baseSnapshot = is_array($baseSnapshot) ? $baseSnapshot : null;
        $baseStatus = $account->base_subscription_status;
        $baseDue = $baseSnapshot !== null && in_array($baseStatus, [
            WorkspaceBaseSubscriptionStatus::Trialing,
            WorkspaceBaseSubscriptionStatus::Active,
            WorkspaceBaseSubscriptionStatus::PastDue,
        ], true);

        if (
            $baseSnapshot !== null
            && (int) data_get($baseSnapshot, 'business_type.id') !== (int) data_get($candidateSnapshot, 'business_type.id')
        ) {
            return $this->excluded('base_snapshot_industry_mismatch', 'The stored base subscription snapshot belongs to a different industry.');
        }

        $selections = WorkspaceFeatureSelection::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())
            ->where('tenant_id', $account->tenant_id)
            ->whereIn('status', [
                WorkspaceFeatureSelectionStatus::PendingInvoice->value,
                WorkspaceFeatureSelectionStatus::Active->value,
                WorkspaceFeatureSelectionStatus::PastDue->value,
            ])
            ->where('cancel_at_period_end', false)
            ->whereNotNull('next_invoice_at')
            ->where('next_invoice_at', '<=', $pricingAt)
            ->with('module')
            ->orderBy('id')
            ->get();

        $currency = strtoupper(trim((string) $account->currency));

        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            return $this->excluded('invalid_account_currency', 'The billing account currency is invalid.');
        }

        $billingPeriod = $baseSnapshot !== null
            ? trim((string) ($account->billing_period ?? data_get($baseSnapshot, 'billing_period', '')))
            : trim((string) ($selections->first()->billing_period ?? ''));

        $period = PlanBillingPeriod::tryFrom($billingPeriod);

        if (!$period instanceof PlanBillingPeriod) {
            return $this->excluded('invalid_billing_period', 'The billing account does not have one supported renewal period.');
        }

        $periodEndAt = $periodStartAt->addMonths($period->months());
        $existingCycleInvoice = WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())
            ->where('period_start', $periodStartAt)
            ->where('period_end', $periodEndAt)
            ->exists();

        if ($existingCycleInvoice) {
            return $this->excluded('invoice_cycle_already_recorded', 'An invoice already exists for this exact billing cycle and is protected by its stored price snapshot.');
        }

        $selectedSnapshots = [];

        foreach ($selections as $selection) {
            if (
                (int) $selection->amount_minor < 1
                || strtoupper((string) $selection->currency) !== $currency
                || $selection->billing_period !== $period->value
                || !is_array($selection->price_snapshot)
                || blank(data_get($selection->price_snapshot, 'module.key'))
                || (int) data_get($selection->price_snapshot, 'price.amount_minor', -1) !== (int) $selection->amount_minor
                || strtoupper((string) data_get($selection->price_snapshot, 'price.currency')) !== $currency
                || (string) data_get($selection->price_snapshot, 'price.billing_period') !== $period->value
                || !$selection->module
            ) {
                return $this->excluded('invalid_locked_addon_snapshot', 'A selected add-on is missing a valid immutable price snapshot or its module record.');
            }

            $selectedSnapshots[] = [
                'key' => (string) data_get($selection->price_snapshot, 'module.key'),
                'name' => (array) data_get($selection->price_snapshot, 'module.name', []),
                'amount_minor' => (int) $selection->amount_minor,
                'currency' => $currency,
                'billing_period' => $period->value,
                'price_source' => data_get($selection->price_snapshot, 'price.source'),
                'price_id' => data_get($selection->price_snapshot, 'price.id'),
            ];
        }

        if ($selections->isEmpty() && !$baseDue) {
            return $this->excluded('nothing_due_for_renewal', 'No base subscription or add-on selection is due for this renewal cycle.');
        }

        $lockedAddonTotal = array_sum(array_column($selectedSnapshots, 'amount_minor'));
        $baseBefore = 0;
        $baseAfter = 0;

        if ($baseDue) {
            if ($baseSnapshot === null) {
                return $this->excluded('missing_base_subscription_snapshot', 'The due base subscription has no pricing snapshot.');
            }

            $sourcePrice = $this->resolveBasePriceSnapshot(
                $sourceSnapshot,
                $currency,
                $period,
                $pricingAt,
            );
            $candidatePrice = $this->resolveBasePriceSnapshot(
                $candidateSnapshot,
                $currency,
                $period,
                $pricingAt,
            );

            if ($sourcePrice === null || $candidatePrice === null) {
                return $this->excluded('missing_effective_base_price', 'The source or candidate catalog has no unique effective renewal base price for this currency and period.');
            }

            if (!$this->isValidBaseAmount($sourcePrice) || !$this->isValidBaseAmount($candidatePrice)) {
                return $this->excluded('invalid_effective_base_price', 'The source or candidate catalog contains an invalid base price or complimentary-price approval.');
            }

            $baseBefore = (int) $sourcePrice['amount_minor'];
            $baseAfter = (int) $candidatePrice['amount_minor'];
        }

        if ($baseSnapshot !== null) {
            $beforeQuote = $this->pricing->quoteFromSnapshots(
                $sourceBusinessType,
                $baseBefore,
                $selectedSnapshots,
                $currency,
                $period,
                $pricingAt,
                true,
                $this->priceRules($sourceSnapshot),
            );
            $afterQuote = $this->pricing->quoteFromSnapshots(
                $candidateBusinessType,
                $baseAfter,
                $selectedSnapshots,
                $currency,
                $period,
                $pricingAt,
                true,
                $this->priceRules($candidateSnapshot),
            );

            $beforeTotal = (int) $beforeQuote['final_total_minor'];
            $afterTotal = (int) $afterQuote['final_total_minor'];
            $matchedRuleBefore = $beforeQuote['matched_price_rule'];
            $matchedRuleAfter = $afterQuote['matched_price_rule'];
        } else {
            // Legacy feature-only accounts do not use the industry group-price engine.
            $beforeTotal = $lockedAddonTotal;
            $afterTotal = $lockedAddonTotal;
            $matchedRuleBefore = null;
            $matchedRuleAfter = null;
        }

        return [
            'excluded' => false,
            'currency' => $currency,
            'billing_period' => $period->value,
            'renewal_at' => $periodStartAt->toIso8601String(),
            'pricing_effective_at' => $pricingAt->toIso8601String(),
            'before_total_minor' => $beforeTotal,
            'after_total_minor' => $afterTotal,
            'locked_addon_total_minor' => $lockedAddonTotal,
            'base_before_minor' => $baseBefore,
            'base_after_minor' => $baseAfter,
            'matched_rule_before' => $matchedRuleBefore,
            'matched_rule_after' => $matchedRuleAfter,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>|null
     */
    private function resolveBasePriceSnapshot(
        array $snapshot,
        string $currency,
        PlanBillingPeriod $period,
        CarbonImmutable $at,
    ): ?array {
        $rows = $snapshot['base_prices'] ?? [];

        if (!is_array($rows) || !array_is_list($rows)) {
            throw new LogicException('A catalog base-price snapshot must be a list.');
        }

        $matches = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !(bool) ($row['is_active'] ?? false)) {
                continue;
            }

            if (
                strtoupper((string) ($row['currency'] ?? '')) !== $currency
                || (string) ($row['billing_period'] ?? '') !== $period->value
                || !in_array((string) ($row['application_scope'] ?? ''), ['both', 'renewals'], true)
            ) {
                continue;
            }

            $startValue = $row['starts_at'] ?? null;

            if (blank($startValue)) {
                throw new LogicException('An active base-price snapshot has no effective start date.');
            }

            try {
                $startsAt = CarbonImmutable::parse((string) $startValue)->utc();
                $endsAt = blank($row['ends_at'] ?? null)
                    ? null
                    : CarbonImmutable::parse((string) $row['ends_at'])->utc();
            } catch (\Throwable) {
                throw new LogicException('An active base-price snapshot contains an invalid effective date.');
            }

            if (
                $startsAt->lessThanOrEqualTo($at)
                && ($endsAt === null || $endsAt->greaterThan($at))
            ) {
                $matches[] = $row;
            }
        }

        if (count($matches) > 1) {
            throw new LogicException('Multiple effective renewal base prices match the same catalog currency and period.');
        }

        return $matches[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $price
     */
    private function isValidBaseAmount(array $price): bool
    {
        $amount = (int) ($price['amount_minor'] ?? -1);
        $complimentary = (bool) ($price['is_complimentary'] ?? false);
        $reason = trim((string) ($price['reason'] ?? ''));

        if ($amount < 0 || ($amount > 0 && $complimentary)) {
            return false;
        }

        return $amount > 0 || ($complimentary && $reason !== '');
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<int, array<string, mixed>>
     */
    private function priceRules(array $snapshot): array
    {
        $rules = $snapshot['price_rules'] ?? [];

        if (!is_array($rules) || !array_is_list($rules)) {
            throw new LogicException('Catalog group-price rule snapshots must be a list.');
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function businessTypeFromSnapshot(array $snapshot): BusinessType
    {
        $attributes = $snapshot['business_type'] ?? [];

        if (!is_array($attributes)) {
            throw new LogicException('The catalog business-type snapshot is invalid.');
        }

        $businessType = new BusinessType;
        $businessType->forceFill($attributes);

        return $businessType;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    /**
     * Checksum only the live catalog inputs that currently determine an existing
     * consolidated renewal quote. Existing add-ons remain governed by locked
     * selection snapshots, not today's module catalog prices.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function pricingBaselineChecksum(array $snapshot): string
    {
        $baseline = [
            'business_type_id' => (int) data_get($snapshot, 'business_type.id'),
            'base_prices' => $snapshot['base_prices'] ?? [],
            'price_rules' => $snapshot['price_rules'] ?? [],
        ];

        return hash('sha256', json_encode(
            $this->canonicalize($baseline),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
    }

    private function assertSnapshotIndustry(array $snapshot, int $businessTypeId): void
    {
        if ((int) data_get($snapshot, 'business_type.id') !== $businessTypeId) {
            throw new LogicException('A catalog snapshot does not belong to the expected business industry.');
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function assertSnapshotIntegrity(CommercialCatalogVersion $version, array $snapshot): void
    {
        $canonicalJson = json_encode(
            $this->canonicalize($snapshot),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
        $actualChecksum = hash('sha256', $canonicalJson);

        if (!hash_equals((string) $version->snapshot_checksum, $actualChecksum)) {
            throw new LogicException('A commercial catalog snapshot checksum does not match its stored contents.');
        }
    }

    /**
     * @param  array<string|int, mixed>  $value
     * @return array<string|int, mixed>
     */
    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * @return array{excluded: true, reason_code: string, reason: string}
     */
    private function excluded(string $reasonCode, string $reason): array
    {
        return [
            'excluded' => true,
            'reason_code' => $reasonCode,
            'reason' => $reason,
        ];
    }
}
