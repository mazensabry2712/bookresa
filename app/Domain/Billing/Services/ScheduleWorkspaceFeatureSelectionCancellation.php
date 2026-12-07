<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoiceLine;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Module\Models\Module;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class ScheduleWorkspaceFeatureSelectionCancellation
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly AuditLogger $audit,
    ) {
    }

    public function handle(
        Tenant $tenant,
        Module $module,
        User $actor,
    ): WorkspaceFeatureSelection {
        if ($this->currentTenant->idOrFail() !== (int) $tenant->getKey()) {
            throw new LogicException('Feature cancellation must run inside its owning workspace.');
        }

        return $this->currentTenant->run(
            $tenant,
            function () use ($tenant, $module, $actor): WorkspaceFeatureSelection {
                return DB::transaction(function () use ($tenant, $module, $actor): WorkspaceFeatureSelection {
                    Tenant::query()
                        ->whereKey($tenant->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $selection = WorkspaceFeatureSelection::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('module_id', $module->getKey())
                        ->whereIn('status', [
                            WorkspaceFeatureSelectionStatus::PendingInvoice->value,
                            WorkspaceFeatureSelectionStatus::Active->value,
                            WorkspaceFeatureSelectionStatus::PastDue->value,
                            WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd->value,
                        ])
                        ->latest('id')
                        ->lockForUpdate()
                        ->first();

                    if (! $selection instanceof WorkspaceFeatureSelection) {
                        throw ValidationException::withMessages([
                            'feature_cancellation' => 'No active feature selection was found for this workspace.',
                        ]);
                    }

                    if ($selection->status === WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd) {
                        return $selection;
                    }

                    $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->whereKey($selection->billing_account_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $hasOpenInvoiceLine = WorkspaceFeatureInvoiceLine::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('selection_id', $selection->getKey())
                        ->whereExists(function ($query): void {
                            $query->selectRaw('1')
                                ->from('workspace_feature_invoices')
                                ->whereColumn('workspace_feature_invoices.id', 'workspace_feature_invoice_lines.invoice_id')
                                ->where('workspace_feature_invoices.status', WorkspaceFeatureInvoiceStatus::Open->value);
                        })
                        ->exists();

                    if ($hasOpenInvoiceLine) {
                        throw ValidationException::withMessages([
                            'feature_cancellation' => 'This feature is already included in an open invoice. Settle or resolve that invoice before cancelling the selection.',
                        ]);
                    }

                    $now = CarbonImmutable::now('UTC');
                    $hasCurrentAccessPeriod = $selection->current_period_end !== null
                        && $selection->current_period_end->greaterThan($now);

                    if (
                        in_array($selection->status, [
                            WorkspaceFeatureSelectionStatus::Active,
                            WorkspaceFeatureSelectionStatus::PastDue,
                        ], true)
                        && $hasCurrentAccessPeriod
                    ) {
                        $selection->forceFill([
                            'status' => WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd,
                            'cancel_at_period_end' => true,
                            'cancellation_requested_at' => $now,
                            'metadata' => array_merge($selection->metadata ?? [], [
                                'cancellation_effective_at' => $selection->current_period_end->toIso8601String(),
                                'cancellation_requested_by' => (int) $actor->getKey(),
                            ]),
                        ])->save();

                        $event = 'workspace.feature_cancellation_scheduled';
                    } else {
                        $this->revokeTrialEntitlement($tenant, $module, $selection, $now);

                        $selection->forceFill([
                            'status' => WorkspaceFeatureSelectionStatus::Cancelled,
                            'cancel_at_period_end' => false,
                            'cancellation_requested_at' => $now,
                            'cancelled_at' => $now,
                            'metadata' => array_merge($selection->metadata ?? [], [
                                'cancellation_effective_at' => $now->toIso8601String(),
                                'cancellation_requested_by' => (int) $actor->getKey(),
                            ]),
                        ])->save();

                        $event = 'workspace.feature_cancelled';
                    }

                    $nextInvoiceAt = WorkspaceFeatureSelection::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('billing_account_id', $account->getKey())
                        ->whereIn('status', [
                            WorkspaceFeatureSelectionStatus::PendingInvoice->value,
                            WorkspaceFeatureSelectionStatus::Active->value,
                            WorkspaceFeatureSelectionStatus::PastDue->value,
                        ])
                        ->where('cancel_at_period_end', false)
                        ->whereNotNull('next_invoice_at')
                        ->min('next_invoice_at');

                    if (
                        ! in_array($account->status, [
                            WorkspaceFeatureBillingAccountStatus::Suspended,
                            WorkspaceFeatureBillingAccountStatus::Closed,
                            WorkspaceFeatureBillingAccountStatus::PastDue,
                        ], true)
                        && $nextInvoiceAt !== null
                    ) {
                        $account->forceFill(['next_invoice_at' => $nextInvoiceAt])->save();
                    } elseif ($nextInvoiceAt === null && $account->status !== WorkspaceFeatureBillingAccountStatus::Trialing) {
                        $account->forceFill(['next_invoice_at' => null])->save();
                    }

                    $this->audit->log(
                        $event,
                        $selection,
                        [
                            'tenant_id' => (int) $tenant->getKey(),
                            'billing_account_id' => (int) $account->getKey(),
                            'module_id' => (int) $module->getKey(),
                            'module_key' => $module->key,
                            'selection_id' => (int) $selection->getKey(),
                            'requested_by_user_id' => (int) $actor->getKey(),
                            'effective_at' => $selection->cancelled_at?->toIso8601String()
                                ?? $selection->current_period_end?->toIso8601String(),
                        ],
                        $actor,
                    );

                    return $selection;
                }, 3);
            },
        );
    }

    private function revokeTrialEntitlement(
        Tenant $tenant,
        Module $module,
        WorkspaceFeatureSelection $selection,
        CarbonImmutable $now,
    ): void {
        TenantModuleEntitlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('module_id', $module->getKey())
            ->where('source', ModuleEntitlementSource::TrialAddon->value)
            ->where('reference', 'feature-trial:'.$selection->reference)
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->lockForUpdate()
            ->get()
            ->each(function (TenantModuleEntitlement $entitlement) use ($now): void {
                $entitlement->forceFill([
                    'status' => ModuleEntitlementStatus::Revoked,
                    'revoked_at' => $now,
                    'reason' => 'Workspace feature selection was cancelled before its first invoice.',
                    'metadata' => array_merge($entitlement->metadata ?? [], [
                        'revoked_at' => $now->toIso8601String(),
                        'revocation_reason' => 'Workspace feature selection was cancelled before its first invoice.',
                    ]),
                ])->save();
            });
    }
}
