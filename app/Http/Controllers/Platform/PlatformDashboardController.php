<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Enums\UsagePeriodStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\UsagePeriod;
use App\Domain\Booking\Models\Booking;
use App\Domain\Customer\Models\Customer;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\TenantPaymentAccount;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Support\Models\SupportTicket;
use App\Models\User;
use App\Support\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

final class PlatformDashboardController
{
    public function index(PlatformSettings $settings): View
    {
        $activeSubscriptionStatuses = [
            SubscriptionStatus::Trial->value,
            SubscriptionStatus::Active->value,
        ];
        $now = CarbonImmutable::now(config('app.timezone', 'UTC'));
        $monthStart = $now->startOfMonth()->toDateString();

        $subscriptionTenantIds = Subscription::withoutGlobalScopes()
            ->whereIn('subscriptions.status', $activeSubscriptionStatuses)
            ->select('tenant_id');

        $activeSubscriptions = Subscription::withoutGlobalScopes()
            ->where('status', SubscriptionStatus::Active)
            ->where('payment_status', PaymentStatus::Paid)
            ->get([
                'tenant_id',
                'price_minor',
                'currency',
                'billing_period',
                'included_customer_limit',
                'additional_customer_price_minor',
            ]);

        $customerCounts = Customer::withoutGlobalScopes()
            ->selectRaw('tenant_id, COUNT(*) as aggregate')
            ->groupBy('tenant_id')
            ->pluck('aggregate', 'tenant_id');

        $mrrByCurrency = [];
        $additionalUsageRevenueByCurrency = [];
        $overLimitBusinesses = 0;

        foreach ($activeSubscriptions as $subscription) {
            $currency = strtoupper((string) $subscription->currency);
            $mrrByCurrency[$currency] = ($mrrByCurrency[$currency] ?? 0)
                + (int) round($subscription->price_minor / $subscription->billing_period->months());

            $count = (int) ($customerCounts[$subscription->tenant_id] ?? 0);
            $additional = max($count - $subscription->included_customer_limit, 0);

            if ($additional > 0) {
                $overLimitBusinesses++;
                $additionalUsageRevenueByCurrency[$currency] = ($additionalUsageRevenueByCurrency[$currency] ?? 0)
                    + ($additional * $subscription->additional_customer_price_minor);
            }
        }

        $bookingRevenueByCurrency = Payment::withoutGlobalScopes()
            ->where('payable_type', (new Booking)->getMorphClass())
            ->where('status', PaymentStatus::Paid)
            ->selectRaw('currency, SUM(amount_minor - refunded_amount_minor) as total_minor, COUNT(*) as payment_count')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $subscriptionRevenueByCurrency = Payment::withoutGlobalScopes()
            ->where('payable_type', (new Subscription)->getMorphClass())
            ->where('status', PaymentStatus::Paid)
            ->selectRaw('currency, SUM(amount_minor - refunded_amount_minor) as total_minor, COUNT(*) as payment_count')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $failedPayments = Payment::withoutGlobalScopes()
            ->where('status', PaymentStatus::Failed)
            ->count();

        $monthlyBookingMetrics = DB::table('booking_commission_allocations')
            ->where('period_start', $monthStart)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN booking_ordinal <= free_booking_allowance THEN 1 ELSE 0 END) as within_allowance,
                SUM(CASE WHEN booking_ordinal > free_booking_allowance THEN 1 ELSE 0 END) as beyond_allowance,
                SUM(CASE WHEN eligible = 1 THEN 1 ELSE 0 END) as commission_eligible
            ')
            ->first();

