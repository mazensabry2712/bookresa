<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Enums\BusinessTypePriceRuleType;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Business\Models\BusinessTypeModuleRule;
use App\Domain\Business\Models\BusinessTypePrice;
use App\Domain\Business\Models\BusinessTypePriceRule;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use LogicException;

final class WorkspaceConfigurationPricingService
{
    /**
     * Produce the authoritative server-side quote for an industry-based workspace.
     *
     * The selected module IDs represent optional customer selections only.
     * Essential/included modules are resolved from the industry's catalog rules
     * and are always added to the quote without being charged separately.
     *
     * @param  array<int, int|string>  $selectedModuleIds
     * @return array<string, mixed>
     */
    public function quote(
        BusinessType $businessType,
        array $selectedModuleIds,
        string $currency,
        PlanBillingPeriod|string $billingPeriod,
        ?CarbonInterface $at = null,
        bool $forRenewal = false,
    ): array {
        $at = CarbonImmutable::instance($at ?? now())->utc();
        $currency = strtoupper(trim($currency));
        $period = $billingPeriod instanceof PlanBillingPeriod
            ? $billingPeriod
            : PlanBillingPeriod::tryFrom(trim($billingPeriod));

        // Deactivation closes the catalog to new workspaces, but must not strand
        // existing tenants whose already-contracted industry still needs renewal pricing.
        if (! $businessType->is_active && ! $forRenewal) {
            $this->reject('business_type', 'This business industry is not available for new workspaces.');
        }

        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            $this->reject('currency', 'A valid three-letter billing currency is required.');
        }

        if (! $period instanceof PlanBillingPeriod) {
            $this->reject('billing_period', 'The selected billing period is not supported.');
        }

        $basePrice = $this->resolveBasePrice(
            $businessType,
            $currency,
            $period,
            $at,
            $forRenewal,
        );

        if (
            ((int) $basePrice->amount_minor === 0
                && (! $basePrice->is_complimentary || blank($basePrice->reason)))
            || ((int) $basePrice->amount_minor > 0 && $basePrice->is_complimentary)
        ) {
            throw new LogicException('A zero-price industry base must be explicitly marked complimentary and include an administrative reason.');
        }

        $selectedIds = $this->normalizeModuleIds($selectedModuleIds);
        $selectedModules = $selectedIds === []
            ? collect()
            : Module::query()
                ->whereIn('id', $selectedIds)
                ->orderBy('id')
                ->get()
                ->keyBy(static fn (Module $module): int => (int) $module->getKey());

        if ($selectedModules->count() !== count($selectedIds)) {
            $this->reject('modules', 'One or more selected modules no longer exist.');
        }

        $moduleRules = BusinessTypeModuleRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->get()
            ->keyBy('module_id');

        $eligibleModuleIds = $businessType->modules()
            ->pluck('modules.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $includedModules = $this->resolveIncludedModules(
            $businessType,
            $moduleRules,
            $eligibleModuleIds,
        );

        $includedIds = collect($includedModules)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $pricedSelections = [];

        foreach ($selectedModules as $module) {
            if (! $module->is_active) {
                $this->reject('modules', 'An inactive module cannot be selected.');
            }

            $moduleRule = $moduleRules->get($module->getKey());

            if (
                $module->business_type_restricted
                && ! in_array((int) $module->getKey(), $eligibleModuleIds, true)
                && ! ($moduleRule instanceof BusinessTypeModuleRule)
            ) {
                $this->reject('modules', 'A selected module is not available for this business industry.');
            }

            if (in_array((int) $module->getKey(), $includedIds, true)) {
                $this->reject('modules', 'Essential modules are already included in the industry base subscription.');
            }

            $availability = $this->availabilityFor(
                $businessType,
                $module,
                $moduleRule,
            );

            if (! in_array($availability, [
                BusinessTypeModuleAvailability::OptionalPaid,
                BusinessTypeModuleAvailability::OptionalFree,
            ], true)) {
                $this->reject('modules', 'A selected module is not available for customer self-service.');
            }

            if ($availability === BusinessTypeModuleAvailability::OptionalFree) {
                $pricedSelections[] = [
                    'id' => (int) $module->getKey(),
                    'key' => $module->key,
                    'name' => $module->name,
                    'availability' => $availability->value,
                    'amount_minor' => 0,
                    'currency' => $currency,
                    'billing_period' => $period->value,
                    'price_source' => 'industry_free_catalog',
                    'price_id' => null,
                ];

                continue;
            }

            $resolvedPrice = $this->resolveModulePrice(
                $businessType,
                $module,
                $currency,
                $period,
                $at,
                $forRenewal,
            );

            $pricedSelections[] = [
                'id' => (int) $module->getKey(),
                'key' => $module->key,
                'name' => $module->name,
                'availability' => $availability->value,
                'amount_minor' => (int) $resolvedPrice['amount_minor'],
                'currency' => $currency,
                'billing_period' => $period->value,
                'price_source' => $resolvedPrice['source'],
                'price_id' => $resolvedPrice['id'],
            ];
        }

