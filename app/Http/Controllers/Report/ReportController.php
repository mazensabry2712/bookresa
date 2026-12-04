<?php

namespace App\Http\Controllers\Report;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Enums\UsagePeriodStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\UsagePeriod;
use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class ReportController
{
    public function business(Request $request, CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get();

        abort_unless($tenant !== null, 404);

        [$startUtc, $endUtc, $fromDate, $toDate, $timezone] = $this->range($request, $tenant->profile?->timezone);

        $bookings = Booking::query()->whereBetween('starts_at', [$startUtc, $endUtc]);

        $statusCounts = (clone $bookings)
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $customers = (clone $bookings)
            ->distinct()
            ->count('customer_id');

        $revenueByCurrency = DB::table('payments')
            ->where('tenant_id', $tenant->id)
            ->where('payable_type', (new Booking)->getMorphClass())
            ->where('status', PaymentStatus::Paid->value)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$startUtc, $endUtc])
            ->selectRaw('currency, SUM(amount_minor - refunded_amount_minor) as total_minor')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();
        $currency = match ($revenueByCurrency->count()) {
            0 => 'EGP',
            1 => (string) $revenueByCurrency->first()->currency,
            default => null,
        };
        $revenueMinor = match ($revenueByCurrency->count()) {
            0 => 0,
            1 => (int) $revenueByCurrency->first()->total_minor,
            default => null,
        };

        $topServices = (clone $bookings)
            ->select('service_id', DB::raw('COUNT(*) as booking_count'))
            ->with('service')
            ->groupBy('service_id')
            ->orderByDesc('booking_count')
            ->orderBy('service_id')
            ->limit(5)
            ->get();

        return view('reports.business', [
            'tenant' => $tenant,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'timezone' => $timezone,
            'currency' => $currency,
            'metrics' => [
                'bookings' => (int) $statusCounts->sum(),
                'customers' => $customers,
                'revenueMinor' => $revenueMinor,
                'revenueByCurrency' => $revenueByCurrency,
                'cancellations' => (int) $statusCounts->get(BookingStatus::Cancelled->value, 0),
                'noShows' => (int) $statusCounts->get(BookingStatus::NoShow->value, 0),
                'completed' => (int) $statusCounts->get(BookingStatus::Completed->value, 0),
            ],
            'statusCounts' => $statusCounts,
            'statuses' => BookingStatus::cases(),
            'topServices' => $topServices,
        ]);
    }

    public function platform(Request $request): View
    {
        [$startUtc, $endUtc, $fromDate, $toDate, $timezone] = $this->range(
            $request,
            config('app.timezone', 'UTC'),
        );

        $activeSubscriptionStatuses = [
            SubscriptionStatus::Trial->value,
            SubscriptionStatus::Active->value,
        ];

        $subscriptionRevenueByCurrency = Payment::withoutGlobalScopes()
            ->where('payable_type', (new Subscription)->getMorphClass())
            ->where('status', PaymentStatus::Paid)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$startUtc, $endUtc])
            ->selectRaw('currency, SUM(amount_minor - refunded_amount_minor) as total_minor, COUNT(*) as payment_count')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $bookingRevenueByCurrency = Payment::withoutGlobalScopes()
            ->where('payable_type', (new Booking)->getMorphClass())
            ->where('status', PaymentStatus::Paid)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$startUtc, $endUtc])
            ->selectRaw('currency, SUM(amount_minor - refunded_amount_minor) as total_minor, COUNT(*) as payment_count')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $usageRevenueByCurrency = UsagePeriod::withoutGlobalScopes()
            ->where('status', UsagePeriodStatus::Paid->value)
            ->whereBetween('period_start', [$startUtc, $endUtc])
            ->selectRaw('currency, SUM(usage_charge_minor) as total_minor, COUNT(*) as period_count')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $outstandingUsageChargesByCurrency = UsagePeriod::withoutGlobalScopes()
            ->whereIn('status', [
                UsagePeriodStatus::Open->value,
                UsagePeriodStatus::Invoiced->value,
            ])
            ->whereBetween('period_start', [$startUtc, $endUtc])
            ->selectRaw('currency, SUM(usage_charge_minor) as total_minor, COUNT(*) as period_count')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $platformRevenueTotals = [];

        foreach ($subscriptionRevenueByCurrency as $row) {
            $currency = strtoupper((string) $row->currency);
            $platformRevenueTotals[$currency] = ($platformRevenueTotals[$currency] ?? 0)
                + (int) $row->total_minor;
        }

        foreach ($usageRevenueByCurrency as $row) {
            $currency = strtoupper((string) $row->currency);
            $platformRevenueTotals[$currency] = ($platformRevenueTotals[$currency] ?? 0)
                + (int) $row->total_minor;
        }

        $platformRevenueByCurrency = collect($platformRevenueTotals)
            ->map(fn (int $total, string $currency): object => (object) [
                'currency' => $currency,
                'total_minor' => $total,
            ])
            ->sortBy('currency')
            ->values();

        $bookings = Booking::withoutGlobalScopes()
            ->whereBetween('starts_at', [$startUtc, $endUtc])
            ->count();

        $subscriptionsStarted = Subscription::withoutGlobalScopes()
            ->whereBetween('start_at', [$startUtc, $endUtc])
            ->count();

        $overLimitBusinesses = UsagePeriod::withoutGlobalScopes()
            ->whereBetween('period_start', [$startUtc, $endUtc])
            ->where('additional_customer_count', '>', 0)
            ->distinct()
            ->count('tenant_id');

        return view('admin.reports.index', [
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'timezone' => $timezone,
            'metrics' => [
                'businesses' => Tenant::query()->count(),
                'newBusinesses' => Tenant::query()->whereBetween('created_at', [$startUtc, $endUtc])->count(),
                'activeBusinesses' => Tenant::query()->where('status', 'active')->count(),
                'suspendedBusinesses' => Tenant::query()->where('status', 'suspended')->count(),
                'bookings' => $bookings,
                'subscriptionsStarted' => $subscriptionsStarted,
                'activeSubscriptions' => Subscription::withoutGlobalScopes()
                    ->whereIn('subscriptions.status', $activeSubscriptionStatuses)
                    ->count(),
                'overLimitBusinesses' => $overLimitBusinesses,
            ],
            'subscriptionRevenueByCurrency' => $subscriptionRevenueByCurrency,
            'bookingRevenueByCurrency' => $bookingRevenueByCurrency,
            'usageRevenueByCurrency' => $usageRevenueByCurrency,
            'outstandingUsageChargesByCurrency' => $outstandingUsageChargesByCurrency,
            'platformRevenueByCurrency' => $platformRevenueByCurrency,
        ]);
    }

    private function range(Request $request, ?string $timezone): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $timezone ??= config('app.timezone', 'UTC');
        $now = CarbonImmutable::now($timezone);

        $fromDate = $validated['from'] ?? $now->subDays(29)->toDateString();
        $toDate = $validated['to'] ?? $now->toDateString();

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $fromDate.' 00:00:00', $timezone);
        $end = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $toDate.' 23:59:59', $timezone);

        return [$start->utc(), $end->utc(), $fromDate, $toDate, $timezone];
    }
}
