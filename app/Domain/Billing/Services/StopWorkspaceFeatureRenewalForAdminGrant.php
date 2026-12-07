<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoiceLine;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class StopWorkspaceFeatureRenewalForAdminGrant
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly AuditLogger $audit,
    ) {
    }

    public function handle(
        Tenant $tenant,
        Module $module,
        TenantModuleEntitlement $adminGrant,
        User $actor,
    ): ?WorkspaceFeatureSelection {
        $now = CarbonImmutable::now('UTC');

        if ($adminGrant->starts_at !== null && $adminGrant->starts_at->greaterThan($now)) {
            return null;
        }

        return $this->currentTenant->run(
            $tenant,
            function () use ($tenant, $module, $adminGrant, $actor, $now): ?WorkspaceFeatureSelection {
                return DB::transaction(function () use ($tenant, $module, $adminGrant, $actor, $now): ?WorkspaceFeatureSelection {
                    Tenant::query()
                        ->whereKey($tenant->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->lockForUpdate()
                        ->first();

                    if (!$account instanceof WorkspaceFeatureBillingAccount) {
                        return null;
                    }

                    $selection = WorkspaceFeatureSelection::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('billing_account_id', $account->getKey())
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

                    if (!$selection instanceof WorkspaceFeatureSelection) {
                        return null;
                    }

                    if ($selection->status === WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd) {
                        return $selection;
                    }

                    $openInvoiceLine = WorkspaceFeatureInvoiceLine::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('selection_id', $selection->getKey())
                        ->whereHas('invoice', fn ($query) => $query->where(
                            'status',
                            WorkspaceFeatureInvoiceStatus::Open->value,
                        ))
                        ->with('invoice')
                        ->first();

                    $openInvoicePeriodEnd = data_get($openInvoiceLine, 'period_end');
                    $periodEnd = $openInvoicePeriodEnd instanceof CarbonImmutable
                        ? $openInvoicePeriodEnd
                        : $selection->current_period_end;

                    if ($periodEnd === null) {
                        $entitlementEnd = TenantModuleEntitlement::withoutGlobalScopes()
                            ->where('tenant_id', $tenant->getKey())
                            ->where('module_id', $module->getKey())
                            ->whereIn('source', [
                                ModuleEntitlementSource::PaidAddon->value,
                                ModuleEntitlementSource::TrialAddon->value,
                            ])
                            ->where('status', ModuleEntitlementStatus::Active->value)
                            ->whereNull('revoked_at')
                            ->where('ends_at', '>', $now)
                            ->max('ends_at');

                        $periodEnd = $entitlementEnd !== null
                            ? CarbonImmutable::parse($entitlementEnd)->utc()
                            : null;
                    }

                    $preserveCurrentPeriod = $openInvoiceLine !== null
                        || ($periodEnd !== null && $periodEnd->greaterThan($now));

                    $metadata = array_merge($selection->metadata ?? [], [
                        'renewal_stopped_by_admin_grant_id' => (int) $adminGrant->getKey(),
                        'renewal_stopped_by_admin_user_id' => (int) $actor->getKey(),
                        'renewal_stopped_at' => $now->toIso8601String(),
                        'renewal_stop_reason' => $adminGrant->reason,
                        'open_invoice_preserved' => $openInvoiceLine !== null,
                    ]);

                    if ($preserveCurrentPeriod) {
                        $selection->forceFill([
                            'status' => WorkspaceFeatureSelectionStatus::CancelAtPeriodEnd,
                            'cancel_at_period_end' => true,
                            'current_period_end' => $periodEnd,
                            'next_invoice_at' => $periodEnd,
                            'cancellation_requested_at' => $now,
                            'metadata' => array_merge($metadata, [
                                'cancellation_effective_at' => $periodEnd?->toIso8601String(),
                            ]),
                        ])->save();
                    } else {
                        $this->revokeTemporaryTrialAccess($tenant, $module, $selection, $now);

                        $selection->forceFill([
                            'status' => WorkspaceFeatureSelectionStatus::Cancelled,
                            'cancel_at_period_end' => false,
                            'cancellation_requested_at' => $now,
                            'cancelled_at' => $now,
                            'metadata' => array_merge($metadata, [
                                'cancellation_effective_at' => $now->toIso8601String(),
                            ]),
                        ])->save();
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

                    $account->forceFill([
                        'next_invoice_at' => $nextInvoiceAt,
                    ])->save();

                    $this->audit->log(
                        'workspace.feature_renewal_stopped_by_admin_grant',
                        $selection,
                        [
                            'tenant_id' => (int) $tenant->getKey(),
                            'billing_account_id' => (int) $account->getKey(),
                            'module_id' => (int) $module->getKey(),
                            'module_key' => $module->key,
                            'selection_id' => (int) $selection->getKey(),
                            'admin_grant_id' => (int) $adminGrant->getKey(),
                            'actor_user_id' => (int) $actor->getKey(),
                            'open_invoice_id' => $openInvoiceLine?->invoice?->getKey(),
                            'open_invoice_preserved' => $openInvoiceLine !== null,
                            'cancellation_status' => $selection->status->value,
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

    private function revokeTemporaryTrialAccess(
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
            ->each(function (TenantModuleEntitlement $entitlement) use ($now, $selection): void {
                $entitlement->forceFill([
                    'status' => ModuleEntitlementStatus::Revoked,
                    'revoked_at' => $now,
                    'reason' => 'A free administrative grant superseded this paid feature selection.',
                    'metadata' => array_merge($entitlement->metadata ?? [], [
                        'revoked_by_admin_grant_id' => (int) data_get($selection->metadata, 'renewal_stopped_by_admin_grant_id', 0),
                        'revoked_at' => $now->toIso8601String(),
                    ]),
                ])->save();
            });
    }
}
