<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\WorkspaceBaseSubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceLineType;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

final class MarkOverdueWorkspaceFeatureInvoices
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly AuditLogger $audit,
    ) {
    }

    public function handle(?CarbonInterface $at = null, ?int &$failedCount = null): int
    {
        $now = CarbonImmutable::instance($at ?? now())->utc();
        $marked = 0;
        $failedCount ??= 0;

        WorkspaceFeatureInvoice::withoutGlobalScopes()
            ->where('status', WorkspaceFeatureInvoiceStatus::Open->value)
            ->whereNotNull('due_at')
            ->where('due_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($invoices) use ($now, &$marked, &$failedCount): void {
                foreach ($invoices as $invoiceSnapshot) {
                    $tenant = Tenant::withTrashed()->find((int) $invoiceSnapshot->tenant_id);

                    if (! $tenant instanceof Tenant || $tenant->trashed()) {
                        continue;
                    }

                    try {
                        $marked += $this->currentTenant->run(
                            $tenant,
                            fn (): int => $this->markInvoice(
                                (int) $invoiceSnapshot->getKey(),
                                (int) $tenant->getKey(),
                                $now,
                            ),
                        );
                    } catch (Throwable $exception) {
                        $failedCount++;
                        report($exception);
                    }
                }
            });

        return $marked;
    }

    private function markInvoice(
        int $invoiceId,
        int $tenantId,
        CarbonImmutable $now,
    ): int {
        return DB::transaction(function () use ($invoiceId, $tenantId, $now): int {
            Tenant::query()
                ->whereKey($tenantId)
                ->lockForUpdate()
                ->firstOrFail();

            $invoice = WorkspaceFeatureInvoice::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey($invoiceId)
                ->lockForUpdate()
                ->first();

            if (
                ! $invoice instanceof WorkspaceFeatureInvoice
                || $invoice->status !== WorkspaceFeatureInvoiceStatus::Open
                || $invoice->due_at === null
                || $invoice->due_at->greaterThan($now)
            ) {
                return 0;
            }

            $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey($invoice->billing_account_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $account->status === WorkspaceFeatureBillingAccountStatus::PastDue
                && filled(data_get($invoice->metadata, 'past_due_marked_at'))
            ) {
                return 0;
            }

            if (in_array($account->status, [
                WorkspaceFeatureBillingAccountStatus::Suspended,
                WorkspaceFeatureBillingAccountStatus::Closed,
            ], true)) {
                return 0;
            }

            $selections = WorkspaceFeatureSelection::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $invoice->lines()->pluck('selection_id'))
                ->whereNotIn('status', [
                    WorkspaceFeatureSelectionStatus::Cancelled->value,
                    WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd->value,
                ])
                ->lockForUpdate()
                ->get();

            foreach ($selections as $selection) {
                $selection->forceFill([
                    'status' => WorkspaceFeatureSelectionStatus::PastDue,
                    'metadata' => array_merge($selection->metadata ?? [], [
                        'past_due_invoice_id' => (int) $invoice->getKey(),
                        'past_due_marked_at' => $now->toIso8601String(),
                    ]),
                ])->save();
            }

            $accountChanges = [
                'status' => WorkspaceFeatureBillingAccountStatus::PastDue,
            ];

            $containsBaseLine = $invoice->lines()
                ->where('line_type', WorkspaceFeatureInvoiceLineType::IndustryBase->value)
                ->exists();

            if ($containsBaseLine) {
                $accountChanges['base_subscription_status'] = WorkspaceBaseSubscriptionStatus::Suspended;
                $accountChanges['base_grace_ends_at'] = $invoice->due_at;
            }

            $account->forceFill($accountChanges)->save();

            $invoice->forceFill([
                'metadata' => array_merge($invoice->metadata ?? [], [
                    'past_due_marked_at' => $now->toIso8601String(),
                    'past_due_selection_count' => $selections->count(),
                    'past_due_contains_industry_base' => $containsBaseLine,
                ]),
            ])->save();

            $this->audit->log(
                'workspace.feature_invoice_past_due',
                $invoice,
                [
                    'tenant_id' => $tenantId,
                    'invoice_id' => (int) $invoice->getKey(),
                    'billing_account_id' => (int) $account->getKey(),
                    'selection_ids' => $selections->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                    'total_minor' => (int) $invoice->total_minor,
                    'currency' => $invoice->currency,
                    'due_at' => $invoice->due_at->toIso8601String(),
                ],
            );

            return 1;
        }, 3);
    }
}
