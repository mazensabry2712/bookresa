<?php

namespace App\Http\Controllers\Onboarding;

use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Services\StartWorkspaceTrial;
use App\Domain\Billing\Services\WorkspaceConfigurationPricingService;
use App\Domain\Billing\Services\WorkspaceFeatureSelectionService;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Sales\Services\CaptureSalesReferral;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Http\Requests\Onboarding\QuoteBusinessRequest;
use App\Http\Requests\Onboarding\StoreBusinessRequest;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
use LogicException;

final class BusinessOnboardingController
{
    public const TERMS_VERSION = 'industry-commercial-onboarding-v1-2026-12-10';

    public function create(): View
    {
        $trialPlan = $this->trialPlan();

        return view('onboarding.business.create', [
            'businessTypes' => $this->commercialCatalogOptions(),
            'billingCurrency' => strtoupper((string) ($trialPlan->currency ?? 'EGP')),
            'billingPeriod' => $trialPlan?->billing_period?->value,
            'termsVersion' => self::TERMS_VERSION,
        ]);
    }

    public function quote(
        QuoteBusinessRequest $request,
        WorkspaceConfigurationPricingService $pricing,
    ): View {
        $validated = $request->validated();
        $businessType = BusinessType::query()
            ->where('is_active', true)
            ->findOrFail((int) $validated['business_type_id']);
        $plan = $this->trialPlan();

        if (!$plan instanceof Plan) {
            throw ValidationException::withMessages([
                'business_type_id' => 'Commercial onboarding is temporarily unavailable because the system trial is not configured.',
            ]);
        }

        $moduleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $quotedAt = CarbonImmutable::now('UTC')->startOfSecond();

        try {
            $quote = $pricing->quote(
                $businessType,
                $moduleIds,
                strtoupper((string) $plan->currency),
                $plan->billing_period,
                $quotedAt,
            );
        } catch (ValidationException $exception) {
            $this->rethrowPricingValidation($exception, 'business_type_id');
        } catch (LogicException $exception) {
            throw ValidationException::withMessages([
                'business_type_id' => $exception->getMessage(),
            ]);
        }

        try {
            $renewalQuote = $pricing->quote(
                $businessType,
                $moduleIds,
                strtoupper((string) $plan->currency),
                $plan->billing_period,
                $quotedAt,
                true,
            );
        } catch (ValidationException $exception) {
            $this->rethrowPricingValidation($exception, 'module_ids');
        } catch (LogicException $exception) {
            throw ValidationException::withMessages([
                'module_ids' => 'The current selection does not have a complete approved renewal price. Choose another configuration or contact BookResa.',
            ]);
        }

        $fingerprint = $this->quoteFingerprint([
            'new_workspace_quote' => $quote,
            'renewal_quote' => $renewalQuote,
        ]);
        $request->session()->put('commercial_onboarding.quote', [
            'business_type_id' => (int) $businessType->getKey(),
            'module_ids' => $moduleIds,
            'fingerprint' => $fingerprint,
            'terms_version' => self::TERMS_VERSION,
            'quoted_at' => $quotedAt->toIso8601String(),
            'expires_at' => $quotedAt->addMinutes(30)->toIso8601String(),
        ]);

        return view('onboarding.business.review', [
            'details' => $validated,
            'quote' => $quote,
            'renewalQuote' => $renewalQuote,
            'quoteFingerprint' => $fingerprint,
            'termsVersion' => self::TERMS_VERSION,
        ]);
    }

