<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class FinalizeWorkspaceFeatureSelectionCancellations
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly AuditLogger $audit,
    ) {
    }

    public function handle(?CarbonInterface $at = null): int
    {
        $now = CarbonImmutable::instance($at ?? now())->utc();
        $finalized = 0;

        WorkspaceFeatureSelection::withoutGlobalScopes()
            ->where('status', WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd->value)
            ->where('cancel_at_period_end', true)
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($selections) use ($now, &$finalized): void {
                foreach ($selections as $snapshot) {
                    $tenant = Tenant::withTrashed()->find((int) $snapshot->tenant_id);

                    if (! $tenant instanceof Tenant || $tenant->trashed()) {
                        continue;
                    }

                    $finalized += $this->currentTenant->run(
                        $tenant,
                        fn (): int => $this->finalizeSelection(
                            (int) $snapshot->getKey(),
                            (int) $tenant->getKey(),
                            $now,
                        ),
                    );
                }
            });

        return $finalized;
    }

    private function finalizeSelection(
        int $selectionId,
        int $tenantId,
        CarbonImmutable $now,
    ): int {
        return DB::transaction(function () use ($selectionId, $tenantId, $now): int {
            Tenant::query()
                ->whereKey($tenantId)
                ->lockForUpdate()
                ->firstOrFail();

            $selection = WorkspaceFeatureSelection::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey($selectionId)
                ->lockForUpdate()
                ->first();

            if (
                ! $selection instanceof WorkspaceFeatureSelection
                || $selection->status !== WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd
                || ! $selection->cancel_at_period_end
                || $selection->current_period_end === null
                || $selection->current_period_end->greaterThan($now)
            ) {
                return 0;
            }

            $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey($selection->billing_account_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->expireSelectionEntitlements($tenantId, $selection, $now);

            $selection->forceFill([
                'status' => WorkspaceFeatureSelectionStatus::Cancelled,
                'cancel_at_period_end' => false,
                'cancelled_at' => $now,
                'metadata' => array_merge($selection->metadata ?? [], [
                    'cancellation_finalized_at' => $now->toIso8601String(),
                    'cancellation_effective_at' => $selection->current_period_end->toIso8601String(),
                ]),
            ])->save();

            $nextInvoiceAt = WorkspaceFeatureSelection::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('billing_account_id', $account->getKey())
                ->whereIn('status', [
                    WorkspaceFeatureSelectionStatus::PendingInvoice->value,
                    WorkspaceFeatureSelectionStatus::Active->value,
                    WorkspaceFeatureSelectionStatus::PastDue->value,
                ])
                ->where('cancel_at_period_end', false)
                ->whereNotNull('next_invoice_at')
                ->min('next_invoice_at');

            if (! in_array($account->status, [
                WorkspaceFeatureBillingAccountStatus::Suspended,
                WorkspaceFeatureBillingAccountStatus::Closed,
                WorkspaceFeatureBillingAccountStatus::PastDue,
            ], true)) {
                $account->forceFill(['next_invoice_at' => $nextInvoiceAt])->save();
            }

            $this->audit->log(
                'workspace.feature_cancellation_finalized',
                $selection,
                [
                    'tenant_id' => $tenantId,
                    'billing_account_id' => (int) $account->getKey(),
                    'module_id' => (int) $selection->module_id,
                    'selection_id' => (int) $selection->getKey(),
                    'cancelled_at' => $now->toIso8601String(),
                    'effective_at' => $selection->current_period_end->toIso8601String(),
                ],
            );

            return 1;
        }, 3);
    }

    private function expireSelectionEntitlements(
        int $tenantId,
        WorkspaceFeatureSelection $selection,
        CarbonImmutable $now,
    ): void {
        TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('module_id', $selection->module_id)
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $now)
            ->where(function ($query) use ($selection): void {
                $query->where(function ($trialQuery) use ($selection): void {
                    $trialQuery->where('source', ModuleEntitlementSource::TrialAddon->value)
                        ->where('reference', 'feature-trial:'.$selection->reference);
                })->orWhere(function ($paidQuery) use ($selection): void {
                    $paidQuery->where('source', ModuleEntitlementSource::PaidAddon->value)
                        ->where('reference', 'like', 'workspace-feature-invoice:%:selection:'.$selection->getKey());
                });
            })
            ->lockForUpdate()
            ->get()
            ->each(function (TenantModuleEntitlement $entitlement) use ($now): void {
                $entitlement->forceFill([
                    'status' => ModuleEntitlementStatus::Expired,
                    'metadata' => array_merge($entitlement->metadata ?? [], [
                        'expired_by_feature_cancellation_at' => $now->toIso8601String(),
                    ]),
                ])->save();
            });
    }
}
