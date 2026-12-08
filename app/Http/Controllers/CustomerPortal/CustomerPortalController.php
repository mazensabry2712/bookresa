<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerAccount;
use App\Domain\Payment\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class CustomerPortalController
{
    public function dashboard(Request $request): View
    {
        $account = $request->user('customer');
        abort_unless($account instanceof CustomerAccount, 403);

        $profiles = $this->linkedProfiles($account)
            ->with([
                'tenant.profile' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->orderBy('customers.name')
            ->get();

        $bookings = $this->bookingsFor($account);
        $metrics = [
            'total_bookings' => (clone $bookings)->count(),
            'completed_bookings' => (clone $bookings)
                ->where('status', BookingStatus::Completed->value)
                ->count(),
            'upcoming_bookings' => (clone $bookings)
                ->where('starts_at', '>=', now('UTC'))
                ->whereIn('status', [
                    BookingStatus::Pending->value,
                    BookingStatus::Confirmed->value,
                    BookingStatus::Rescheduled->value,
                ])
                ->count(),
            'linked_workspaces' => $profiles->pluck('tenant_id')->unique()->count(),
        ];

        $upcomingBookings = $this->bookingsFor($account)
            ->where('starts_at', '>=', now('UTC'))
            ->whereIn('status', [
                BookingStatus::Pending->value,
                BookingStatus::Confirmed->value,
                BookingStatus::Rescheduled->value,
            ])
            ->with($this->bookingRelations())
            ->orderBy('starts_at')
            ->limit(6)
            ->get();

        $paidTotals = DB::table('payments as customer_payments')
            ->join('bookings as customer_bookings', function ($join): void {
                $join->on('customer_bookings.id', '=', 'customer_payments.payable_id')
                    ->on('customer_bookings.tenant_id', '=', 'customer_payments.tenant_id');
            })
            ->where('customer_payments.payable_type', (new Booking)->getMorphClass())
            ->whereIn('customer_payments.status', [
                PaymentStatus::Paid->value,
                PaymentStatus::Refunded->value,
            ])
            ->whereExists(function ($query) use ($account): void {
                $query->selectRaw('1')
                    ->from('customer_account_customers as account_links')
                    ->whereColumn('account_links.customer_id', 'customer_bookings.customer_id')
                    ->whereColumn('account_links.tenant_id', 'customer_bookings.tenant_id')
                    ->where('account_links.customer_account_id', $account->getKey());
            })
            ->select('customer_payments.currency')
            ->selectRaw('SUM(customer_payments.amount_minor - customer_payments.refunded_amount_minor) as net_paid_minor')
            ->groupBy('customer_payments.currency')
            ->orderBy('customer_payments.currency')
            ->get();

        $cashTotals = DB::table('booking_cash_movements as customer_cash')
            ->join('bookings as cash_bookings', function ($join): void {
                $join->on('cash_bookings.id', '=', 'customer_cash.booking_id')
                    ->on('cash_bookings.tenant_id', '=', 'customer_cash.tenant_id');
            })
            ->whereExists(function ($query) use ($account): void {
                $query->selectRaw('1')
                    ->from('customer_account_customers as account_links')
                    ->whereColumn('account_links.customer_id', 'cash_bookings.customer_id')
                    ->whereColumn('account_links.tenant_id', 'cash_bookings.tenant_id')
                    ->where('account_links.customer_account_id', $account->getKey());
            })
            ->select('customer_cash.currency')
            ->selectRaw("SUM(CASE WHEN customer_cash.type = 'collection' THEN customer_cash.amount_minor WHEN customer_cash.type = 'refund' THEN -customer_cash.amount_minor ELSE 0 END) as net_paid_minor")
            ->groupBy('customer_cash.currency')
            ->orderBy('customer_cash.currency')
            ->get();

        $paidTotals = $paidTotals->concat($cashTotals)
            ->groupBy('currency')
            ->map(fn ($totals, $currency) => (object) [
                'currency' => (string) $currency,
                'net_paid_minor' => (int) $totals->sum('net_paid_minor'),
            ])
            ->values();

        return view('customer-portal.dashboard', [
            'account' => $account,
            'profiles' => $profiles,
            'metrics' => $metrics,
            'paidTotals' => $paidTotals,
            'upcomingBookings' => $upcomingBookings,
        ]);
    }

    public function bookings(Request $request): View
    {
        $account = $request->user('customer');
        abort_unless($account instanceof CustomerAccount, 403);

        return view('customer-portal.bookings', [
            'account' => $account,
            'bookings' => $this->bookingsFor($account)
                ->with($this->bookingRelations())
                ->orderByDesc('starts_at')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    /**
     * @return Builder<Customer>
     */
    private function linkedProfiles(CustomerAccount $account): Builder
    {
        return Customer::withoutGlobalScopes()
            ->whereExists(function ($query) use ($account): void {
                $query->selectRaw('1')
                    ->from('customer_account_customers as account_links')
                    ->whereColumn('account_links.customer_id', 'customers.id')
                    ->whereColumn('account_links.tenant_id', 'customers.tenant_id')
                    ->where('account_links.customer_account_id', $account->getKey());
            });
    }

    /**
     * @return Builder<Booking>
     */
    private function bookingsFor(CustomerAccount $account): Builder
    {
        return Booking::withoutGlobalScopes()
            ->whereExists(function ($query) use ($account): void {
                $query->selectRaw('1')
                    ->from('customer_account_customers as account_links')
                    ->whereColumn('account_links.customer_id', 'bookings.customer_id')
                    ->whereColumn('account_links.tenant_id', 'bookings.tenant_id')
                    ->where('account_links.customer_account_id', $account->getKey());
            });
    }

    /**
     * @return array<string, \Closure>
     */
    private function bookingRelations(): array
    {
        return [
            'customer' => fn ($query) => $query->withoutGlobalScopes()->with([
                'tenant.profile' => fn ($profileQuery) => $profileQuery->withoutGlobalScopes(),
            ]),
            'service' => fn ($query) => $query->withoutGlobalScopes(),
            'staff' => fn ($query) => $query->withoutGlobalScopes(),
        ];
    }
}