        $monthlyBookingAllocationsByCurrency = DB::table('booking_commission_allocations')
            ->where('period_start', $monthStart)
            ->selectRaw('
                currency,
                COUNT(*) as booking_count,
                SUM(CASE WHEN eligible = 1 THEN 1 ELSE 0 END) as eligible_booking_count,
                SUM(commission_amount_minor_snapshot) as commission_snapshot_minor
            ')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $onlineCommissionsByCurrency = DB::table('booking_commissions as commissions')
            ->join('booking_commission_allocations as allocations', 'allocations.id', '=', 'commissions.booking_commission_allocation_id')
            ->where('allocations.period_start', $monthStart)
            ->selectRaw('
                commissions.currency,
                COUNT(DISTINCT commissions.booking_commission_allocation_id) as booking_count,
                SUM(commissions.commission_amount_minor) as commission_minor,
                SUM(commissions.workspace_net_minor) as workspace_net_minor
            ')
            ->groupBy('commissions.currency')
            ->orderBy('commissions.currency')
            ->get();

        $cashCollectedByBooking = DB::table('booking_cash_movements')
            ->select('booking_id')
            ->selectRaw("
                SUM(
                    CASE
                        WHEN type = 'collection' THEN amount_minor
                        WHEN type = 'refund' THEN -amount_minor
                        ELSE 0
                    END
                ) as net_collected_minor
            ")
            ->groupBy('booking_id')
            ->pluck('net_collected_minor', 'booking_id');

        $cashRemittedByAllocation = DB::table('booking_commission_remittances')
            ->select('booking_commission_allocation_id')
            ->selectRaw("
                SUM(
                    CASE
                        WHEN type = 'received' THEN amount_minor
                        WHEN type = 'refunded' THEN -amount_minor
                        ELSE 0
                    END
                ) as net_remitted_minor
            ")
            ->groupBy('booking_commission_allocation_id')
            ->pluck('net_remitted_minor', 'booking_commission_allocation_id');

        $cashAllocations = DB::table('booking_commission_allocations as allocations')
            ->join('bookings', function ($join): void {
                $join->on('bookings.id', '=', 'allocations.booking_id')
                    ->on('bookings.tenant_id', '=', 'allocations.tenant_id');
            })
            ->where('allocations.period_start', $monthStart)
            ->where('allocations.eligible', true)
            ->where('bookings.payment_method', 'cash')
            ->get([
                'allocations.id',
                'allocations.currency',
                'allocations.booking_amount_minor_snapshot',
                'allocations.commission_amount_minor_snapshot',
                'allocations.rate_basis_points',
                'allocations.booking_id',
            ]);

        $cashFinanceTotals = [];

        foreach ($cashAllocations as $allocation) {
            $currency = strtoupper((string) $allocation->currency);
            $netCollected = max(0, (int) ($cashCollectedByBooking[$allocation->booking_id] ?? 0));
            $commissionBase = min((int) $allocation->booking_amount_minor_snapshot, $netCollected);
            $calculatedDue = intdiv(
                ($commissionBase * (int) $allocation->rate_basis_points) + 5000,
                10000,
            );
            $commissionDue = min((int) $allocation->commission_amount_minor_snapshot, $calculatedDue);
            $remitted = max(0, (int) ($cashRemittedByAllocation[$allocation->id] ?? 0));

            $cashFinanceTotals[$currency] ??= [
                'currency' => $currency,
                'booking_count' => 0,
                'commission_due_minor' => 0,
                'remitted_minor' => 0,
                'outstanding_minor' => 0,
                'workspace_credit_minor' => 0,
            ];

            $cashFinanceTotals[$currency]['booking_count']++;
            $cashFinanceTotals[$currency]['commission_due_minor'] += $commissionDue;
            $cashFinanceTotals[$currency]['remitted_minor'] += $remitted;
            $cashFinanceTotals[$currency]['outstanding_minor'] += max(0, $commissionDue - $remitted);
            $cashFinanceTotals[$currency]['workspace_credit_minor'] += max(0, $remitted - $commissionDue);
        }

        $cashCommissionByCurrency = collect(array_values(array_map(
            static fn (array $row): object => (object) $row,
            $cashFinanceTotals,
        )))->sortBy('currency')->values();

        $payoutsByCurrency = DB::table('workspace_payouts')
            ->whereIn('status', ['pending', 'paid'])
            ->selectRaw("
                currency,
                SUM(CASE WHEN status = 'pending' THEN amount_minor ELSE 0 END) as pending_minor,
                SUM(CASE WHEN status = 'paid' THEN amount_minor ELSE 0 END) as paid_minor,
                COUNT(*) as payout_count
            ")
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $recentBusinesses = Tenant::query()
            ->with([
                'profile' => fn ($query) => $query->withoutGlobalScopes(),
                'businessType',
            ])
            ->withCount([
                'memberships' => fn ($query) => $query->withoutGlobalScopes(),
                'services' => fn ($query) => $query->withoutGlobalScopes(),
                'staffProfiles' => fn ($query) => $query->withoutGlobalScopes(),
                'customers' => fn ($query) => $query->withoutGlobalScopes(),
                'bookings' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->latest('id')
            ->limit(8)
            ->get();

        $recentActivity = Activity::query()
            ->where('log_name', 'security')
            ->with('causer')
            ->latest('id')
            ->limit(8)
            ->get();

        $openSupportTickets = SupportTicket::query()
            ->whereIn('status', ['open', 'in_progress'])
            ->count();

        $trialsEndingSoon = Subscription::withoutGlobalScopes()
            ->where('status', SubscriptionStatus::Trial)
            ->whereBetween('end_at', [$now, $now->addDays(7)])
            ->count();

        return view('admin.dashboard', [
            'metrics' => [
                'businesses' => Tenant::query()->count(),
                'activeBusinesses' => Tenant::query()->where('status', TenantStatus::Active)->count(),
                'suspendedBusinesses' => Tenant::query()->where('status', TenantStatus::Suspended)->count(),
                'expiredBusinesses' => Tenant::query()
                    ->whereHas('subscriptions', fn ($query) => $query->withoutGlobalScopes()->where('subscriptions.status', SubscriptionStatus::Expired))
                    ->count(),
                'trialBusinesses' => Tenant::query()
                    ->whereIn('id', $subscriptionTenantIds)
                    ->whereHas('subscriptions', fn ($query) => $query->withoutGlobalScopes()->where('subscriptions.status', SubscriptionStatus::Trial))
                    ->count(),
                'subscriptions' => Subscription::withoutGlobalScopes()->count(),
                'activeSubscriptions' => Subscription::withoutGlobalScopes()
                    ->whereIn('subscriptions.status', $activeSubscriptionStatuses)
                    ->count(),
                'bookings' => Booking::withoutGlobalScopes()->count(),
                'customers' => Customer::withoutGlobalScopes()->count(),
                'users' => User::query()->count(),
                'newWorkspaces30d' => Tenant::query()->where('created_at', '>=', $now->subDays(30))->count(),
                'newCustomers30d' => Customer::withoutGlobalScopes()->where('created_at', '>=', $now->subDays(30))->count(),
                'bookings30d' => Booking::withoutGlobalScopes()->where('created_at', '>=', $now->subDays(30))->count(),
                'failedPayments' => $failedPayments,
                'connectedPaymentAccounts' => TenantPaymentAccount::withoutGlobalScopes()
                    ->where('provider', config('bookresa.payments.default_provider', 'kashier'))
                    ->where('status', 'active')
                    ->count(),
                'usageRevenueMinor' => UsagePeriod::withoutGlobalScopes()
                    ->where('status', UsagePeriodStatus::Paid->value)
                    ->sum('usage_charge_minor'),
                'overLimitBusinesses' => $overLimitBusinesses,
                'monthlyBookings' => (int) ($monthlyBookingMetrics->total ?? 0),
                'monthlyBookingsWithinAllowance' => (int) ($monthlyBookingMetrics->within_allowance ?? 0),
                'monthlyBookingsBeyondAllowance' => (int) ($monthlyBookingMetrics->beyond_allowance ?? 0),
                'monthlyCommissionEligibleBookings' => (int) ($monthlyBookingMetrics->commission_eligible ?? 0),
                'openSupportTickets' => $openSupportTickets,
                'trialsEndingSoon' => $trialsEndingSoon,
                'mrrByCurrency' => $mrrByCurrency,
                'additionalUsageRevenueByCurrency' => $additionalUsageRevenueByCurrency,
            ],
            'commissionPolicy' => [
                'enabled' => filter_var($settings->get('booking_commission_enabled', false), FILTER_VALIDATE_BOOL),
                'freeBookingAllowance' => (int) $settings->get('commission_free_booking_limit', 1000),
                'ratePercent' => ((int) $settings->get('monthly_booking_commission_rate_basis_points', 1000)) / 100,
            ],
            'currentMonthStart' => $monthStart,
            'currentMonthLabel' => $now->translatedFormat('F Y'),
            'monthlyBookingAllocationsByCurrency' => $monthlyBookingAllocationsByCurrency,
            'onlineCommissionsByCurrency' => $onlineCommissionsByCurrency,
            'cashCommissionByCurrency' => $cashCommissionByCurrency,
            'payoutsByCurrency' => $payoutsByCurrency,
            'bookingRevenueByCurrency' => $bookingRevenueByCurrency,
            'subscriptionRevenueByCurrency' => $subscriptionRevenueByCurrency,
            'recentBusinesses' => $recentBusinesses,
            'recentActivity' => $recentActivity,
        ]);
    }
}
