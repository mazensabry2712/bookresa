<?php

namespace App\Domain\Business\Services;

use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\CommercialCatalogVersion;
use App\Domain\Module\Models\Module;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use JsonException;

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

            return CommercialCatalogVersion::query()->create([
                'business_type_id' => $lockedType->getKey(),
                'version' => $nextVersion,
                'status' => CommercialCatalogVersionStatus::Draft,
                'snapshot' => $snapshot,
                'snapshot_checksum' => hash('sha256', $canonicalJson),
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
     * @param array<string|int, mixed> $value
     * @return array<string|int, mixed>
     */
    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
