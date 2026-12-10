<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceLineType;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureInvoiceLine;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Services\ModuleEntitlementService;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class GenerateWorkspaceFeatureInvoice
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly AuditLogger $audit,
        private readonly WorkspaceConfigurationPricingService $pricing,
        private readonly ModuleEntitlementService $entitlements,
    ) {
    }

    public function handle(
        WorkspaceFeatureBillingAccount $billingAccount,
        ?CarbonInterface $at = null,
    ): ?WorkspaceFeatureInvoice {
        $tenant = Tenant::withTrashed()->find((int) $billingAccount->tenant_id);

        if (!$tenant instanceof Tenant || $tenant->trashed()) {
            return null;
        }

        return $this->currentTenant->run(
            $tenant,
            fn (): ?WorkspaceFeatureInvoice => DB::transaction(
                fn (): ?WorkspaceFeatureInvoice => $this->issueForLockedAccount(
                    (int) $billingAccount->getKey(),
                    CarbonImmutable::instance($at ?? now())->utc(),
                ),
                3,
            ),
        );
    }

    private function issueForLockedAccount(
        int $billingAccountId,
        CarbonImmutable $now,
    ): ?WorkspaceFeatureInvoice {
        $accountSnapshot = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
            ->whereKey($billingAccountId)
            ->firstOrFail();

        $tenant = Tenant::query()
            ->whereKey($accountSnapshot->tenant_id)
            ->lockForUpdate()
            ->firstOrFail();

        $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
            ->whereKey($billingAccountId)
            ->lockForUpdate()
            ->firstOrFail();

        if (in_array($account->status, [
            WorkspaceFeatureBillingAccountStatus::Suspended,
            WorkspaceFeatureBillingAccountStatus::Closed,
        ], true)) {
            return null;
        }

        $existingOpenInvoice = WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('billing_account_id', $account->getKey())
            ->where('status', WorkspaceFeatureInvoiceStatus::Open->value)
            ->latest('id')
            ->first();

        if ($existingOpenInvoice !== null) {
            return $existingOpenInvoice->load('lines');
        }

        if (
            $account->status === WorkspaceFeatureBillingAccountStatus::Trialing
            && $account->trial_ends_at?->greaterThan($now)
        ) {
            return null;
        }

        $dueAt = $account->next_invoice_at;

        if ($dueAt === null || $dueAt->greaterThan($now)) {
            return null;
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
            ->where('next_invoice_at', '<=', $now)
            ->with('module')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $baseStatus = $account->base_subscription_status;
        $baseSnapshot = is_array($account->base_price_snapshot)
            ? $account->base_price_snapshot
            : null;
        $baseAmountMinor = (int) data_get($baseSnapshot, 'base_price.amount_minor', 0);
        $baseDue = $baseSnapshot !== null
            && in_array($baseStatus, [
                WorkspaceBaseSubscriptionStatus::Trialing,
                WorkspaceBaseSubscriptionStatus::Active,
                WorkspaceBaseSubscriptionStatus::PastDue,
            ], true);

        if ($selections->isEmpty() && !$baseDue) {
            $account->forceFill([
                'status' => $account->status === WorkspaceFeatureBillingAccountStatus::Trialing
                    ? WorkspaceFeatureBillingAccountStatus::Active
                    : $account->status,
                'next_invoice_at' => null,
            ])->save();

            return null;
        }

        $billingPeriod = $baseSnapshot !== null
            ? (string) ($account->billing_period ?? data_get($baseSnapshot, 'billing_period', ''))
            : (string) $selections->first()->billing_period;

        $periods = collect($selections->pluck('billing_period')->all())
            ->push($billingPeriod)
            ->filter()
            ->unique()
            ->values();

        $currencies = collect($selections
            ->map(static fn (WorkspaceFeatureSelection $selection): string => strtoupper($selection->currency))
            ->all())
            ->push(strtoupper((string) $account->currency))
            ->filter()
            ->unique()
            ->values();

        if ($periods->count() !== 1 || $currencies->count() !== 1) {
            throw new LogicException('A consolidated workspace invoice must contain one billing period and one currency.');
        }

        $period = PlanBillingPeriod::tryFrom((string) $periods->first());

        if (
            $period === null
            || strtoupper((string) $account->currency) !== $currencies->first()
        ) {
            throw new LogicException('Workspace feature billing selections do not match the billing account configuration.');
        }

        $selectedModuleSnapshots = [];

        foreach ($selections as $selection) {
            if (
                (int) $selection->amount_minor < 1
                || strtoupper($selection->currency) !== strtoupper((string) $account->currency)
                || !is_array($selection->price_snapshot)
                || blank(data_get($selection->price_snapshot, 'module.key'))
                || (int) data_get($selection->price_snapshot, 'price.amount_minor', -1) !== (int) $selection->amount_minor
                || strtoupper((string) data_get($selection->price_snapshot, 'price.currency')) !== strtoupper($selection->currency)
                || (string) data_get($selection->price_snapshot, 'price.billing_period') !== $selection->billing_period
            ) {
                throw new LogicException('A workspace feature selection has an invalid immutable billing snapshot.');
            }

            if (!($selection->module instanceof Module)) {
                throw new LogicException('A selected feature is missing its catalog module record.');
            }

            $selectedModuleSnapshots[] = [
                'key' => (string) data_get($selection->price_snapshot, 'module.key'),
                'name' => (array) data_get($selection->price_snapshot, 'module.name', $selection->module->name),
                'amount_minor' => (int) $selection->amount_minor,
                'currency' => strtoupper($selection->currency),
                'billing_period' => $selection->billing_period,
                'price_source' => data_get($selection->price_snapshot, 'price.source'),
                'price_id' => data_get($selection->price_snapshot, 'price.id'),
            ];
        }

        $periodStart = $dueAt;
        $periodEnd = $periodStart->addMonths($period->months());
        $idempotencyKey = sprintf(
            'workspace-feature-invoice:%d:%s:%s',
            $account->getKey(),
            $periodStart->format('YmdHis'),
            $periodEnd->format('YmdHis'),
        );

        $existingInvoice = WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existingInvoice !== null) {
            return $existingInvoice->load('lines');
        }

        $businessType = $baseSnapshot === null
            ? null
            : BusinessType::query()->whereKey((int) data_get($baseSnapshot, 'business_type.id'))
                ->lockForUpdate()
                ->first();

        if ($baseSnapshot !== null && !$businessType instanceof BusinessType) {
            throw new LogicException('The industry base price snapshot is missing its business type.');
        }

        if ($businessType instanceof BusinessType) {
            // Serialize invoice pricing against industry catalog publication. The
            // catalog publisher locks this same industry row before projecting prices.
            $moduleIds = $selections->pluck('module_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            // Match both industry and global catalog publication lock order.
            // A renewal quote can include catalog-derived defaults as well as
            // selected paid add-ons, so lock every module used by the projection.
            Module::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Re-resolve the entire configuration for the renewal date. This keeps
            // base pricing, industry add-on overrides and group-price rules on the
            // same effective-dated renewal policy instead of silently renewing
            // add-ons at stale first-selection prices.
            $renewalQuote = $this->pricing->quote(
                $businessType,
                $moduleIds,
                strtoupper((string) $account->currency),
                $period,
                $now,
                true,
            );

            $renewalModules = collect($renewalQuote['selected_modules'])->keyBy('id');

            if ($renewalModules->count() !== $selections->count()) {
                throw new LogicException('The current renewal catalog no longer resolves every selected paid feature.');
            }

            foreach ($selections as $selection) {
                $moduleQuote = $renewalModules->get((int) $selection->module_id);

                if (
                    !is_array($moduleQuote)
                    || (string) ($moduleQuote['availability'] ?? '') !== 'optional_paid'
                    || (int) ($moduleQuote['amount_minor'] ?? 0) < 1
                ) {
                    throw new LogicException('A selected paid feature is not eligible for a positive-price renewal.');
                }

                $priceSource = (string) ($moduleQuote['price_source'] ?? '');
                $priceId = (int) ($moduleQuote['price_id'] ?? 0);

                $priceRecord = match ($priceSource) {
                    'industry_override' => BusinessTypeModulePrice::query()
                        ->where('business_type_id', $businessType->getKey())
                        ->where('module_id', $selection->module_id)
                        ->whereKey($priceId)
                        ->firstOrFail(),
                    'global_default' => \App\Domain\Module\Models\ModulePrice::query()
                        ->where('module_id', $selection->module_id)
                        ->whereKey($priceId)
                        ->firstOrFail(),
                    default => throw new LogicException('A renewal quote contains an unsupported module price source.'),
                };

                $previousPrice = [
                    'amount_minor' => (int) $selection->amount_minor,
                    'currency' => strtoupper((string) $selection->currency),
                    'source' => (string) data_get($selection->price_snapshot, 'price.source'),
                    'id' => (int) data_get($selection->price_snapshot, 'price.id'),
                ];
                $nextPrice = [
                    'amount_minor' => (int) $moduleQuote['amount_minor'],
                    'currency' => strtoupper((string) $moduleQuote['currency']),
                    'source' => $priceSource,
                    'id' => $priceId,
                ];

                $snapshot = $selection->price_snapshot;
                $snapshot['price'] = [
                    'id' => $priceId,
                    'source' => $priceSource,
                    'amount_minor' => (int) $moduleQuote['amount_minor'],
                    'currency' => strtoupper((string) $moduleQuote['currency']),
                    'billing_period' => (string) $moduleQuote['billing_period'],
                    'starts_at' => $priceRecord->starts_at?->toIso8601String(),
                    'ends_at' => $priceRecord->ends_at?->toIso8601String(),
                ];
                $snapshot['renewal_pricing'] = [
                    'priced_at' => $now->toIso8601String(),
                    'catalog_price_source' => $priceSource,
                    'catalog_price_id' => $priceId,
                ];

                $metadata = $selection->metadata ?? [];

                if ($previousPrice !== $nextPrice) {
                    $history = (array) ($metadata['renewal_price_history'] ?? []);
                    $history[] = [
                        'priced_at' => $now->toIso8601String(),
                        'previous' => $previousPrice,
                        'current' => $nextPrice,
                    ];
                    $metadata['renewal_price_history'] = array_slice($history, -20);
                }

                $selection->forceFill([
                    'amount_minor' => (int) $moduleQuote['amount_minor'],
                    'currency' => strtoupper((string) $moduleQuote['currency']),
                    'module_price_id' => $priceSource === 'global_default' ? $priceId : null,
                    'business_type_module_price_id' => $priceSource === 'industry_override' ? $priceId : null,
                    'price_snapshot' => $snapshot,
                    'metadata' => $metadata,
                ])->save();

                if ($previousPrice !== $nextPrice) {
                    $this->audit->log('workspace.feature_selection_renewal_repriced', $selection, [
                        'tenant_id' => (int) $selection->tenant_id,
                        'selection_id' => (int) $selection->getKey(),
                        'module_id' => (int) $selection->module_id,
                        'previous_price' => $previousPrice,
                        'renewal_price' => $nextPrice,
                        'billing_period' => (string) $selection->billing_period,
                    ]);
                }
            }

            $baseSnapshot = $renewalQuote;
            $baseAmountMinor = (int) $renewalQuote['base_price']['amount_minor'];
            $renewalBasePriceId = (int) $renewalQuote['base_price']['id'];
            $baseComplimentary = $baseAmountMinor === 0
                && (bool) ($renewalQuote['base_price']['is_complimentary'] ?? false);
            $baseDue = !$baseComplimentary;
            $baseStatus = $baseComplimentary
                ? WorkspaceBaseSubscriptionStatus::Complimentary
                : WorkspaceBaseSubscriptionStatus::PastDue;

            $account->forceFill([
                'business_type_price_id' => $renewalBasePriceId,
                'base_subscription_status' => $baseComplimentary
                    ? WorkspaceBaseSubscriptionStatus::Active
                    : WorkspaceBaseSubscriptionStatus::PastDue,
                'billing_period' => $period->value,
                'base_price_snapshot' => $baseSnapshot,
                'base_grace_ends_at' => $baseComplimentary ? null : $account->base_grace_ends_at,
                'metadata' => array_merge($account->metadata ?? [], [
                    'last_renewal_priced_at' => $now->toIso8601String(),
                    'last_renewal_quote_fingerprint' => hash('sha256', json_encode(
                        $this->canonicalizeSnapshot($renewalQuote),
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                    )),
                ]),
            ])->save();

            if ($baseComplimentary) {
                $account->forceFill([
                    'current_period_start' => $periodStart,
                    'current_period_end' => $periodEnd,
                    'next_invoice_at' => $periodEnd,
                    'status' => WorkspaceFeatureBillingAccountStatus::Active,
                ])->save();

                $this->grantComplimentaryRenewalModules(
                    $tenant,
                    $baseSnapshot,
                    $renewalBasePriceId,
                    $period,
                    $periodStart,
                    $periodEnd,
                );

                $this->audit->log('workspace.industry_base_complimentary_renewal', $account, [
                    'tenant_id' => (int) $account->tenant_id,
                    'business_type_id' => (int) $businessType->getKey(),
                    'business_type_price_id' => $renewalBasePriceId,
                    'period_start' => $periodStart->toIso8601String(),
                    'period_end' => $periodEnd->toIso8601String(),
                    'included_module_keys' => $baseSnapshot['included_module_keys'] ?? [],
                ]);

                if ($selections->isEmpty()) {
                    return null;
                }
            }

            $pricingSnapshot = $renewalQuote;
        } else {
            // Legacy feature-only accounts predate the mandatory industry base.
            // Preserve their immutable add-on prices; do not invent a replacement
            // industry price or apply a catalog that was never accepted by them.
            $addonTotalMinor = array_sum(array_column($selectedModuleSnapshots, 'amount_minor'));
            $pricingSnapshot = [
                'schema_version' => 1,
                'pricing_model' => 'legacy_feature_only',
                'currency' => strtoupper((string) $account->currency),
                'billing_period' => $period->value,
                'base_price' => [
                    'amount_minor' => 0,
                    'currency' => strtoupper((string) $account->currency),
                    'billing_period' => $period->value,
                    'source' => 'not_configured',
                ],
                'selected_modules' => $selectedModuleSnapshots,
                'selected_module_keys' => array_values(array_map(
                    static fn (array $item): string => (string) $item['key'],
                    $selectedModuleSnapshots,
                )),
                'addon_total_minor' => $addonTotalMinor,
                'regular_total_minor' => $addonTotalMinor,
                'discount_minor' => 0,
                'adjustment_minor' => 0,
                'final_total_minor' => $addonTotalMinor,
                'savings_minor' => 0,
                'matched_price_rule' => null,
            ];
        }

        $subtotalMinor = (int) $pricingSnapshot['regular_total_minor'];
        $discountMinor = (int) $pricingSnapshot['discount_minor'];
        $adjustmentMinor = (int) $pricingSnapshot['adjustment_minor'];
        $totalMinor = (int) $pricingSnapshot['final_total_minor'];

        if ($totalMinor < 1) {
            throw new LogicException('A zero-value consolidated invoice requires an explicit complimentary fulfillment workflow.');
        }

        $dueAtForPayment = $now->addDays(max(1, (int) config('bookresa.billing.invoice_due_days', 7)));

        $invoice = WorkspaceFeatureInvoice::withoutGlobalScopes()->create([
            'tenant_id' => $account->tenant_id,
            'billing_account_id' => $account->getKey(),
            'reference' => 'WFI-'.Str::upper((string) Str::uuid()),
            'invoice_number' => sprintf(
                'BRF-%d-%s-%s',
                $account->tenant_id,
                $periodStart->format('Ymd'),
                Str::upper(Str::random(6)),
            ),
            'idempotency_key' => $idempotencyKey,
            'status' => WorkspaceFeatureInvoiceStatus::Open,
            'currency' => strtoupper((string) $account->currency),
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'issued_at' => $now,
            'due_at' => $dueAtForPayment,
            'subtotal_minor' => $subtotalMinor,
            'discount_minor' => $discountMinor,
            'adjustment_minor' => $adjustmentMinor,
            'tax_minor' => 0,
            'total_minor' => $totalMinor,
            'pricing_snapshot' => [
                ...$pricingSnapshot,
                'schema_version' => 1,
                'billing_model' => 'consolidated_workspace_invoice',
                'currency' => strtoupper((string) $account->currency),
                'billing_period' => $period->value,
                'subtotal_minor' => $subtotalMinor,
                'discount_minor' => $discountMinor,
                'adjustment_minor' => $adjustmentMinor,
                'tax_minor' => 0,
                'total_minor' => $totalMinor,
                'base_price_snapshot' => $baseSnapshot,
            ],
            'metadata' => [
                'issued_by' => 'workspace_feature_billing',
                'selection_count' => $selections->count(),
                'contains_industry_base' => $baseDue,
                'business_type_price_id' => $baseDue ? (int) $account->business_type_price_id : null,
                'tax_calculation' => 'not_configured',
            ],
        ]);

        if ($baseDue && $baseSnapshot !== null) {
            $baseLineSnapshot = [
                'industry' => $baseSnapshot['business_type'],
                'price' => $baseSnapshot['base_price'],
                'included_modules' => $baseSnapshot['included_modules'] ?? [],
                'billing_model' => 'mandatory_industry_base',
                'captured_at' => $baseSnapshot['quoted_at'] ?? $now->toIso8601String(),
            ];

            WorkspaceFeatureInvoiceLine::withoutGlobalScopes()->create([
                'tenant_id' => $account->tenant_id,
                'invoice_id' => $invoice->getKey(),
                'selection_id' => null,
                'line_type' => WorkspaceFeatureInvoiceLineType::IndustryBase,
                'line_key' => sprintf(
                    'industry-base:%d:%s',
                    (int) $account->business_type_price_id,
                    $periodStart->format('YmdHis'),
                ),
                'business_type_price_id' => $account->business_type_price_id,
                'module_id' => null,
                'module_key' => 'industry-base',
                'module_name' => (array) data_get($baseSnapshot, 'business_type.name', []),
                'description' => 'Mandatory industry base subscription',
                'quantity' => 1,
                'unit_amount_minor' => $baseAmountMinor,
                'amount_minor' => $baseAmountMinor,
                'currency' => strtoupper($account->currency),
                'billing_period' => $period->value,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'price_snapshot' => $baseLineSnapshot,
            ]);
        }

        foreach ($selections as $selection) {
            $moduleSnapshot = (array) data_get($selection->price_snapshot, 'module', []);
            $module = $selection->module;

            WorkspaceFeatureInvoiceLine::withoutGlobalScopes()->create([
                'tenant_id' => $account->tenant_id,
                'invoice_id' => $invoice->getKey(),
                'selection_id' => $selection->getKey(),
                'line_type' => WorkspaceFeatureInvoiceLineType::ModuleAddon,
                'line_key' => 'module-addon:'.(int) $selection->getKey(),
                'business_type_price_id' => null,
                'business_type_module_price_id' => $selection->business_type_module_price_id,
                'module_id' => $module->getKey(),
                'module_key' => (string) data_get($moduleSnapshot, 'key'),
                'module_name' => (array) data_get($moduleSnapshot, 'name', $module->name),
                'description' => 'Workspace feature subscription',
                'quantity' => 1,
                'unit_amount_minor' => (int) $selection->amount_minor,
                'amount_minor' => (int) $selection->amount_minor,
                'currency' => strtoupper($selection->currency),
                'billing_period' => $period->value,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'price_snapshot' => $selection->price_snapshot,
            ]);
        }

        if ($baseDue && $baseSnapshot !== null && $businessType instanceof BusinessType) {
            $account->forceFill([
                'base_subscription_status' => WorkspaceBaseSubscriptionStatus::PastDue,
                'base_grace_ends_at' => $dueAtForPayment,
            ])->save();

            foreach ($baseSnapshot['included_modules'] ?? [] as $includedModule) {
                $moduleId = (int) ($includedModule['id'] ?? 0);
                $module = $moduleId > 0 ? Module::query()->find($moduleId) : null;

                if (!$module instanceof Module || !$module->is_active) {
                    throw new LogicException('The industry base invoice includes an inactive module.');
                }

                $this->entitlements->grantBaseSubscriptionAccess(
                    tenant: $tenant,
                    module: $module,
                    reference: sprintf(
                        'industry-base-invoice:%d:module:%d',
                        $invoice->getKey(),
                        $module->getKey(),
                    ),
                    currency: (string) $invoice->currency,
                    billingPeriod: $period->value,
                    priceSnapshot: $baseSnapshot,
                    startsAt: $periodStart,
                    endsAt: $dueAtForPayment,
                    invoiceId: (int) $invoice->getKey(),
                    paymentId: 0,
                    provider: 'pending_invoice',
                    providerReference: null,
                );
            }
        }

        $account->forceFill([
            'status' => $account->status === WorkspaceFeatureBillingAccountStatus::Trialing
                ? WorkspaceFeatureBillingAccountStatus::Active
                : $account->status,
            'current_period_start' => $periodStart,
            'current_period_end' => $periodEnd,
            'last_invoice_at' => $now,
        ])->save();

        $this->audit->log(
            'workspace.feature_invoice_issued',
            $invoice,
            [
                'tenant_id' => (int) $account->tenant_id,
                'billing_account_id' => (int) $account->getKey(),
                'invoice_id' => (int) $invoice->getKey(),
                'invoice_reference' => $invoice->reference,
                'selection_ids' => $selections->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                'contains_industry_base' => $baseDue,
                'regular_total_minor' => $subtotalMinor,
                'discount_minor' => $discountMinor,
                'adjustment_minor' => $adjustmentMinor,
                'total_minor' => $totalMinor,
                'currency' => $invoice->currency,
                'period_start' => $periodStart->toIso8601String(),
                'period_end' => $periodEnd->toIso8601String(),
            ],
        );

        return $invoice->load('lines');
    }

    /**
     * @param  array<string, mixed>  $priceSnapshot
     */
    private function grantComplimentaryRenewalModules(
        Tenant $tenant,
        array $priceSnapshot,
        int $priceId,
        PlanBillingPeriod $period,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): void {
        foreach ($priceSnapshot['included_modules'] ?? [] as $includedModule) {
            $moduleId = (int) ($includedModule['id'] ?? 0);
            $module = $moduleId > 0 ? Module::query()->find($moduleId) : null;

            if (!$module instanceof Module || !$module->is_active) {
                throw new LogicException('The complimentary renewal includes a module that is no longer active.');
            }

            $this->entitlements->grantBaseSubscriptionAccess(
                tenant: $tenant,
                module: $module,
                reference: sprintf(
                    'industry-base-complimentary:%d:%d:%s:%d',
                    $tenant->getKey(),
                    $priceId,
                    $periodStart->format('YmdHis'),
                    $module->getKey(),
                ),
                currency: (string) data_get($priceSnapshot, 'currency'),
                billingPeriod: $period->value,
                priceSnapshot: $priceSnapshot,
                startsAt: $periodStart,
                endsAt: $periodEnd,
                invoiceId: 0,
                paymentId: 0,
                provider: 'complimentary_renewal',
                providerReference: null,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function canonicalizeSnapshot(array $snapshot): array
    {
        foreach ($snapshot as $key => $value) {
            if (is_array($value)) {
                $snapshot[$key] = $this->canonicalizeSnapshot($value);
            }
        }

        if (!array_is_list($snapshot)) {
            ksort($snapshot);
        }

        return $snapshot;
    }

}
