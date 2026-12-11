<?php

namespace App\Domain\Business\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Enums\BusinessTypePriceRuleType;
use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Business\Models\BusinessTypePriceRule;
use App\Domain\Business\Models\CommercialCatalogPublicationEvent;
use App\Domain\Business\Models\CommercialCatalogVersion;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use JsonException;
use LogicException;
use Throwable;

final class CommercialCatalogVersionService
{
    /**
     * Capture the current commercial catalog as a detached, checksummed draft.
     *
     * @throws JsonException
     */
    public function captureDraft(
        BusinessType $businessType,
        User $actor,
        ?string $changeSummary = null,
    ): CommercialCatalogVersion {
        return DB::transaction(function () use ($businessType, $actor, $changeSummary): CommercialCatalogVersion {
            $lockedType = BusinessType::query()
                ->whereKey($businessType->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $snapshot = $this->snapshot($lockedType);
            $canonicalJson = json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            $nextVersion = ((int) CommercialCatalogVersion::query()
                ->where('business_type_id', $lockedType->getKey())
                ->max('version')) + 1;

            $sourceVersion = CommercialCatalogVersion::query()
                ->where('business_type_id', $lockedType->getKey())
                ->where('status', CommercialCatalogVersionStatus::Published->value)
                ->orderByDesc('version')
                ->first();

            $snapshotChecksum = hash('sha256', $canonicalJson);

            return CommercialCatalogVersion::query()->create([
                'business_type_id' => $lockedType->getKey(),
                'version' => $nextVersion,
                'status' => CommercialCatalogVersionStatus::Draft,
                'snapshot' => $snapshot,
                'source_snapshot' => $snapshot,
                'snapshot_checksum' => $snapshotChecksum,
                'source_checksum' => $snapshotChecksum,
                'change_summary' => $changeSummary !== null ? trim($changeSummary) : null,
                'source_version_id' => $sourceVersion?->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'metadata' => [
                    'capture_method' => 'commercial_catalog_service',
                    'snapshot_schema_version' => 1,
                ],
            ]);
        }, attempts: 3);
    }

    /**
     * Establish the first published source baseline for an industry without
     * changing any live pricing rows. This is an attested snapshot, not a price release.
     */
    public function bootstrapPublishedBaseline(
        BusinessType $businessType,
        User $actor,
        string $reason,
    ): CommercialCatalogVersion {
        $reason = trim($reason);
        if (mb_strlen($reason) < 8) {
            throw new LogicException('An initial industry baseline requires an auditable reason of at least eight characters.');
        }

        return DB::transaction(function () use ($businessType, $actor, $reason): CommercialCatalogVersion {
            $lockedType = BusinessType::query()
                ->whereKey($businessType->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $existingPublished = CommercialCatalogVersion::query()
                ->where('business_type_id', $lockedType->getKey())
                ->where('status', CommercialCatalogVersionStatus::Published->value)
                ->orderByDesc('version')
                ->first();

            if ($existingPublished instanceof CommercialCatalogVersion) {
                throw new LogicException('This industry already has a published commercial catalog baseline.');
            }

            $snapshot = $this->snapshot($lockedType);
            $checksum = $this->snapshotChecksum($snapshot);
            $latestVersion = CommercialCatalogVersion::query()
                ->where('business_type_id', $lockedType->getKey())
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();

            $publishedAt = now()->toImmutable();
            $nextVersion = ((int) ($latestVersion->version ?? 0)) + 1;
            $metadata = [
                'capture_method' => 'initial_published_baseline',
                'snapshot_schema_version' => 1,
                'publication' => [
                    'event_type' => 'baseline',
                    'reason' => $reason,
                    'publisher_id' => (int) $actor->getKey(),
                    'published_at' => $publishedAt->toIso8601String(),
                    'approved_candidate_checksum' => $checksum,
                    'published_snapshot_checksum' => $checksum,
                    'source_checksum' => $checksum,
                    'previous_published_version_id' => null,
                ],
            ];

            $version = CommercialCatalogVersion::query()->create([
                'business_type_id' => $lockedType->getKey(),
                'version' => $nextVersion,
                'status' => CommercialCatalogVersionStatus::Published,
                'snapshot' => $snapshot,
                'source_snapshot' => $snapshot,
                'snapshot_checksum' => $checksum,
                'source_checksum' => $checksum,
                'change_summary' => 'Initial published source baseline. '.$reason,
                'source_version_id' => null,
                'created_by_user_id' => $actor->getKey(),
                'published_by_user_id' => $actor->getKey(),
                'published_at' => $publishedAt,
                'metadata' => $metadata,
            ]);

            CommercialCatalogPublicationEvent::query()->create([
                'business_type_id' => (int) $lockedType->getKey(),
                'version_id' => (int) $version->getKey(),
                'previous_published_version_id' => null,
                'actor_user_id' => (int) $actor->getKey(),
                'event_type' => 'baseline',
                'approved_candidate_checksum' => $checksum,
                'published_snapshot_checksum' => $checksum,
                'source_checksum' => $checksum,
                'reason' => $reason,
                'occurred_at' => $publishedAt,
            ]);

            return $version->refresh();
        }, attempts: 3);
    }

    /**
     * Capture a historical industry catalog as a new rollback Draft.
     *
     * Historical price rows are never reactivated. Current effective and scheduled
     * rows are disabled in the candidate, and restored rows receive new identities.
     */
    public function captureRollbackDraft(
        CommercialCatalogVersion $targetVersion,
        User $actor,
        string $reason,
    ): CommercialCatalogVersion {
        $normalizedReason = trim($reason);
        if (mb_strlen($normalizedReason) < 8) {
            throw new LogicException('An industry catalog rollback requires a reason of at least eight characters.');
        }

        return DB::transaction(function () use ($targetVersion, $actor, $normalizedReason): CommercialCatalogVersion {
            $businessType = BusinessType::query()
                ->whereKey($targetVersion->business_type_id)
                ->lockForUpdate()
                ->firstOrFail();

            Module::query()->orderBy('id')->lockForUpdate()->get();
            ModulePrice::query()->orderBy('module_id')->orderBy('id')->lockForUpdate()->get();
            BusinessTypePrice::query()
                ->where('business_type_id', $businessType->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            BusinessTypeModuleRule::query()
                ->where('business_type_id', $businessType->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            BusinessTypeModulePrice::query()
                ->where('business_type_id', $businessType->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            BusinessTypePriceRule::query()
                ->where('business_type_id', $businessType->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $target = CommercialCatalogVersion::query()
                ->where('business_type_id', $businessType->getKey())
                ->lockForUpdate()
                ->findOrFail($targetVersion->getKey());

            if (!in_array($target->status, [
                CommercialCatalogVersionStatus::Published,
                CommercialCatalogVersionStatus::Superseded,
            ], true)) {
                throw new LogicException('The industry rollback target must have been published previously.');
            }

            $targetSnapshot = $target->snapshot;
            if (
                !is_array($targetSnapshot)
                || !hash_equals((string) $target->snapshot_checksum, $this->snapshotChecksum($targetSnapshot))
            ) {
                throw new LogicException('The selected industry rollback target failed its snapshot integrity check.');
            }

            $publication = CommercialCatalogPublicationEvent::query()
                ->where('version_id', $target->getKey())
                ->first();

            if (
                !$publication instanceof CommercialCatalogPublicationEvent
                || !in_array($publication->event_type, ['baseline', 'publish', 'rollback'], true)
                || !hash_equals((string) $publication->published_snapshot_checksum, (string) $target->snapshot_checksum)
            ) {
                throw new LogicException('The selected industry rollback target has no matching immutable publication evidence.');
            }

            $latestPublished = CommercialCatalogVersion::query()
                ->where('business_type_id', $businessType->getKey())
                ->where('status', CommercialCatalogVersionStatus::Published->value)
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();

            if (
                !$latestPublished instanceof CommercialCatalogVersion
                || (int) $latestPublished->getKey() === (int) $target->getKey()
            ) {
                throw new LogicException('The selected rollback target is already the current published catalog.');
            }

            $draft = $this->captureDraft(
                $businessType,
                $actor,
                sprintf('Rollback proposal to INDUSTRY V%03d. %s', $target->version, $normalizedReason),
            );
            $locked = CommercialCatalogVersion::query()
                ->where('business_type_id', $businessType->getKey())
                ->lockForUpdate()
                ->findOrFail($draft->getKey());
            $candidate = $locked->snapshot;
            if (!is_array($candidate)) {
                throw new LogicException('The current industry catalog snapshot is malformed.');
            }

            $now = CarbonImmutable::now('UTC');
            $rowWindow = static function (array $row, string $path) use ($now): ?array {
                if (!(bool) ($row['is_active'] ?? false)) {
                    return null;
                }

                try {
                    $startsAt = CarbonImmutable::parse((string) ($row['starts_at'] ?? ''))->utc();
                    $endsAt = blank($row['ends_at'] ?? null)
                        ? null
                        : CarbonImmutable::parse((string) $row['ends_at'])->utc();
                } catch (Throwable) {
                    throw new LogicException(sprintf('The %s row has an invalid effective window.', $path));
                }

                if ($endsAt !== null && !$endsAt->greaterThan($now)) {
                    return null;
                }

                if ($endsAt !== null && !$endsAt->greaterThan($startsAt)) {
                    throw new LogicException(sprintf('The %s row has an invalid effective window.', $path));
                }

                return ['starts_at' => $startsAt, 'ends_at' => $endsAt];
            };
            $newStart = static fn (CarbonImmutable $startsAt): CarbonImmutable => $startsAt->greaterThan($now)
                ? $startsAt
                : $now;

            $restoredCounts = [
                'base_prices' => 0,
                'module_prices' => 0,
                'price_rules' => 0,
                'module_rules' => 0,
            ];

            // Close currently effective/scheduled base prices in this Draft only.
            foreach (($candidate['base_prices'] ?? []) as $index => $row) {
                if (!is_array($row)) {
                    throw new LogicException('The current industry base-price section is malformed.');
                }

                if ($rowWindow($row, 'current base-price') === null) {
                    continue;
                }

                $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];
                $candidate['base_prices'][$index]['is_active'] = false;
                $candidate['base_prices'][$index]['metadata'] = array_merge($metadata, [
                    'draft_only' => true,
                    'deactivation_reason' => $normalizedReason,
                    'deactivated_at' => $now->toIso8601String(),
                    'rollback_target_version_id' => (int) $target->getKey(),
                    'rollback_reason' => $normalizedReason,
                ]);
            }

            foreach (($targetSnapshot['base_prices'] ?? []) as $index => $row) {
                if (!is_array($row)) {
                    throw new LogicException('The selected rollback target base-price section is malformed.');
                }

                $window = $rowWindow($row, 'rollback target base-price');
                if ($window === null) {
                    continue;
                }

                $startsAt = $newStart($window['starts_at']);
                $candidate['base_prices'][] = [
                    'id' => null,
                    'draft_key' => hash('sha256', implode('|', [
                        (string) $locked->getKey(),
                        (string) $target->getKey(),
                        'base_prices',
                        (string) ($row['id'] ?? $index),
                        $startsAt->toIso8601String(),
                    ])),
                    'currency' => strtoupper((string) ($row['currency'] ?? '')),
                    'billing_period' => (string) ($row['billing_period'] ?? ''),
                    'amount_minor' => (int) ($row['amount_minor'] ?? 0),
                    'is_complimentary' => (bool) ($row['is_complimentary'] ?? false),
                    'reason' => $row['reason'] ?? null,
                    'application_scope' => (string) ($row['application_scope'] ?? 'both'),
                    'is_active' => true,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $window['ends_at']?->toIso8601String(),
                    'metadata' => [
                        'draft_only' => true,
                        'rollback_target_version_id' => (int) $target->getKey(),
                        'rollback_target_row_id' => (int) ($row['id'] ?? 0),
                        'rollback_reason' => $normalizedReason,
                    ],
                ];
                $restoredCounts['base_prices']++;
            }

            // Keep platform-wide module identity/pricing outside this industry rollback.
            $currentModulesByKey = [];
            foreach (($candidate['modules'] ?? []) as $moduleEntry) {
                if (is_array($moduleEntry) && is_array($moduleEntry['module'] ?? null)) {
                    $module = $moduleEntry['module'];
                    $currentModulesByKey[(string) ($module['key'] ?? '')] = $module;
                }
            }

            // Restore the target industry's module availability while retaining current
            // source row IDs; new rules receive detached IDs and are created only on publish.
            $targetRulesByKey = [];
            foreach (($targetSnapshot['module_rules'] ?? []) as $entry) {
                if (!is_array($entry) || !is_array($entry['rule'] ?? null) || !is_array($entry['module'] ?? null)) {
                    throw new LogicException('The selected rollback target module-rule section is malformed.');
                }
                $targetRulesByKey[(string) ($entry['module']['key'] ?? '')] = $entry['rule'];
            }

            $defaultModuleKeys = array_values(array_filter(
                (array) data_get($candidate, 'business_type.default_modules', []),
                'is_string',
            ));
            $resolvedRuleKeys = [];
            foreach (($candidate['module_rules'] ?? []) as $index => $entry) {
                if (!is_array($entry) || !is_array($entry['rule'] ?? null) || !is_array($entry['module'] ?? null)) {
                    throw new LogicException('The current industry module-rule section is malformed.');
                }

                $moduleKey = (string) ($entry['module']['key'] ?? '');
                $module = $currentModulesByKey[$moduleKey] ?? null;
                if (!is_array($module) || $moduleKey === '') {
                    throw new LogicException('A current industry module rule no longer matches the platform module catalog.');
                }

                $resolvedRuleKeys[$moduleKey] = true;
                $targetRule = $targetRulesByKey[$moduleKey] ?? null;
                if (is_array($targetRule)) {
                    $availability = (string) ($targetRule['availability'] ?? '');
                    $displayOrder = (int) ($targetRule['display_order'] ?? 0);
                    $trialAccess = (bool) ($targetRule['trial_access_enabled'] ?? false);
                } else {
                    $availability = ((bool) ($module['is_core'] ?? false) || in_array($moduleKey, $defaultModuleKeys, true))
                        ? BusinessTypeModuleAvailability::Included->value
                        : match ((string) ($module['pricing_mode'] ?? 'included_only')) {
                            'paid' => BusinessTypeModuleAvailability::OptionalPaid->value,
                            'free' => BusinessTypeModuleAvailability::OptionalFree->value,
                            'admin_only' => BusinessTypeModuleAvailability::AdminOnly->value,
                            default => BusinessTypeModuleAvailability::Unavailable->value,
                        };
                    $displayOrder = 0;
                    $trialAccess = false;
                }

                $metadata = is_array($entry['rule']['metadata'] ?? null) ? $entry['rule']['metadata'] : [];
                $candidate['module_rules'][$index]['rule'] = array_merge($entry['rule'], [
                    'availability' => $availability,
                    'display_order' => $displayOrder,
                    'trial_access_enabled' => $trialAccess,
                    'metadata' => array_merge($metadata, [
                        'draft_only' => true,
                        'change_reason' => 'Industry catalog rollback to version '.$target->version.': '.$normalizedReason,
                    ]),
                ]);
                $restoredCounts['module_rules']++;
            }

            foreach ($targetRulesByKey as $moduleKey => $targetRule) {
                if (isset($resolvedRuleKeys[$moduleKey])) {
                    continue;
                }

                $module = $currentModulesByKey[$moduleKey] ?? null;
                if (!is_array($module)) {
                    throw new LogicException('The rollback target contains a module that is no longer in the platform catalog.');
                }

                $candidate['module_rules'][] = [
                    'draft_key' => hash('sha256', implode('|', [
                        (string) $locked->getKey(),
                        (string) $target->getKey(),
                        'module_rules',
                        $moduleKey,
                    ])),
                    'rule' => [
                        'id' => null,
                        'availability' => (string) ($targetRule['availability'] ?? ''),
                        'display_order' => (int) ($targetRule['display_order'] ?? 0),
                        'trial_access_enabled' => (bool) ($targetRule['trial_access_enabled'] ?? false),
                        'metadata' => [
                            'draft_only' => true,
                            'change_reason' => 'Industry catalog rollback to version '.$target->version.': '.$normalizedReason,
                        ],
                    ],
                    'module' => ['id' => (int) $module['id'], 'key' => $moduleKey],
                ];
                $restoredCounts['module_rules']++;
            }

            // Close current industry module prices, then append fresh rows from the target.
            foreach (($candidate['module_prices'] ?? []) as $index => $entry) {
                if (!is_array($entry) || !is_array($entry['price'] ?? null)) {
                    throw new LogicException('The current industry module-price section is malformed.');
                }
                if ($rowWindow($entry['price'], 'current module-price') === null) {
                    continue;
                }

                $metadata = is_array($entry['price']['metadata'] ?? null) ? $entry['price']['metadata'] : [];
                $candidate['module_prices'][$index]['price']['is_active'] = false;
                $candidate['module_prices'][$index]['price']['metadata'] = array_merge($metadata, [
                    'draft_only' => true,
                    'deactivation_reason' => $normalizedReason,
                    'deactivated_at' => $now->toIso8601String(),
                    'rollback_target_version_id' => (int) $target->getKey(),
                    'rollback_reason' => $normalizedReason,
                ]);
            }

            foreach (($targetSnapshot['module_prices'] ?? []) as $index => $entry) {
                if (!is_array($entry) || !is_array($entry['price'] ?? null) || !is_array($entry['module'] ?? null)) {
                    throw new LogicException('The selected rollback target module-price section is malformed.');
                }
                $moduleKey = (string) ($entry['module']['key'] ?? '');
                $module = $currentModulesByKey[$moduleKey] ?? null;
                if (!is_array($module)) {
                    throw new LogicException('The rollback target module price references a module that is no longer available.');
                }

                $window = $rowWindow($entry['price'], 'rollback target module-price');
                if ($window === null) {
                    continue;
                }

                $startsAt = $newStart($window['starts_at']);
                $row = $entry['price'];
                $candidate['module_prices'][] = [
                    'price' => [
                        'id' => null,
                        'draft_key' => hash('sha256', implode('|', [
                            (string) $locked->getKey(),
                            (string) $target->getKey(),
                            'module_prices',
                            $moduleKey,
                            (string) ($row['id'] ?? $index),
                            $startsAt->toIso8601String(),
                        ])),
                        'currency' => strtoupper((string) ($row['currency'] ?? '')),
                        'billing_period' => (string) ($row['billing_period'] ?? ''),
                        'amount_minor' => (int) ($row['amount_minor'] ?? 0),
                        'application_scope' => (string) ($row['application_scope'] ?? 'both'),
                        'is_active' => true,
                        'starts_at' => $startsAt->toIso8601String(),
                        'ends_at' => $window['ends_at']?->toIso8601String(),
                        'metadata' => [
                            'draft_only' => true,
                            'rollback_target_version_id' => (int) $target->getKey(),
                            'rollback_target_row_id' => (int) ($row['id'] ?? 0),
                            'rollback_reason' => $normalizedReason,
                        ],
                    ],
                    'module' => ['id' => (int) $module['id'], 'key' => $moduleKey],
                ];
                $restoredCounts['module_prices']++;
            }

            // Restore group-price rules with new rows; never reactivate historical rows.
            foreach (($candidate['price_rules'] ?? []) as $index => $row) {
                if (!is_array($row)) {
                    throw new LogicException('The current industry group-price section is malformed.');
                }
                if ($rowWindow($row, 'current group-price rule') === null) {
                    continue;
                }

                $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];
                $candidate['price_rules'][$index]['is_active'] = false;
                $candidate['price_rules'][$index]['metadata'] = array_merge($metadata, [
                    'draft_only' => true,
                    'deactivation_reason' => $normalizedReason,
                    'deactivated_at' => $now->toIso8601String(),
                    'rollback_target_version_id' => (int) $target->getKey(),
                    'rollback_reason' => $normalizedReason,
                ]);
            }

            foreach (($targetSnapshot['price_rules'] ?? []) as $index => $row) {
                if (!is_array($row)) {
                    throw new LogicException('The selected rollback target group-price section is malformed.');
                }
                $window = $rowWindow($row, 'rollback target group-price rule');
                if ($window === null) {
                    continue;
                }

                $startsAt = $newStart($window['starts_at']);
                $candidate['price_rules'][] = array_merge($row, [
                    'id' => null,
                    'draft_key' => hash('sha256', implode('|', [
                        (string) $locked->getKey(),
                        (string) $target->getKey(),
                        'price_rules',
                        (string) ($row['id'] ?? $index),
                        $startsAt->toIso8601String(),
                    ])),
                    'is_active' => true,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $window['ends_at']?->toIso8601String(),
                    'metadata' => [
                        'draft_only' => true,
                        'rollback_target_version_id' => (int) $target->getKey(),
                        'rollback_target_row_id' => (int) ($row['id'] ?? 0),
                        'rollback_reason' => $normalizedReason,
                    ],
                ]);
                $restoredCounts['price_rules']++;
            }

            $rollback = [
                'capture_method' => 'industry_catalog_rollback_service',
                'draft_version_id' => (int) $locked->getKey(),
                'source_version_id' => (int) $latestPublished->getKey(),
                'source_checksum' => (string) $locked->source_checksum,
                'target_version_id' => (int) $target->getKey(),
                'target_version_number' => (int) $target->version,
                'target_snapshot_checksum' => (string) $target->snapshot_checksum,
                'reason' => $normalizedReason,
                'captured_at' => $now->toIso8601String(),
                'restored_rows' => $restoredCounts,
            ];
            $metadata = $locked->metadata ?? [];
            $metadata['rollback'] = $rollback;

            $locked->forceFill([
                'snapshot' => $candidate,
                'snapshot_checksum' => $this->snapshotChecksum($candidate),
                'change_summary' => sprintf('Rollback proposal to INDUSTRY V%03d. %s', $target->version, $normalizedReason),
                'validation_report' => null,
                'metadata' => $metadata,
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }

    /**
     * Atomically project an approved industry catalog into its four industry
     * pricing tables. Global module pricing and existing billing snapshots are
     * deliberately outside this publication boundary.
     */
    public function publishApproved(
        CommercialCatalogVersion $version,
        User $publisher,
        string $reason,
        CommercialCatalogRenewalImpactReplayService $replayService,
    ): CommercialCatalogVersion {
        $reason = trim($reason);
        if (mb_strlen($reason) < 8) {
            throw new LogicException('An industry catalog publication requires a reason of at least eight characters.');
        }

        return DB::transaction(function () use ($version, $publisher, $reason, $replayService): CommercialCatalogVersion {
            $businessType = BusinessType::query()
                ->whereKey($version->business_type_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Lock the platform catalog first because an industry snapshot also contains
            // a read-only copy of global module identity and price rows.
            $modules = Module::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $globalPrices = ModulePrice::query()
                ->orderBy('module_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $basePrices = BusinessTypePrice::query()
                ->where('business_type_id', $businessType->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $moduleRules = BusinessTypeModuleRule::query()
                ->where('business_type_id', $businessType->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $modulePrices = BusinessTypeModulePrice::query()
                ->where('business_type_id', $businessType->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $priceRules = BusinessTypePriceRule::query()
                ->where('business_type_id', $businessType->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $locked = CommercialCatalogVersion::query()
                ->where('business_type_id', $businessType->getKey())
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($locked->status !== CommercialCatalogVersionStatus::Approved) {
                throw new LogicException('Only an independently approved industry catalog version can be published.');
            }

            if (
                (int) $locked->created_by_user_id === (int) $publisher->getKey()
                || (int) $locked->submitted_by_user_id === (int) $publisher->getKey()
            ) {
                throw new LogicException('The industry catalog maker cannot publish their own proposal.');
            }

            $decision = data_get($locked->metadata, 'review_decision');
            $reviewEvidence = data_get($locked->metadata, 'renewal_impact_preview');
            if (
                !is_array($decision)
                || ($decision['action'] ?? null) !== 'approved'
                || $locked->approved_by_user_id === null
                || (int) ($decision['reviewer_id'] ?? 0) !== (int) $locked->approved_by_user_id
                || (int) $locked->approved_by_user_id === (int) $locked->created_by_user_id
                || (int) $locked->approved_by_user_id === (int) $locked->submitted_by_user_id
                || !hash_equals((string) $locked->snapshot_checksum, (string) ($decision['candidate_checksum'] ?? ''))
                || !hash_equals((string) $locked->source_checksum, (string) ($decision['source_checksum'] ?? ''))
                || !is_array($reviewEvidence)
                || !hash_equals((string) data_get($reviewEvidence, 'impact_fingerprint', ''), (string) ($decision['impact_fingerprint'] ?? ''))
            ) {
                throw new LogicException('The approved industry catalog decision or independent reviewer evidence is missing or stale.');
            }

            $this->assertReadyForIndependentReview($locked);

            $latestPublished = CommercialCatalogVersion::query()
                ->where('business_type_id', $businessType->getKey())
                ->where('status', CommercialCatalogVersionStatus::Published->value)
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();

            if (
                !$latestPublished instanceof CommercialCatalogVersion
                || (int) $locked->source_version_id !== (int) $latestPublished->getKey()
                || !hash_equals((string) $locked->source_checksum, (string) $latestPublished->snapshot_checksum)
            ) {
                throw new LogicException('The published industry catalog baseline changed after review. Capture a fresh candidate and repeat independent approval.');
            }

            $liveBusinessType = BusinessType::query()->findOrFail($businessType->getKey());
            $liveSnapshot = $this->snapshot($liveBusinessType);
            if (!hash_equals((string) $locked->source_checksum, $this->snapshotChecksum($liveSnapshot))) {
                throw new LogicException('The live industry pricing baseline changed after review. Capture a fresh candidate before publication.');
            }

            $candidateSnapshot = $locked->snapshot;
            if (!is_array($candidateSnapshot)) {
                throw new LogicException('The approved industry catalog snapshot is malformed.');
            }

            $candidateChecksum = $this->snapshotChecksum($candidateSnapshot);
            if (!hash_equals((string) $locked->snapshot_checksum, $candidateChecksum)) {
                throw new LogicException('The approved industry catalog checksum does not match the candidate snapshot.');
            }

            // Replay again at release time so a reviewer cannot publish a stale financial
            // preview after workspaces, invoices or the effective pricing baseline changed.
            $freshReplay = $replayService->replay($locked);
            $freshEvidence = [
                'candidate_checksum' => (string) $locked->snapshot_checksum,
                'source_checksum' => (string) data_get($freshReplay, 'source_catalog.checksum', ''),
                'source_live_alignment_verified' => (bool) data_get($freshReplay, 'source_live_alignment.verified', false),
                'summary' => $freshReplay['summary'] ?? [],
                'currency_totals' => $freshReplay['currency_totals'] ?? [],
                'exclusion_counts' => data_get($freshReplay, 'exclusions.counts_by_reason', []),
                'exclusion_samples' => data_get($freshReplay, 'exclusions.samples', []),
                'exclusion_samples_truncated' => (bool) data_get($freshReplay, 'exclusions.samples_truncated', false),
                'workspace_samples' => $freshReplay['workspace_samples'] ?? [],
                'workspace_samples_truncated' => (bool) ($freshReplay['workspace_samples_truncated'] ?? false),
                'pricing_policy' => $freshReplay['pricing_policy'] ?? [],
            ];
            $freshFingerprint = $this->renewalImpactFingerprint($freshEvidence);
            if (!hash_equals((string) ($decision['impact_fingerprint'] ?? ''), $freshFingerprint)) {
                throw new LogicException('The renewal impact changed after independent approval. Capture a refreshed preview and obtain a new approval before publishing.');
            }

            $versionId = (int) $locked->getKey();
            $creatorId = (int) ($locked->created_by_user_id ?? $publisher->getKey());
            $publishedMetadata = function (mixed $value) use ($versionId): array {
                $metadata = is_array($value) ? $value : [];
                unset($metadata['draft_only']);
                $metadata['source_commercial_catalog_version_id'] = $versionId;
                $metadata['published_commercial_catalog_version_id'] = $versionId;

                return $metadata;
            };

            // Base subscription prices.
            foreach (($candidateSnapshot['base_prices'] ?? []) as $row) {
                if (!is_array($row)) {
                    throw new LogicException('The approved industry base-price section contains a malformed row.');
                }

                $id = (int) ($row['id'] ?? 0);
                $metadata = $publishedMetadata($row['metadata'] ?? []);
                if ($id > 0) {
                    $model = $basePrices->get($id);
                    if (!$model instanceof BusinessTypePrice || (int) $model->business_type_id !== (int) $businessType->getKey()) {
                        throw new LogicException('An industry base-price reference no longer belongs to this business type.');
                    }

                    $model->forceFill([
                        'ends_at' => $this->nullableDate($row['ends_at'] ?? null),
                        'is_active' => (bool) ($row['is_active'] ?? $model->is_active),
                        'metadata' => $metadata,
                    ])->save();

                    continue;
                }

                if (array_key_exists('id', $row) && $row['id'] !== null) {
                    throw new LogicException('A new industry base-price row cannot assign a live database ID.');
                }

                $model = BusinessTypePrice::query()->create([
                    'business_type_id' => $businessType->getKey(),
                    'currency' => strtoupper((string) ($row['currency'] ?? '')),
                    'billing_period' => (string) ($row['billing_period'] ?? ''),
                    'amount_minor' => (int) ($row['amount_minor'] ?? 0),
                    'is_complimentary' => (bool) ($row['is_complimentary'] ?? false),
                    'reason' => $row['reason'] ?? null,
                    'application_scope' => (string) ($row['application_scope'] ?? 'both'),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'starts_at' => $this->nullableDate($row['starts_at'] ?? null),
                    'ends_at' => $this->nullableDate($row['ends_at'] ?? null),
                    'created_by_user_id' => $creatorId,
                    'metadata' => $metadata,
                ]);
                $basePrices->put($model->getKey(), $model);
            }

            // Per-industry module availability.
            foreach (($candidateSnapshot['module_rules'] ?? []) as $entry) {
                if (!is_array($entry) || !is_array($entry['rule'] ?? null) || !is_array($entry['module'] ?? null)) {
                    throw new LogicException('The approved industry module-rule section contains a malformed entry.');
                }

                $rule = $entry['rule'];
                $moduleId = (int) ($entry['module']['id'] ?? 0);
                $module = $modules->get($moduleId);
                if (!$module instanceof Module || $module->key !== (string) ($entry['module']['key'] ?? '')) {
                    throw new LogicException('An industry module-rule reference no longer matches the platform module catalog.');
                }

                $id = (int) ($rule['id'] ?? 0);
                $metadata = $publishedMetadata($rule['metadata'] ?? []);
                if ($id > 0) {
                    $model = $moduleRules->get($id);
                    if (!$model instanceof BusinessTypeModuleRule || (int) $model->module_id !== $moduleId) {
                        throw new LogicException('An industry module-rule reference no longer belongs to the captured module.');
                    }

                    $model->forceFill([
                        'availability' => (string) ($rule['availability'] ?? ''),
                        'display_order' => (int) ($rule['display_order'] ?? 0),
                        'trial_access_enabled' => (bool) ($rule['trial_access_enabled'] ?? false),
                        'metadata' => $metadata,
                    ])->save();

                    continue;
                }

                if (array_key_exists('id', $rule) && $rule['id'] !== null) {
                    throw new LogicException('A new industry module-rule row cannot assign a live database ID.');
                }

                $model = BusinessTypeModuleRule::query()->create([
                    'business_type_id' => $businessType->getKey(),
                    'module_id' => $moduleId,
                    'availability' => (string) ($rule['availability'] ?? ''),
                    'display_order' => (int) ($rule['display_order'] ?? 0),
                    'trial_access_enabled' => (bool) ($rule['trial_access_enabled'] ?? false),
                    'metadata' => $metadata,
                ]);
                $moduleRules->put($model->getKey(), $model);
            }

            // Industry-specific prices for optional paid modules.
            foreach (($candidateSnapshot['module_prices'] ?? []) as $entry) {
                if (!is_array($entry) || !is_array($entry['price'] ?? null) || !is_array($entry['module'] ?? null)) {
                    throw new LogicException('The approved industry module-price section contains a malformed row.');
                }

                $price = $entry['price'];
                $moduleId = (int) ($entry['module']['id'] ?? 0);
                $module = $modules->get($moduleId);
                if (!$module instanceof Module || $module->key !== (string) ($entry['module']['key'] ?? '')) {
                    throw new LogicException('An industry module-price reference no longer matches the platform module catalog.');
                }

                $id = (int) ($price['id'] ?? 0);
                $metadata = $publishedMetadata($price['metadata'] ?? []);
                if ($id > 0) {
                    $model = $modulePrices->get($id);
                    if (!$model instanceof BusinessTypeModulePrice || (int) $model->module_id !== $moduleId) {
                        throw new LogicException('An industry module-price reference no longer belongs to the selected module.');
                    }

                    $model->forceFill([
                        'ends_at' => $this->nullableDate($price['ends_at'] ?? null),
                        'is_active' => (bool) ($price['is_active'] ?? $model->is_active),
                        'metadata' => $metadata,
                    ])->save();

                    continue;
                }

                if (array_key_exists('id', $price) && $price['id'] !== null) {
                    throw new LogicException('A new industry module-price row cannot assign a live database ID.');
                }

                $model = BusinessTypeModulePrice::query()->create([
                    'business_type_id' => $businessType->getKey(),
                    'module_id' => $moduleId,
                    'currency' => strtoupper((string) ($price['currency'] ?? '')),
                    'billing_period' => (string) ($price['billing_period'] ?? ''),
                    'amount_minor' => (int) ($price['amount_minor'] ?? 0),
                    'application_scope' => (string) ($price['application_scope'] ?? 'both'),
                    'is_active' => (bool) ($price['is_active'] ?? true),
                    'starts_at' => $this->nullableDate($price['starts_at'] ?? null),
                    'ends_at' => $this->nullableDate($price['ends_at'] ?? null),
                    'created_by_user_id' => $creatorId,
                    'metadata' => $metadata,
                ]);
                $modulePrices->put($model->getKey(), $model);
            }

            // Configuration-level group pricing.
            foreach (($candidateSnapshot['price_rules'] ?? []) as $row) {
                if (!is_array($row)) {
                    throw new LogicException('The approved industry group-price section contains a malformed row.');
                }

                $id = (int) ($row['id'] ?? 0);
                $metadata = $publishedMetadata($row['metadata'] ?? []);
                if ($id > 0) {
                    $model = $priceRules->get($id);
                    if (!$model instanceof BusinessTypePriceRule || (int) $model->business_type_id !== (int) $businessType->getKey()) {
                        throw new LogicException('A group-price rule reference no longer belongs to this business type.');
                    }

                    $model->forceFill([
                        'ends_at' => $this->nullableDate($row['ends_at'] ?? null),
                        'is_active' => (bool) ($row['is_active'] ?? false),
                        'metadata' => $metadata,
                    ])->save();

                    continue;
                }

                if (array_key_exists('id', $row) && $row['id'] !== null) {
                    throw new LogicException('A new group-price row cannot assign a live database ID.');
                }

                $model = BusinessTypePriceRule::query()->create([
                    'business_type_id' => $businessType->getKey(),
                    'name' => (string) ($row['name'] ?? ''),
                    'configuration_key' => (string) ($row['configuration_key'] ?? ''),
                    'module_keys' => $row['module_keys'] ?? null,
                    'rule_type' => (string) ($row['rule_type'] ?? ''),
                    'value_minor' => $row['value_minor'] ?? null,
                    'percentage_basis_points' => $row['percentage_basis_points'] ?? null,
                    'currency' => strtoupper((string) ($row['currency'] ?? '')),
                    'billing_period' => (string) ($row['billing_period'] ?? ''),
                    'application_scope' => (string) ($row['application_scope'] ?? 'both'),
                    'priority' => (int) ($row['priority'] ?? 100),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'starts_at' => $this->nullableDate($row['starts_at'] ?? null),
                    'ends_at' => $this->nullableDate($row['ends_at'] ?? null),
                    'created_by_user_id' => $creatorId,
                    'metadata' => $metadata,
                ]);
                $priceRules->put($model->getKey(), $model);
            }

            $publishedSnapshot = $this->snapshot(BusinessType::query()->findOrFail($businessType->getKey()));
            $publishedChecksum = $this->snapshotChecksum($publishedSnapshot);
            $previousVersionId = (int) $latestPublished->getKey();
            $publishedAt = now()->toImmutable();

            $metadata = $locked->metadata ?? [];
            $publicationEventType = filled(data_get($metadata, 'rollback.target_version_id'))
                ? 'rollback'
                : 'publish';
            $metadata['publication'] = [
                'event_type' => $publicationEventType,
                'reason' => $reason,
                'publisher_id' => (int) $publisher->getKey(),
                'published_at' => $publishedAt->toIso8601String(),
                'approved_candidate_checksum' => $locked->snapshot_checksum,
                'published_snapshot_checksum' => $publishedChecksum,
                'source_checksum' => $locked->source_checksum,
                'previous_published_version_id' => $previousVersionId,
                'rollback_target_version_id' => data_get($metadata, 'rollback.target_version_id'),
            ];

            $approvedCandidateChecksum = (string) $locked->snapshot_checksum;
            $locked->forceFill([
                'status' => CommercialCatalogVersionStatus::Published,
                'snapshot' => $publishedSnapshot,
                'snapshot_checksum' => $publishedChecksum,
                'published_by_user_id' => $publisher->getKey(),
                'published_at' => $publishedAt,
                'metadata' => $metadata,
            ])->save();

            $latestPublished->forceFill([
                'status' => CommercialCatalogVersionStatus::Superseded,
                'superseded_at' => $publishedAt,
            ])->save();

            CommercialCatalogPublicationEvent::query()->create([
                'business_type_id' => (int) $businessType->getKey(),
                'version_id' => (int) $locked->getKey(),
                'previous_published_version_id' => $previousVersionId,
                'actor_user_id' => (int) $publisher->getKey(),
                'event_type' => $publicationEventType,
                'approved_candidate_checksum' => $approvedCandidateChecksum,
                'published_snapshot_checksum' => $publishedChecksum,
                'source_checksum' => (string) $locked->source_checksum,
                'reason' => $reason,
                'occurred_at' => $publishedAt,
            ]);

            return $locked->refresh()->load('publicationEvent');
        }, attempts: 3);
    }

    /**
     * Parse an optional snapshot date and normalize it to UTC.
     */
    private function nullableDate(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value)->utc();
        } catch (Throwable) {
            throw new LogicException('The approved catalog contains an invalid effective date.');
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function snapshot(BusinessType $businessType): array
    {
        $businessType->loadMissing([
            'prices' => fn ($query) => $query->orderBy('id'),
            'moduleRules.module' => fn ($query) => $query->orderBy('modules.id'),
            'modulePrices.module' => fn ($query) => $query->orderBy('modules.id'),
            'priceRules' => fn ($query) => $query->orderBy('id'),
        ]);

        $modules = Module::query()
            ->with(['prices' => fn ($query) => $query->orderBy('id')])
            ->orderBy('id')
            ->get()
            ->map(fn (Module $module): array => [
                'module' => Arr::only($module->toArray(), [
                    'id', 'key', 'name', 'description', 'is_core', 'is_active',
                    'pricing_mode', 'business_type_restricted',
                ]),
                'global_prices' => $module->prices
                    ->map(fn ($price): array => Arr::only($price->toArray(), [
                        'id', 'currency', 'billing_period', 'amount_minor',
                        'is_active', 'starts_at', 'ends_at', 'metadata',
                    ]))
                    ->all(),
            ])
            ->all();

        return [
            'schema_version' => 1,
            'business_type' => Arr::only($businessType->toArray(), [
                'id', 'slug', 'name', 'description', 'default_modules', 'is_active',
            ]),
            'base_prices' => $businessType->prices
                ->map(fn ($price): array => Arr::only($price->toArray(), [
                    'id', 'currency', 'billing_period', 'amount_minor',
                    'is_complimentary', 'reason', 'application_scope', 'is_active',
                    'starts_at', 'ends_at', 'metadata',
                ]))
                ->all(),
            'module_rules' => $businessType->moduleRules
                ->map(fn ($rule): array => [
                    'rule' => Arr::only($rule->toArray(), [
                        'id', 'availability', 'display_order', 'trial_access_enabled', 'metadata',
                    ]),
                    'module' => Arr::only($rule->module?->toArray() ?? [], ['id', 'key']),
                ])
                ->all(),
            'module_prices' => $businessType->modulePrices
                ->map(fn ($price): array => [
                    'price' => Arr::only($price->toArray(), [
                        'id', 'currency', 'billing_period', 'amount_minor',
                        'application_scope', 'is_active', 'starts_at', 'ends_at', 'metadata',
                    ]),
                    'module' => Arr::only($price->module?->toArray() ?? [], ['id', 'key']),
                ])
                ->all(),
            'price_rules' => $businessType->priceRules
                ->map(fn ($rule): array => Arr::only($rule->toArray(), [
                    'id', 'name', 'configuration_key', 'module_keys', 'rule_type',
                    'value_minor', 'percentage_basis_points', 'currency',
                    'billing_period', 'application_scope', 'priority', 'is_active',
                    'starts_at', 'ends_at', 'metadata',
                ]))
                ->all(),
            'modules' => $modules,
        ];
    }

    /**
     * Replace one base-price row inside an unvalidated draft snapshot only.
     *
     * The previous row is closed at the replacement start and a detached row is
     * appended. No live commercial pricing table is written.
     */
    public function replaceDraftBasePrice(
        CommercialCatalogVersion $version,
        string $sourcePriceKey,
        int $amountMinor,
        CarbonInterface $startsAt,
        ?string $reason = null,
    ): CommercialCatalogVersion {
        $version->refresh();

        if ($version->status !== CommercialCatalogVersionStatus::Draft) {
            throw new LogicException('Only a draft catalog version can be edited. Capture a new draft after validation.');
        }

        $sourcePriceId = null;
        $sourceDraftKey = null;

        if (str_starts_with($sourcePriceKey, 'id:') && ctype_digit(substr($sourcePriceKey, 3))) {
            $sourcePriceId = (int) substr($sourcePriceKey, 3);
        } elseif (str_starts_with($sourcePriceKey, 'draft:') && filled(substr($sourcePriceKey, 6))) {
            $sourceDraftKey = substr($sourcePriceKey, 6);
        } else {
            throw new LogicException('The selected draft base-price reference is invalid.');
        }

        if ($amountMinor < 1) {
            throw new LogicException('A draft base-price replacement requires a positive amount.');
        }

        $snapshot = $version->snapshot;

        if (!is_array($snapshot) || !is_array($snapshot['base_prices'] ?? null) || !array_is_list($snapshot['base_prices'])) {
            throw new LogicException('The draft snapshot base-price section is invalid.');
        }

        $sourceIndex = null;
        $sourcePrice = null;

        foreach ($snapshot['base_prices'] as $index => $price) {
            $matchesSource = is_array($price) && (
                ($sourcePriceId !== null && (int) ($price['id'] ?? 0) === $sourcePriceId)
                || ($sourceDraftKey !== null && (string) ($price['draft_key'] ?? '') === $sourceDraftKey)
            );

            if ($matchesSource) {
                if ($sourceIndex !== null) {
                    throw new LogicException('The selected source price ID is duplicated inside this draft snapshot.');
                }

                $sourceIndex = $index;
                $sourcePrice = $price;
            }
        }

        if (!is_array($sourcePrice) || $sourceIndex === null) {
            throw new LogicException('The selected source base price does not belong to this draft snapshot.');
        }

        if (!(bool) ($sourcePrice['is_active'] ?? false)) {
            throw new LogicException('Only an active base-price row can be replaced in a draft.');
        }

        try {
            $sourceStartsAt = CarbonImmutable::parse((string) ($sourcePrice['starts_at'] ?? ''))->utc();
            $replacementStartsAt = CarbonImmutable::instance($startsAt)->utc();
            $sourceEndsAt = blank($sourcePrice['ends_at'] ?? null)
                ? null
                : CarbonImmutable::parse((string) $sourcePrice['ends_at'])->utc();
        } catch (Throwable) {
            throw new LogicException('The selected source base-price row has an invalid effective date.');
        }

        if (!$replacementStartsAt->greaterThan($sourceStartsAt)) {
            throw new LogicException('The replacement must start after the selected source price start date.');
        }

        if ($sourceEndsAt !== null && !$replacementStartsAt->lessThan($sourceEndsAt)) {
            throw new LogicException('The selected source price is no longer effective at the replacement start date.');
        }

        $replacementStartsAtIso = $replacementStartsAt->toIso8601String();
        $snapshot['base_prices'][$sourceIndex]['ends_at'] = $replacementStartsAtIso;

        $replacement = $sourcePrice;
        $replacement['id'] = null;
        $replacement['draft_key'] = hash('sha256', implode('|', [
            (string) $version->getKey(),
            $sourcePriceKey,
            $replacementStartsAtIso,
            (string) $amountMinor,
        ]));
        $replacement['amount_minor'] = $amountMinor;
        $replacement['is_complimentary'] = false;
        $replacement['reason'] = null;
        $replacement['starts_at'] = $replacementStartsAtIso;
        $replacement['ends_at'] = $sourceEndsAt?->toIso8601String();
        $replacement['metadata'] = array_merge(
            is_array($sourcePrice['metadata'] ?? null) ? $sourcePrice['metadata'] : [],
            [
                'draft_only' => true,
                'replaces_source_price_key' => $sourcePriceKey,
                'change_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            ],
        );

        $snapshot['base_prices'][] = $replacement;

        $canonicalJson = json_encode(
            $this->canonicalize($snapshot),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        $summary = trim((string) $version->change_summary);
        $changeLabel = sprintf(
            'Draft base price %s replaced with %s %s minor units effective %s.',
            $sourcePriceKey,
            (string) ($sourcePrice['currency'] ?? ''),
            number_format($amountMinor),
            $replacementStartsAtIso,
        );

        $version->forceFill([
            'snapshot' => $snapshot,
            'snapshot_checksum' => hash('sha256', $canonicalJson),
            'validation_report' => null,
            'change_summary' => mb_substr(trim($summary.' '.$changeLabel), 0, 500),
        ])->save();

        return $version->refresh();
    }

    /**
     * Change one industry's module availability inside a detached Draft snapshot.
     */
    public function setDraftModuleAvailability(
        CommercialCatalogVersion $version,
        string $moduleKey,
        BusinessTypeModuleAvailability $availability,
        int $displayOrder = 0,
        bool $trialAccessEnabled = false,
        ?string $reason = null,
    ): CommercialCatalogVersion {
        return DB::transaction(function () use (
            $version,
            $moduleKey,
            $availability,
            $displayOrder,
            $trialAccessEnabled,
            $reason,
        ): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($lockedVersion->status !== CommercialCatalogVersionStatus::Draft) {
                throw new LogicException('Only a draft catalog version can change module availability.');
            }

            if ($displayOrder < 0 || $displayOrder > 65535) {
                throw new LogicException('Draft module display order must be between 0 and 65535.');
            }

            $moduleKey = trim($moduleKey);
            if ($moduleKey === '') {
                throw new LogicException('A draft module key is required.');
            }

            $snapshot = $lockedVersion->snapshot;
            $moduleRules = $snapshot['module_rules'] ?? [];
            $moduleSnapshots = $snapshot['modules'] ?? [];
            $defaultModules = data_get($snapshot, 'business_type.default_modules', []);

            if (
                !is_array($snapshot)
                || !is_array($moduleRules)
                || !array_is_list($moduleRules)
                || !is_array($moduleSnapshots)
                || !array_is_list($moduleSnapshots)
                || !is_array($defaultModules)
                || !array_is_list($defaultModules)
            ) {
                throw new LogicException('The draft module catalog sections are invalid.');
            }

            $moduleSnapshot = null;
            foreach ($moduleSnapshots as $entry) {
                if (!is_array($entry)) {
                    throw new LogicException('The draft global module snapshot contains an invalid row.');
                }

                if ((string) data_get($entry, 'module.key') !== $moduleKey) {
                    continue;
                }

                if ($moduleSnapshot !== null) {
                    throw new LogicException('The selected module appears more than once in the draft snapshot.');
                }

                $moduleSnapshot = (array) ($entry['module'] ?? []);
            }

            if (
                $moduleSnapshot === null
                || !(bool) ($moduleSnapshot['is_active'] ?? false)
            ) {
                throw new LogicException('The selected module is not active in this draft snapshot.');
            }

            $isCore = (bool) ($moduleSnapshot['is_core'] ?? false);
            $isDefault = in_array($moduleKey, $defaultModules, true);

            if (($isCore || $isDefault) && $availability !== BusinessTypeModuleAvailability::Included) {
                throw new LogicException('Core and industry-default modules must remain included in the draft catalog.');
            }

            if ($trialAccessEnabled && $availability !== BusinessTypeModuleAvailability::OptionalPaid) {
                throw new LogicException('Trial access can only be enabled for optional paid draft modules.');
            }

            $moduleId = (int) ($moduleSnapshot['id'] ?? 0);
            if ($moduleId < 1) {
                throw new LogicException('The selected draft module does not have a valid identifier.');
            }

            $matchIndex = null;
            foreach ($moduleRules as $index => $entry) {
                if (!is_array($entry)) {
                    throw new LogicException('The draft module rule list contains a malformed entry.');
                }

                if ((int) data_get($entry, 'module.id') === $moduleId) {
                    if ($matchIndex !== null) {
                        throw new LogicException('The selected module has duplicate availability rules in this draft.');
                    }

                    $matchIndex = $index;
                }
            }

            $existingEntry = $matchIndex === null ? [] : $moduleRules[$matchIndex];
            $existingRule = (array) ($existingEntry['rule'] ?? []);
            $metadata = is_array($existingRule['metadata'] ?? null) ? $existingRule['metadata'] : [];
            $reason = trim((string) $reason);

            $rule = array_merge($existingRule, [
                'id' => $existingRule['id'] ?? null,
                'availability' => $availability->value,
                'display_order' => $displayOrder,
                'trial_access_enabled' => $trialAccessEnabled,
                'metadata' => array_merge($metadata, [
                    'draft_only' => true,
                    'change_reason' => $reason !== '' ? $reason : null,
                ]),
            ]);

            $entry = $existingEntry;
            $entry['rule'] = $rule;
            $entry['module'] = [
                'id' => $moduleId,
                'key' => $moduleKey,
            ];

            if (($rule['id'] ?? null) === null) {
                $entry['draft_key'] = (string) ($entry['draft_key'] ?? hash('sha256', implode('|', [
                    (string) $lockedVersion->getKey(),
                    'module-rule',
                    $moduleKey,
                ])));
            }

            if ($matchIndex === null) {
                $moduleRules[] = $entry;
            } else {
                $moduleRules[$matchIndex] = $entry;
            }

            $snapshot['module_rules'] = $moduleRules;
            $canonicalJson = json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            $lockedVersion->forceFill([
                'snapshot' => $snapshot,
                'snapshot_checksum' => hash('sha256', $canonicalJson),
                'validation_report' => null,
                'change_summary' => mb_substr(trim(
                    (string) $lockedVersion->change_summary
                    .' Draft module availability '.$moduleKey.' set to '.$availability->value.'.',
                ), 0, 500),
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Add a new industry-specific module price inside a detached Draft.
     */
    public function addDraftModulePrice(
        CommercialCatalogVersion $version,
        string $moduleKey,
        int $amountMinor,
        string $currency,
        PlanBillingPeriod|string $billingPeriod,
        string $applicationScope,
        CarbonInterface $startsAt,
        ?CarbonInterface $endsAt = null,
    ): CommercialCatalogVersion {
        return DB::transaction(function () use (
            $version,
            $moduleKey,
            $amountMinor,
            $currency,
            $billingPeriod,
            $applicationScope,
            $startsAt,
            $endsAt,
        ): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($lockedVersion->status !== CommercialCatalogVersionStatus::Draft) {
                throw new LogicException('Only a draft catalog version can receive an industry module price.');
            }

            if ($amountMinor < 1) {
                throw new LogicException('An industry module price must be positive.');
            }

            $currency = strtoupper(trim($currency));
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                throw new LogicException('A valid three-letter currency code is required.');
            }

            $period = $billingPeriod instanceof PlanBillingPeriod
                ? $billingPeriod
                : PlanBillingPeriod::tryFrom(trim($billingPeriod));

            if (!$period instanceof PlanBillingPeriod) {
                throw new LogicException('The industry module price billing period is not supported.');
            }

            if (!in_array($applicationScope, ['both', 'new_workspaces', 'renewals'], true)) {
                throw new LogicException('The industry module price application scope is not supported.');
            }

            $startsAt = CarbonImmutable::instance($startsAt)->utc();
            $endsAt = $endsAt !== null ? CarbonImmutable::instance($endsAt)->utc() : null;

            if ($endsAt !== null && !$endsAt->greaterThan($startsAt)) {
                throw new LogicException('The module price effective end must be later than its start.');
            }

            $snapshot = $lockedVersion->snapshot;
            $modulePrices = $snapshot['module_prices'] ?? [];
            $moduleSnapshots = $snapshot['modules'] ?? [];
            $moduleRules = $snapshot['module_rules'] ?? [];
            $defaultModules = data_get($snapshot, 'business_type.default_modules', []);

            if (
                !is_array($snapshot)
                || !is_array($modulePrices)
                || !array_is_list($modulePrices)
                || !is_array($moduleSnapshots)
                || !array_is_list($moduleSnapshots)
                || !is_array($moduleRules)
                || !array_is_list($moduleRules)
                || !is_array($defaultModules)
            ) {
                throw new LogicException('The draft module price or module catalog sections are invalid.');
            }

            $moduleSnapshot = null;
            foreach ($moduleSnapshots as $entry) {
                if (is_array($entry) && (string) data_get($entry, 'module.key') === $moduleKey) {
                    $moduleSnapshot = (array) ($entry['module'] ?? []);
                    break;
                }
            }

            $moduleId = (int) ($moduleSnapshot['id'] ?? 0);
            if (
                $moduleSnapshot === null
                || $moduleId < 1
                || !(bool) ($moduleSnapshot['is_active'] ?? false)
                || (bool) ($moduleSnapshot['is_core'] ?? false)
                || in_array($moduleKey, $defaultModules, true)
            ) {
                throw new LogicException('Industry module prices require an active non-core optional module in the draft snapshot.');
            }

            $availability = null;
            foreach ($moduleRules as $ruleEntry) {
                if (
                    is_array($ruleEntry)
                    && (int) data_get($ruleEntry, 'module.id') === $moduleId
                ) {
                    $availability = (string) data_get($ruleEntry, 'rule.availability', '');
                    break;
                }
            }

            if ($availability === null) {
                $availability = match ((string) ($moduleSnapshot['pricing_mode'] ?? 'included_only')) {
                    'paid' => 'optional_paid',
                    'free' => 'optional_free',
                    'admin_only' => 'admin_only',
                    default => 'unavailable',
                };
            }

            if ($availability !== BusinessTypeModuleAvailability::OptionalPaid->value) {
                throw new LogicException('Set this module to optional paid in the draft before adding an industry price.');
            }

            $windows = [];
            foreach ($modulePrices as $index => $entry) {
                if (!is_array($entry) || !is_array($entry['price'] ?? null)) {
                    throw new LogicException('The draft module-price list contains a malformed entry.');
                }

                if ((int) data_get($entry, 'module.id') !== $moduleId) {
                    continue;
                }

                $price = $entry['price'];
                if (
                    !(bool) ($price['is_active'] ?? false)
                    || strtoupper((string) ($price['currency'] ?? '')) !== $currency
                    || (string) ($price['billing_period'] ?? '') !== $period->value
                ) {
                    continue;
                }

                $existingScope = (string) ($price['application_scope'] ?? '');
                $scopesOverlap = $applicationScope === 'both'
                    || $existingScope === 'both'
                    || $applicationScope === $existingScope;

                if (!$scopesOverlap) {
                    continue;
                }

                try {
                    $existingStart = CarbonImmutable::parse((string) ($price['starts_at'] ?? ''))->utc();
                    $existingEnd = blank($price['ends_at'] ?? null)
                        ? null
                        : CarbonImmutable::parse((string) $price['ends_at'])->utc();
                } catch (Throwable) {
                    throw new LogicException('An existing module price in the draft contains an invalid effective date.');
                }

                $datesOverlap = ($endsAt === null || $existingStart->lessThan($endsAt))
                    && ($existingEnd === null || $startsAt->lessThan($existingEnd));

                if ($datesOverlap) {
                    throw new LogicException('This draft already contains an overlapping module price for the same currency, period and application scope. Replace the existing row or choose a non-overlapping window.');
                }

                $windows[$index] = true;
            }

            $startsAtIso = $startsAt->toIso8601String();
            $draftKey = hash('sha256', implode('|', [
                (string) $lockedVersion->getKey(),
                $moduleKey,
                $currency,
                $period->value,
                $applicationScope,
                $startsAtIso,
                (string) $amountMinor,
            ]));

            $modulePrices[] = [
                'price' => [
                    'id' => null,
                    'draft_key' => $draftKey,
                    'currency' => $currency,
                    'billing_period' => $period->value,
                    'amount_minor' => $amountMinor,
                    'application_scope' => $applicationScope,
                    'is_active' => true,
                    'starts_at' => $startsAtIso,
                    'ends_at' => $endsAt?->toIso8601String(),
                    'metadata' => [
                        'draft_only' => true,
                    ],
                ],
                'module' => [
                    'id' => $moduleId,
                    'key' => $moduleKey,
                ],
            ];

            $snapshot['module_prices'] = $modulePrices;
            $canonicalJson = json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            $changeLabel = sprintf(
                'Draft industry module price added for %s: %s %s %s effective %s.',
                $moduleKey,
                $currency,
                number_format($amountMinor),
                $period->value,
                $startsAtIso,
            );

            $lockedVersion->forceFill([
                'snapshot' => $snapshot,
                'snapshot_checksum' => hash('sha256', $canonicalJson),
                'validation_report' => null,
                'change_summary' => mb_substr(trim(
                    (string) $lockedVersion->change_summary.' '.$changeLabel,
                ), 0, 500),
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Replace an industry module-price row inside a Draft without touching live prices.
     */
    public function replaceDraftModulePrice(
        CommercialCatalogVersion $version,
        string $sourcePriceKey,
        int $amountMinor,
        CarbonInterface $startsAt,
        ?string $reason = null,
    ): CommercialCatalogVersion {
        return DB::transaction(function () use (
            $version,
            $sourcePriceKey,
            $amountMinor,
            $startsAt,
            $reason,
        ): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($lockedVersion->status !== CommercialCatalogVersionStatus::Draft) {
                throw new LogicException('Only a draft catalog version can be edited.');
            }

            $sourcePriceId = null;
            $sourceDraftKey = null;

            if (str_starts_with($sourcePriceKey, 'id:') && ctype_digit(substr($sourcePriceKey, 3))) {
                $sourcePriceId = (int) substr($sourcePriceKey, 3);
            } elseif (str_starts_with($sourcePriceKey, 'draft:') && filled(substr($sourcePriceKey, 6))) {
                $sourceDraftKey = substr($sourcePriceKey, 6);
            } else {
                throw new LogicException('The selected draft module-price reference is invalid.');
            }

            if ($amountMinor < 1) {
                throw new LogicException('An industry module draft price must be positive.');
            }

            $snapshot = $lockedVersion->snapshot;
            $modulePrices = $snapshot['module_prices'] ?? [];
            $moduleSnapshots = $snapshot['modules'] ?? [];
            $moduleRules = $snapshot['module_rules'] ?? [];
            $defaultModules = data_get($snapshot, 'business_type.default_modules', []);

            if (
                !is_array($snapshot)
                || !is_array($modulePrices)
                || !array_is_list($modulePrices)
                || !is_array($moduleSnapshots)
                || !array_is_list($moduleSnapshots)
                || !is_array($moduleRules)
                || !array_is_list($moduleRules)
                || !is_array($defaultModules)
            ) {
                throw new LogicException('The draft module price or module catalog sections are invalid.');
            }

            $sourceIndex = null;
            $sourceEntry = null;

            foreach ($modulePrices as $index => $entry) {
                if (!is_array($entry) || !is_array($entry['price'] ?? null)) {
                    throw new LogicException('The draft module-price list contains a malformed entry.');
                }

                $price = $entry['price'];
                $matchesSource = (
                    $sourcePriceId !== null
                    && (int) ($price['id'] ?? 0) === $sourcePriceId
                ) || (
                    $sourceDraftKey !== null
                    && (string) ($price['draft_key'] ?? '') === $sourceDraftKey
                );

                if ($matchesSource) {
                    if ($sourceIndex !== null) {
                        throw new LogicException('The selected module-price reference is duplicated in this draft snapshot.');
                    }

                    $sourceIndex = $index;
                    $sourceEntry = $entry;
                }
            }

            if (!is_array($sourceEntry) || $sourceIndex === null) {
                throw new LogicException('The selected source module price does not belong to this draft snapshot.');
            }

            $module = (array) ($sourceEntry['module'] ?? []);
            $moduleId = (int) ($module['id'] ?? 0);
            $moduleKey = (string) ($module['key'] ?? '');

            if ($moduleId < 1 || $moduleKey === '' || !(bool) ($sourceEntry['price']['is_active'] ?? false)) {
                throw new LogicException('The selected source module-price row is invalid or inactive.');
            }

            $moduleSnapshot = null;
            foreach ($moduleSnapshots as $entry) {
                if (is_array($entry) && (string) data_get($entry, 'module.key') === $moduleKey) {
                    $moduleSnapshot = (array) ($entry['module'] ?? []);
                    break;
                }
            }

            if (
                $moduleSnapshot === null
                || !(bool) ($moduleSnapshot['is_active'] ?? false)
                || (bool) ($moduleSnapshot['is_core'] ?? false)
                || in_array($moduleKey, $defaultModules, true)
            ) {
                throw new LogicException('Industry module prices can only be configured for active non-core optional modules.');
            }

            $availability = null;
            foreach ($moduleRules as $ruleEntry) {
                if (
                    is_array($ruleEntry)
                    && (int) data_get($ruleEntry, 'module.id') === $moduleId
                ) {
                    $availability = (string) data_get($ruleEntry, 'rule.availability', '');
                    break;
                }
            }

            if ($availability === null) {
                $availability = match ((string) ($moduleSnapshot['pricing_mode'] ?? 'included_only')) {
                    'paid' => 'optional_paid',
                    'free' => 'optional_free',
                    'admin_only' => 'admin_only',
                    default => 'unavailable',
                };
            }

            if ($availability !== 'optional_paid') {
                throw new LogicException('The module must be optional paid in this draft before an industry price override can be edited.');
            }

            $sourcePrice = (array) $sourceEntry['price'];

            try {
                $sourceStartsAt = CarbonImmutable::parse((string) ($sourcePrice['starts_at'] ?? ''))->utc();
                $replacementStartsAt = CarbonImmutable::instance($startsAt)->utc();
                $sourceEndsAt = blank($sourcePrice['ends_at'] ?? null)
                    ? null
                    : CarbonImmutable::parse((string) $sourcePrice['ends_at'])->utc();
            } catch (Throwable) {
                throw new LogicException('The selected source module-price row has an invalid effective date.');
            }

            if (!$replacementStartsAt->greaterThan($sourceStartsAt)) {
                throw new LogicException('The replacement must start after the selected source module-price start date.');
            }

            if ($sourceEndsAt !== null && !$replacementStartsAt->lessThan($sourceEndsAt)) {
                throw new LogicException('The selected module price is no longer effective at the replacement start date.');
            }

            $replacementStartsAtIso = $replacementStartsAt->toIso8601String();
            $snapshot['module_prices'][$sourceIndex]['price']['ends_at'] = $replacementStartsAtIso;

            $replacement = $sourcePrice;
            $replacement['id'] = null;
            $replacement['draft_key'] = hash('sha256', implode('|', [
                (string) $lockedVersion->getKey(),
                $sourcePriceKey,
                $replacementStartsAtIso,
                (string) $amountMinor,
            ]));
            $replacement['amount_minor'] = $amountMinor;
            $replacement['starts_at'] = $replacementStartsAtIso;
            $replacement['ends_at'] = $sourceEndsAt?->toIso8601String();
            $replacement['metadata'] = array_merge(
                is_array($sourcePrice['metadata'] ?? null) ? $sourcePrice['metadata'] : [],
                [
                    'draft_only' => true,
                    'replaces_source_price_key' => $sourcePriceKey,
                    'change_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                ],
            );

            $snapshot['module_prices'][] = [
                'price' => $replacement,
                'module' => [
                    'id' => $moduleId,
                    'key' => $moduleKey,
                ],
            ];

            $canonicalJson = json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            $summary = trim((string) $lockedVersion->change_summary);
            $changeLabel = sprintf(
                'Draft module price %s (%s) replaced with %s %s minor units effective %s.',
                $sourcePriceKey,
                $moduleKey,
                $currency = (string) ($sourcePrice['currency'] ?? ''),
                number_format($amountMinor),
                $replacementStartsAtIso,
            );

            $lockedVersion->forceFill([
                'snapshot' => $snapshot,
                'snapshot_checksum' => hash('sha256', $canonicalJson),
                'validation_report' => null,
                'change_summary' => mb_substr(trim($summary.' '.$changeLabel), 0, 500),
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Add a group-price rule to a detached draft without mutating live pricing tables.
     *
     * @param  array<int, string>  $moduleKeys
     */
    public function addDraftPriceRule(
        CommercialCatalogVersion $version,
        string $name,
        array $moduleKeys,
        BusinessTypePriceRuleType $ruleType,
        ?int $valueMinor,
        ?int $percentageBasisPoints,
        string $currency,
        PlanBillingPeriod|string $billingPeriod,
        string $applicationScope,
        int $priority,
        CarbonInterface $startsAt,
        ?string $reason = null,
    ): CommercialCatalogVersion {
        return DB::transaction(function () use (
            $version,
            $name,
            $moduleKeys,
            $ruleType,
            $valueMinor,
            $percentageBasisPoints,
            $currency,
            $billingPeriod,
            $applicationScope,
            $priority,
            $startsAt,
            $reason,
        ): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($lockedVersion->status !== CommercialCatalogVersionStatus::Draft) {
                throw new LogicException('Only a draft catalog version can receive a group-price rule.');
            }

            $snapshot = $lockedVersion->snapshot;

            if (!is_array($snapshot)) {
                throw new LogicException('The draft catalog snapshot is invalid.');
            }

            $priceRules = $snapshot['price_rules'] ?? [];
            $moduleSnapshots = $snapshot['modules'] ?? [];
            $industryRules = $snapshot['module_rules'] ?? [];

            if (
                !is_array($priceRules)
                || !array_is_list($priceRules)
                || !is_array($moduleSnapshots)
                || !array_is_list($moduleSnapshots)
                || !is_array($industryRules)
                || !array_is_list($industryRules)
            ) {
                throw new LogicException('The draft catalog pricing or module sections are invalid.');
            }

            $normalizedKeys = array_values(array_unique(array_map(
                static fn (string $key): string => trim($key),
                $moduleKeys,
            )));
            sort($normalizedKeys);

            if ($normalizedKeys !== $moduleKeys) {
                throw new LogicException('Draft group-price module keys must be unique, trimmed and sorted.');
            }

            $businessType = (array) ($snapshot['business_type'] ?? []);
            $defaultModules = $businessType['default_modules'] ?? [];
            $defaultModules = is_array($defaultModules) && array_is_list($defaultModules)
                ? $defaultModules
                : [];

            foreach ($normalizedKeys as $moduleKey) {
                if ($moduleKey === '') {
                    throw new LogicException('A selected group-price module key cannot be empty.');
                }

                $moduleSnapshot = null;

                foreach ($moduleSnapshots as $entry) {
                    if (is_array($entry) && (string) data_get($entry, 'module.key') === $moduleKey) {
                        $moduleSnapshot = (array) ($entry['module'] ?? []);
                        break;
                    }
                }

                if (
                    $moduleSnapshot === null
                    || !(bool) ($moduleSnapshot['is_active'] ?? false)
                    || (bool) ($moduleSnapshot['is_core'] ?? false)
                    || in_array($moduleKey, $defaultModules, true)
                ) {
                    throw new LogicException('Group-price rules can only include active, non-core optional paid modules from this catalog snapshot.');
                }

                $industryAvailability = null;

                foreach ($industryRules as $industryRule) {
                    if (
                        is_array($industryRule)
                        && (string) data_get($industryRule, 'module.key') === $moduleKey
                    ) {
                        $industryAvailability = (string) data_get($industryRule, 'rule.availability', '');
                        break;
                    }
                }

                if ($industryAvailability === null) {
                    $industryAvailability = match ((string) ($moduleSnapshot['pricing_mode'] ?? 'included_only')) {
                        'paid' => 'optional_paid',
                        'free' => 'optional_free',
                        'admin_only' => 'admin_only',
                        default => 'unavailable',
                    };
                }

                if ($industryAvailability !== 'optional_paid') {
                    throw new LogicException('Every selected module must be optional paid in this exact catalog snapshot.');
                }
            }

            $currency = strtoupper(trim($currency));
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                throw new LogicException('A valid three-letter currency code is required.');
            }

            $period = $billingPeriod instanceof PlanBillingPeriod
                ? $billingPeriod
                : PlanBillingPeriod::tryFrom(trim($billingPeriod));

            if (!$period instanceof PlanBillingPeriod) {
                throw new LogicException('The group-price rule billing period is not supported.');
            }

            if (!in_array($applicationScope, ['both', 'new_workspaces', 'renewals'], true)) {
                throw new LogicException('The group-price rule application scope is not supported.');
            }

            if ($priority < 0 || $priority > 65535) {
                throw new LogicException('The group-price rule priority must be between 0 and 65535.');
            }

            if ($ruleType === BusinessTypePriceRuleType::PercentageDiscount) {
                if (
                    $percentageBasisPoints === null
                    || $percentageBasisPoints < 0
                    || $percentageBasisPoints > 10000
                    || $valueMinor !== null
                ) {
                    throw new LogicException('A percentage rule requires a percentage from 0 to 10000 basis points and no fixed amount.');
                }
            } elseif (
                $valueMinor === null
                || $valueMinor < 0
                || $percentageBasisPoints !== null
            ) {
                throw new LogicException('A fixed group-price rule requires a non-negative fixed amount and no percentage value.');
            }

            $reason = trim((string) $reason);
            if (
                $ruleType === BusinessTypePriceRuleType::FixedFinalPrice
                && $valueMinor === 0
                && $reason === ''
            ) {
                throw new LogicException('A zero-price final offer requires an explicit administrative reason.');
            }

            $startsAt = CarbonImmutable::instance($startsAt)->utc();
            $configurationKey = $normalizedKeys === []
                ? '*'
                : WorkspaceConfigurationPricingService::configurationKey($normalizedKeys);

            $draftKey = hash('sha256', json_encode([
                'version_id' => (int) $lockedVersion->getKey(),
                'configuration_key' => $configurationKey,
                'rule_type' => $ruleType->value,
                'value_minor' => $valueMinor,
                'percentage_basis_points' => $percentageBasisPoints,
                'currency' => $currency,
                'billing_period' => $period->value,
                'application_scope' => $applicationScope,
                'priority' => $priority,
                'starts_at' => $startsAt->toIso8601String(),
                'name' => trim($name),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            $priceRules[] = [
                'id' => null,
                'draft_key' => $draftKey,
                'name' => trim($name),
                'configuration_key' => $configurationKey,
                'module_keys' => $normalizedKeys === [] ? null : $normalizedKeys,
                'rule_type' => $ruleType->value,
                'value_minor' => $valueMinor,
                'percentage_basis_points' => $percentageBasisPoints,
                'currency' => $currency,
                'billing_period' => $period->value,
                'application_scope' => $applicationScope,
                'priority' => $priority,
                'is_active' => true,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => null,
                'metadata' => [
                    'reason' => $reason !== '' ? $reason : null,
                    'draft_only' => true,
                ],
            ];

            $snapshot['price_rules'] = $priceRules;
            $canonicalJson = json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            $summary = trim((string) $lockedVersion->change_summary);
            $changeLabel = sprintf(
                'Draft group-price rule added for %s %s %s at priority %d effective %s.',
                $configurationKey === '*' ? 'industry default' : implode('+', $normalizedKeys),
                $currency,
                $period->value,
                $priority,
                $startsAt->toIso8601String(),
            );

            $lockedVersion->forceFill([
                'snapshot' => $snapshot,
                'snapshot_checksum' => hash('sha256', $canonicalJson),
                'validation_report' => null,
                'change_summary' => mb_substr(trim($summary.' '.$changeLabel), 0, 500),
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Replace an existing group-price rule in a detached draft using a new effective window.
     *
     * The original row is retained and closed at the replacement start. The new
     * row is detached from live pricing and keeps the original rule dimensions.
     */
    public function replaceDraftPriceRule(
        CommercialCatalogVersion $version,
        string $sourceRuleKey,
        ?int $valueMinor,
        ?int $percentageBasisPoints,
        CarbonInterface $startsAt,
        ?string $reason = null,
    ): CommercialCatalogVersion {
        return DB::transaction(function () use (
            $version,
            $sourceRuleKey,
            $valueMinor,
            $percentageBasisPoints,
            $startsAt,
            $reason,
        ): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($lockedVersion->status !== CommercialCatalogVersionStatus::Draft) {
                throw new LogicException('Only a draft catalog version can replace a group-price rule.');
            }

            $snapshot = $lockedVersion->snapshot;
            $priceRules = $snapshot['price_rules'] ?? null;

            if (!array_is_list($priceRules)) {
                throw new LogicException('The draft group-price rule section is invalid.');
            }

            $ruleIndex = $this->draftPriceRuleIndex($priceRules, $sourceRuleKey);
            $sourceRule = $priceRules[$ruleIndex];

            if (!(bool) ($sourceRule['is_active'] ?? false)) {
                throw new LogicException('An inactive draft group-price rule cannot be replaced.');
            }

            $ruleType = BusinessTypePriceRuleType::tryFrom((string) ($sourceRule['rule_type'] ?? ''));

            if (!$ruleType instanceof BusinessTypePriceRuleType) {
                throw new LogicException('The source group-price rule type is invalid.');
            }

            if ($ruleType === BusinessTypePriceRuleType::PercentageDiscount) {
                if (
                    $percentageBasisPoints === null
                    || $percentageBasisPoints < 0
                    || $percentageBasisPoints > 10000
                    || $valueMinor !== null
                ) {
                    throw new LogicException('A percentage replacement requires a value from 0 to 10000 basis points only.');
                }
            } elseif (
                $valueMinor === null
                || $valueMinor < 0
                || $percentageBasisPoints !== null
            ) {
                throw new LogicException('A fixed-price replacement requires a non-negative amount only.');
            }

            $reason = trim((string) $reason);
            if (
                $ruleType === BusinessTypePriceRuleType::FixedFinalPrice
                && $valueMinor === 0
                && $reason === ''
            ) {
                throw new LogicException('A zero-price final offer requires an explicit administrative reason.');
            }

            try {
                $sourceStartAt = CarbonImmutable::parse((string) ($sourceRule['starts_at'] ?? ''))->utc();
                $sourceEndAt = blank($sourceRule['ends_at'] ?? null)
                    ? null
                    : CarbonImmutable::parse((string) $sourceRule['ends_at'])->utc();
                $replacementStartsAt = CarbonImmutable::instance($startsAt)->utc();
            } catch (Throwable) {
                throw new LogicException('The source or replacement group-price effective date is invalid.');
            }

            if (!$replacementStartsAt->greaterThan($sourceStartAt)) {
                throw new LogicException('A replacement must start strictly after its source rule.');
            }

            if ($sourceEndAt !== null && !$replacementStartsAt->lessThan($sourceEndAt)) {
                throw new LogicException('A replacement must start before the source rule end date.');
            }

            $draftKey = hash('sha256', json_encode([
                'version_id' => (int) $lockedVersion->getKey(),
                'source_rule_key' => $sourceRuleKey,
                'starts_at' => $replacementStartsAt->toIso8601String(),
                'value_minor' => $valueMinor,
                'percentage_basis_points' => $percentageBasisPoints,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            $sourceMetadata = is_array($sourceRule['metadata'] ?? null) ? $sourceRule['metadata'] : [];
            $sourceMetadata = array_merge($sourceMetadata, [
                'draft_only' => true,
                'replacement_draft_key' => $draftKey,
                'replacement_effective_at' => $replacementStartsAt->toIso8601String(),
                'replacement_reason' => $reason !== '' ? $reason : null,
            ]);

            $sourceRule['ends_at'] = $replacementStartsAt->toIso8601String();
            $sourceRule['metadata'] = $sourceMetadata;
            $priceRules[$ruleIndex] = $sourceRule;

            $replacementRule = $sourceRule;
            $replacementRule['id'] = null;
            $replacementRule['draft_key'] = $draftKey;
            $replacementRule['value_minor'] = $valueMinor;
            $replacementRule['percentage_basis_points'] = $percentageBasisPoints;
            $replacementRule['starts_at'] = $replacementStartsAt->toIso8601String();
            $replacementRule['ends_at'] = $sourceEndAt?->toIso8601String();
            $replacementRule['is_active'] = true;
            $replacementRule['metadata'] = array_merge($sourceMetadata, [
                'draft_only' => true,
                'reason' => $reason !== '' ? $reason : null,
                'replacement_of' => $sourceRuleKey,
            ]);

            $priceRules[] = $replacementRule;
            $snapshot['price_rules'] = $priceRules;

            $canonicalJson = json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            $summary = trim((string) $lockedVersion->change_summary);
            $changeLabel = sprintf(
                'Draft group-price rule %s replaced effective %s.',
                $sourceRuleKey,
                $replacementStartsAt->toIso8601String(),
            );

            $lockedVersion->forceFill([
                'snapshot' => $snapshot,
                'snapshot_checksum' => hash('sha256', $canonicalJson),
                'validation_report' => null,
                'change_summary' => mb_substr(trim($summary.' '.$changeLabel), 0, 500),
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Deactivate one group-price rule in a draft without deleting its audit history.
     */
    public function deactivateDraftPriceRule(
        CommercialCatalogVersion $version,
        string $sourceRuleKey,
        string $reason,
    ): CommercialCatalogVersion {
        return DB::transaction(function () use ($version, $sourceRuleKey, $reason): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($lockedVersion->status !== CommercialCatalogVersionStatus::Draft) {
                throw new LogicException('Only a draft catalog version can deactivate a group-price rule.');
            }

            $reason = trim($reason);
            if ($reason === '') {
                throw new LogicException('A reason is required to deactivate a draft group-price rule.');
            }

            $snapshot = $lockedVersion->snapshot;
            $priceRules = $snapshot['price_rules'] ?? null;

            if (!array_is_list($priceRules)) {
                throw new LogicException('The draft group-price rule section is invalid.');
            }

            $ruleIndex = $this->draftPriceRuleIndex($priceRules, $sourceRuleKey);
            $rule = $priceRules[$ruleIndex];

            if (!(bool) ($rule['is_active'] ?? false)) {
                throw new LogicException('The selected draft group-price rule is already inactive.');
            }

            $metadata = is_array($rule['metadata'] ?? null) ? $rule['metadata'] : [];
            $rule['is_active'] = false;
            $rule['metadata'] = array_merge($metadata, [
                'draft_only' => true,
                'deactivated_at' => now()->toIso8601String(),
                'deactivation_reason' => $reason,
            ]);

            $priceRules[$ruleIndex] = $rule;
            $snapshot['price_rules'] = $priceRules;

            $canonicalJson = json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );

            $summary = trim((string) $lockedVersion->change_summary);
            $changeLabel = sprintf('Draft group-price rule %s deactivated.', $sourceRuleKey);

            $lockedVersion->forceFill([
                'snapshot' => $snapshot,
                'snapshot_checksum' => hash('sha256', $canonicalJson),
                'validation_report' => null,
                'change_summary' => mb_substr(trim($summary.' '.$changeLabel), 0, 500),
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Produce a read-only exposure inventory for a validated or draft snapshot.
     *
     * Counts are operational exposure indicators, not a claim that existing
     * customer prices or issued invoices will be rewritten.
     *
     * @return array<string, mixed>
     */
    public function impactPreview(CommercialCatalogVersion $version): array
    {
        $version->loadMissing('sourceVersion');
        $businessTypeId = (int) $version->business_type_id;
        $source = $version->sourceVersion->snapshot ?? [];
        $target = $version->snapshot;
        $sections = [
            'business_type',
            'base_prices',
            'module_rules',
            'module_prices',
            'price_rules',
            'modules',
        ];
        $changes = [];

        foreach ($sections as $section) {
            $before = $source[$section] ?? null;
            $after = $target[$section] ?? null;
            $beforeHash = hash('sha256', json_encode(
                $this->canonicalize(is_array($before) ? $before : ['value' => $before]),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ));
            $afterHash = hash('sha256', json_encode(
                $this->canonicalize(is_array($after) ? $after : ['value' => $after]),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ));

            $changes[$section] = [
                'changed' => $beforeHash !== $afterHash,
                'before_checksum' => $beforeHash,
                'after_checksum' => $afterHash,
            ];
        }

        $tenantQuery = DB::table('tenants')
            ->where('business_type_id', $businessTypeId)
            ->whereNull('deleted_at');

        $workspaceCount = (clone $tenantQuery)->count();

        $countRelated = static function (string $table) use ($businessTypeId): int {
            return DB::table($table)
                ->join('tenants', 'tenants.id', '=', $table.'.tenant_id')
                ->where('tenants.business_type_id', $businessTypeId)
                ->whereNull('tenants.deleted_at')
                ->count();
        };

        return [
            'business_type_id' => $businessTypeId,
            'version' => (int) $version->version,
            'source_version' => $version->sourceVersion?->version,
            'changed_sections' => collect($changes)
                ->filter(static fn (array $change): bool => $change['changed'])
                ->keys()
                ->values()
                ->all(),
            'section_changes' => $changes,
            'exposure' => [
                'workspaces' => $workspaceCount,
                'subscriptions' => $countRelated('subscriptions'),
                'feature_billing_accounts' => $countRelated('workspace_feature_billing_accounts'),
                'feature_selections' => $countRelated('workspace_feature_selections'),
                'feature_invoices' => $countRelated('workspace_feature_invoices'),
            ],
            'historical_data_policy' => [
                'existing_subscription_snapshots_mutated' => false,
                'existing_feature_price_snapshots_mutated' => false,
                'issued_invoices_mutated' => false,
                'activation_required_to_change_future_quotes' => true,
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Combine the operational exposure inventory with an exact read-only renewal replay.
     *
     * Only validated candidate versions can be used for this financial preview.
     *
     * @return array<string, mixed>
     */
    public function renewalImpactPreview(
        CommercialCatalogVersion $version,
        CommercialCatalogRenewalImpactReplayService $replayService,
        ?CarbonInterface $evaluatedAt = null,
    ): array {
        $version->refresh();

        if ($version->status !== CommercialCatalogVersionStatus::Validated) {
            throw new LogicException('Only a validated commercial catalog version can produce a renewal impact preview.');
        }

        $replayReport = $replayService->replay($version, $evaluatedAt);
        $preview = [
            'preview_schema_version' => 1,
            'exposure_inventory' => $this->impactPreview($version),
            'renewal_replay' => $replayReport,
            'generated_at' => now()->toIso8601String(),
        ];

        $this->recordRenewalImpactEvidence($version, $replayReport);

        return $preview;
    }

    /**
     * Submit a validated, previewed catalog version for independent review.
     */
    public function submitForApproval(
        CommercialCatalogVersion $version,
        User $actor,
    ): CommercialCatalogVersion {
        return DB::transaction(function () use ($version, $actor): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($lockedVersion->status !== CommercialCatalogVersionStatus::Validated) {
                throw new LogicException('Only a validated catalog version can be submitted for approval.');
            }

            $this->assertReadyForIndependentReview($lockedVersion);

            $metadata = $lockedVersion->metadata ?? [];
            $metadata['submitted_checksum'] = $lockedVersion->snapshot_checksum;
            $metadata['submitted_source_checksum'] = $lockedVersion->source_checksum;

            $lockedVersion->forceFill([
                'status' => CommercialCatalogVersionStatus::PendingApproval,
                'submitted_by_user_id' => $actor->getKey(),
                'submitted_at' => now()->toImmutable(),
                'approved_by_user_id' => null,
                'approved_at' => null,
                'metadata' => $metadata,
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Approve a pending catalog version after an independent, fresh financial replay.
     *
     * Approval is not publication and does not mutate live pricing tables.
     */
    public function approveForReview(
        CommercialCatalogVersion $version,
        User $actor,
        CommercialCatalogRenewalImpactReplayService $replayService,
    ): CommercialCatalogVersion {
        $candidate = CommercialCatalogVersion::query()
            ->with('sourceVersion')
            ->findOrFail($version->getKey());

        if ($candidate->status !== CommercialCatalogVersionStatus::PendingApproval) {
            throw new LogicException('Only a pending catalog version can be approved.');
        }

        if ((int) $candidate->submitted_by_user_id === (int) $actor->getKey()) {
            throw new LogicException('The submitter cannot approve their own commercial catalog version.');
        }

        $this->assertReadyForIndependentReview($candidate);

        // Re-run the entire read-only replay immediately before approval.
        $freshReplay = $replayService->replay($candidate);
        $freshEvidence = [
            'candidate_checksum' => (string) $candidate->snapshot_checksum,
            'source_checksum' => (string) data_get($freshReplay, 'source_catalog.checksum', ''),
            'source_live_alignment_verified' => (bool) data_get($freshReplay, 'source_live_alignment.verified', false),
            'summary' => $freshReplay['summary'] ?? [],
            'currency_totals' => $freshReplay['currency_totals'] ?? [],
            'exclusion_counts' => data_get($freshReplay, 'exclusions.counts_by_reason', []),
            'exclusion_samples' => data_get($freshReplay, 'exclusions.samples', []),
            'exclusion_samples_truncated' => (bool) data_get($freshReplay, 'exclusions.samples_truncated', false),
            'workspace_samples' => $freshReplay['workspace_samples'] ?? [],
            'workspace_samples_truncated' => (bool) ($freshReplay['workspace_samples_truncated'] ?? false),
            'pricing_policy' => $freshReplay['pricing_policy'] ?? [],
        ];
        $freshImpactFingerprint = $this->renewalImpactFingerprint($freshEvidence);
        $reviewedImpactFingerprint = (string) data_get($candidate->metadata, 'renewal_impact_preview.impact_fingerprint', '');

        if ($reviewedImpactFingerprint === '' || !hash_equals($reviewedImpactFingerprint, $freshImpactFingerprint)) {
            DB::transaction(function () use ($candidate, $actor, $freshReplay): void {
                $lockedVersion = CommercialCatalogVersion::query()
                    ->lockForUpdate()
                    ->findOrFail($candidate->getKey());

                if (
                    $lockedVersion->status !== CommercialCatalogVersionStatus::PendingApproval
                    || !hash_equals((string) $lockedVersion->snapshot_checksum, (string) $candidate->snapshot_checksum)
                    || (int) $lockedVersion->submitted_by_user_id !== (int) $candidate->submitted_by_user_id
                ) {
                    throw new LogicException('The catalog version changed while the reviewer was refreshing its financial impact. Reload and review it again.');
                }

                $this->recordRenewalImpactEvidence($lockedVersion, $freshReplay);
                $metadata = $lockedVersion->metadata ?? [];
                $metadata['review_refresh_required_at'] = now()->toIso8601String();
                $metadata['review_refresh_required_by'] = (int) $actor->getKey();
                $lockedVersion->forceFill(['metadata' => $metadata])->save();
            }, attempts: 3);

            throw new LogicException('The renewal impact changed since the reviewer last opened it. The updated financial preview is now saved; review the refreshed figures before approving.');
        }

        return DB::transaction(function () use ($candidate, $actor, $freshReplay): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($candidate->getKey());

            if (
                $lockedVersion->status !== CommercialCatalogVersionStatus::PendingApproval
                || !hash_equals((string) $lockedVersion->snapshot_checksum, (string) $candidate->snapshot_checksum)
                || (int) $lockedVersion->submitted_by_user_id !== (int) $candidate->submitted_by_user_id
            ) {
                throw new LogicException('The catalog version changed while approval was being processed. Reload and review it again.');
            }

            $this->recordRenewalImpactEvidence($lockedVersion, $freshReplay);
            $metadata = $lockedVersion->metadata ?? [];

            unset($metadata['review_refresh_required_at'], $metadata['review_refresh_required_by']);
            $impactEvidence = data_get($metadata, 'renewal_impact_preview', []);
            $metadata['review_decision'] = [
                'action' => 'approved',
                'reviewer_id' => (int) $actor->getKey(),
                'reviewed_at' => now()->toIso8601String(),
                'candidate_checksum' => (string) $lockedVersion->snapshot_checksum,
                'source_checksum' => (string) $lockedVersion->source_checksum,
                'impact_fingerprint' => (string) data_get($impactEvidence, 'impact_fingerprint', ''),
                'publication_status' => 'not_published',
            ];

            $lockedVersion->forceFill([
                'status' => CommercialCatalogVersionStatus::Approved,
                'approved_by_user_id' => $actor->getKey(),
                'approved_at' => now()->toImmutable(),
                'metadata' => $metadata,
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Reject a pending version with an auditable reason.
     */
    public function rejectForReview(
        CommercialCatalogVersion $version,
        User $actor,
        string $reason,
    ): CommercialCatalogVersion {
        $reason = trim($reason);

        if ($reason === '') {
            throw new LogicException('A rejection reason is required.');
        }

        return DB::transaction(function () use ($version, $actor, $reason): CommercialCatalogVersion {
            $lockedVersion = CommercialCatalogVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($lockedVersion->status !== CommercialCatalogVersionStatus::PendingApproval) {
                throw new LogicException('Only a pending catalog version can be rejected.');
            }

            if ((int) $lockedVersion->submitted_by_user_id === (int) $actor->getKey()) {
                throw new LogicException('The submitter cannot review or reject their own commercial catalog version.');
            }

            $this->assertReadyForIndependentReview($lockedVersion);
            $metadata = $lockedVersion->metadata ?? [];
            $impactEvidence = data_get($metadata, 'renewal_impact_preview', []);
            $metadata['review_decision'] = [
                'action' => 'rejected',
                'reviewer_id' => (int) $actor->getKey(),
                'reviewed_at' => now()->toIso8601String(),
                'candidate_checksum' => (string) $lockedVersion->snapshot_checksum,
                'source_checksum' => (string) $lockedVersion->source_checksum,
                'impact_fingerprint' => (string) data_get($impactEvidence, 'impact_fingerprint', ''),
                'reason' => $reason,
            ];

            $lockedVersion->forceFill([
                'status' => CommercialCatalogVersionStatus::Rejected,
                'metadata' => $metadata,
            ])->save();

            return $lockedVersion->refresh();
        }, attempts: 3);
    }

    /**
     * Validate a detached draft before it can enter the approval workflow.
     *
     * @return array{valid: bool, errors: array<int, array{code: string, path: string, message: string}>, warnings: array<int, array{code: string, path: string, message: string}>, metrics: array<string, int>}
     */
    public function validateDraft(CommercialCatalogVersion $version): array
    {
        $version->refresh();

        if ($version->status !== CommercialCatalogVersionStatus::Draft) {
            throw new LogicException('Only a draft commercial catalog version can be validated.');
        }

        $snapshot = $version->snapshot;
        $errors = [];
        $warnings = [];
        $addError = static function (string $code, string $path, string $message) use (&$errors): void {
            $errors[] = compact('code', 'path', 'message');
        };
        $addWarning = static function (string $code, string $path, string $message) use (&$warnings): void {
            $warnings[] = compact('code', 'path', 'message');
        };

        try {
            $canonicalJson = json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
            $actualChecksum = hash('sha256', $canonicalJson);
            if (!hash_equals($version->snapshot_checksum, $actualChecksum)) {
                $addError('checksum_mismatch', 'snapshot_checksum', 'The stored snapshot checksum does not match its contents.');
            }
        } catch (JsonException) {
            $addError('snapshot_not_serializable', 'snapshot', 'The snapshot cannot be serialized as canonical JSON.');
        }

        if (($snapshot['schema_version'] ?? null) !== 1) {
            $addError('unsupported_schema', 'schema_version', 'Only commercial catalog snapshot schema version 1 is supported.');
        }

        if ((int) data_get($snapshot, 'business_type.id') !== (int) $version->business_type_id) {
            $addError('industry_mismatch', 'business_type.id', 'The snapshot industry does not match the version owner.');
        }

        $sourceSnapshot = $version->source_snapshot;
        if (!is_array($sourceSnapshot)) {
            $addError('missing_source_snapshot', 'source_snapshot', 'The immutable source baseline is missing. Capture a fresh Draft after the baseline is established.');
            $sourceSnapshot = [];
        } else {
            $sourceChecksum = $this->snapshotChecksum($sourceSnapshot);
            if ($version->source_checksum === null || !hash_equals((string) $version->source_checksum, $sourceChecksum)) {
                $addError('source_snapshot_checksum_mismatch', 'source_checksum', 'The immutable source snapshot does not match its recorded checksum.');
            }

            $sourceVersion = $version->sourceVersion()->first();
            if (
                !$sourceVersion instanceof CommercialCatalogVersion
                || $sourceVersion->status !== CommercialCatalogVersionStatus::Published
                || (int) $sourceVersion->business_type_id !== (int) $version->business_type_id
                || !hash_equals((string) $sourceVersion->snapshot_checksum, $sourceChecksum)
            ) {
                $addError('invalid_published_source', 'source_version_id', 'A matching published source baseline for this industry is required.');
            }

            $rollbackDeactivationAllowed = $this->isVerifiedRollbackDraft(
                $version,
                $sourceVersion instanceof CommercialCatalogVersion ? $sourceVersion : null,
                $addError,
            );
            $this->validateSnapshotProvenance($sourceSnapshot, $snapshot, $rollbackDeactivationAllowed, $addError);
        }

        $businessType = BusinessType::query()->find($version->business_type_id);
        if (!$businessType instanceof BusinessType) {
            $addError('missing_industry', 'business_type.id', 'The industry no longer exists.');
        } else {
            $liveSnapshot = $this->snapshot($businessType);
            $liveChecksum = $this->snapshotChecksum($liveSnapshot);
            if ($version->source_checksum === null || !hash_equals((string) $version->source_checksum, $liveChecksum)) {
                $addError('live_source_drift', 'source_checksum', 'Industry pricing or the global module catalog changed after this Draft was captured. Capture a fresh Draft before review.');
            }

            $candidateGlobalModules = $snapshot['modules'] ?? null;
            $liveGlobalModules = $liveSnapshot['modules'] ?? null;

            if (
                !is_array($candidateGlobalModules)
                || !array_is_list($candidateGlobalModules)
                || !is_array($liveGlobalModules)
                || !array_is_list($liveGlobalModules)
            ) {
                $addError('invalid_global_module_catalog', 'modules', 'Global module pricing must remain a complete read-only snapshot inside an industry catalog.');
            } else {
                $candidateGlobalChecksum = hash('sha256', json_encode(
                    $this->canonicalize($candidateGlobalModules),
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                ));
                $liveGlobalChecksum = hash('sha256', json_encode(
                    $this->canonicalize($liveGlobalModules),
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                ));

                if (!hash_equals($liveGlobalChecksum, $candidateGlobalChecksum)) {
                    $addError(
                        'global_module_catalog_scope_changed',
                        'modules',
                        'Global module pricing and module identity are read-only in an industry candidate. Capture and review those changes through Global Pricing Governance.',
                    );
                }
            }
        }

        $validPeriods = array_column(PlanBillingPeriod::cases(), 'value');
        $validAvailability = array_column(BusinessTypeModuleAvailability::cases(), 'value');
        $validRuleTypes = array_column(BusinessTypePriceRuleType::cases(), 'value');

        $basePrices = $snapshot['base_prices'] ?? [];
        if (!is_array($basePrices) || !array_is_list($basePrices)) {
            $addError('invalid_base_prices', 'base_prices', 'Base prices must be a list.');
            $basePrices = [];
        }
        $this->validatePriceRows($basePrices, 'base_prices', false, $validPeriods, $addError);

        $moduleRules = $snapshot['module_rules'] ?? [];
        if (!is_array($moduleRules) || !array_is_list($moduleRules)) {
            $addError('invalid_module_rules', 'module_rules', 'Module rules must be a list.');
            $moduleRules = [];
        }
        $seenRuleModules = [];
        foreach ($moduleRules as $index => $entry) {
            if (!is_array($entry)) {
                $addError('invalid_module_rule', "module_rules.{$index}", 'A module rule entry must be an object.');

                continue;
            }
            $moduleId = (int) data_get($entry, 'module.id');
            $availability = (string) data_get($entry, 'rule.availability', '');
            if ($moduleId < 1 || $availability === '' || !in_array($availability, $validAvailability, true)) {
                $addError('invalid_module_rule', "module_rules.{$index}", 'A module rule must reference a module and a supported availability.');
            }
            if ($moduleId > 0 && isset($seenRuleModules[$moduleId])) {
                $addError('duplicate_module_rule', "module_rules.{$index}", 'A module can have only one industry availability rule.');
            }
            $seenRuleModules[$moduleId] = true;
        }

        $modulePrices = $snapshot['module_prices'] ?? [];
        if (!is_array($modulePrices) || !array_is_list($modulePrices)) {
            $addError('invalid_module_prices', 'module_prices', 'Industry module prices must be a list.');
            $modulePrices = [];
        }

        $moduleDefinitions = [];
        $moduleDefinitionsByKey = [];
        foreach (($snapshot['modules'] ?? []) as $moduleEntry) {
            if (is_array($moduleEntry) && is_array($moduleEntry['module'] ?? null)) {
                $moduleDefinition = $moduleEntry['module'];
                $moduleId = (int) ($moduleDefinition['id'] ?? 0);
                $moduleKey = trim((string) ($moduleDefinition['key'] ?? ''));

                if ($moduleId > 0) {
                    $moduleDefinitions[$moduleId] = $moduleDefinition;
                }

                if ($moduleKey !== '') {
                    $moduleDefinitionsByKey[$moduleKey] = $moduleDefinition;
                }
            }
        }

        $availabilityByModuleId = [];
        foreach ($moduleRules as $moduleRuleEntry) {
            if (is_array($moduleRuleEntry)) {
                $availabilityByModuleId[(int) data_get($moduleRuleEntry, 'module.id')] =
                    (string) data_get($moduleRuleEntry, 'rule.availability', '');
            }
        }

        $defaultModuleKeys = $snapshot['business_type']['default_modules'] ?? [];
        $defaultModuleKeys = is_array($defaultModuleKeys) && array_is_list($defaultModuleKeys)
            ? array_values(array_filter($defaultModuleKeys, 'is_string'))
            : [];

        foreach ($modulePrices as $index => $entry) {
            if (!is_array($entry)) {
                $addError('invalid_industry_module_price', "module_prices.{$index}", 'An industry module price entry must be an object.');

                continue;
            }
            $moduleId = (int) data_get($entry, 'module.id');
            $moduleKey = (string) data_get($entry, 'module.key', '');
            $amount = (int) data_get($entry, 'price.amount_minor', -1);
            if ($moduleId < 1 || $moduleKey === '' || $amount < 1) {
                $addError('invalid_industry_module_price', "module_prices.{$index}", 'An industry module price must reference a module and have a positive amount.');
            }

            $moduleDefinition = $moduleDefinitions[$moduleId] ?? null;
            if (
                !is_array($moduleDefinition)
                || !(bool) ($moduleDefinition['is_active'] ?? false)
                || (bool) ($moduleDefinition['is_core'] ?? false)
                || in_array($moduleKey, $defaultModuleKeys, true)
            ) {
                $addError('invalid_industry_module_price_module', "module_prices.{$index}.module", 'Industry module prices require an active non-core module that is not an industry default.');
            } else {
                $availability = $availabilityByModuleId[$moduleId] ?? match ((string) ($moduleDefinition['pricing_mode'] ?? 'included_only')) {
                    'paid' => 'optional_paid',
                    'free' => 'optional_free',
                    'admin_only' => 'admin_only',
                    default => 'unavailable',
                };

                if ($availability !== BusinessTypeModuleAvailability::OptionalPaid->value) {
                    $addError('industry_price_requires_optional_paid', "module_prices.{$index}.module", 'An industry module price requires an optional paid module in the same catalog snapshot.');
                }
            }
        }
        $this->validatePriceRows(
            array_map(
                static fn ($entry): array => [
                    ...(array) (((array) $entry)['price'] ?? []),
                    'module_id' => (int) data_get($entry, 'module.id'),
                ],
                $modulePrices,
            ),
            'module_prices',
            true,
            $validPeriods,
            $addError,
        );

        $priceRules = $snapshot['price_rules'] ?? [];
        if (!is_array($priceRules) || !array_is_list($priceRules)) {
            $addError('invalid_price_rules', 'price_rules', 'Group-price rules must be a list.');
            $priceRules = [];
        }
        $this->validateGroupPriceRules(
            $priceRules,
            $validPeriods,
            $validRuleTypes,
            $addError,
            $moduleDefinitionsByKey,
            $availabilityByModuleId,
            $defaultModuleKeys,
        );

        $modules = $snapshot['modules'] ?? [];
        if (!is_array($modules) || !array_is_list($modules)) {
            $addError('invalid_modules', 'modules', 'Global module snapshots must be a list.');
            $modules = [];
        }
        foreach ($modules as $index => $entry) {
            if (!is_array($entry)) {
                $addError('invalid_module_snapshot', "modules.{$index}", 'A global module snapshot entry must be an object.');

                continue;
            }
            $module = (array) ($entry['module'] ?? []);
            if ((int) ($module['id'] ?? 0) < 1 || blank($module['key'] ?? null)) {
                $addError('invalid_module_snapshot', "modules.{$index}.module", 'Every global module snapshot must include a valid ID and key.');
            }
            $globalPrices = $entry['global_prices'] ?? [];
            if (!is_array($globalPrices) || !array_is_list($globalPrices)) {
                $addError('invalid_global_module_prices', "modules.{$index}.global_prices", 'Global module prices must be a list.');
                $globalPrices = [];
            }
            foreach ($globalPrices as $priceIndex => $price) {
                if (!is_array($price) || (int) ($price['amount_minor'] ?? -1) < 1) {
                    $addError('invalid_global_module_price', "modules.{$index}.global_prices.{$priceIndex}", 'A global paid module price must be positive.');
                }
            }
            $this->validatePriceRows(
                $globalPrices,
                "modules.{$index}.global_prices",
                true,
                $validPeriods,
                $addError,
            );
        }

        if ($basePrices === []) {
            $addWarning('no_base_price_configured', 'base_prices', 'No mandatory base price is captured; quotes for this industry may remain unavailable.');
        }

        $report = [
            'valid' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
            'metrics' => [
                'base_prices' => count($basePrices),
                'module_rules' => count($moduleRules),
                'industry_module_prices' => count($modulePrices),
                'group_price_rules' => count($priceRules),
                'modules' => count($modules),
            ],
            'validated_at' => now()->toIso8601String(),
            'checksum' => $version->snapshot_checksum,
            'source_checksum' => $version->source_checksum,
        ];

        $version->forceFill([
            'validation_report' => $report,
            'status' => $report['valid']
                ? CommercialCatalogVersionStatus::Validated
                : CommercialCatalogVersionStatus::Draft,
        ])->save();

        return $report;
    }

    /**
     * Compute a stable checksum for a catalog snapshot using canonical key order.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function snapshotChecksum(array $snapshot): string
    {
        return hash('sha256', json_encode(
            $this->canonicalize($snapshot),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
    }

    /**
     * Verify that a candidate changes only fields owned by its industry catalog.
     *
     * @param  array<string, mixed>  $source
     * @param  array<string, mixed>  $candidate
     * @param  callable(string, string, string): void  $addError
     */
    private function validateSnapshotProvenance(
        array $source,
        array $candidate,
        bool $allowRollbackDeactivation,
        callable $addError,
    ): void {
        foreach (['business_type', 'modules'] as $section) {
            if (
                $this->snapshotChecksum(['section' => $source[$section] ?? null])
                !== $this->snapshotChecksum(['section' => $candidate[$section] ?? null])
            ) {
                $addError(
                    'immutable_catalog_section_changed',
                    $section,
                    'Industry identity and the platform-wide module snapshot are read-only in an industry-scoped candidate.',
                );
            }
        }

        $this->validateSourceRows(
            is_array($source['base_prices'] ?? null) ? $source['base_prices'] : [],
            is_array($candidate['base_prices'] ?? null) ? $candidate['base_prices'] : [],
            'base_prices',
            $allowRollbackDeactivation ? ['ends_at', 'is_active'] : ['ends_at'],
            array_merge(
                ['draft_only', 'replaces_source_price_key', 'change_reason'],
                $allowRollbackDeactivation ? [
                    'deactivation_reason', 'deactivated_at', 'rollback_target_version_id', 'rollback_target_row_id', 'rollback_reason',
                ] : [],
            ),
            $allowRollbackDeactivation,
            true,
            $addError,
        );

        $this->validateSourceRows(
            $this->flattenModuleRules(is_array($source['module_rules'] ?? null) ? $source['module_rules'] : []),
            $this->flattenModuleRules(is_array($candidate['module_rules'] ?? null) ? $candidate['module_rules'] : []),
            'module_rules',
            ['availability', 'display_order', 'trial_access_enabled'],
            ['draft_only', 'change_reason'],
            false,
            false,
            $addError,
        );

        $this->validateSourceRows(
            $this->flattenModulePrices(is_array($source['module_prices'] ?? null) ? $source['module_prices'] : []),
            $this->flattenModulePrices(is_array($candidate['module_prices'] ?? null) ? $candidate['module_prices'] : []),
            'module_prices',
            $allowRollbackDeactivation ? ['ends_at', 'is_active'] : ['ends_at'],
            array_merge(
                ['draft_only', 'replaces_source_price_key', 'change_reason'],
                $allowRollbackDeactivation ? [
                    'deactivation_reason', 'deactivated_at', 'rollback_target_version_id', 'rollback_target_row_id', 'rollback_reason',
                ] : [],
            ),
            $allowRollbackDeactivation,
            true,
            $addError,
        );

        $this->validateSourceRows(
            is_array($source['price_rules'] ?? null) ? $source['price_rules'] : [],
            is_array($candidate['price_rules'] ?? null) ? $candidate['price_rules'] : [],
            'price_rules',
            ['ends_at', 'is_active'],
            array_merge(
                ['draft_only', 'replacement_draft_key', 'replacement_effective_at', 'replacement_reason', 'reason', 'replacement_of', 'deactivated_at', 'deactivation_reason'],
                $allowRollbackDeactivation ? ['rollback_target_version_id', 'rollback_target_row_id', 'rollback_reason'] : [],
            ),
            true,
            true,
            $addError,
        );
    }

    /**
     * @param  array<int, mixed>  $entries
     * @return array<int, array<string, mixed>>
     */
    private function flattenModuleRules(array $entries): array
    {
        $rows = [];
        foreach ($entries as $entry) {
            if (is_array($entry) && is_array($entry['rule'] ?? null)) {
                $rows[] = array_merge($entry['rule'], [
                    'module_id' => (int) data_get($entry, 'module.id', 0),
                    'module_key' => (string) data_get($entry, 'module.key', ''),
                    'draft_key' => $entry['draft_key'] ?? null,
                ]);
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, mixed>  $entries
     * @return array<int, array<string, mixed>>
     */
    private function flattenModulePrices(array $entries): array
    {
        $rows = [];
        foreach ($entries as $entry) {
            if (is_array($entry) && is_array($entry['price'] ?? null)) {
                $rows[] = array_merge($entry['price'], [
                    'module_id' => (int) data_get($entry, 'module.id', 0),
                    'module_key' => (string) data_get($entry, 'module.key', ''),
                ]);
            }
        }

        return $rows;
    }

    /**
     * Ensure captured DB rows remain represented and immutable fields are preserved.
     *
     * @param  array<int, mixed>  $sourceRows
     * @param  array<int, mixed>  $candidateRows
     * @param  array<int, string>  $mutableFields
     * @param  array<int, string>  $allowedMetadataAdditions
     * @param  callable(string, string, string): void  $addError
     */
    private function validateSourceRows(
        array $sourceRows,
        array $candidateRows,
        string $path,
        array $mutableFields,
        array $allowedMetadataAdditions,
        bool $allowDeactivate,
        bool $requireReplacement,
        callable $addError,
    ): void {
        $sourceById = [];
        foreach ($sourceRows as $index => $row) {
            if (!is_array($row)) {
                $addError('invalid_source_row', "{$path}.source.{$index}", 'The immutable source row is malformed.');

                continue;
            }

            $id = (int) ($row['id'] ?? 0);
            if ($id < 1 || isset($sourceById[$id])) {
                $addError('invalid_source_row_id', "{$path}.source.{$index}.id", 'Every captured source row must have a unique positive database ID.');

                continue;
            }

            $sourceById[$id] = $row;
        }

        $candidateById = [];
        $draftKeys = [];
        foreach ($candidateRows as $index => $row) {
            if (!is_array($row)) {
                $addError('invalid_candidate_row', "{$path}.{$index}", 'A candidate row must be an object.');

                continue;
            }

            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                if (isset($candidateById[$id])) {
                    $addError('duplicate_candidate_row_id', "{$path}.{$index}.id", 'A captured database row can appear only once in this candidate.');
                }
                if (!isset($sourceById[$id])) {
                    $addError('foreign_candidate_row_id', "{$path}.{$index}.id", 'A candidate cannot reference a live row outside its captured source baseline.');
                }
                $candidateById[$id] = $row;

                continue;
            }

            if (array_key_exists('id', $row) && $row['id'] !== null) {
                $addError('invalid_new_candidate_id', "{$path}.{$index}.id", 'A detached draft row cannot assign an existing database ID.');
            }

            $draftKey = trim((string) ($row['draft_key'] ?? ''));
            if ($draftKey === '' || isset($draftKeys[$draftKey])) {
                $addError('invalid_candidate_draft_key', "{$path}.{$index}.draft_key", 'Every new candidate row requires a unique non-empty draft key.');
            }
            $draftKeys[$draftKey] = true;

            if (!(bool) ($row['is_active'] ?? true)) {
                $addError('new_candidate_row_inactive', "{$path}.{$index}.is_active", 'New catalog rows must enter the candidate as active.');
            }

            $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];
            $sourceReference = trim((string) (
                $metadata['replaces_source_price_key']
                ?? $metadata['replacement_of']
                ?? ''
            ));
            $replacementSource = null;

            if ($sourceReference !== '') {
                if (str_starts_with($sourceReference, 'id:') && ctype_digit(substr($sourceReference, 3))) {
                    $replacementSource = $sourceById[(int) substr($sourceReference, 3)] ?? null;
                } elseif (str_starts_with($sourceReference, 'draft:') && filled(substr($sourceReference, 6))) {
                    $sourceDraftKey = substr($sourceReference, 6);
                    foreach ($candidateRows as $sourceIndex => $sourceCandidate) {
                        if (
                            $sourceIndex !== $index
                            && is_array($sourceCandidate)
                            && (string) ($sourceCandidate['draft_key'] ?? '') === $sourceDraftKey
                        ) {
                            $replacementSource = $sourceCandidate;
                            break;
                        }
                    }
                } else {
                    $addError('invalid_candidate_replacement_reference', "{$path}.{$index}.metadata", 'A replacement row must reference an exact source database ID or prior draft key.');
                }

                if (!is_array($replacementSource)) {
                    $addError('missing_candidate_replacement_source', "{$path}.{$index}.metadata", 'A replacement row must retain a verifiable source row in the captured baseline or earlier in this Draft.');
                } else {
                    $sourceMetadata = is_array($replacementSource['metadata'] ?? null) ? $replacementSource['metadata'] : [];
                    $replacementSourceIsDraft = (int) ($replacementSource['id'] ?? 0) === 0;
                    $mutableDraftLinkKeys = $replacementSourceIsDraft
                        ? ['replaces_source_price_key', 'replacement_of', 'change_reason', 'replacement_reason', 'replacement_effective_at']
                        : [];
                    $comparableSourceMetadata = array_diff_key($sourceMetadata, array_flip($mutableDraftLinkKeys));
                    $comparableCandidateMetadata = array_diff_key($metadata, array_flip($mutableDraftLinkKeys));
                    $preservedMetadata = array_intersect_key($comparableCandidateMetadata, $comparableSourceMetadata);
                    $addedMetadataKeys = array_diff(array_keys($metadata), array_keys($sourceMetadata));

                    if (
                        $this->snapshotChecksum($comparableSourceMetadata) !== $this->snapshotChecksum($preservedMetadata)
                        || array_diff($addedMetadataKeys, array_merge($allowedMetadataAdditions, ['draft_only'])) !== []
                    ) {
                        $addError('unapproved_candidate_metadata', "{$path}.{$index}.metadata", 'A replacement row must preserve captured metadata exactly; only a draft-only predecessor may update its immediate replacement link and reason.');
                    }

                    $replacementMutableFields = match ($path) {
                        'base_prices' => ['amount_minor', 'is_complimentary', 'reason', 'starts_at', 'ends_at'],
                        'module_prices' => ['amount_minor', 'starts_at', 'ends_at'],
                        'price_rules' => ['value_minor', 'percentage_basis_points', 'starts_at', 'ends_at', 'is_active'],
                        default => [],
                    };
                    $immutableSource = $replacementSource;
                    $immutableReplacement = $row;
                    foreach (array_merge($replacementMutableFields, ['id', 'draft_key', 'metadata']) as $mutableField) {
                        unset($immutableSource[$mutableField], $immutableReplacement[$mutableField]);
                    }

                    if ($this->snapshotChecksum($immutableSource) !== $this->snapshotChecksum($immutableReplacement)) {
                        $addError('immutable_replacement_dimensions_changed', "{$path}.{$index}", 'A replacement row must retain the source currency, billing period, module, industry and other immutable dimensions.');
                    }
                }
            } elseif (array_diff(array_keys($metadata), array_merge($allowedMetadataAdditions, ['draft_only'])) !== []) {
                $addError('unapproved_candidate_metadata', "{$path}.{$index}.metadata", 'A new candidate row contains metadata outside the governed audit fields.');
            }
        }

        foreach ($sourceById as $id => $sourceRow) {
            $candidateRow = $candidateById[$id] ?? null;
            if (!is_array($candidateRow)) {
                $addError('source_row_removed', "{$path}.{$id}", 'A captured database row cannot be removed from a commercial catalog candidate.');

                continue;
            }

            $immutableSource = $sourceRow;
            $immutableCandidate = $candidateRow;
            foreach (array_merge($mutableFields, ['metadata', 'draft_key']) as $mutableField) {
                unset($immutableSource[$mutableField], $immutableCandidate[$mutableField]);
            }

            if ($this->snapshotChecksum($immutableSource) !== $this->snapshotChecksum($immutableCandidate)) {
                $changedFields = [];
                foreach (array_unique(array_merge(array_keys($immutableSource), array_keys($immutableCandidate))) as $field) {
                    if (
                        !array_key_exists($field, $immutableSource)
                        || !array_key_exists($field, $immutableCandidate)
                        || $this->snapshotChecksum(['value' => $immutableSource[$field]]) !== $this->snapshotChecksum(['value' => $immutableCandidate[$field]])
                    ) {
                        $changedFields[] = (string) $field;
                    }
                }

                $addError(
                    'immutable_source_row_changed',
                    "{$path}.{$id}",
                    'A captured source row contains changed fields outside the catalog workflow allowed changes: '.implode(', ', $changedFields),
                );
            }

            $sourceActive = (bool) ($sourceRow['is_active'] ?? false);
            $candidateActive = (bool) ($candidateRow['is_active'] ?? false);
            if (!$sourceActive && $candidateActive) {
                $addError('source_row_reactivated', "{$path}.{$id}.is_active", 'A historical row cannot be reactivated; create a new effective-dated row.');
            }
            if ($sourceActive && !$candidateActive) {
                $deactivationReason = trim((string) data_get($candidateRow, 'metadata.deactivation_reason', ''));
                if (!$allowDeactivate || mb_strlen($deactivationReason) < 8) {
                    $addError('missing_source_deactivation_reason', "{$path}.{$id}.is_active", 'Deactivating a captured row requires an allowed workflow and a reason of at least eight characters.');
                }
            }

            $sourceEnd = $sourceRow['ends_at'] ?? null;
            $candidateEnd = $candidateRow['ends_at'] ?? null;
            if ($sourceEnd !== $candidateEnd) {
                try {
                    $sourceEndAt = blank($sourceEnd) ? null : CarbonImmutable::parse((string) $sourceEnd)->utc();
                    $candidateEndAt = blank($candidateEnd) ? null : CarbonImmutable::parse((string) $candidateEnd)->utc();
                } catch (Throwable) {
                    $addError('invalid_source_row_window', "{$path}.{$id}.ends_at", 'A candidate effective window contains an invalid date.');

                    continue;
                }

                if ($candidateEndAt === null || ($sourceEndAt !== null && !$candidateEndAt->lessThan($sourceEndAt))) {
                    $addError('source_row_window_extended', "{$path}.{$id}.ends_at", 'A captured row can only be closed earlier; its effective window cannot be extended.');
                } elseif ($requireReplacement) {
                    $idReference = 'id:'.$id;
                    $hasReplacement = collect($candidateRows)->contains(function ($row) use ($idReference): bool {
                        if (!is_array($row) || (int) ($row['id'] ?? 0) > 0) {
                            return false;
                        }

                        $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];

                        return in_array($idReference, [
                            $metadata['replaces_source_price_key'] ?? null,
                            $metadata['replacement_of'] ?? null,
                        ], true);
                    });

                    if (!$hasReplacement) {
                        $addError('source_row_replacement_missing', "{$path}.{$id}.ends_at", 'Closing a captured row requires a matching replacement row in this candidate.');
                    }
                }
            }

            $sourceMetadata = is_array($sourceRow['metadata'] ?? null) ? $sourceRow['metadata'] : [];
            $candidateMetadata = is_array($candidateRow['metadata'] ?? null) ? $candidateRow['metadata'] : [];
            $preservedMetadata = array_intersect_key($candidateMetadata, $sourceMetadata);
            $addedMetadataKeys = array_diff(array_keys($candidateMetadata), array_keys($sourceMetadata));

            if (
                $this->snapshotChecksum($sourceMetadata) !== $this->snapshotChecksum($preservedMetadata)
                || array_diff($addedMetadataKeys, $allowedMetadataAdditions) !== []
            ) {
                $addError('source_row_metadata_changed', "{$path}.{$id}.metadata", 'A captured source row must retain its original metadata; only documented governance audit fields may be appended.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $replayReport
     */
    private function recordRenewalImpactEvidence(
        CommercialCatalogVersion $version,
        array $replayReport,
    ): void {
        $evidence = [
            'schema_version' => 1,
            'candidate_checksum' => (string) $version->snapshot_checksum,
            'source_version_id' => (int) $version->source_version_id,
            'source_checksum' => (string) data_get($replayReport, 'source_catalog.checksum', ''),
            'source_live_alignment_verified' => (bool) data_get($replayReport, 'source_live_alignment.verified', false),
            'generated_at' => (string) ($replayReport['generated_at'] ?? now()->toIso8601String()),
            'summary' => $replayReport['summary'] ?? [],
            'currency_totals' => $replayReport['currency_totals'] ?? [],
            'exclusion_counts' => data_get($replayReport, 'exclusions.counts_by_reason', []),
            'exclusion_samples' => data_get($replayReport, 'exclusions.samples', []),
            'exclusion_samples_truncated' => (bool) data_get($replayReport, 'exclusions.samples_truncated', false),
            'workspace_samples' => $replayReport['workspace_samples'] ?? [],
            'workspace_samples_truncated' => (bool) ($replayReport['workspace_samples_truncated'] ?? false),
            'pricing_policy' => $replayReport['pricing_policy'] ?? [],
        ];

        $evidence['impact_fingerprint'] = $this->renewalImpactFingerprint($evidence);
        $evidence['evidence_checksum'] = hash('sha256', json_encode(
            $this->canonicalize($evidence),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));

        $metadata = $version->metadata ?? [];
        $metadata['renewal_impact_preview'] = $evidence;

        $version->forceFill(['metadata' => $metadata])->save();
    }

    /**
     * Build a deterministic comparison key for the reviewed financial exposure.
     *
     * Timestamps are excluded so a fresh replay with unchanged business data remains
     * equivalent; customer counts, per-currency totals, bounded workspace samples,
     * exclusions and pricing rules remain part of the reviewed result.
     *
     * @param  array<string, mixed>  $evidence
     */
    private function renewalImpactFingerprint(array $evidence): string
    {
        $impact = [
            'candidate_checksum' => (string) ($evidence['candidate_checksum'] ?? ''),
            'source_checksum' => (string) ($evidence['source_checksum'] ?? ''),
            'source_live_alignment_verified' => (bool) ($evidence['source_live_alignment_verified'] ?? false),
            'summary' => $evidence['summary'] ?? [],
            'currency_totals' => $evidence['currency_totals'] ?? [],
            'exclusion_counts' => $evidence['exclusion_counts'] ?? [],
            'exclusion_samples' => $evidence['exclusion_samples'] ?? [],
            'exclusion_samples_truncated' => (bool) ($evidence['exclusion_samples_truncated'] ?? false),
            'workspace_samples' => $evidence['workspace_samples'] ?? [],
            'workspace_samples_truncated' => (bool) ($evidence['workspace_samples_truncated'] ?? false),
            'pricing_policy' => $evidence['pricing_policy'] ?? [],
        ];

        return hash('sha256', json_encode(
            $this->canonicalize($impact),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
    }

    /**
     * Ensure the candidate and its financial evidence are valid for an independent review decision.
     */
    private function assertReadyForIndependentReview(CommercialCatalogVersion $version): void
    {
        $snapshot = $version->snapshot;
        $sourceSnapshot = $version->source_snapshot;

        if (!is_array($snapshot) || !is_array($sourceSnapshot)) {
            throw new LogicException('The candidate and immutable source snapshots are required before review.');
        }

        $candidateChecksum = $this->snapshotChecksum($snapshot);
        $sourceChecksum = $this->snapshotChecksum($sourceSnapshot);

        if (
            !hash_equals((string) $version->snapshot_checksum, $candidateChecksum)
            || $version->source_checksum === null
            || !hash_equals((string) $version->source_checksum, $sourceChecksum)
        ) {
            throw new LogicException('The candidate or source snapshot checksum is invalid and cannot be approved.');
        }

        $validation = $version->validation_report;
        if (
            !is_array($validation)
            || ($validation['valid'] ?? false) !== true
            || !hash_equals((string) $version->snapshot_checksum, (string) ($validation['checksum'] ?? ''))
            || !hash_equals((string) $version->source_checksum, (string) ($validation['source_checksum'] ?? ''))
        ) {
            throw new LogicException('A current candidate and source validation report is required before submission or approval.');
        }

        $sourceVersion = $version->sourceVersion()->first();
        if (
            !$sourceVersion instanceof CommercialCatalogVersion
            || $sourceVersion->status !== CommercialCatalogVersionStatus::Published
            || (int) $sourceVersion->business_type_id !== (int) $version->business_type_id
            || !hash_equals((string) $sourceVersion->snapshot_checksum, (string) $version->source_checksum)
        ) {
            throw new LogicException('A matching published source catalog for the same industry is required before approval.');
        }

        $businessType = BusinessType::query()->findOrFail((int) $version->business_type_id);
        $liveSnapshot = $this->snapshot($businessType);
        if (!hash_equals((string) $version->source_checksum, $this->snapshotChecksum($liveSnapshot))) {
            throw new LogicException('The live industry catalog changed after this Draft was captured. Capture and review a fresh version.');
        }

        $evidence = data_get($version->metadata, 'renewal_impact_preview');
        if (
            !is_array($evidence)
            || (int) ($evidence['source_version_id'] ?? 0) !== (int) $sourceVersion->getKey()
            || !hash_equals((string) $version->snapshot_checksum, (string) ($evidence['candidate_checksum'] ?? ''))
            || !hash_equals((string) $version->source_checksum, (string) ($evidence['source_checksum'] ?? ''))
            || ($evidence['source_live_alignment_verified'] ?? false) !== true
        ) {
            throw new LogicException('A matching, live-aligned renewal impact preview is required before approval.');
        }

        $storedImpactFingerprint = (string) ($evidence['impact_fingerprint'] ?? '');
        if ($storedImpactFingerprint === '' || !hash_equals($storedImpactFingerprint, $this->renewalImpactFingerprint($evidence))) {
            throw new LogicException('The reviewed financial impact fingerprint is invalid.');
        }

        $evidenceChecksum = (string) ($evidence['evidence_checksum'] ?? '');
        unset($evidence['evidence_checksum']);
        $actualEvidenceChecksum = hash('sha256', json_encode(
            $this->canonicalize($evidence),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));

        if ($evidenceChecksum === '' || !hash_equals($evidenceChecksum, $actualEvidenceChecksum)) {
            throw new LogicException('The stored renewal impact evidence checksum is invalid.');
        }
    }

    /**
     * Authorize rollback-only price deactivation only for a new Draft tied to
     * the current published source and an immutable historical publication event.
     *
     * @param  callable(string, string, string): void  $addError
     */
    private function isVerifiedRollbackDraft(
        CommercialCatalogVersion $version,
        ?CommercialCatalogVersion $sourceVersion,
        callable $addError,
    ): bool {
        $rollback = data_get($version->metadata, 'rollback');
        if ($rollback === null) {
            return false;
        }

        $targetId = filter_var(data_get($rollback, 'target_version_id'), FILTER_VALIDATE_INT);
        $reason = trim((string) data_get($rollback, 'reason', ''));
        if (
            !is_array($rollback)
            || $targetId === false
            || $targetId < 1
            || mb_strlen($reason) < 8
            || (string) data_get($rollback, 'capture_method', '') !== 'industry_catalog_rollback_service'
            || (int) data_get($rollback, 'draft_version_id', 0) !== (int) $version->getKey()
            || $sourceVersion === null
            || (int) data_get($rollback, 'source_version_id', 0) !== (int) $sourceVersion->getKey()
            || !hash_equals((string) $version->source_checksum, (string) data_get($rollback, 'source_checksum', ''))
        ) {
            $addError('invalid_rollback_context', 'rollback', 'The rollback request is missing its verified source, target, or audit reason.');

            return false;
        }

        $latestPublished = CommercialCatalogVersion::query()
            ->where('business_type_id', $version->business_type_id)
            ->where('status', CommercialCatalogVersionStatus::Published->value)
            ->orderByDesc('version')
            ->first();
        $target = CommercialCatalogVersion::query()->find($targetId);

        if (
            !$latestPublished instanceof CommercialCatalogVersion
            || (int) $latestPublished->getKey() !== (int) $sourceVersion->getKey()
            || $sourceVersion->status !== CommercialCatalogVersionStatus::Published
            || !$target instanceof CommercialCatalogVersion
            || (int) $target->business_type_id !== (int) $version->business_type_id
            || !in_array($target->status, [
                CommercialCatalogVersionStatus::Published,
                CommercialCatalogVersionStatus::Superseded,
            ], true)
            || (int) $target->getKey() === (int) $sourceVersion->getKey()
            || !is_array($target->snapshot)
        ) {
            $addError('invalid_rollback_target', 'rollback.target_version_id', 'The rollback target must be a different previously published catalog in the same industry.');

            return false;
        }

        $targetChecksum = $this->snapshotChecksum($target->snapshot);
        $publication = CommercialCatalogPublicationEvent::query()
            ->where('version_id', $target->getKey())
            ->first();

        if (
            !hash_equals((string) $target->snapshot_checksum, $targetChecksum)
            || !hash_equals((string) $target->snapshot_checksum, (string) data_get($rollback, 'target_snapshot_checksum', ''))
            || !$publication instanceof CommercialCatalogPublicationEvent
            || !hash_equals((string) $publication->published_snapshot_checksum, $targetChecksum)
        ) {
            $addError('invalid_rollback_publication_evidence', 'rollback.target_snapshot_checksum', 'The rollback target does not match its immutable published snapshot and publication event.');

            return false;
        }

        return true;
    }

    /**
     * Validate group-price rule shape, effective windows and deterministic matching.
     *
     * @param  array<int, mixed>  $rules
     * @param  array<int, string>  $validPeriods
     * @param  array<int, string>  $validRuleTypes
     * @param  callable(string, string, string): void  $addError
     */
    private function validateGroupPriceRules(
        array $rules,
        array $validPeriods,
        array $validRuleTypes,
        callable $addError,
        array $moduleDefinitionsByKey,
        array $availabilityByModuleId,
        array $defaultModuleKeys,
    ): void {
        $windows = [];

        foreach ($rules as $index => $rule) {
            if (!is_array($rule)) {
                $addError('invalid_group_price_rule', "price_rules.{$index}", 'A group-price rule entry must be an object.');

                continue;
            }

            $type = (string) ($rule['rule_type'] ?? '');
            $value = $rule['value_minor'] ?? null;
            $percentage = $rule['percentage_basis_points'] ?? null;
            $validValue = match ($type) {
                'fixed_final_price' => $value !== null && (int) $value > 0 && $percentage === null,
                'fixed_discount' => $value !== null && (int) $value >= 0 && $percentage === null,
                'percentage_discount' => $percentage !== null && (int) $percentage >= 0 && (int) $percentage < 10000 && $value === null,
                default => false,
            };

            if (!$validValue || !in_array($type, $validRuleTypes, true)) {
                $addError('invalid_group_price_rule', "price_rules.{$index}", 'The group-price rule has an unsupported type or invalid value.');
            }

            $period = (string) ($rule['billing_period'] ?? '');
            if (!in_array($period, $validPeriods, true)) {
                $addError('invalid_group_price_period', "price_rules.{$index}.billing_period", 'The group-price rule uses an unsupported billing period.');
            }

            $currency = strtoupper(trim((string) ($rule['currency'] ?? '')));
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                $addError('invalid_group_price_currency', "price_rules.{$index}.currency", 'The group-price rule must use a three-letter currency code.');
            }

            $configurationKey = strtolower(trim((string) ($rule['configuration_key'] ?? '')));
            if ($configurationKey !== '*' && !preg_match('/^[a-f0-9]{64}$/', $configurationKey)) {
                $addError('invalid_configuration_key', "price_rules.{$index}.configuration_key", 'The group-price rule must target the industry wildcard or a valid configuration hash.');
            }

            $moduleKeys = $rule['module_keys'] ?? null;
            $normalizedKeys = [];
            if ($configurationKey === '*') {
                if (is_array($moduleKeys) && $moduleKeys !== []) {
                    $addError('invalid_group_price_modules', "price_rules.{$index}.module_keys", 'An industry-wide rule cannot carry an exact module list.');
                }
            } elseif (!is_array($moduleKeys) || !array_is_list($moduleKeys) || $moduleKeys === []) {
                $addError('invalid_group_price_modules', "price_rules.{$index}.module_keys", 'An exact configuration rule must include a non-empty module-key list.');
            } else {
                $normalizedKeys = [];
                foreach ($moduleKeys as $moduleKey) {
                    if (!is_string($moduleKey) || trim($moduleKey) === '') {
                        $addError('invalid_group_price_modules', "price_rules.{$index}.module_keys", 'Every module key in a configuration rule must be a non-empty string.');

                        continue;
                    }

                    $normalizedKeys[] = trim($moduleKey);
                }

                if (count($normalizedKeys) !== count(array_unique($normalizedKeys))) {
                    $addError('duplicate_group_price_module', "price_rules.{$index}.module_keys", 'A configuration rule cannot contain a module more than once.');
                }

                if (
                    count($normalizedKeys) === count($moduleKeys)
                    && !hash_equals(
                        $configurationKey,
                        WorkspaceConfigurationPricingService::configurationKey($normalizedKeys),
                    )
                ) {
                    $addError('configuration_key_mismatch', "price_rules.{$index}.configuration_key", 'The configuration hash does not match its captured module keys.');
                }
            }

            $scope = (string) ($rule['application_scope'] ?? '');
            if (!in_array($scope, ['both', 'new_workspaces', 'renewals'], true)) {
                $addError('invalid_group_price_scope', "price_rules.{$index}.application_scope", 'The group-price rule application scope is not supported.');
            }

            $priority = filter_var($rule['priority'] ?? null, FILTER_VALIDATE_INT);
            if ($priority === false || $priority < 0 || $priority > 65535) {
                $addError('invalid_group_price_priority', "price_rules.{$index}.priority", 'The group-price rule priority must be between 0 and 65535.');
            }

            if (!(bool) ($rule['is_active'] ?? false)) {
                continue;
            }

            foreach ($normalizedKeys as $moduleKey) {
                $moduleDefinition = $moduleDefinitionsByKey[$moduleKey] ?? null;

                if (
                    !is_array($moduleDefinition)
                    || !(bool) ($moduleDefinition['is_active'] ?? false)
                    || (bool) ($moduleDefinition['is_core'] ?? false)
                    || in_array($moduleKey, $defaultModuleKeys, true)
                ) {
                    $addError('invalid_group_price_module', "price_rules.{$index}.module_keys", 'An active group-price rule can only target active, non-core, non-default modules from this snapshot.');

                    continue;
                }

                $moduleId = (int) ($moduleDefinition['id'] ?? 0);
                $availability = $availabilityByModuleId[$moduleId] ?? match ((string) ($moduleDefinition['pricing_mode'] ?? 'included_only')) {
                    'paid' => BusinessTypeModuleAvailability::OptionalPaid->value,
                    'free' => BusinessTypeModuleAvailability::OptionalFree->value,
                    'admin_only' => BusinessTypeModuleAvailability::AdminOnly->value,
                    default => BusinessTypeModuleAvailability::Unavailable->value,
                };

                if ($availability !== BusinessTypeModuleAvailability::OptionalPaid->value) {
                    $addError('group_price_requires_optional_paid', "price_rules.{$index}.module_keys", 'An active group-price rule requires every selected module to be optional paid in the same catalog snapshot.');
                }
            }

            $start = trim((string) ($rule['starts_at'] ?? ''));
            $end = $rule['ends_at'] ?? null;
            if ($start === '') {
                $addError('missing_group_price_start', "price_rules.{$index}.starts_at", 'An active group-price rule must have an effective start date.');

                continue;
            }

            try {
                $startAt = CarbonImmutable::parse($start)->utc();
                $endAt = blank($end) ? null : CarbonImmutable::parse((string) $end)->utc();

                if ($endAt !== null && $endAt->lessThanOrEqualTo($startAt)) {
                    $addError('invalid_group_price_window', "price_rules.{$index}.ends_at", 'The effective end must be later than the start.');

                    continue;
                }

                $windowKey = implode('|', [
                    $configurationKey,
                    $currency,
                    $period,
                    (string) ($priority === false ? -1 : $priority),
                ]);

                foreach ($windows[$windowKey] ?? [] as $existing) {
                    $scopesOverlap = $scope === 'both'
                        || $existing['scope'] === 'both'
                        || $scope === $existing['scope'];
                    $datesOverlap = ($endAt === null || $existing['start']->lessThan($endAt))
                        && ($existing['end'] === null || $startAt->lessThan($existing['end']));

                    if ($scopesOverlap && $datesOverlap) {
                        $addError('overlapping_effective_price_rules', "price_rules.{$index}", 'Active group-price rules overlap for the same configuration, currency, period, priority and intersecting application scope.');

                        break;
                    }
                }

                $windows[$windowKey][] = [
                    'scope' => $scope,
                    'start' => $startAt,
                    'end' => $endAt,
                ];
            } catch (Throwable) {
                $addError('invalid_group_price_date', "price_rules.{$index}.starts_at", 'The effective group-price rule window contains an invalid date.');
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $validPeriods
     * @param  callable(string, string, string): void  $addError
     */
    private function validatePriceRows(
        array $rows,
        string $path,
        bool $modulePrice,
        array $validPeriods,
        callable $addError,
    ): void {
        $windows = [];

        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                $addError('invalid_price_row', "{$path}.{$index}", 'A price entry must be an object.');

                continue;
            }

            $currency = strtoupper((string) ($row['currency'] ?? ''));
            $period = (string) ($row['billing_period'] ?? '');
            $amount = (int) ($row['amount_minor'] ?? -1);
            $scope = (string) ($row['application_scope'] ?? 'both');

            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                $addError('invalid_currency', "{$path}.{$index}.currency", 'A valid three-letter currency code is required.');
            }
            if (!in_array($period, $validPeriods, true)) {
                $addError('invalid_billing_period', "{$path}.{$index}.billing_period", 'The price uses an unsupported billing period.');
            }
            if ($amount < 0 || ($modulePrice && $amount < 1)) {
                $addError('invalid_amount', "{$path}.{$index}.amount_minor", 'The price amount is outside the allowed range.');
            }
            if (!in_array($scope, ['both', 'new_workspaces', 'renewals'], true)) {
                $addError('invalid_application_scope', "{$path}.{$index}.application_scope", 'The application scope is not supported.');
            }
            if (!$modulePrice && $amount === 0 && (
                !(bool) ($row['is_complimentary'] ?? false) || blank($row['reason'] ?? null)
            )) {
                $addError('unapproved_complimentary_base', "{$path}.{$index}", 'A zero base price must be explicitly complimentary and include a reason.');
            }

            if (!(bool) ($row['is_active'] ?? false)) {
                continue;
            }

            // Industry module prices are independent per module. Keeping the
            // module ID in the overlap key prevents valid prices for two
            // different add-ons from blocking each other.
            $key = implode('|', [
                (int) ($row['module_id'] ?? 0),
                $currency,
                $period,
            ]);
            $start = (string) ($row['starts_at'] ?? '');
            $end = $row['ends_at'] ?? null;
            if ($start === '') {
                $addError('missing_effective_start', "{$path}.{$index}.starts_at", 'An active price must have an effective start date.');

                continue;
            }

            try {
                $startAt = CarbonImmutable::parse($start);
                $endAt = $end !== null ? CarbonImmutable::parse((string) $end) : null;
                if ($endAt !== null && $endAt->lessThanOrEqualTo($startAt)) {
                    $addError('invalid_effective_window', "{$path}.{$index}.ends_at", 'The effective end must be later than the start.');

                    continue;
                }
                foreach ($windows[$key] ?? [] as $existing) {
                    $scopesOverlap = $scope === 'both'
                        || $existing['scope'] === 'both'
                        || $scope === $existing['scope'];
                    $datesOverlap = ($endAt === null || $existing['start']->lessThan($endAt))
                        && ($existing['end'] === null || $startAt->lessThan($existing['end']));

                    if ($scopesOverlap && $datesOverlap) {
                        $addError('overlapping_effective_prices', "{$path}.{$index}", 'Active price windows overlap for the same currency, billing period and intersecting application scope.');

                        break;
                    }
                }
                $windows[$key][] = ['scope' => $scope, 'start' => $startAt, 'end' => $endAt];
            } catch (Throwable) {
                $addError('invalid_effective_date', "{$path}.{$index}.starts_at", 'The effective date window contains an invalid date.');
            }
        }
    }

    /**
     * @param  array<string|int, mixed>  $value
     * @return array<string|int, mixed>
     */
    /**
     * Resolve a draft group-price rule by its captured database ID or detached draft key.
     *
     * @param  array<int, mixed>  $rules
     */
    private function draftPriceRuleIndex(array $rules, string $sourceRuleKey): int
    {
        $sourceRuleKey = trim($sourceRuleKey);
        $databaseId = null;
        $draftKey = null;

        if (preg_match('/^id:([1-9][0-9]*)$/D', $sourceRuleKey, $matches) === 1) {
            $databaseId = (int) $matches[1];
        } elseif (preg_match('/^draft:([a-f0-9]{64})$/D', $sourceRuleKey, $matches) === 1) {
            $draftKey = $matches[1];
        } else {
            throw new LogicException('The selected draft group-price rule reference is invalid.');
        }

        $matchIndex = null;

        foreach ($rules as $index => $rule) {
            if (!is_array($rule)) {
                throw new LogicException('The draft group-price rules contain an invalid row.');
            }

            $matchesSource = $databaseId !== null
                ? (int) ($rule['id'] ?? 0) === $databaseId
                : (string) ($rule['draft_key'] ?? '') === $draftKey;

            if (!$matchesSource) {
                continue;
            }

            if ($matchIndex !== null) {
                throw new LogicException('The selected draft group-price rule reference is ambiguous.');
            }

            $matchIndex = $index;
        }

        if ($matchIndex === null) {
            throw new LogicException('The selected group-price rule does not belong to this draft snapshot.');
        }

        return $matchIndex;
    }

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
}