        usort(
            $pricedSelections,
            static fn (array $left, array $right): int => strcmp($left['key'], $right['key']),
        );

        $selectedModuleKeys = array_values(array_map(
            static fn (array $item): string => (string) $item['key'],
            $pricedSelections,
        ));

        $addonTotalMinor = array_sum(array_column($pricedSelections, 'amount_minor'));
        $regularTotalMinor = (int) $basePrice->amount_minor + $addonTotalMinor;

        $matchedRule = $this->resolvePriceRule(
            $businessType,
            $selectedModuleKeys,
            $currency,
            $period,
            $at,
            $forRenewal,
        );

        [$discountMinor, $adjustmentMinor, $finalTotalMinor] = $this->applyPriceRule(
            $matchedRule,
            $regularTotalMinor,
        );

        $this->rejectZeroPayableTotal($regularTotalMinor, $finalTotalMinor);

        $includedModuleKeys = array_values(array_map(
            static fn (array $item): string => (string) $item['key'],
            $includedModules,
        ));

        sort($includedModuleKeys);

        return [
            'schema_version' => 1,
            'pricing_model' => 'industry_based_modular',
            'business_type' => [
                'id' => (int) $businessType->getKey(),
                'slug' => $businessType->slug,
                'name' => $businessType->name,
            ],
            'currency' => $currency,
            'billing_period' => $period->value,
            'for_renewal' => $forRenewal,
            'quoted_at' => $at->toIso8601String(),
            'base_price' => [
                'id' => (int) $basePrice->getKey(),
                'amount_minor' => (int) $basePrice->amount_minor,
                'is_complimentary' => (bool) $basePrice->is_complimentary,
                'reason' => $basePrice->reason,
                'currency' => $currency,
                'billing_period' => $period->value,
                'application_scope' => $basePrice->application_scope,
                'starts_at' => $basePrice->starts_at?->toIso8601String(),
                'ends_at' => $basePrice->ends_at?->toIso8601String(),
            ],
            'included_modules' => $includedModules,
            'included_module_keys' => $includedModuleKeys,
            'selected_modules' => $pricedSelections,
            'selected_module_keys' => $selectedModuleKeys,
            'addon_total_minor' => $addonTotalMinor,
            'regular_total_minor' => $regularTotalMinor,
            'discount_minor' => $discountMinor,
            'adjustment_minor' => $adjustmentMinor,
            'final_total_minor' => $finalTotalMinor,
            'savings_minor' => max(0, $regularTotalMinor - $finalTotalMinor),
            'matched_price_rule' => $matchedRule === null ? null : [
                'id' => (int) $matchedRule->getKey(),
                'name' => $matchedRule->name,
                'configuration_key' => $matchedRule->configuration_key,
                'rule_type' => $matchedRule->rule_type->value,
                'value_minor' => $matchedRule->value_minor,
                'percentage_basis_points' => $matchedRule->percentage_basis_points,
            ],
        ];
    }

    /**
     * Canonical key used by Super Admin rule management for exact configurations.
     *
     * @param  array<int, string>  $moduleKeys
     */
    public static function configurationKey(array $moduleKeys): string
    {
        $keys = array_values(array_unique(array_map(
            static fn (string $key): string => trim($key),
            $moduleKeys,
        )));

        sort($keys);

        return hash('sha256', implode("\n", $keys));
    }

    /**
     * Re-price a locked base/add-on snapshot for one consolidated invoice cycle.
     *
     * Component amounts remain immutable; this method applies only the matching
     * group-price rule to their regular total.
     *
     * @param  array<int, array<string, mixed>>  $selectedModuleSnapshots
     * @param  array<int, array<string, mixed>>|null  $priceRuleSnapshots
     * @return array<string, mixed>
     */
    public function quoteFromSnapshots(
        BusinessType $businessType,
        int $baseAmountMinor,
        array $selectedModuleSnapshots,
        string $currency,
        PlanBillingPeriod|string $billingPeriod,
        ?CarbonInterface $at = null,
        bool $forRenewal = false,
        ?array $priceRuleSnapshots = null,
    ): array {
        $at = CarbonImmutable::instance($at ?? now())->utc();
        $currency = strtoupper(trim($currency));
        $period = $billingPeriod instanceof PlanBillingPeriod
            ? $billingPeriod
            : PlanBillingPeriod::tryFrom(trim($billingPeriod));

        if ($baseAmountMinor < 0) {
            throw new LogicException('A base subscription snapshot cannot have a negative amount.');
        }

        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            $this->reject('currency', 'A valid three-letter billing currency is required.');
        }

        if (! $period instanceof PlanBillingPeriod) {
            $this->reject('billing_period', 'The selected billing period is not supported.');
        }

        $moduleKeys = [];
        $normalizedModules = [];

        foreach ($selectedModuleSnapshots as $item) {
            $key = trim((string) ($item['key'] ?? data_get($item, 'module.key', '')));
            $amountMinor = (int) ($item['amount_minor'] ?? data_get($item, 'price.amount_minor', -1));
            $itemCurrency = strtoupper((string) ($item['currency'] ?? data_get($item, 'price.currency', $currency)));
            $itemPeriod = (string) ($item['billing_period'] ?? data_get($item, 'price.billing_period', $period->value));

            if (
                $key === ''
                || $amountMinor < 0
                || $itemCurrency !== $currency
                || $itemPeriod !== $period->value
            ) {
                throw new LogicException('A locked add-on snapshot is invalid for consolidated invoice pricing.');
            }

            if (in_array($key, $moduleKeys, true)) {
                throw new LogicException('A module cannot be charged more than once in one consolidated invoice.');
            }

            $moduleKeys[] = $key;
            $normalizedModules[] = [
                'key' => $key,
                'name' => $item['name'] ?? data_get($item, 'module.name', []),
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'billing_period' => $period->value,
                'price_source' => $item['price_source'] ?? data_get($item, 'price.source'),
                'price_id' => $item['price_id'] ?? data_get($item, 'price.id'),
            ];
        }

        sort($moduleKeys);
        $addonTotalMinor = array_sum(array_column($normalizedModules, 'amount_minor'));
        $regularTotalMinor = $baseAmountMinor + $addonTotalMinor;

        $matchedRule = $priceRuleSnapshots === null
            ? $this->resolvePriceRule(
                $businessType,
                $moduleKeys,
                $currency,
                $period,
                $at,
                $forRenewal,
            )
            : $this->resolvePriceRuleFromSnapshots(
                $businessType,
                $moduleKeys,
                $currency,
                $period,
                $at,
                $forRenewal,
                $priceRuleSnapshots,
            );

        [$discountMinor, $adjustmentMinor, $finalTotalMinor] = $this->applyPriceRule(
            $matchedRule,
            $regularTotalMinor,
        );

        $this->rejectZeroPayableTotal($regularTotalMinor, $finalTotalMinor);

        return [
            'schema_version' => 1,
            'pricing_model' => 'industry_based_modular',
            'business_type' => [
                'id' => (int) $businessType->getKey(),
                'slug' => $businessType->slug,
                'name' => $businessType->name,
            ],
            'currency' => $currency,
            'billing_period' => $period->value,
            'for_renewal' => $forRenewal,
            'quoted_at' => $at->toIso8601String(),
            'base_price' => [
                'amount_minor' => $baseAmountMinor,
                'currency' => $currency,
                'billing_period' => $period->value,
                'source' => 'locked_base_snapshot',
            ],
            'selected_modules' => $normalizedModules,
            'selected_module_keys' => $moduleKeys,
            'addon_total_minor' => $addonTotalMinor,
            'regular_total_minor' => $regularTotalMinor,
            'discount_minor' => $discountMinor,
            'adjustment_minor' => $adjustmentMinor,
            'final_total_minor' => $finalTotalMinor,
            'savings_minor' => max(0, $regularTotalMinor - $finalTotalMinor),
            'matched_price_rule' => $matchedRule === null ? null : [
                'id' => (int) $matchedRule->getKey(),
                'name' => $matchedRule->name,
                'configuration_key' => $matchedRule->configuration_key,
                'rule_type' => $matchedRule->rule_type->value,
                'value_minor' => $matchedRule->value_minor,
                'percentage_basis_points' => $matchedRule->percentage_basis_points,
            ],
        ];
    }

    private function resolveBasePrice(
        BusinessType $businessType,
        string $currency,
        PlanBillingPeriod $period,
        CarbonImmutable $at,
        bool $forRenewal,
    ): BusinessTypePrice {
        $prices = BusinessTypePrice::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('currency', $currency)
            ->where('billing_period', $period->value)
            ->where('is_active', true)
            ->where('starts_at', '<=', $at)
            ->where(static function ($query) use ($at): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $at);
            })
            ->get()
            ->filter(static fn (BusinessTypePrice $price): bool => $price->isEffectiveAt($at, $forRenewal))
            ->values();

        if ($prices->isEmpty()) {
            $this->reject(
                'business_type',
                'The mandatory base subscription price is not configured for this industry, currency and billing period.',
            );
        }

        if ($prices->count() !== 1) {
            throw new LogicException('Multiple effective industry base prices match the same workspace configuration.');
        }

        return $prices->first();
    }

    /**
     * @param  Collection<int, BusinessTypeModuleRule>  $moduleRules
     * @param  array<int, int>  $eligibleModuleIds
     * @return array<int, array<string, mixed>>
     */
    private function resolveIncludedModules(
        BusinessType $businessType,
        Collection $moduleRules,
        array $eligibleModuleIds,
    ): array {
        $modules = Module::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $included = [];

        foreach ($modules as $module) {
            $moduleRule = $moduleRules->get($module->getKey());

            if (
                $module->business_type_restricted
                && ! in_array((int) $module->getKey(), $eligibleModuleIds, true)
                && ! ($moduleRule instanceof BusinessTypeModuleRule)
            ) {
                continue;
            }

            $availability = $this->availabilityFor(
                $businessType,
                $module,
                $moduleRule,
            );

            if ($availability !== BusinessTypeModuleAvailability::Included) {
                continue;
            }

            $included[] = [
                'id' => (int) $module->getKey(),
                'key' => $module->key,
                'name' => $module->name,
                'availability' => $availability->value,
                'included_in_base' => true,
            ];
        }

        return $included;
    }

    private function availabilityFor(
        BusinessType $businessType,
        Module $module,
        ?BusinessTypeModuleRule $rule,
    ): BusinessTypeModuleAvailability {
        if ($module->is_core) {
            return BusinessTypeModuleAvailability::Included;
        }

        if ($rule instanceof BusinessTypeModuleRule) {
            return $rule->availability;
        }

        if (in_array($module->key, $businessType->default_modules ?? [], true)) {
            return BusinessTypeModuleAvailability::Included;
        }

        return match ($module->pricing_mode) {
            // Non-core modules need an explicit industry rule or default_modules
            // entry before they become part of a commercial workspace catalog.
            ModulePricingMode::IncludedOnly => BusinessTypeModuleAvailability::Unavailable,
            ModulePricingMode::Free => BusinessTypeModuleAvailability::OptionalFree,
            ModulePricingMode::Paid => BusinessTypeModuleAvailability::OptionalPaid,
            ModulePricingMode::AdminOnly => BusinessTypeModuleAvailability::AdminOnly,
        };
    }

    /**
     * @return array{id: int, amount_minor: int, source: string}
     */
    private function resolveModulePrice(
        BusinessType $businessType,
        Module $module,
        string $currency,
        PlanBillingPeriod $period,
        CarbonImmutable $at,
        bool $forRenewal,
    ): array {
        $industryPrices = BusinessTypeModulePrice::query()
            ->where('business_type_id', $businessType->getKey())
            ->where('module_id', $module->getKey())
            ->where('currency', $currency)
            ->where('billing_period', $period->value)
            ->where('is_active', true)
            ->where('starts_at', '<=', $at)
            ->where(static function ($query) use ($at): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $at);
            })
            ->get()
            ->filter(static fn (BusinessTypeModulePrice $price): bool => $price->isEffectiveAt($at, $forRenewal))
            ->values();

        if ($industryPrices->count() > 1) {
            throw new LogicException('Multiple effective industry module prices match the same module configuration.');
        }

        if ($industryPrices->count() === 1) {
            $price = $industryPrices->first();

            if ((int) $price->amount_minor < 1) {
                throw new LogicException('An optional paid module must have a positive effective industry price.');
            }

            return [
                'id' => (int) $price->getKey(),
                'amount_minor' => (int) $price->amount_minor,
                'source' => 'industry_override',
            ];
        }

        $globalPrices = ModulePrice::query()
            ->where('module_id', $module->getKey())
            ->where('currency', $currency)
            ->where('billing_period', $period->value)
            ->where('is_active', true)
            ->where('starts_at', '<=', $at)
            ->where(static function ($query) use ($at): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $at);
            })
            ->get()
            ->filter(static fn (ModulePrice $price): bool => $price->isEffectiveAt($at))
            ->values();

        if ($globalPrices->isEmpty()) {
            $this->reject(
                'modules',
                sprintf(
                    'No active %s price is configured for module "%s".',
                    $currency.' '.$period->value,
                    $module->key,
                ),
            );
        }

        if ($globalPrices->count() !== 1) {
            throw new LogicException('Multiple effective global module prices match the same module configuration.');
        }

        $price = $globalPrices->first();

        if ((int) $price->amount_minor < 1) {
            throw new LogicException('An optional paid module must have a positive effective global price.');
        }

        return [
            'id' => (int) $price->getKey(),
            'amount_minor' => (int) $price->amount_minor,
            'source' => 'global_default',
        ];
    }

    /**
     * @param  array<int, string>  $moduleKeys
     */
    private function resolvePriceRule(
        BusinessType $businessType,
        array $moduleKeys,
        string $currency,
        PlanBillingPeriod $period,
        CarbonImmutable $at,
        bool $forRenewal,
    ): ?BusinessTypePriceRule {
        $configurationKey = self::configurationKey($moduleKeys);

        $rules = BusinessTypePriceRule::query()
            ->where('business_type_id', $businessType->getKey())
            ->whereIn('configuration_key', [$configurationKey, '*'])
            ->where('currency', $currency)
            ->where('billing_period', $period->value)
            ->where('is_active', true)
            ->where('starts_at', '<=', $at)
            ->where(static function ($query) use ($at): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $at);
            })
            ->get()
            ->filter(static fn (BusinessTypePriceRule $rule): bool => $rule->isEffectiveAt($at, $forRenewal))
            ->values();

        $exactRules = $rules
            ->where('configuration_key', $configurationKey)
            ->values();

        $matches = $exactRules->isNotEmpty()
            ? $exactRules
            : $rules->where('configuration_key', '*')->values();

        if ($matches->isEmpty()) {
            return null;
        }

        $matches = $matches
            ->sortByDesc('priority')
            ->values();

        $highestPriority = (int) $matches->first()->priority;
        $highestPriorityMatches = $matches
            ->where('priority', $highestPriority)
            ->values();

        if ($highestPriorityMatches->count() !== 1) {
            throw new LogicException('Multiple group-price rules with the same highest priority match the same workspace configuration.');
        }

        $rule = $highestPriorityMatches->first();
        $this->validatePriceRule($rule);

        return $rule;
    }

    /**
     * Resolve the matching group-price rule exclusively from a detached catalog snapshot.
     *
     * Passing an empty list is intentional: it means the candidate catalog has no
     * matching rule and must not fall back to the mutable live price-rule table.
     *
     * @param  array<int, string>  $moduleKeys
     * @param  array<int, array<string, mixed>>  $priceRuleSnapshots
     */
    private function resolvePriceRuleFromSnapshots(
        BusinessType $businessType,
        array $moduleKeys,
        string $currency,
        PlanBillingPeriod $period,
        CarbonImmutable $at,
        bool $forRenewal,
        array $priceRuleSnapshots,
    ): ?BusinessTypePriceRule {
        if (! array_is_list($priceRuleSnapshots)) {
            throw new LogicException('Catalog group-price rules must be provided as a list.');
        }

        $configurationKey = self::configurationKey($moduleKeys);
        $rules = [];

        foreach ($priceRuleSnapshots as $attributes) {
            if (! is_array($attributes)) {
                throw new LogicException('A catalog group-price rule snapshot must be an object.');
            }

            $rule = new BusinessTypePriceRule();
            $rule->forceFill($attributes);

            if (
                ! $rule->is_active
                || ! in_array($rule->configuration_key, [$configurationKey, '*'], true)
                || strtoupper((string) $rule->currency) !== $currency
                || (string) $rule->billing_period !== $period->value
            ) {
                continue;
            }

            if (! ($rule->starts_at instanceof CarbonInterface)) {
                throw new LogicException('A catalog group-price rule snapshot must include a valid effective start date.');
            }

            if ($rule->ends_at !== null && ! ($rule->ends_at instanceof CarbonInterface)) {
                throw new LogicException('A catalog group-price rule snapshot contains an invalid effective end date.');
            }

            if ($rule->isEffectiveAt($at, $forRenewal)) {
                $rules[] = $rule;
            }
        }

        $matches = collect($rules)
            ->where('configuration_key', $configurationKey)
            ->values();

        if ($matches->isEmpty()) {
            $matches = collect($rules)
                ->where('configuration_key', '*')
                ->values();
        }

        if ($matches->isEmpty()) {
            return null;
        }

        $matches = $matches
            ->sortByDesc('priority')
            ->values();

        $highestPriority = (int) $matches->first()->priority;
        $highestPriorityMatches = $matches
            ->where('priority', $highestPriority)
            ->values();

        if ($highestPriorityMatches->count() !== 1) {
            throw new LogicException('Multiple snapshot group-price rules with the same highest priority match the same workspace configuration.');
        }

        $rule = $highestPriorityMatches->first();
        $this->validatePriceRule($rule);

        return $rule;
    }

    private function validatePriceRule(BusinessTypePriceRule $rule): void
    {
        $valid = match ($rule->rule_type) {
            BusinessTypePriceRuleType::FixedFinalPrice,
            BusinessTypePriceRuleType::FixedDiscount => $rule->value_minor !== null
                && $rule->value_minor >= 0
                && $rule->percentage_basis_points === null,
            BusinessTypePriceRuleType::PercentageDiscount => $rule->percentage_basis_points !== null
                && $rule->percentage_basis_points >= 0
                && $rule->percentage_basis_points <= 10000
                && $rule->value_minor === null,
        };

        if (! $valid) {
            throw new LogicException('The configured group-price rule has an invalid value for its rule type.');
        }
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function applyPriceRule(
        ?BusinessTypePriceRule $rule,
        int $regularTotalMinor,
    ): array {
        if ($rule === null) {
            return [0, 0, $regularTotalMinor];
        }

        $discountMinor = 0;
        $adjustmentMinor = 0;

        $finalTotalMinor = match ($rule->rule_type) {
            BusinessTypePriceRuleType::FixedFinalPrice => (int) $rule->value_minor,
            BusinessTypePriceRuleType::FixedDiscount => $regularTotalMinor - min(
                $regularTotalMinor,
                (int) $rule->value_minor,
            ),
            BusinessTypePriceRuleType::PercentageDiscount => $regularTotalMinor - min(
                $regularTotalMinor,
                intdiv(
                    ($regularTotalMinor * (int) $rule->percentage_basis_points) + 5000,
                    10000,
                ),
            ),
        };

        if ($finalTotalMinor < 0) {
            throw new LogicException('The configured group-price rule cannot produce a negative invoice total.');
        }

        $discountMinor = max(0, $regularTotalMinor - $finalTotalMinor);
        $adjustmentMinor = max(0, $finalTotalMinor - $regularTotalMinor);

        return [$discountMinor, $adjustmentMinor, $finalTotalMinor];
    }

    private function rejectZeroPayableTotal(int $regularTotalMinor, int $finalTotalMinor): void
    {
        if ($regularTotalMinor > 0 && $finalTotalMinor === 0) {
            $this->reject(
                'price_rule',
                'The group-price rule reduces a payable workspace subscription to zero. Use an explicitly complimentary industry base price instead.',
            );
        }
    }

    /**
     * @param  array<int, int|string>  $moduleIds
     * @return array<int, int>
     */
    private function normalizeModuleIds(array $moduleIds): array
    {
        $normalized = [];

        foreach ($moduleIds as $moduleId) {
            if (
                (! is_int($moduleId) && ! (is_string($moduleId) && ctype_digit($moduleId)))
                || (int) $moduleId < 1
            ) {
                $this->reject('modules', 'The selected module list contains an invalid module identifier.');
            }

            $normalized[] = (int) $moduleId;
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([
            $field => $message,
        ]);
    }
}
