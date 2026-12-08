<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceLineType;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureInvoiceLine;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Module\Models\Module;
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
    ) {
    }

    public function handle(
        WorkspaceFeatureBillingAccount $billingAccount,
        ?CarbonInterface $at = null,
    ): ?WorkspaceFeatureInvoice {
        $tenant = Tenant::withTrashed()->find((int) $billingAccount->tenant_id);

        if (! $tenant instanceof Tenant || $tenant->trashed()) {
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

        Tenant::query()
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

        if ($selections->isEmpty()) {
            $account->forceFill([
                'status' => $account->status === WorkspaceFeatureBillingAccountStatus::Trialing
                    ? WorkspaceFeatureBillingAccountStatus::Active
                    : $account->status,
                'next_invoice_at' => null,
            ])->save();

            return null;
        }

        $billingPeriods = $selections
            ->pluck('billing_period')
            ->unique()
            ->values();

        $currencies = $selections
            ->map(static fn (WorkspaceFeatureSelection $selection): string => strtoupper($selection->currency))
            ->unique()
            ->values();

        if ($billingPeriods->count() !== 1 || $currencies->count() !== 1) {
            throw new LogicException('A consolidated workspace invoice must contain one billing period and one currency.');
        }

        $period = PlanBillingPeriod::tryFrom((string) $billingPeriods->first());

        if ($period === null || strtoupper((string) $account->currency) !== $currencies->first()) {
            throw new LogicException('Workspace feature billing selections do not match the billing account configuration.');
        }

        foreach ($selections as $selection) {
            if (
                (int) $selection->amount_minor < 1
                || strtoupper($selection->currency) !== strtoupper((string) $account->currency)
                || ! is_array($selection->price_snapshot)
                || blank(data_get($selection->price_snapshot, 'module.key'))
                || (int) data_get($selection->price_snapshot, 'price.amount_minor', -1) !== (int) $selection->amount_minor
                || strtoupper((string) data_get($selection->price_snapshot, 'price.currency')) !== strtoupper($selection->currency)
                || (string) data_get($selection->price_snapshot, 'price.billing_period') !== $selection->billing_period
            ) {
                throw new LogicException('A workspace feature selection has an invalid immutable billing snapshot.');
            }

            if (! ($selection->module instanceof Module)) {
                throw new LogicException('A selected feature is missing its catalog module record.');
            }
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

        $subtotalMinor = (int) $selections->sum(
            static fn (WorkspaceFeatureSelection $selection): int => (int) $selection->amount_minor,
        );

        if ($subtotalMinor < 1) {
            throw new LogicException('A consolidated workspace invoice must have a positive total.');
        }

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
            'due_at' => $now->addDays(max(1, (int) config('bookresa.billing.invoice_due_days', 7))),
            'subtotal_minor' => $subtotalMinor,
            'discount_minor' => 0,
            'tax_minor' => 0,
            'total_minor' => $subtotalMinor,
            'pricing_snapshot' => [
                'schema_version' => 1,
                'billing_model' => 'consolidated_workspace_invoice',
                'currency' => strtoupper((string) $account->currency),
                'billing_period' => $period->value,
                'subtotal_minor' => $subtotalMinor,
                'discount_minor' => 0,
                'tax_minor' => 0,
                'total_minor' => $subtotalMinor,
            ],
            'metadata' => [
                'issued_by' => 'workspace_feature_billing',
                'selection_count' => $selections->count(),
                'tax_calculation' => 'not_configured',
            ],
        ]);

        foreach ($selections as $selection) {
            $moduleSnapshot = (array) data_get($selection->price_snapshot, 'module', []);
            $module = $selection->module;

            WorkspaceFeatureInvoiceLine::withoutGlobalScopes()->create([
                'tenant_id' => $account->tenant_id,
                'invoice_id' => $invoice->getKey(),
                'selection_id' => $selection->getKey(),
                'line_type' => WorkspaceFeatureInvoiceLineType::ModuleAddon,
                'line_key' => 'module-addon:'.(int) $selection->getKey(),
                'business_type_price_id' => $selection->business_type_module_price_id,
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

        if ($account->status === WorkspaceFeatureBillingAccountStatus::Trialing) {
            $account->forceFill([
                'status' => WorkspaceFeatureBillingAccountStatus::Active,
            ])->save();
        }

        $this->audit->log(
            'workspace.feature_invoice_issued',
            $invoice,
            [
                'tenant_id' => (int) $account->tenant_id,
                'billing_account_id' => (int) $account->getKey(),
                'invoice_id' => (int) $invoice->getKey(),
                'invoice_reference' => $invoice->reference,
                'selection_ids' => $selections->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                'total_minor' => $subtotalMinor,
                'currency' => $invoice->currency,
                'period_start' => $periodStart->toIso8601String(),
                'period_end' => $periodEnd->toIso8601String(),
            ],
        );

        return $invoice->load('lines');
    }
}