    public function store(
        StoreBusinessRequest $request,
        CreateBusiness $createBusiness,
        CaptureSalesReferral $captureSalesReferral,
        WorkspaceConfigurationPricingService $pricing,
        StartWorkspaceTrial $trials,
        WorkspaceFeatureSelectionService $selections,
        ModuleEntitlementService $entitlements,
        CurrentTenant $currentTenant,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validated();
        $storedQuote = $request->session()->get('commercial_onboarding.quote');
        $plan = $this->trialPlan();

        if (!$plan instanceof Plan || !is_array($storedQuote)) {
            throw ValidationException::withMessages([
                'quote_fingerprint' => 'Your pricing review expired. Review the current commercial offer again.',
            ]);
        }

        $moduleIds = collect($validated['module_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $expiresAt = CarbonImmutable::parse((string) ($storedQuote['expires_at'] ?? '1970-01-01T00:00:00Z'));
        $quotedBusinessTypeId = (int) ($storedQuote['business_type_id'] ?? 0);
        $storedModuleIds = array_map('intval', (array) ($storedQuote['module_ids'] ?? []));

        if (
            !$expiresAt->isFuture()
            || $quotedBusinessTypeId !== (int) $validated['business_type_id']
            || $storedModuleIds !== $moduleIds
            || !hash_equals((string) ($storedQuote['terms_version'] ?? ''), self::TERMS_VERSION)
            || !hash_equals((string) ($storedQuote['fingerprint'] ?? ''), (string) $validated['quote_fingerprint'])
        ) {
            throw ValidationException::withMessages([
                'quote_fingerprint' => 'Your pricing review changed or expired. Review the current commercial offer again.',
            ]);
        }

        $businessType = BusinessType::query()
            ->where('is_active', true)
            ->findOrFail($quotedBusinessTypeId);
        $acceptedAt = CarbonImmutable::now('UTC')->startOfSecond();

        try {
            $quote = $pricing->quote(
                $businessType,
                $moduleIds,
                strtoupper((string) $plan->currency),
                $plan->billing_period,
                $acceptedAt,
            );
            $renewalQuote = $pricing->quote(
                $businessType,
                $moduleIds,
                strtoupper((string) $plan->currency),
                $plan->billing_period,
                $acceptedAt,
                true,
            );
        } catch (ValidationException $exception) {
            $this->rethrowPricingValidation($exception, 'quote_fingerprint');
        } catch (LogicException $exception) {
            throw ValidationException::withMessages([
                'quote_fingerprint' => 'The commercial offer is no longer available. Review the current offer again.',
            ]);
        }

        $freshFingerprint = $this->quoteFingerprint([
            'new_workspace_quote' => $quote,
            'renewal_quote' => $renewalQuote,
        ]);

        if (!hash_equals((string) $storedQuote['fingerprint'], $freshFingerprint)) {
            throw ValidationException::withMessages([
                'quote_fingerprint' => 'The industry catalog or an applicable price changed after your review. Review the updated offer before continuing.',
            ]);
        }

        $owner = $request->user();
        abort_unless($owner instanceof User, 403);

        $tenant = DB::transaction(function () use (
            $owner,
            $businessType,
            $validated,
            $quote,
            $renewalQuote,
            $freshFingerprint,
            $acceptedAt,
            $createBusiness,
            $trials,
            $selections,
            $entitlements,
            $currentTenant,
            $audit,
            $pricing,
            $plan,
        ) {
            $lockedBusinessType = BusinessType::query()
                ->whereKey($businessType->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedBusinessType->is_active) {
                throw new LogicException('The selected industry is no longer accepting new workspaces.');
            }

            $selectedModuleIds = collect($quote['selected_modules'])
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            // Global pricing publication locks the complete module catalog. Lock
            // the same rows in the same order so a quote cannot race a global
            // pricing-mode/availability publication, including unselected modules
            // that participate in industry defaults and included-module snapshots.
            $lockedModules = Module::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($selectedModuleIds as $selectedModuleId) {
                $lockedModule = $lockedModules->get($selectedModuleId);

                if (!$lockedModule instanceof Module || !$lockedModule->is_active) {
                    throw new LogicException('One or more quoted modules are no longer available.');
                }
            }

            // Recalculate only after industry/module locks are held. Catalog
            // publishers take the same locks, so an accepted offer cannot race
            // a publication between the last quote check and workspace creation.
            try {
                $lockedQuote = $pricing->quote(
                    $lockedBusinessType,
                    $selectedModuleIds,
                    strtoupper((string) $plan->currency),
                    $plan->billing_period,
                    $acceptedAt,
                );
                $lockedRenewalQuote = $pricing->quote(
                    $lockedBusinessType,
                    $selectedModuleIds,
                    strtoupper((string) $plan->currency),
                    $plan->billing_period,
                    $acceptedAt,
                    true,
                );
            } catch (ValidationException $exception) {
                $this->rethrowPricingValidation($exception, 'quote_fingerprint');
            } catch (LogicException $exception) {
                throw ValidationException::withMessages([
                    'quote_fingerprint' => 'The commercial catalog changed or is no longer available. Review the updated offer before continuing.',
                ]);
            }

            $lockedFingerprint = $this->quoteFingerprint([
                'new_workspace_quote' => $lockedQuote,
                'renewal_quote' => $lockedRenewalQuote,
            ]);

            if (!hash_equals($freshFingerprint, $lockedFingerprint)) {
                throw ValidationException::withMessages([
                    'quote_fingerprint' => 'The commercial offer changed while your workspace was being created. Review the updated offer before continuing.',
                ]);
            }

            $quote = $lockedQuote;
            $renewalQuote = $lockedRenewalQuote;
            $freshFingerprint = $lockedFingerprint;

            $tenant = $createBusiness->handle($owner, $lockedBusinessType, $validated);

            $currentTenant->run($tenant, function () use (
                $tenant,
                $owner,
                $lockedBusinessType,
                $quote,
                $renewalQuote,
                $freshFingerprint,
                $acceptedAt,
                $trials,
                $selections,
                $entitlements,
                $audit,
            ): void {
                $trial = $trials->handle($acceptedAt, true);

                if ($trial === null) {
                    throw new LogicException('The workspace trial could not be initialized. No workspace was created.');
                }

                $billingAccount = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->getKey())
                    ->firstOrFail();

                $capturedBase = $billingAccount->base_price_snapshot['base_price'] ?? [];
                if (
                    (int) ($capturedBase['id'] ?? 0) !== (int) $quote['base_price']['id']
                    || (int) ($capturedBase['amount_minor'] ?? -1) !== (int) $quote['base_price']['amount_minor']
                    || strtoupper((string) ($capturedBase['currency'] ?? '')) !== strtoupper((string) $quote['currency'])
                    || (string) ($capturedBase['billing_period'] ?? '') !== (string) $quote['billing_period']
                ) {
                    throw new LogicException('The workspace trial did not capture the exact industry base price that the customer accepted.');
                }

                foreach ($quote['selected_modules'] as $selected) {
                    $module = Module::query()
                        ->where('is_active', true)
                        ->whereKey((int) $selected['id'])
                        ->firstOrFail();

                    if ($selected['availability'] === BusinessTypeModuleAvailability::OptionalFree->value) {
                        $entitlements->activateFreeCatalog($tenant, $module);
                        continue;
                    }

                    if ($selected['availability'] !== BusinessTypeModuleAvailability::OptionalPaid->value) {
                        throw new LogicException('The accepted quote contains a module that cannot be activated during onboarding.');
                    }

                    $price = match ((string) $selected['price_source']) {
                        'industry_override' => BusinessTypeModulePrice::query()
                            ->where('business_type_id', $lockedBusinessType->getKey())
                            ->where('module_id', $module->getKey())
                            ->whereKey((int) $selected['price_id'])
                            ->lockForUpdate()
                            ->firstOrFail(),
                        'global_default' => ModulePrice::query()
                            ->where('module_id', $module->getKey())
                            ->whereKey((int) $selected['price_id'])
                            ->lockForUpdate()
                            ->firstOrFail(),
                        default => throw new LogicException('The accepted quote references an unknown module price source.'),
                    };

                    if (
                        (int) $price->amount_minor !== (int) $selected['amount_minor']
                        || strtoupper((string) $price->currency) !== strtoupper((string) $selected['currency'])
                        || (string) $price->billing_period !== (string) $selected['billing_period']
                        || !$price->isEffectiveAt($acceptedAt)
                    ) {
                        throw new LogicException('A selected add-on price changed after the customer accepted the quote.');
                    }

                    $selections->select($tenant, $module, $price, $owner);
                }

                $settings = $tenant->settings ?? [];
                $settings['commercial_onboarding'] = [
                    'terms_version' => self::TERMS_VERSION,
                    'terms_accepted_at' => $acceptedAt->toIso8601String(),
                    'quote_fingerprint' => $freshFingerprint,
                    'new_workspace_quote_snapshot' => $quote,
                    'renewal_quote_estimate_snapshot' => $renewalQuote,
                    'trial_subscription_id' => (int) $trial->getKey(),
                ];
                $tenant->forceFill(['settings' => $settings])->save();

                $audit->log('commercial_onboarding.accepted', $tenant, [
                    'tenant_id' => (int) $tenant->getKey(),
                    'business_type_id' => (int) $lockedBusinessType->getKey(),
                    'terms_version' => self::TERMS_VERSION,
                    'terms_accepted_at' => $acceptedAt->toIso8601String(),
                    'quote_fingerprint' => $freshFingerprint,
                    'base_price_id' => (int) $quote['base_price']['id'],
                    'base_amount_minor' => (int) $quote['base_price']['amount_minor'],
                    'currency' => (string) $quote['currency'],
                    'billing_period' => (string) $quote['billing_period'],
                    'selected_module_keys' => $quote['selected_module_keys'],
                    'new_workspace_total_minor' => (int) $quote['final_total_minor'],
                    'renewal_estimate_total_minor' => (int) $renewalQuote['final_total_minor'],
                    'renewal_estimate_quoted_at' => $renewalQuote['quoted_at'],
                    'trial_ends_at' => $trial->end_at?->toIso8601String(),
                ], $owner);
            });

            return $tenant->fresh();
        }, 3);

        try {
            $captureSalesReferral->captureFromSession($request, $tenant, $owner);
        } catch (\Throwable $exception) {
            report($exception);
            $captureSalesReferral->forgetFirstTouch($request);
        }

        $request->session()->forget('commercial_onboarding.quote');
        $request->session()->put('tenant_id', $tenant->getKey());

        return to_route('dashboard', ['tenant' => $tenant->slug])
            ->with('status', 'Your workspace and 14-day trial are ready. Your accepted industry pricing will be invoiced after the trial period.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function commercialCatalogOptions(): array
    {
        $plan = $this->trialPlan();
        $at = CarbonImmutable::now('UTC');
        $currency = strtoupper((string) ($plan->currency ?? 'EGP'));
        $period = $plan?->billing_period?->value;

        $types = BusinessType::query()
            ->where('is_active', true)
            ->with(['modules', 'moduleRules', 'prices'])
            ->orderBy('id')
            ->get();
        $modules = Module::query()
            ->where('is_active', true)
            ->where('is_core', false)
            ->with(['businessTypes', 'businessTypeRules', 'prices', 'businessTypePrices'])
            ->orderBy('id')
            ->get();

        return $types->map(function (BusinessType $type) use ($modules, $at, $currency, $period, $plan): array {
            $basePrices = $plan === null
                ? collect()
                : $type->prices->filter(static fn ($price): bool => (
                    strtoupper((string) $price->currency) === $currency
                    && $price->billing_period === $period
                    && $price->isEffectiveAt($at)
                ))->values();

            $availableModules = $modules->map(function (Module $module) use ($type, $at, $currency, $period): ?array {
                $rule = $module->businessTypeRules->firstWhere('business_type_id', $type->getKey());
                $availability = $rule?->availability;

                if (!$rule instanceof \App\Domain\Business\Models\BusinessTypeModuleRule) {
                    if (in_array($module->key, $type->default_modules ?? [], true)) {
                        return null;
                    }

                    if ($module->business_type_restricted && !$module->businessTypes->contains('id', (int) $type->getKey())) {
                        return null;
                    }

                    $availability = match ($module->pricing_mode) {
                        ModulePricingMode::Free => BusinessTypeModuleAvailability::OptionalFree,
                        ModulePricingMode::Paid => BusinessTypeModuleAvailability::OptionalPaid,
                        default => null,
                    };
                }

                if (!in_array($availability, [
                    BusinessTypeModuleAvailability::OptionalFree,
                    BusinessTypeModuleAvailability::OptionalPaid,
                ], true)) {
                    return null;
                }

                $price = null;
                $priceSource = null;

                if ($availability === BusinessTypeModuleAvailability::OptionalPaid) {
                    $industryPrices = $module->businessTypePrices
                        ->where('business_type_id', $type->getKey())
                        ->filter(static fn ($item): bool => (
                            strtoupper((string) $item->currency) === $currency
                            && $item->billing_period === $period
                            && $item->isEffectiveAt($at)
                        ))
                        ->values();

                    if ($industryPrices->isNotEmpty()) {
                        if ($industryPrices->count() !== 1) {
                            return null;
                        }

                        $price = $industryPrices->first();
                        $priceSource = 'industry_override';
                    } else {
                        $globalPrices = $module->prices
                            ->filter(static fn ($item): bool => (
                                strtoupper((string) $item->currency) === $currency
                                && $item->billing_period === $period
                                && $item->isEffectiveAt($at)
                            ))
                            ->values();

                        if ($globalPrices->count() !== 1) {
                            return null;
                        }

                        $price = $globalPrices->first();
                        $priceSource = 'global_default';
                    }
                }

                return [
                    'id' => (int) $module->getKey(),
                    'key' => $module->key,
                    'name' => $module->name,
                    'availability' => $availability->value,
                    'price_source' => $priceSource,
                    'amount_minor' => $price === null ? 0 : (int) $price->amount_minor,
                ];
            })->filter()->values()->all();

            return [
                'id' => (int) $type->getKey(),
                'slug' => $type->slug,
                'name' => $type->name,
                'base_price_available' => $basePrices->count() === 1,
                'base_price_amount_minor' => $basePrices->count() === 1 ? (int) $basePrices->first()->amount_minor : null,
                'base_price_complimentary' => $basePrices->count() === 1 && (bool) $basePrices->first()->is_complimentary,
                'modules' => $availableModules,
            ];
        })->all();
    }

    private function rethrowPricingValidation(ValidationException $exception, string $fallbackField): never
    {
        $errors = [];

        foreach ($exception->errors() as $field => $messages) {
            $targetField = match ($field) {
                'business_type' => 'business_type_id',
                'modules' => 'module_ids',
                default => $fallbackField,
            };

            $errors[$targetField] = array_merge($errors[$targetField] ?? [], $messages);
        }

        throw ValidationException::withMessages(
            $errors !== [] ? $errors : [$fallbackField => 'The commercial offer is no longer available. Review the current offer again.'],
        );
    }

    private function trialPlan(): ?Plan
    {
        return Plan::query()
            ->where('metadata->system_key', Plan::SYSTEM_TRIAL_KEY)
            ->where('is_active', true)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $quote
     */
    private function quoteFingerprint(array $quote): string
    {
        unset($quote['quoted_at']);

        return hash('sha256', json_encode(
            $this->canonicalize($quote),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
    }

    private function canonicalize(array $value): array
    {
        unset($value['quoted_at']);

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
