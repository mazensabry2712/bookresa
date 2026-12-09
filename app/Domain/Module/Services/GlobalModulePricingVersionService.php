<?php

namespace App\Domain\Module\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Module\Enums\GlobalModulePricingVersionStatus;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\GlobalModulePricingPublicationEvent;
use App\Domain\Module\Models\GlobalModulePricingVersion;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use JsonException;
use LogicException;
use Throwable;

final class GlobalModulePricingVersionService
{
    /**
     * Capture every global module mode and global price into one detached
     * platform-wide candidate. Industry-specific prices are intentionally absent.
     *
     * @throws JsonException
     */
    public function captureDraft(User $actor, ?string $changeSummary = null): GlobalModulePricingVersion
    {
        return DB::transaction(function () use ($actor, $changeSummary): GlobalModulePricingVersion {
            $lockedModuleIds = Module::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            if ($lockedModuleIds->isEmpty()) {
                throw new LogicException('The global module catalog is empty.');
            }

            ModulePrice::query()
                ->orderBy('module_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $snapshot = $this->snapshot();
            $checksum = $this->checksum($snapshot);
            $latestVersion = GlobalModulePricingVersion::query()
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();
            $latestPublishedVersion = GlobalModulePricingVersion::query()
                ->where('status', GlobalModulePricingVersionStatus::Published->value)
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();

            return GlobalModulePricingVersion::query()->create([
                'version' => ((int) ($latestVersion->version ?? 0)) + 1,
                'status' => GlobalModulePricingVersionStatus::Draft,
                'source_snapshot' => $snapshot,
                'snapshot' => $snapshot,
                'snapshot_checksum' => $checksum,
                'source_checksum' => $checksum,
                'change_summary' => $changeSummary !== null ? trim($changeSummary) : null,
                'source_version_id' => $latestPublishedVersion?->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'metadata' => [
                    'capture_method' => 'global_module_pricing_governance',
                    'snapshot_schema_version' => 1,
                    'publication_status' => 'not_published',
                ],
            ]);
        }, attempts: 3);
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $modules = Module::query()
            ->with(['prices' => fn ($query) => $query->orderBy('id')])
            ->orderBy('id')
            ->get()
            ->map(fn (Module $module): array => [
                'module' => [
                    'id' => (int) $module->getKey(),
                    'key' => (string) $module->key,
                    'is_core' => (bool) $module->is_core,
                    'is_active' => (bool) $module->is_active,
                    'business_type_restricted' => (bool) $module->business_type_restricted,
                    'pricing_mode' => $module->pricing_mode->value,
                ],
                'global_prices' => $module->prices
                    ->map(fn ($price): array => [
                        'id' => (int) $price->getKey(),
                        'currency' => (string) $price->currency,
                        'billing_period' => (string) $price->billing_period,
                        'amount_minor' => (int) $price->amount_minor,
                        'is_active' => (bool) $price->is_active,
                        'starts_at' => $price->starts_at?->toIso8601String(),
                        'ends_at' => $price->ends_at?->toIso8601String(),
                        'metadata' => is_array($price->metadata) ? $price->metadata : [],
                    ])
                    ->all(),
            ])
            ->all();

        return [
            'schema_version' => 1,
            'modules' => $modules,
        ];
    }

    public function setDraftPricingMode(
        GlobalModulePricingVersion $version,
        string $moduleKey,
        ModulePricingMode $mode,
        ?string $reason = null,
    ): GlobalModulePricingVersion {
        return DB::transaction(function () use ($version, $moduleKey, $mode, $reason): GlobalModulePricingVersion {
            $locked = $this->lockDraft($version);
            $snapshot = $locked->snapshot;
            $index = $this->moduleIndex($snapshot, $moduleKey);
            $module = $snapshot['modules'][$index]['module'];
            $prices = $snapshot['modules'][$index]['global_prices'] ?? [];

            if ((bool) ($module['is_core'] ?? false) && $mode !== ModulePricingMode::IncludedOnly) {
                throw new LogicException('Core modules must remain included-only in the global pricing catalog.');
            }

            if (!(bool) ($module['is_active'] ?? false) && $mode === ModulePricingMode::Paid) {
                throw new LogicException('An inactive module cannot be configured as a paid global add-on.');
            }

            if ($mode !== ModulePricingMode::Paid) {
                foreach ($prices as $price) {
                    if (is_array($price) && (bool) ($price['is_active'] ?? false)) {
                        throw new LogicException('Deactivate active global price rows in this draft before leaving paid pricing mode.');
                    }
                }
            }

            $snapshot['modules'][$index]['module']['pricing_mode'] = $mode->value;
            $this->appendChange($locked, $snapshot, sprintf(
                'Global module %s pricing mode changed to %s. %s',
                $moduleKey,
                $mode->value,
                $this->reasonSuffix($reason),
            ));

            return $locked->refresh();
        }, attempts: 3);
    }

    public function addDraftPrice(
        GlobalModulePricingVersion $version,
        string $moduleKey,
        string $currency,
        string $billingPeriod,
        int $amountMinor,
        CarbonInterface $startsAt,
        ?CarbonInterface $endsAt = null,
        ?string $reason = null,
    ): GlobalModulePricingVersion {
        return DB::transaction(function () use (
            $version,
            $moduleKey,
            $currency,
            $billingPeriod,
            $amountMinor,
            $startsAt,
            $endsAt,
            $reason,
        ): GlobalModulePricingVersion {
            $locked = $this->lockDraft($version);
            $snapshot = $locked->snapshot;
            $index = $this->moduleIndex($snapshot, $moduleKey);
            $module = $snapshot['modules'][$index]['module'];
            $this->assertPriceEligible($module, $amountMinor, $currency, $billingPeriod);

            $normalizedCurrency = strtoupper(trim($currency));
            $start = CarbonImmutable::instance($startsAt)->utc();
            $end = $endsAt !== null ? CarbonImmutable::instance($endsAt)->utc() : null;
            $this->assertValidWindow($start, $end);
            $prices = $snapshot['modules'][$index]['global_prices'] ?? [];

            if (!is_array($prices) || !array_is_list($prices)) {
                throw new LogicException('The selected module global-price list is malformed.');
            }

            $this->assertNoOverlap($prices, $normalizedCurrency, $billingPeriod, $start, $end);

            $draftKey = hash('sha256', implode('|', [
                (string) $locked->getKey(),
                $moduleKey,
                $normalizedCurrency,
                $billingPeriod,
                $start->toIso8601String(),
                (string) $amountMinor,
                (string) count($prices),
            ]));

            $snapshot['modules'][$index]['global_prices'][] = [
                'id' => null,
                'draft_key' => $draftKey,
                'currency' => $normalizedCurrency,
                'billing_period' => $billingPeriod,
                'amount_minor' => $amountMinor,
                'is_active' => true,
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $end?->toIso8601String(),
                'metadata' => [
                    'draft_only' => true,
                    'change_reason' => $this->normalizedReason($reason),
                ],
            ];

            $this->appendChange($locked, $snapshot, sprintf(
                'Global price added for %s: %s %s minor units. %s',
                $moduleKey,
                $normalizedCurrency,
                number_format($amountMinor),
                $this->reasonSuffix($reason),
            ));

            return $locked->refresh();
        }, attempts: 3);
    }

    public function replaceDraftPrice(
        GlobalModulePricingVersion $version,
        string $moduleKey,
        string $sourcePriceKey,
        int $amountMinor,
        CarbonInterface $startsAt,
        ?CarbonInterface $endsAt = null,
        ?string $reason = null,
    ): GlobalModulePricingVersion {
        return DB::transaction(function () use (
            $version,
            $moduleKey,
            $sourcePriceKey,
            $amountMinor,
            $startsAt,
            $endsAt,
            $reason,
        ): GlobalModulePricingVersion {
            $locked = $this->lockDraft($version);
            $snapshot = $locked->snapshot;
            $moduleIndex = $this->moduleIndex($snapshot, $moduleKey);
            $module = $snapshot['modules'][$moduleIndex]['module'];
            $prices = $snapshot['modules'][$moduleIndex]['global_prices'] ?? [];

            if (!is_array($prices) || !array_is_list($prices)) {
                throw new LogicException('The selected module global-price list is malformed.');
            }

            $priceIndex = $this->priceIndex($prices, $sourcePriceKey);
            $sourcePrice = $prices[$priceIndex];

            if (!(bool) ($sourcePrice['is_active'] ?? false)) {
                throw new LogicException('Only an active global price row can be replaced in a draft.');
            }

            $normalizedReason = $this->normalizedReason($reason);
            if ($normalizedReason === null || mb_strlen($normalizedReason) < 8) {
                throw new LogicException('A global price replacement requires a reason of at least eight characters.');
            }

            $this->assertPriceEligible(
                $module,
                $amountMinor,
                (string) ($sourcePrice['currency'] ?? ''),
                (string) ($sourcePrice['billing_period'] ?? ''),
            );

            $start = CarbonImmutable::instance($startsAt)->utc();
            $end = $endsAt !== null ? CarbonImmutable::instance($endsAt)->utc() : null;
            $sourceStart = $this->dateValue($sourcePrice['starts_at'] ?? null);
            $sourceEnd = $this->dateValue($sourcePrice['ends_at'] ?? null);

            if ($sourceStart === null || !$start->greaterThan($sourceStart)) {
                throw new LogicException('The replacement must start after the selected global price start date.');
            }

            if ($sourceEnd !== null && !$start->lessThan($sourceEnd)) {
                throw new LogicException('The selected global price is no longer effective at the replacement start date.');
            }

            $this->assertValidWindow($start, $end);
            $currency = strtoupper((string) $sourcePrice['currency']);
            $billingPeriod = (string) $sourcePrice['billing_period'];
            $snapshot['modules'][$moduleIndex]['global_prices'][$priceIndex]['ends_at'] = $start->toIso8601String();
            $snapshot['modules'][$moduleIndex]['global_prices'][$priceIndex]['metadata'] = array_merge(
                is_array($sourcePrice['metadata'] ?? null) ? $sourcePrice['metadata'] : [],
                [
                    'draft_only' => true,
                    'replacement_effective_at' => $start->toIso8601String(),
                    'change_reason' => $normalizedReason,
                ],
            );

            $this->assertNoOverlap(
                $prices,
                $currency,
                $billingPeriod,
                $start,
                $end,
                $priceIndex,
            );

            $draftKey = hash('sha256', implode('|', [
                (string) $locked->getKey(),
                $moduleKey,
                $sourcePriceKey,
                $start->toIso8601String(),
                (string) $amountMinor,
            ]));

            $snapshot['modules'][$moduleIndex]['global_prices'][] = [
                'id' => null,
                'draft_key' => $draftKey,
                'currency' => $currency,
                'billing_period' => $billingPeriod,
                'amount_minor' => $amountMinor,
                'is_active' => true,
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $end?->toIso8601String(),
                'metadata' => [
                    'draft_only' => true,
                    'replaces_source_price_key' => $sourcePriceKey,
                    'change_reason' => $normalizedReason,
                ],
            ];

            $this->appendChange($locked, $snapshot, sprintf(
                'Global price %s replaced for %s from %s. %s',
                $sourcePriceKey,
                $moduleKey,
                $start->toIso8601String(),
                $this->reasonSuffix($reason),
            ));

            return $locked->refresh();
        }, attempts: 3);
    }

    public function deactivateDraftPrice(
        GlobalModulePricingVersion $version,
        string $moduleKey,
        string $sourcePriceKey,
        string $reason,
    ): GlobalModulePricingVersion {
        $normalizedReason = trim($reason);
        if (mb_strlen($normalizedReason) < 8) {
            throw new LogicException('A global price deactivation requires a reason of at least eight characters.');
        }

        return DB::transaction(function () use ($version, $moduleKey, $sourcePriceKey, $normalizedReason): GlobalModulePricingVersion {
            $locked = $this->lockDraft($version);
            $snapshot = $locked->snapshot;
            $moduleIndex = $this->moduleIndex($snapshot, $moduleKey);
            $prices = $snapshot['modules'][$moduleIndex]['global_prices'] ?? [];

            if (!is_array($prices) || !array_is_list($prices)) {
                throw new LogicException('The selected module global-price list is malformed.');
            }

            $priceIndex = $this->priceIndex($prices, $sourcePriceKey);
            if (!(bool) ($prices[$priceIndex]['is_active'] ?? false)) {
                throw new LogicException('The selected global price is already inactive in this draft.');
            }

            $prices[$priceIndex]['is_active'] = false;
            $prices[$priceIndex]['metadata'] = array_merge(
                is_array($prices[$priceIndex]['metadata'] ?? null) ? $prices[$priceIndex]['metadata'] : [],
                [
                    'draft_only' => true,
                    'deactivation_reason' => $normalizedReason,
                ],
            );
            $snapshot['modules'][$moduleIndex]['global_prices'] = $prices;

            $this->appendChange($locked, $snapshot, sprintf(
                'Global price %s deactivated for %s. %s',
                $sourcePriceKey,
                $moduleKey,
                $this->reasonSuffix($reason),
            ));

            return $locked->refresh();
        }, attempts: 3);
    }

    /**
     * Validate a detached candidate against live global pricing without writing
     * to modules or module_prices.
     *
     * @return array<string, mixed>
     */
    public function validateDraft(GlobalModulePricingVersion $version): array
    {
        $version->refresh();

        if ($version->status !== GlobalModulePricingVersionStatus::Draft) {
            throw new LogicException('Only a draft global module pricing version can be validated.');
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

        if (!is_array($snapshot)) {
            $snapshot = [];
            $addError('invalid_snapshot', 'snapshot', 'The global module pricing snapshot must be an object.');
        }

        try {
            $actualChecksum = $this->checksum($snapshot);
            if (!hash_equals((string) $version->snapshot_checksum, $actualChecksum)) {
                $addError('checksum_mismatch', 'snapshot_checksum', 'The stored snapshot checksum does not match its contents.');
            }
        } catch (JsonException) {
            $addError('snapshot_not_serializable', 'snapshot', 'The snapshot cannot be serialized as canonical JSON.');
        }

        if (($snapshot['schema_version'] ?? null) !== 1) {
            $addError('unsupported_schema', 'schema_version', 'Only global module pricing snapshot schema version 1 is supported.');
        }

        $sourceSnapshot = $version->source_snapshot;
        if (!is_array($sourceSnapshot)) {
            $addError('missing_source_snapshot', 'source_snapshot', 'The immutable source snapshot is missing.');
            $sourceSnapshot = [];
        }

        try {
            $sourceSnapshotChecksum = $this->checksum($sourceSnapshot);
            if (!hash_equals((string) $version->source_checksum, $sourceSnapshotChecksum)) {
                $addError('source_snapshot_checksum_mismatch', 'source_checksum', 'The immutable source snapshot does not match its recorded checksum.');
            }
        } catch (JsonException) {
            $addError('source_snapshot_not_serializable', 'source_snapshot', 'The immutable source snapshot cannot be serialized.');
        }

        $liveChecksum = $this->checksum($this->snapshot());
        if (!hash_equals((string) $version->source_checksum, $liveChecksum)) {
            $addError('live_source_drift', 'source_checksum', 'The live global module catalog changed after this draft was captured. Capture a fresh draft before review.');
        }

        $modules = $snapshot['modules'] ?? [];
        if (!is_array($modules) || !array_is_list($modules)) {
            $addError('invalid_modules', 'modules', 'Global module snapshots must be a list.');
            $modules = [];
        }

        $validModes = array_column(ModulePricingMode::cases(), 'value');
        $validPeriods = array_column(PlanBillingPeriod::cases(), 'value');
        $liveModules = Module::query()->get()->keyBy('id');
        $seenIds = [];
        $seenKeys = [];
        $sourceModulesValue = $sourceSnapshot['modules'] ?? null;
        if (!is_array($sourceModulesValue) || !array_is_list($sourceModulesValue)) {
            $addError('invalid_source_modules', 'source_snapshot.modules', 'The immutable source module list is malformed.');
            $sourceModules = [];
        } else {
            /** @var array<int, mixed> $sourceModules */
            $sourceModules = $sourceModulesValue;
        }
        $sourceModulesById = [];
        foreach ($sourceModules as $sourceIndex => $sourceEntry) {
            if (!is_array($sourceEntry) || !is_array($sourceEntry['module'] ?? null)) {
                $addError('invalid_source_module', "source_snapshot.modules.{$sourceIndex}", 'Each immutable source module must contain a module object.');

                continue;
            }

            $sourceId = (int) data_get($sourceEntry, 'module.id');
            if ($sourceId < 1 || isset($sourceModulesById[$sourceId])) {
                $addError('duplicate_source_module', "source_snapshot.modules.{$sourceIndex}.module.id", 'The immutable source module IDs must be unique and positive.');

                continue;
            }

            $sourceModulesById[$sourceId] = $sourceEntry;
        }

        $moduleCount = 0;
        $priceCount = 0;
        $activePriceCount = 0;

        foreach ($modules as $moduleIndex => $entry) {
            if (!is_array($entry) || !is_array($entry['module'] ?? null)) {
                $addError('invalid_module_entry', "modules.{$moduleIndex}", 'Each module entry must contain a module object.');

                continue;
            }

            $module = $entry['module'];
            $moduleId = (int) ($module['id'] ?? 0);
            $moduleKey = trim((string) ($module['key'] ?? ''));
            $mode = (string) ($module['pricing_mode'] ?? '');
            $moduleCount++;

            if ($moduleId < 1 || $moduleKey === '' || !in_array($mode, $validModes, true)) {
                $addError('invalid_module_definition', "modules.{$moduleIndex}.module", 'A module requires a valid ID, key and global pricing mode.');

                continue;
            }

            if (isset($seenIds[$moduleId]) || isset($seenKeys[$moduleKey])) {
                $addError('duplicate_module_definition', "modules.{$moduleIndex}.module", 'A global pricing snapshot must contain each module exactly once.');
            }
            $seenIds[$moduleId] = true;
            $seenKeys[$moduleKey] = true;

            $liveModule = $liveModules->get($moduleId);
            if ($liveModule === null || $liveModule->key !== $moduleKey) {
                $addError('unknown_module_reference', "modules.{$moduleIndex}.module", 'The module reference no longer matches the live module catalog.');
            }

            $sourceEntry = $sourceModulesById[$moduleId] ?? null;
            if (!is_array($sourceEntry)) {
                $addError('module_not_in_source', "modules.{$moduleIndex}.module", 'A module was added to the candidate but was not present in the captured source catalog.');
            } else {
                $sourceModule = (array) ($sourceEntry['module'] ?? []);
                foreach (['id', 'key', 'is_core', 'is_active', 'business_type_restricted'] as $immutableField) {
                    if (($module[$immutableField] ?? null) !== ($sourceModule[$immutableField] ?? null)) {
                        $addError(
                            'immutable_module_identity_changed',
                            "modules.{$moduleIndex}.module.{$immutableField}",
                            'Module identity, core status, activation and business-type scope cannot be changed through global pricing proposals.',
                        );
                    }
                }

                $sourcePrices = $sourceEntry['global_prices'] ?? [];
                if (!is_array($sourcePrices) || !array_is_list($sourcePrices)) {
                    $addError('invalid_source_global_prices', "source_snapshot.modules.{$moduleIndex}.global_prices", 'The immutable source price history is malformed.');
                    $sourcePrices = [];
                }

                $candidatePrices = $entry['global_prices'] ?? [];
                if (!is_array($candidatePrices) || !array_is_list($candidatePrices)) {
                    $candidatePrices = [];
                }

                $candidatePriceIds = [];
                foreach ($candidatePrices as $candidatePriceIndex => $candidatePrice) {
                    if (!is_array($candidatePrice)) {
                        continue;
                    }

                    $candidatePriceId = (int) ($candidatePrice['id'] ?? 0);
                    if ($candidatePriceId > 0) {
                        if (isset($candidatePriceIds[$candidatePriceId])) {
                            $addError('duplicate_global_price_id', "modules.{$moduleIndex}.global_prices.{$candidatePriceIndex}.id", 'A global price ID can appear only once per module.');
                        }
                        $candidatePriceIds[$candidatePriceId] = $candidatePrice;
                    } elseif (blank($candidatePrice['draft_key'] ?? null)) {
                        $addError('missing_draft_global_price_key', "modules.{$moduleIndex}.global_prices.{$candidatePriceIndex}.draft_key", 'A newly added price requires a stable draft key.');
                    }
                }

                $sourcePriceIds = [];
                foreach ($sourcePrices as $sourcePrice) {
                    if (is_array($sourcePrice)) {
                        $sourcePriceId = (int) ($sourcePrice['id'] ?? 0);
                        if ($sourcePriceId > 0) {
                            $sourcePriceIds[$sourcePriceId] = true;
                        }
                    }
                }

                foreach ($candidatePriceIds as $candidatePriceId => $candidatePrice) {
                    if (!isset($sourcePriceIds[$candidatePriceId])) {
                        $addError('unknown_live_price_reference', "modules.{$moduleIndex}.global_prices", 'An existing-price ID in a candidate must belong to this module in the captured source snapshot.');
                    }
                }

                foreach ($sourcePrices as $sourcePriceIndex => $sourcePrice) {
                    if (!is_array($sourcePrice)) {
                        continue;
                    }

                    $sourcePriceId = (int) ($sourcePrice['id'] ?? 0);
                    if ($sourcePriceId < 1) {
                        $addError('invalid_source_global_price_id', "source_snapshot.modules.{$moduleIndex}.global_prices.{$sourcePriceIndex}.id", 'Every captured live price requires its original ID.');

                        continue;
                    }

                    $candidatePrice = $candidatePriceIds[$sourcePriceId] ?? null;
                    if (!is_array($candidatePrice)) {
                        $addError('source_global_price_removed', "modules.{$moduleIndex}.global_prices", 'Captured global price history cannot be deleted from a proposal.');

                        continue;
                    }

                    foreach (['id', 'currency', 'billing_period', 'amount_minor', 'starts_at'] as $immutablePriceField) {
                        if (($candidatePrice[$immutablePriceField] ?? null) !== ($sourcePrice[$immutablePriceField] ?? null)) {
                            $addError(
                                'immutable_global_price_changed',
                                "modules.{$moduleIndex}.global_prices",
                                'Existing global price identity, amount and start date are immutable; use effective-dated replacement.',
                            );
                            break;
                        }
                    }

                    if (!(bool) ($sourcePrice['is_active'] ?? false) && (bool) ($candidatePrice['is_active'] ?? false)) {
                        $addError('global_price_reactivated', "modules.{$moduleIndex}.global_prices", 'A historical global price cannot be reactivated; create a new effective-dated price row.');
                    }

                    if (
                        (bool) ($sourcePrice['is_active'] ?? false)
                        && !(bool) ($candidatePrice['is_active'] ?? false)
                        && mb_strlen(trim((string) data_get($candidatePrice, 'metadata.deactivation_reason', ''))) < 8
                    ) {
                        $addError('missing_global_price_deactivation_reason', "modules.{$moduleIndex}.global_prices", 'Deactivating a captured global price requires a documented reason of at least eight characters.');
                    }

                    if (($sourcePrice['ends_at'] ?? null) !== ($candidatePrice['ends_at'] ?? null)) {
                        $sourceEnd = $this->dateValue($sourcePrice['ends_at'] ?? null);
                        $candidateEnd = $this->dateValue($candidatePrice['ends_at'] ?? null);
                        if (
                            $candidateEnd === null
                            || ($sourceEnd !== null && !$candidateEnd->lessThanOrEqualTo($sourceEnd))
                        ) {
                            $addError('global_price_window_extended', "modules.{$moduleIndex}.global_prices", 'An existing price end date may only be shortened to a valid earlier date.');
                        } elseif (
                            mb_strlen(trim((string) data_get($candidatePrice, 'metadata.change_reason', ''))) < 8
                            || $this->dateValue(data_get($candidatePrice, 'metadata.replacement_effective_at')) === null
                        ) {
                            $addError('missing_global_price_replacement_reason', "modules.{$moduleIndex}.global_prices", 'Shortening a global price window requires an effective-dated replacement and a documented reason.');
                        }
                    }
                }
            }

            $isCore = (bool) ($module['is_core'] ?? false);
            $moduleIsActive = (bool) ($module['is_active'] ?? false);

            if ($isCore && $mode !== ModulePricingMode::IncludedOnly->value) {
                $addError('core_module_pricing_mode', "modules.{$moduleIndex}.module.pricing_mode", 'Core modules must remain included-only.');
            }

            $prices = $entry['global_prices'] ?? [];
            if (!is_array($prices) || !array_is_list($prices)) {
                $addError('invalid_global_prices', "modules.{$moduleIndex}.global_prices", 'Global module prices must be a list.');
                $prices = [];
            }

            $activePrices = [];
            $seenPriceIds = [];
            $seenDraftKeys = [];

            foreach ($prices as $priceIndex => $price) {
                if (!is_array($price)) {
                    $addError('invalid_global_price', "modules.{$moduleIndex}.global_prices.{$priceIndex}", 'A global price row must be an object.');

                    continue;
                }

                $priceCount++;
                $currency = (string) ($price['currency'] ?? '');
                $period = (string) ($price['billing_period'] ?? '');
                $amount = $price['amount_minor'] ?? null;
                $startsAt = $this->dateValue($price['starts_at'] ?? null);
                $endsAt = $this->dateValue($price['ends_at'] ?? null);
                $priceIsActive = (bool) ($price['is_active'] ?? false);
                $priceId = (int) ($price['id'] ?? 0);
                $draftKey = trim((string) ($price['draft_key'] ?? ''));

                if ($priceId > 0 && isset($seenPriceIds[$priceId])) {
                    $addError('duplicate_global_price_id', "modules.{$moduleIndex}.global_prices.{$priceIndex}.id", 'A global price ID can appear only once per module.');
                }
                if ($draftKey !== '' && isset($seenDraftKeys[$draftKey])) {
                    $addError('duplicate_global_price_draft_key', "modules.{$moduleIndex}.global_prices.{$priceIndex}.draft_key", 'A draft price key can appear only once per module.');
                }
                if ($priceId > 0) {
                    $seenPriceIds[$priceId] = true;
                }
                if ($draftKey !== '') {
                    $seenDraftKeys[$draftKey] = true;
                }

                if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                    $addError('invalid_global_price_currency', "modules.{$moduleIndex}.global_prices.{$priceIndex}.currency", 'Global price currency must be a three-letter uppercase code.');
                }
                if (!in_array($period, $validPeriods, true)) {
                    $addError('invalid_global_price_period', "modules.{$moduleIndex}.global_prices.{$priceIndex}.billing_period", 'Global price billing period is not supported.');
                }
                if (!is_int($amount) || $amount < 1) {
                    $addError('invalid_global_price_amount', "modules.{$moduleIndex}.global_prices.{$priceIndex}.amount_minor", 'Global module prices must be positive integer minor units.');
                }
                if ($startsAt === null || (($price['ends_at'] ?? null) !== null && $endsAt === null)) {
                    $addError('invalid_global_price_date', "modules.{$moduleIndex}.global_prices.{$priceIndex}", 'Global price effective dates must be valid.');
                } elseif ($endsAt !== null && !$endsAt->greaterThan($startsAt)) {
                    $addError('invalid_global_price_window', "modules.{$moduleIndex}.global_prices.{$priceIndex}", 'A global price end date must be later than its start date.');
                }

                if ($priceIsActive) {
                    $activePrices[] = [
                        'currency' => $currency,
                        'billing_period' => $period,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'path' => "modules.{$moduleIndex}.global_prices.{$priceIndex}",
                    ];
                    $activePriceCount++;
                }
            }

            for ($left = 0; $left < count($activePrices); $left++) {
                for ($right = $left + 1; $right < count($activePrices); $right++) {
                    $a = $activePrices[$left];
                    $b = $activePrices[$right];

                    if ($a['currency'] !== $b['currency'] || $a['billing_period'] !== $b['billing_period']) {
                        continue;
                    }

                    $aStart = $a['starts_at'];
                    $bStart = $b['starts_at'];
                    if (!$aStart instanceof CarbonImmutable || !$bStart instanceof CarbonImmutable) {
                        continue;
                    }

                    $overlap = ($a['ends_at'] === null || $bStart->lessThan($a['ends_at']))
                        && ($b['ends_at'] === null || $aStart->lessThan($b['ends_at']));

                    if ($overlap) {
                        $addError('overlapping_global_module_prices', $b['path'], 'Active global prices for the same module, currency and billing period cannot overlap.');
                    }
                }
            }

            if ($isCore && $activePrices !== []) {
                $addError('core_module_has_global_price', "modules.{$moduleIndex}.global_prices", 'Core modules cannot have billable global add-on prices.');
            }

            if ($mode === ModulePricingMode::Paid->value && $activePrices === []) {
                $addError('paid_module_missing_price', "modules.{$moduleIndex}.global_prices", 'A paid global module requires at least one active price row.');
            }

            if ($mode !== ModulePricingMode::Paid->value && $activePrices !== []) {
                $addError('non_paid_module_has_active_price', "modules.{$moduleIndex}.global_prices", 'Active global add-on prices are allowed only while the module pricing mode is paid.');
            }

            if (!$moduleIsActive && $mode === ModulePricingMode::Paid->value) {
                $addWarning('inactive_paid_module', "modules.{$moduleIndex}.module", 'The module is inactive, so its approved price would not be available for new selections.');
            }
        }

        if ($modules === []) {
            $addError('empty_global_module_catalog', 'modules', 'A global pricing candidate must include the complete module catalog.');
        }

        if (count($seenIds) !== count($liveModules)) {
            $addError('incomplete_global_module_catalog', 'modules', 'Every live module must appear exactly once in the global pricing candidate.');
        }

        foreach ($liveModules as $liveModule) {
            if (!isset($seenIds[(int) $liveModule->getKey()])) {
                $addError('missing_global_module', 'modules', 'The global pricing candidate cannot omit a live module.');
            }
        }

        $report = [
            'valid' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
            'metrics' => [
                'modules' => $moduleCount,
                'price_rows' => $priceCount,
                'active_price_rows' => $activePriceCount,
            ],
            'validated_at' => now()->toIso8601String(),
            'candidate_checksum' => $version->snapshot_checksum,
            'source_checksum' => $version->source_checksum,
            'live_checksum' => $liveChecksum,
        ];

        $version->forceFill([
            'validation_report' => $report,
            'status' => $report['valid']
                ? GlobalModulePricingVersionStatus::Validated
                : GlobalModulePricingVersionStatus::Draft,
        ])->save();

        return $report;
    }

    public function submitForApproval(
        GlobalModulePricingVersion $version,
        User $actor,
    ): GlobalModulePricingVersion {
        return DB::transaction(function () use ($version, $actor): GlobalModulePricingVersion {
            $locked = GlobalModulePricingVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($locked->status !== GlobalModulePricingVersionStatus::Validated) {
                throw new LogicException('Only a validated global pricing candidate can be submitted.');
            }

            $report = $locked->validation_report;
            if (
                !is_array($report)
                || !($report['valid'] ?? false)
                || !hash_equals((string) $locked->snapshot_checksum, (string) ($report['candidate_checksum'] ?? ''))
                || !hash_equals((string) $locked->source_checksum, (string) ($report['source_checksum'] ?? ''))
            ) {
                throw new LogicException('The global pricing validation report is missing or stale. Validate this draft again.');
            }

            $this->assertLiveBaseline($locked);

            $pendingExists = GlobalModulePricingVersion::query()
                ->where('status', GlobalModulePricingVersionStatus::PendingApproval->value)
                ->where('id', '<>', $locked->getKey())
                ->exists();

            if ($pendingExists) {
                throw new LogicException('Another global module pricing candidate is already awaiting independent review.');
            }

            $locked->forceFill([
                'status' => GlobalModulePricingVersionStatus::PendingApproval,
                'submitted_by_user_id' => $actor->getKey(),
                'submitted_at' => now(),
                'metadata' => array_merge($locked->metadata ?? [], [
                    'publication_status' => 'not_published',
                    'submitted_checksum' => $locked->snapshot_checksum,
                ]),
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }

    /**
     * Record the independent reviewer's before/after preview before approval.
     *
     * @return array<string, mixed>
     */
    public function reviewPreview(
        GlobalModulePricingVersion $version,
        User $reviewer,
    ): array {
        return DB::transaction(function () use ($version, $reviewer): array {
            $locked = GlobalModulePricingVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($locked->status !== GlobalModulePricingVersionStatus::PendingApproval) {
                throw new LogicException('Only a pending global pricing candidate can be reviewed.');
            }

            $this->assertIndependentReviewer($locked, $reviewer);
            $this->assertLiveBaseline($locked);

            $preview = $this->buildImpactPreview($locked);
            $fingerprint = $this->checksum($preview);
            $metadata = $locked->metadata ?? [];
            $metadata['review_preview'] = [
                'reviewer_id' => (int) $reviewer->getKey(),
                'candidate_checksum' => $locked->snapshot_checksum,
                'source_checksum' => $locked->source_checksum,
                'impact_fingerprint' => $fingerprint,
                'preview' => $preview,
                'reviewed_at' => now()->toIso8601String(),
            ];

            $locked->forceFill(['metadata' => $metadata])->save();

            return [
                'preview' => $preview,
                'impact_fingerprint' => $fingerprint,
            ];
        }, attempts: 3);
    }

    public function approveForReview(
        GlobalModulePricingVersion $version,
        User $reviewer,
    ): GlobalModulePricingVersion {
        return DB::transaction(function () use ($version, $reviewer): GlobalModulePricingVersion {
            $locked = GlobalModulePricingVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($locked->status !== GlobalModulePricingVersionStatus::PendingApproval) {
                throw new LogicException('Only a pending global pricing candidate can be approved.');
            }

            $this->assertIndependentReviewer($locked, $reviewer);
            $this->assertLiveBaseline($locked);

            $review = data_get($locked->metadata, 'review_preview');
            if (
                !is_array($review)
                || (int) ($review['reviewer_id'] ?? 0) !== (int) $reviewer->getKey()
                || !hash_equals((string) $locked->snapshot_checksum, (string) ($review['candidate_checksum'] ?? ''))
                || !hash_equals((string) $locked->source_checksum, (string) ($review['source_checksum'] ?? ''))
            ) {
                throw new LogicException('The independent reviewer must open the current impact preview before approval.');
            }

            $currentPreview = $this->buildImpactPreview($locked);
            $currentFingerprint = $this->checksum($currentPreview);

            if (!hash_equals((string) ($review['impact_fingerprint'] ?? ''), $currentFingerprint)) {
                throw new LogicException('The global pricing impact changed after review. Refresh the preview before approval.');
            }

            $metadata = $locked->metadata ?? [];
            $metadata['review_decision'] = [
                'action' => 'approved',
                'reviewer_id' => (int) $reviewer->getKey(),
                'reviewed_at' => now()->toIso8601String(),
                'candidate_checksum' => $locked->snapshot_checksum,
                'source_checksum' => $locked->source_checksum,
                'impact_fingerprint' => $currentFingerprint,
                'publication_status' => 'not_published',
            ];

            $locked->forceFill([
                'status' => GlobalModulePricingVersionStatus::Approved,
                'approved_by_user_id' => $reviewer->getKey(),
                'approved_at' => now(),
                'metadata' => $metadata,
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }

    public function rejectForReview(
        GlobalModulePricingVersion $version,
        User $reviewer,
        string $reason,
    ): GlobalModulePricingVersion {
        return DB::transaction(function () use ($version, $reviewer, $reason): GlobalModulePricingVersion {
            $locked = GlobalModulePricingVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->getKey());

            if ($locked->status !== GlobalModulePricingVersionStatus::PendingApproval) {
                throw new LogicException('Only a pending global pricing candidate can be rejected.');
            }

            $this->assertIndependentReviewer($locked, $reviewer);
            $review = data_get($locked->metadata, 'review_preview');
            if (
                !is_array($review)
                || (int) ($review['reviewer_id'] ?? 0) !== (int) $reviewer->getKey()
                || !hash_equals((string) $locked->snapshot_checksum, (string) ($review['candidate_checksum'] ?? ''))
                || !hash_equals((string) $locked->source_checksum, (string) ($review['source_checksum'] ?? ''))
            ) {
                throw new LogicException('The independent reviewer must open the current impact preview before rejecting this proposal.');
            }

            $this->assertLiveBaseline($locked);
            $normalizedReason = trim($reason);
            if (mb_strlen($normalizedReason) < 8) {
                throw new LogicException('A rejection reason must contain at least eight characters.');
            }

            $metadata = $locked->metadata ?? [];
            $metadata['review_decision'] = [
                'action' => 'rejected',
                'reviewer_id' => (int) $reviewer->getKey(),
                'reason' => $normalizedReason,
                'reviewed_at' => now()->toIso8601String(),
                'candidate_checksum' => $locked->snapshot_checksum,
                'source_checksum' => $locked->source_checksum,
                'publication_status' => 'not_published',
            ];

            $locked->forceFill([
                'status' => GlobalModulePricingVersionStatus::Rejected,
                'metadata' => $metadata,
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildImpactPreview(GlobalModulePricingVersion $version): array
    {
        $beforeSnapshot = $this->snapshot();
        $beforeByKey = [];
        foreach ($beforeSnapshot['modules'] as $entry) {
            $beforeByKey[(string) data_get($entry, 'module.key')] = $entry;
        }

        $candidateByKey = [];
        foreach (($version->snapshot['modules'] ?? []) as $entry) {
            if (is_array($entry)) {
                $candidateByKey[(string) data_get($entry, 'module.key')] = $entry;
            }
        }

        $changedModules = [];
        foreach ($candidateByKey as $key => $after) {
            $before = $beforeByKey[$key] ?? [];
            if ($this->checksum($before) === $this->checksum($after)) {
                continue;
            }

            $beforePrices = is_array($before['global_prices'] ?? null) ? $before['global_prices'] : [];
            $afterPrices = is_array($after['global_prices'] ?? null) ? $after['global_prices'] : [];
            $beforeActive = count(array_filter($beforePrices, static fn ($price): bool => is_array($price) && (bool) ($price['is_active'] ?? false)));
            $afterActive = count(array_filter($afterPrices, static fn ($price): bool => is_array($price) && (bool) ($price['is_active'] ?? false)));

            $changedModules[] = [
                'module_key' => $key,
                'pricing_mode_before' => data_get($before, 'module.pricing_mode'),
                'pricing_mode_after' => data_get($after, 'module.pricing_mode'),
                'price_rows_before' => count($beforePrices),
                'price_rows_after' => count($afterPrices),
                'active_price_rows_before' => $beforeActive,
                'active_price_rows_after' => $afterActive,
                'existing_price_snapshots_preserved' => true,
            ];
        }

        return [
            'scope' => 'platform_global_modules',
            'changed_module_count' => count($changedModules),
            'changed_modules' => $changedModules,
            'live_price_rows_mutated' => false,
            'existing_entitlements_repriced' => false,
            'issued_invoices_mutated' => false,
            'note' => 'This proposal affects the global fallback for future eligible module pricing. Existing selections and issued invoices retain their immutable price snapshots. Approval does not publish or activate these changes.',
        ];
    }

    private function assertIndependentReviewer(GlobalModulePricingVersion $version, User $reviewer): void
    {
        if (
            (int) $version->created_by_user_id === (int) $reviewer->getKey()
            || (int) $version->submitted_by_user_id === (int) $reviewer->getKey()
        ) {
            throw new LogicException('The global pricing maker cannot approve or reject their own submission.');
        }
    }

    private function assertLiveBaseline(GlobalModulePricingVersion $version): void
    {
        $liveChecksum = $this->checksum($this->snapshot());
        if (!hash_equals((string) $version->source_checksum, $liveChecksum)) {
            throw new LogicException('The live global module pricing baseline changed after capture. This candidate cannot be submitted or approved.');
        }
    }

    private function lockDraft(GlobalModulePricingVersion $version): GlobalModulePricingVersion
    {
        $locked = GlobalModulePricingVersion::query()
            ->lockForUpdate()
            ->findOrFail($version->getKey());

        if ($locked->status !== GlobalModulePricingVersionStatus::Draft) {
            throw new LogicException('Only a draft global module pricing version can be edited. Capture a new draft after validation.');
        }

        return $locked;
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private function appendChange(
        GlobalModulePricingVersion $version,
        array $snapshot,
        string $change,
    ): void {
        $summary = trim((string) $version->change_summary);
        $version->forceFill([
            'snapshot' => $snapshot,
            'snapshot_checksum' => $this->checksum($snapshot),
            'validation_report' => null,
            'change_summary' => mb_substr(trim($summary.' '.$change), 0, 2000),
        ])->save();
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private function moduleIndex(array $snapshot, string $moduleKey): int
    {
        $modules = $snapshot['modules'] ?? null;
        if (!is_array($modules) || !array_is_list($modules)) {
            throw new LogicException('The global module snapshot list is malformed.');
        }

        $matchedIndex = null;
        foreach ($modules as $index => $entry) {
            if (!is_array($entry) || !is_array($entry['module'] ?? null)) {
                throw new LogicException('The global module snapshot contains a malformed entry.');
            }

            if ((string) ($entry['module']['key'] ?? '') !== $moduleKey) {
                continue;
            }

            if ($matchedIndex !== null) {
                throw new LogicException('The selected module appears more than once in this snapshot.');
            }
            $matchedIndex = $index;
        }

        if ($matchedIndex === null) {
            throw new LogicException('The selected module is not part of this global pricing snapshot.');
        }

        return $matchedIndex;
    }

    /**
     * @param array<string, mixed> $module
     */
    private function assertPriceEligible(
        array $module,
        int $amountMinor,
        string $currency,
        string $billingPeriod,
    ): void {
        if ((bool) ($module['is_core'] ?? false)) {
            throw new LogicException('Core modules cannot receive global add-on prices.');
        }
        if (!(bool) ($module['is_active'] ?? false)) {
            throw new LogicException('Only active global modules can receive paid add-on prices.');
        }
        if (($module['pricing_mode'] ?? null) !== ModulePricingMode::Paid->value) {
            throw new LogicException('Set this module to Paid in the same draft before adding a global price.');
        }
        if ($amountMinor < 1) {
            throw new LogicException('A global module price must be a positive amount.');
        }
        if (!preg_match('/^[A-Z]{3}$/', strtoupper(trim($currency)))) {
            throw new LogicException('A global module price requires a three-letter currency code.');
        }
        if (!in_array($billingPeriod, array_column(PlanBillingPeriod::cases(), 'value'), true)) {
            throw new LogicException('The selected global module billing period is not supported.');
        }
    }

    /**
     * @param array<int, mixed> $prices
     */
    private function assertNoOverlap(
        array $prices,
        string $currency,
        string $billingPeriod,
        CarbonImmutable $startsAt,
        ?CarbonImmutable $endsAt,
        ?int $exceptIndex = null,
    ): void {
        foreach ($prices as $index => $price) {
            if ($exceptIndex === $index || !is_array($price) || !(bool) ($price['is_active'] ?? false)) {
                continue;
            }
            if (
                strtoupper((string) ($price['currency'] ?? '')) !== $currency
                || (string) ($price['billing_period'] ?? '') !== $billingPeriod
            ) {
                continue;
            }

            $existingStart = $this->dateValue($price['starts_at'] ?? null);
            $existingEnd = $this->dateValue($price['ends_at'] ?? null);
            if ($existingStart === null) {
                throw new LogicException('An existing global price has an invalid effective date.');
            }

            $overlaps = ($endsAt === null || $existingStart->lessThan($endsAt))
                && ($existingEnd === null || $existingEnd->greaterThan($startsAt));

            if ($overlaps) {
                throw new LogicException('An active global price already overlaps this module, currency and billing period.');
            }
        }
    }

    private function priceIndex(array $prices, string $sourcePriceKey): int
    {
        if (str_starts_with($sourcePriceKey, 'id:') && ctype_digit(substr($sourcePriceKey, 3))) {
            $sourceId = (int) substr($sourcePriceKey, 3);
            $matches = array_keys(array_filter(
                $prices,
                static fn ($price): bool => is_array($price) && (int) ($price['id'] ?? 0) === $sourceId,
            ));
        } elseif (str_starts_with($sourcePriceKey, 'draft:') && filled(substr($sourcePriceKey, 6))) {
            $draftKey = substr($sourcePriceKey, 6);
            $matches = array_keys(array_filter(
                $prices,
                static fn ($price): bool => is_array($price) && (string) ($price['draft_key'] ?? '') === $draftKey,
            ));
        } else {
            throw new LogicException('The selected global price reference is invalid.');
        }

        if (count($matches) !== 1) {
            throw new LogicException('The selected global price does not exist uniquely in this draft.');
        }

        return (int) $matches[0];
    }

    private function assertValidWindow(CarbonImmutable $startsAt, ?CarbonImmutable $endsAt): void
    {
        if ($endsAt !== null && !$endsAt->greaterThan($startsAt)) {
            throw new LogicException('The global price end date must be later than its start date.');
        }
    }

    private function dateValue(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function normalizedReason(?string $reason): ?string
    {
        $value = trim((string) $reason);

        return $value !== '' ? mb_substr($value, 0, 1000) : null;
    }

    private function reasonSuffix(?string $reason): string
    {
        $value = $this->normalizedReason($reason);

        return $value !== null ? 'Reason: '.$value : 'No change reason supplied.';
    }

    /**
     * @param array<string, mixed> $value
     *
     * @throws JsonException
     */
    private function checksum(array $value): string
    {
        $canonicalJson = json_encode(
            $this->canonicalize($value),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return hash('sha256', $canonicalJson);
    }

    /**
     * @param array<mixed> $value
     * @return array<mixed>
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
}
