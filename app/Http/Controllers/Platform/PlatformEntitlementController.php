<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureInvoiceLine;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Payment\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PlatformEntitlementController
{
    private const STATES = [
        'active',
        'scheduled',
        'suspended',
        'expired',
        'revoked',
    ];

    public function index(Request $request): View
    {
        $now = now();
        $source = trim((string) $request->query('source', ''));
        $validSources = array_map(
            static fn (ModuleEntitlementSource $sourceCase): string => $sourceCase->value,
            ModuleEntitlementSource::cases(),
        );

        if (!in_array($source, $validSources, true)) {
            $source = '';
        }

        $status = trim((string) $request->query('status', ''));

        if (!in_array($status, self::STATES, true)) {
            $status = '';
        }

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $moduleId = trim((string) $request->query('module', ''));

        if ($moduleId !== '' && (!ctype_digit($moduleId) || !Module::query()->whereKey((int) $moduleId)->exists())) {
            $moduleId = '';
        }

        $baseQuery = TenantModuleEntitlement::withoutGlobalScopes();

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'active' => $this->applyState((clone $baseQuery), 'active', $now)->count(),
            'scheduled' => $this->applyState((clone $baseQuery), 'scheduled', $now)->count(),
            'suspended' => $this->applyState((clone $baseQuery), 'suspended', $now)->count(),
            'expired' => $this->applyState((clone $baseQuery), 'expired', $now)->count(),
            'revoked' => $this->applyState((clone $baseQuery), 'revoked', $now)->count(),
        ];

        $entitlementQuery = $baseQuery->with([
            'tenant' => fn ($query) => $query->withTrashed(),
            'tenant.profile' => fn ($query) => $query->withoutGlobalScopes(),
            'module',
            'createdBy',
            'revokedBy',
        ]);

        $entitlementQuery
            ->when($source !== '', fn (Builder $query) => $query->where('source', $source))
            ->when($moduleId !== '', fn (Builder $query) => $query->where('module_id', (int) $moduleId));

        if ($status !== '') {
            $this->applyState($entitlementQuery, $status, $now);
        }

        if ($search !== '') {
            $entitlementQuery->where(function (Builder $matches) use ($search): void {
                $like = '%'.$search.'%';

                $matches
                    ->where('reference', 'like', $like)
                    ->orWhere('reason', 'like', $like)
                    ->orWhereHas('module', function (Builder $moduleQuery) use ($like): void {
                        $moduleQuery->where('key', 'like', $like)
                            ->orWhere('name->en', 'like', $like)
                            ->orWhere('name->ar', 'like', $like);
                    })
                    ->orWhereHas('tenant', function (Builder $tenantQuery) use ($like): void {
                        $tenantQuery->withTrashed()
                            ->where(function (Builder $workspaceMatches) use ($like): void {
                                $workspaceMatches
                                    ->where('slug', 'like', $like)
                                    ->orWhereHas('profile', function (Builder $profileQuery) use ($like): void {
                                        $profileQuery->withoutGlobalScopes()
                                            ->where(function (Builder $profileMatches) use ($like): void {
                                                $profileMatches
                                                    ->where('name->en', 'like', $like)
                                                    ->orWhere('name->ar', 'like', $like)
                                                    ->orWhere('email', 'like', $like)
                                                    ->orWhere('phone', 'like', $like);
                                            });
                                    });
                            });
                    })
                    ->orWhereHas('createdBy', function (Builder $userQuery) use ($like): void {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    })
                    ->orWhereHas('revokedBy', function (Builder $userQuery) use ($like): void {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $entitlements = $entitlementQuery
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $canViewFinance = $request->user()?->platformAdmin?->hasPlatformPermission('finance.view') ?? false;
        $financialRecords = collect();

        if ($canViewFinance && $entitlements->isNotEmpty()) {
            $pageRecords = $entitlements->getCollection();
            $tenantIds = $pageRecords->pluck('tenant_id')->map(static fn ($id): int => (int) $id)->unique()->values();

            $invoiceIds = $pageRecords
                ->map(static fn (TenantModuleEntitlement $record): int => (int) data_get($record->metadata, 'workspace_feature_invoice_id', 0))
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values();

            $purchaseIds = $pageRecords
                ->map(static fn (TenantModuleEntitlement $record): int => (int) data_get($record->metadata, 'module_purchase_id', 0))
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values();

            $trialSelectionReferences = $pageRecords
                ->filter(static fn (TenantModuleEntitlement $record): bool => (
                    $record->source === ModuleEntitlementSource::TrialAddon
                    && str_starts_with($record->reference, 'feature-trial:')
                ))
                ->map(static fn (TenantModuleEntitlement $record): string => substr($record->reference, strlen('feature-trial:')))
                ->filter()
                ->unique()
                ->values();

            $invoices = WorkspaceFeatureInvoice::withoutGlobalScopes()
                ->whereIn('id', $invoiceIds)
                ->get(['id', 'tenant_id', 'invoice_number', 'reference', 'status', 'total_minor', 'refunded_minor', 'currency', 'metadata'])
                ->keyBy('id');

            $purchases = ModulePurchase::withoutGlobalScopes()
                ->whereIn('id', $purchaseIds)
                ->get(['id', 'tenant_id', 'reference', 'status', 'amount_minor', 'currency', 'billing_period', 'starts_at', 'ends_at', 'paid_at'])
                ->keyBy('id');

            $invoiceLines = WorkspaceFeatureInvoiceLine::withoutGlobalScopes()
                ->whereIn('tenant_id', $tenantIds)
                ->whereIn('invoice_id', $invoiceIds)
                ->with([
                    'selection' => fn ($query) => $query->withoutGlobalScopes()->with('selectedBy'),
                ])
                ->orderBy('id')
                ->get()
                ->groupBy(static fn (WorkspaceFeatureInvoiceLine $line): string => $line->tenant_id.':'.$line->invoice_id);

            $trialSelections = WorkspaceFeatureSelection::withoutGlobalScopes()
                ->whereIn('tenant_id', $tenantIds)
                ->whereIn('reference', $trialSelectionReferences)
                ->with(['selectedBy'])
                ->get()
                ->keyBy(static fn (WorkspaceFeatureSelection $selection): string => $selection->tenant_id.':'.$selection->reference);

            $invoiceMorph = (new WorkspaceFeatureInvoice)->getMorphClass();
            $purchaseMorph = (new ModulePurchase)->getMorphClass();
            $payments = collect();

            if ($invoiceIds->isNotEmpty() || $purchaseIds->isNotEmpty()) {
                $payments = Payment::withoutGlobalScopes()
                    ->whereIn('tenant_id', $tenantIds)
                    ->where(function (Builder $query) use ($invoiceIds, $purchaseIds, $invoiceMorph, $purchaseMorph): void {
                        if ($invoiceIds->isNotEmpty()) {
                            $query->orWhere(fn (Builder $invoiceQuery) => $invoiceQuery
                                ->where('payable_type', $invoiceMorph)
                                ->whereIn('payable_id', $invoiceIds));
                        }

                        if ($purchaseIds->isNotEmpty()) {
                            $query->orWhere(fn (Builder $purchaseQuery) => $purchaseQuery
                                ->where('payable_type', $purchaseMorph)
                                ->whereIn('payable_id', $purchaseIds));
                        }
                    })
                    ->orderByDesc('id')
                    ->get([
                        'id',
                        'tenant_id',
                        'payable_type',
                        'payable_id',
                        'reference',
                        'provider',
                        'status',
                        'amount_minor',
                        'refunded_amount_minor',
                        'currency',
                        'paid_at',
                        'created_at',
                    ]);
            }

            $paymentsByPayable = $payments->groupBy(
                static fn (Payment $payment): string => $payment->tenant_id.':'.$payment->payable_type.':'.$payment->payable_id,
            );

            $financialRecords = $pageRecords->mapWithKeys(
                static function (TenantModuleEntitlement $record) use (
                    $invoices,
                    $purchases,
                    $invoiceLines,
                    $trialSelections,
                    $paymentsByPayable,
                    $invoiceMorph,
                    $purchaseMorph,
                ): array {
                    $tenantId = (int) $record->tenant_id;
                    $invoiceId = (int) data_get($record->metadata, 'workspace_feature_invoice_id', 0);

                    if ($invoiceId > 0) {
                        $invoice = $invoices->get($invoiceId);

                        if (!$invoice instanceof WorkspaceFeatureInvoice || (int) $invoice->tenant_id !== $tenantId) {
                            return [];
                        }

                        $line = null;
                        $selection = null;

                        if (
                            preg_match('/^workspace-feature-invoice:(\\d+):selection:(\\d+)$/', $record->reference, $matches) === 1
                            && (int) $matches[1] === $invoiceId
                        ) {
                            $line = $invoiceLines
                                ->get($tenantId.':'.$invoiceId, collect())
                                ->first(fn (WorkspaceFeatureInvoiceLine $candidate): bool => (
                                    (int) $candidate->tenant_id === $tenantId
                                    && (int) $candidate->selection_id === (int) $matches[2]
                                    && (int) $candidate->module_id === (int) $record->module_id
                                ));

                            $candidateSelection = $line?->selection;

                            if (
                                $candidateSelection instanceof WorkspaceFeatureSelection
                                && (int) $candidateSelection->tenant_id === $tenantId
                                && (int) $candidateSelection->module_id === (int) $record->module_id
                            ) {
                                $selection = $candidateSelection;
                            } else {
                                $line = null;
                            }
                        }

                        $attempts = $paymentsByPayable->get(
                            $tenantId.':'.$invoiceMorph.':'.$invoiceId,
                            collect(),
                        );
                        $fulfillmentPaymentId = (int) data_get(
                            $record->metadata,
                            'payment_id',
                            data_get($invoice->metadata, 'paid_payment_id', 0),
                        );
                        $fulfillmentPayment = $attempts->first(
                            static fn (Payment $attempt): bool => (int) $attempt->getKey() === $fulfillmentPaymentId,
                        );

                        return [
                            $record->getKey() => [
                                'kind' => 'feature_invoice',
                                'invoice' => $invoice,
                                'purchase' => null,
                                'line' => $line,
                                'selection' => $selection,
                                'payments' => $attempts,
                                'payment' => $fulfillmentPayment,
                            ],
                        ];
                    }

                    $purchaseId = (int) data_get($record->metadata, 'module_purchase_id', 0);

                    if ($purchaseId > 0) {
                        $purchase = $purchases->get($purchaseId);

                        if (!$purchase instanceof ModulePurchase || (int) $purchase->tenant_id !== $tenantId) {
                            return [];
                        }

                        $attempts = $paymentsByPayable->get(
                            $tenantId.':'.$purchaseMorph.':'.$purchaseId,
                            collect(),
                        );
                        $fulfillmentPaymentId = (int) data_get($record->metadata, 'payment_id', 0);
                        $fulfillmentPayment = $attempts->first(
                            static fn (Payment $attempt): bool => (int) $attempt->getKey() === $fulfillmentPaymentId,
                        );

                        return [
                            $record->getKey() => [
                                'kind' => 'module_purchase',
                                'invoice' => null,
                                'purchase' => $purchase,
                                'line' => null,
                                'selection' => null,
                                'payments' => $attempts,
                                'payment' => $fulfillmentPayment,
                            ],
                        ];
                    }

                    if (
                        $record->source === ModuleEntitlementSource::TrialAddon
                        && str_starts_with($record->reference, 'feature-trial:')
                    ) {
                        $selectionReference = substr($record->reference, strlen('feature-trial:'));
                        $selection = $trialSelections->get($tenantId.':'.$selectionReference);

                        if (
                            $selection instanceof WorkspaceFeatureSelection
                            && (int) $selection->tenant_id === $tenantId
                            && (int) $selection->module_id === (int) $record->module_id
                        ) {
                            return [
                                $record->getKey() => [
                                    'kind' => 'trial_selection',
                                    'invoice' => null,
                                    'purchase' => null,
                                    'line' => null,
                                    'selection' => $selection,
                                    'payments' => collect(),
                                    'payment' => null,
                                ],
                            ];
                        }
                    }

                    return [];
                },
            );
        }

        return view('admin.entitlements.index', [
            'entitlements' => $entitlements,
            'modules' => Module::query()->orderBy('id')->get(['id', 'key', 'name']),
            'search' => $search,
            'activeSource' => $source,
            'activeStatus' => $status,
            'activeModule' => $moduleId,
            'stats' => $stats,
            'canViewFinance' => $canViewFinance,
            'financialRecords' => $financialRecords,
            'stateFor' => fn (TenantModuleEntitlement $entitlement): string => $this->stateFor($entitlement, $now),
        ]);
    }

    private function applyState(
        Builder $query,
        string $state,
        mixed $now,
    ): Builder {
        return match ($state) {
            'active' => $query
                ->where('status', ModuleEntitlementStatus::Active->value)
                ->whereNull('revoked_at')
                ->where('starts_at', '<=', $now)
                ->where(fn (Builder $dates) => $dates->whereNull('ends_at')->orWhere('ends_at', '>', $now)),
            'scheduled' => $query
                ->whereNull('revoked_at')
                ->where(fn (Builder $records) => $records
                    ->where('status', ModuleEntitlementStatus::Pending->value)
                    ->orWhere(fn (Builder $future) => $future
                        ->where('status', ModuleEntitlementStatus::Active->value)
                        ->where('starts_at', '>', $now))),
            'suspended' => $query
                ->where('status', ModuleEntitlementStatus::Suspended->value)
                ->whereNull('revoked_at'),
            'expired' => $query
                ->whereNull('revoked_at')
                ->where(fn (Builder $records) => $records
                    ->where('status', ModuleEntitlementStatus::Expired->value)
                    ->orWhere(fn (Builder $ended) => $ended
                        ->where('status', ModuleEntitlementStatus::Active->value)
                        ->whereNotNull('ends_at')
                        ->where('ends_at', '<=', $now))),
            'revoked' => $query->where(fn (Builder $records) => $records
                ->where('status', ModuleEntitlementStatus::Revoked->value)
                ->orWhereNotNull('revoked_at')),
            default => $query,
        };
    }

    private function stateFor(
        TenantModuleEntitlement $entitlement,
        mixed $now,
    ): string {
        if (
            $entitlement->status === ModuleEntitlementStatus::Revoked
            || $entitlement->revoked_at !== null
        ) {
            return 'revoked';
        }

        if ($entitlement->status === ModuleEntitlementStatus::Suspended) {
            return 'suspended';
        }

        if (
            $entitlement->status === ModuleEntitlementStatus::Expired
            || ($entitlement->ends_at !== null && $entitlement->ends_at->lessThanOrEqualTo($now))
        ) {
            return 'expired';
        }

        if (
            $entitlement->status === ModuleEntitlementStatus::Pending
            || $entitlement->starts_at->isFuture()
        ) {
            return 'scheduled';
        }

        return $entitlement->isUsableAt($now) ? 'active' : (string) $entitlement->getRawOriginal('status');
    }
}
