<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Enums\UsagePeriodStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\UsagePeriod;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class PlatformFinanceController
{
    public function subscriptions(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));

        if ($status !== '' && SubscriptionStatus::tryFrom($status) === null) {
            $status = '';
        }

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $subscriptionQuery = Subscription::withoutGlobalScopes();

        $statusCounts = (clone $subscriptionQuery)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $subscriptions = $subscriptionQuery
            ->with([
                'tenant' => fn ($query) => $query->withTrashed(),
                'tenant.profile' => fn ($query) => $query->withoutGlobalScopes(),
                'plan',
            ])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('tenant', function ($tenantQuery) use ($search): void {
                    $tenantQuery->withTrashed()
                        ->where(function ($tenantMatches) use ($search): void {
                            $tenantMatches
                                ->where('slug', 'like', '%'.$search.'%')
                                ->orWhereHas('profile', function ($profileQuery) use ($search): void {
                                    $profileQuery->withoutGlobalScopes()
                                        ->where(function ($profileMatches) use ($search): void {
                                            $profileMatches
                                                ->where('name->en', 'like', '%'.$search.'%')
                                                ->orWhere('name->ar', 'like', '%'.$search.'%')
                                                ->orWhere('email', 'like', '%'.$search.'%')
                                                ->orWhere('phone', 'like', '%'.$search.'%');
                                        });
                                });
                        });
                });
            })
            ->latest('id')
            ->paginate(16)
            ->withQueryString();

        $platformAdmin = $request->user()?->platformAdmin;

        return view('admin.subscriptions.index', [
            'subscriptions' => $subscriptions,
            'search' => $search,
            'activeStatus' => $status,
            'canManageSubscriptions' => $platformAdmin?->hasPlatformPermission('finance.manage') ?? false,
            'stats' => [
                'total' => (int) $statusCounts->sum(),
                'active' => (int) $statusCounts->get(SubscriptionStatus::Active->value, 0),
                'trial' => (int) $statusCounts->get(SubscriptionStatus::Trial->value, 0),
                'suspended' => (int) $statusCounts->get(SubscriptionStatus::Suspended->value, 0),
                'ended' => (int) (
                    $statusCounts->get(SubscriptionStatus::Expired->value, 0)
                    + $statusCounts->get(SubscriptionStatus::Cancelled->value, 0)
                ),
            ],
        ]);
    }

    public function toggleSubscriptionStatus(
        int $subscriptionId,
        AuditLogger $audit,
    ): RedirectResponse {
        $next = DB::transaction(function () use ($subscriptionId, $audit): ?SubscriptionStatus {
            $subscription = Subscription::withoutGlobalScopes()
                ->lockForUpdate()
                ->findOrFail($subscriptionId);
            $from = $subscription->status;
            $metadata = $subscription->metadata ?? [];

            if (in_array($from, [SubscriptionStatus::Trial, SubscriptionStatus::Active], true)) {
                $next = SubscriptionStatus::Suspended;
                $metadata['platform_suspended_from_status'] = $from->value;
            } elseif ($from === SubscriptionStatus::Suspended) {
                $previousStatus = (string) data_get($metadata, 'platform_suspended_from_status', '');

                $next = in_array($previousStatus, [
                    SubscriptionStatus::Trial->value,
                    SubscriptionStatus::Active->value,
                ], true)
                    ? SubscriptionStatus::from($previousStatus)
                    : SubscriptionStatus::Active;

                unset($metadata['platform_suspended_from_status']);
            } else {
                return null;
            }

            Subscription::withoutEvents(
                fn (): bool => $subscription->forceFill([
                    'status' => $next,
                    'metadata' => $metadata,
                ])->save(),
            );

            $audit->log(
                $next === SubscriptionStatus::Suspended
                    ? 'platform.subscription_suspended'
                    : 'platform.subscription_activated',
                $subscription,
                [
                    'subscription_id' => (int) $subscription->getKey(),
                    'tenant_id' => (int) $subscription->tenant_id,
                    'from_status' => $from->value,
                    'status' => $next->value,
                ],
            );

            return $next;
        });

        if ($next === null) {
            return back()->withErrors(['subscription' => __('Only active, trial or suspended subscriptions can be toggled by platform admin.')]);
        }

        return back()->with('status', $next === SubscriptionStatus::Suspended
            ? __('Subscription suspended successfully.')
            : __('Subscription activated successfully.'));
    }

    public function payments(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        if ($status !== '' && PaymentStatus::tryFrom($status) === null) {
            $status = '';
        }

        $providers = Payment::withoutGlobalScopes()
            ->whereNotNull('provider')
            ->distinct()
            ->orderBy('provider')
            ->pluck('provider');

        $provider = mb_substr(trim((string) $request->query('provider', '')), 0, 32);
        if ($provider !== '' && !$providers->contains($provider)) {
            $provider = '';
        }

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $paymentQuery = Payment::withoutGlobalScopes();

        $statusCounts = (clone $paymentQuery)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $payments = $paymentQuery
            ->with([
                'tenant' => fn ($query) => $query->withTrashed(),
                'tenant.profile' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($provider !== '', fn ($query) => $query->where('provider', $provider))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($matches) use ($search): void {
                    $matches
                        ->where('reference', 'like', '%'.$search.'%')
                        ->orWhere('provider_reference', 'like', '%'.$search.'%')
                        ->orWhere('provider', 'like', '%'.$search.'%')
                        ->orWhere('method', 'like', '%'.$search.'%')
                        ->orWhereHas('tenant', function ($tenantQuery) use ($search): void {
                            $tenantQuery->withTrashed()
                                ->where(function ($tenantMatches) use ($search): void {
                                    $tenantMatches
                                        ->where('slug', 'like', '%'.$search.'%')
                                        ->orWhereHas('profile', function ($profileQuery) use ($search): void {
                                            $profileQuery->withoutGlobalScopes()
                                                ->where(function ($profileMatches) use ($search): void {
                                                    $profileMatches
                                                        ->where('name->en', 'like', '%'.$search.'%')
                                                        ->orWhere('name->ar', 'like', '%'.$search.'%')
                                                        ->orWhere('email', 'like', '%'.$search.'%')
                                                        ->orWhere('phone', 'like', '%'.$search.'%');
                                                });
                                        });
                                });
                        });
                });
            })
            ->latest('id')
            ->paginate(16)
            ->withQueryString();

        $platformAdmin = $request->user()?->platformAdmin;

        return view('admin.payments.index', [
            'payments' => $payments,
            'search' => $search,
            'activeStatus' => $status,
            'activeProvider' => $provider,
            'providers' => $providers,
            'canManagePayments' => $platformAdmin?->hasPlatformPermission('finance.manage') ?? false,
            'stats' => [
                'total' => (int) $statusCounts->sum(),
                'paid' => (int) $statusCounts->get(PaymentStatus::Paid->value, 0),
                'pending' => (int) (
                    $statusCounts->get(PaymentStatus::Pending->value, 0)
                    + $statusCounts->get(PaymentStatus::Processing->value, 0)
                ),
                'failed' => (int) $statusCounts->get(PaymentStatus::Failed->value, 0),
                'refunded' => (int) $statusCounts->get(PaymentStatus::Refunded->value, 0),
                'cancelled' => (int) $statusCounts->get(PaymentStatus::Cancelled->value, 0),
            ],
        ]);
    }

    public function featureInvoices(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));

        if ($status !== '' && WorkspaceFeatureInvoiceStatus::tryFrom($status) === null) {
            $status = '';
        }

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $invoiceQuery = WorkspaceFeatureInvoice::withoutGlobalScopes();

        $statusCounts = (clone $invoiceQuery)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $invoices = $invoiceQuery
            ->with([
                'tenant' => fn ($query) => $query->withTrashed(),
                'tenant.profile' => fn ($query) => $query->withoutGlobalScopes(),
                'lines' => fn ($query) => $query->withoutGlobalScopes(),
                'payments' => fn ($query) => $query->withoutGlobalScopes()
                    ->select([
                        'id',
                        'tenant_id',
                        'payable_type',
                        'payable_id',
                        'reference',
                        'provider',
                        'amount_minor',
                        'currency',
                        'status',
                        'paid_at',
                        'created_at',
                    ])
                    ->orderByDesc('id'),
            ])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($matches) use ($search): void {
                    $matches
                        ->where('invoice_number', 'like', '%'.$search.'%')
                        ->orWhere('reference', 'like', '%'.$search.'%')
                        ->orWhere('idempotency_key', 'like', '%'.$search.'%')
                        ->orWhereHas('tenant', function ($tenantQuery) use ($search): void {
                            $tenantQuery->withTrashed()
                                ->where(function ($tenantMatches) use ($search): void {
                                    $tenantMatches
                                        ->where('slug', 'like', '%'.$search.'%')
                                        ->orWhereHas('profile', function ($profileQuery) use ($search): void {
                                            $profileQuery->withoutGlobalScopes()
                                                ->where(function ($profileMatches) use ($search): void {
                                                    $profileMatches
                                                        ->where('name->en', 'like', '%'.$search.'%')
                                                        ->orWhere('name->ar', 'like', '%'.$search.'%')
                                                        ->orWhere('email', 'like', '%'.$search.'%')
                                                        ->orWhere('phone', 'like', '%'.$search.'%');
                                                });
                                        });
                                });
                        })
                        ->orWhereHas('lines', function ($lineQuery) use ($search): void {
                            $lineQuery->withoutGlobalScopes()
                                ->where('module_key', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(16)
            ->withQueryString();

        return view('admin.feature-invoices.index', [
            'invoices' => $invoices,
            'search' => $search,
            'activeStatus' => $status,
            'stats' => [
                'total' => (int) $statusCounts->sum(),
                'open' => (int) $statusCounts->get(WorkspaceFeatureInvoiceStatus::Open->value, 0),
                'paid' => (int) $statusCounts->get(WorkspaceFeatureInvoiceStatus::Paid->value, 0),
                'refunded' => (int) $statusCounts->get(WorkspaceFeatureInvoiceStatus::Refunded->value, 0),
                'overdue' => (int) (clone $invoiceQuery)
                    ->where('status', WorkspaceFeatureInvoiceStatus::Open->value)
                    ->whereNotNull('due_at')
                    ->where('due_at', '<=', now())
                    ->count(),
            ],
        ]);
    }

    public function usage(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));

        if ($status !== '' && UsagePeriodStatus::tryFrom($status) === null) {
            $status = '';
        }

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $usagePeriodQuery = UsagePeriod::withoutGlobalScopes();

        $statusCounts = (clone $usagePeriodQuery)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $periodIdMatch = ctype_digit($search)
            && (clone $usagePeriodQuery)->whereKey((int) $search)->exists();

        $usagePeriods = $usagePeriodQuery
            ->with([
                'tenant' => fn ($query) => $query->withTrashed(),
                'tenant.profile' => fn ($query) => $query->withoutGlobalScopes(),
                'subscription' => fn ($query) => $query->withoutGlobalScopes(),
                'subscription.plan',
            ])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search, $periodIdMatch): void {
                if ($periodIdMatch) {
                    $query->whereKey((int) $search);

                    return;
                }

                $query->where(function ($matches) use ($search): void {
                    $matches
                        ->whereHas('tenant', function ($tenantQuery) use ($search): void {
                            $tenantQuery->withTrashed()
                                ->where(function ($tenantMatches) use ($search): void {
                                    $tenantMatches
                                        ->where('slug', 'like', '%'.$search.'%')
                                        ->orWhereHas('profile', function ($profileQuery) use ($search): void {
                                            $profileQuery->withoutGlobalScopes()
                                                ->where(function ($profileMatches) use ($search): void {
                                                    $profileMatches
                                                        ->where('name->en', 'like', '%'.$search.'%')
                                                        ->orWhere('name->ar', 'like', '%'.$search.'%')
                                                        ->orWhere('email', 'like', '%'.$search.'%')
                                                        ->orWhere('phone', 'like', '%'.$search.'%');
                                                });
                                        });
                                });
                        })
                        ->orWhereHas('subscription', function ($subscriptionQuery) use ($search): void {
                            $subscriptionQuery->withoutGlobalScopes()
                                ->whereHas('plan', function ($planQuery) use ($search): void {
                                    $planQuery->where('name->en', 'like', '%'.$search.'%')
                                        ->orWhere('name->ar', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        return view('admin.usage.index', [
            'usagePeriods' => $usagePeriods,
            'search' => $search,
            'activeStatus' => $status,
            'stats' => [
                'total' => (int) $statusCounts->sum(),
                'open' => (int) $statusCounts->get(UsagePeriodStatus::Open->value, 0),
                'invoiced' => (int) $statusCounts->get(UsagePeriodStatus::Invoiced->value, 0),
                'paid' => (int) $statusCounts->get(UsagePeriodStatus::Paid->value, 0),
                'void' => (int) $statusCounts->get(UsagePeriodStatus::Void->value, 0),
                'aboveLimit' => (int) (clone $usagePeriodQuery)
                    ->where('additional_customer_count', '>', 0)
                    ->count(),
            ],
        ]);
    }
}
