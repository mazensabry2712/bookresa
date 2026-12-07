<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus as BookingPaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Customer\Models\Customer;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Staff\Enums\StaffStatus;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

final class DashboardController
{
    public function index(CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get();
        abort_unless($tenant !== null, 404);
        $tenant->loadMissing('profile');

        $timezone = (string) data_get($tenant->profile, 'timezone', config('app.timezone', 'UTC'));
        $isStaff = auth()->user()?->hasRole('staff') ?? false;
        $staffId = null;

        if ($isStaff) {
            $staffId = StaffProfile::query()
                ->where('user_id', auth()->id())
                ->value('id');

            abort_unless($staffId !== null, 403, 'A staff profile is required for this workspace.');
        }

        $canViewBilling = auth()->user()?->can('billing.view') ?? false;
        $canViewBookings = auth()->user()?->can('bookings.view') ?? false;
        $canViewStaff = auth()->user()?->can('staff.view') ?? false;
        $canViewRevenue = $canViewBilling && $canViewBookings;

        $todayStart = CarbonImmutable::now($timezone)->startOfDay();
        $todayEnd = $todayStart->endOfDay();
        $nowUtc = CarbonImmutable::now('UTC');

        $todayBookings = 0;
        $todayRevenueByCurrency = [];
        $upcomingBookingsCount = 0;
        $upcomingBookings = collect();

        if ($canViewBookings) {
            $todayBookings = Booking::query()
                ->whereBetween('starts_at', [$todayStart->utc(), $todayEnd->utc()])
                ->whereNotIn('status', [BookingStatus::Cancelled->value])
                ->when($staffId !== null, fn ($query) => $query->where('staff_id', $staffId))
                ->count();

            if ($canViewRevenue) {
                $todayRevenueByCurrency = Payment::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('payable_type', (new Booking)->getMorphClass())
                    ->where('status', PaymentStatus::Paid)
                    ->whereNotNull('paid_at')
                    ->whereBetween('paid_at', [$todayStart->utc(), $todayEnd->utc()])
                    ->when(
                        $staffId !== null,
                        fn ($query) => $query->whereHasMorph(
                            'payable',
                            [Booking::class],
                            fn ($query) => $query->where('staff_id', $staffId),
                        ),
                    )
                    ->select('currency')
                    ->selectRaw('SUM(amount_minor - refunded_amount_minor) as net_amount_minor')
                    ->groupBy('currency')
                    ->orderBy('currency')
                    ->get()
                    ->mapWithKeys(
                        static fn (Payment $payment): array => [
                            (string) $payment->currency => (int) $payment->getAttribute('net_amount_minor'),
                        ],
                    )
                    ->all();
            }

            $upcomingBookingsQuery = Booking::query()
                ->with([
                    'customer:id,name,phone',
                    'service:id,name,price_minor,currency',
                    'staff:id,display_name',
                ])
                ->where('starts_at', '>=', $nowUtc)
                ->whereNotIn('status', [
                    BookingStatus::Cancelled->value,
                    BookingStatus::Completed->value,
                    BookingStatus::NoShow->value,
                ])
                ->when($staffId !== null, fn ($query) => $query->where('staff_id', $staffId));

            $upcomingBookingsCount = (clone $upcomingBookingsQuery)->count();

            $upcomingBookings = $upcomingBookingsQuery
                ->orderBy('starts_at')
                ->limit(8)
                ->get();
        }

        $newCustomersTodayQuery = Customer::query()
            ->whereBetween('created_at', [$todayStart->utc(), $todayEnd->utc()]);

        if ($isStaff) {
            $newCustomersTodayQuery->whereHas(
                'bookings',
                fn ($query) => $query->where('staff_id', $staffId),
            );
        }

        $newCustomersToday = $newCustomersTodayQuery->count();

        $pendingBookings = 0;
        $unpaidBookings = 0;

        if ($canViewBookings) {
            $pendingBookings = Booking::query()
                ->where('starts_at', '>=', $nowUtc)
                ->where('status', BookingStatus::Pending->value)
                ->when($staffId !== null, fn ($query) => $query->where('staff_id', $staffId))
                ->count();

            $unpaidBookings = Booking::query()
                ->where('starts_at', '>=', $nowUtc)
                ->whereIn('status', [
                    BookingStatus::Pending->value,
                    BookingStatus::Confirmed->value,
                    BookingStatus::Rescheduled->value,
                ])
                ->whereIn('payment_status', [
                    BookingPaymentStatus::Unpaid->value,
                    BookingPaymentStatus::PartiallyPaid->value,
                ])
                ->when($staffId !== null, fn ($query) => $query->where('staff_id', $staffId))
                ->count();
        }

        $featureBillingAccount = $canViewBilling
            ? $tenant->featureBillingAccount()->first()
            : null;

        $featureSelections = $canViewBilling
            ? $tenant->featureSelections()
                ->where('status', '<>', WorkspaceFeatureSelectionStatus::Cancelled->value)
                ->get()
            : collect();

        $openFeatureInvoice = $canViewBilling
            ? $tenant->featureInvoices()
                ->where('status', WorkspaceFeatureInvoiceStatus::Open->value)
                ->oldest('issued_at')
                ->first()
            : null;

        $featureInvoiceIsOverdue = $openFeatureInvoice?->due_at !== null
            && $openFeatureInvoice->due_at->lessThanOrEqualTo($nowUtc);

        $featureBillingNeedsAction = $canViewBilling && (
            $featureBillingAccount?->status === WorkspaceFeatureBillingAccountStatus::PastDue
            || $featureInvoiceIsOverdue
        );

        $customerCountQuery = Customer::query();

        if ($isStaff) {
            $customerCountQuery->whereHas(
                'bookings',
                fn ($query) => $query->where('staff_id', $staffId),
            );
        }

        $totalCustomers = $customerCountQuery->count();

        $onboardingCompleted = (bool) data_get($tenant->settings, 'onboarding.completed', false);
        $onboardingStep = (string) data_get($tenant->settings, 'onboarding.step', 'services');
        $onboardingCurrentStage = match ($onboardingStep) {
            'hours' => 3,
            'staff' => 4,
            default => 2,
        };
        $onboardingRoute = match ($onboardingStep) {
            'hours' => 'scheduling.index',
            'staff' => 'staff.index',
            default => 'services.index',
        };
        $businessName = (string) (
            data_get($tenant->profile?->name, app()->getLocale())
            ?? data_get($tenant->profile?->name, 'en')
            ?? data_get($tenant->profile?->name, 'ar')
            ?? $tenant->slug
        );

        return view('dashboard', [
            'tenant' => $tenant,
            'timezone' => $timezone,
            'canViewBilling' => $canViewBilling,
            'canViewRevenue' => $canViewRevenue,
            'canViewActiveStaff' => $canViewStaff,
            'businessName' => $businessName,
            'todayLabel' => $todayStart->locale(app()->getLocale())->isoFormat('dddd, D MMMM YYYY'),
            'onboarding' => [
                'completed' => $onboardingCompleted,
                'currentStage' => $onboardingCurrentStage,
                'step' => $onboardingStep,
                'route' => $onboardingRoute,
            ],
            'metrics' => [
                'todayBookings' => (int) $todayBookings,
                'todayRevenueByCurrency' => $todayRevenueByCurrency,
                'upcomingBookings' => (int) $upcomingBookingsCount,
                'customers' => (int) $totalCustomers,
                'newCustomersToday' => (int) $newCustomersToday,
                'activeStaff' => $canViewStaff
                    ? (int) StaffProfile::query()->where('status', StaffStatus::Active)->count()
                    : null,
            ],
            'upcomingBookings' => $upcomingBookings,
            'attention' => [
                'pendingBookings' => (int) $pendingBookings,
                'unpaidBookings' => (int) $unpaidBookings,
                'featureBillingNeedsAction' => $featureBillingNeedsAction,
            ],
            'featureBillingAccount' => $featureBillingAccount,
            'featureSelectionCount' => $featureSelections->count(),
            'openFeatureInvoice' => $openFeatureInvoice,
            'featureInvoiceIsOverdue' => $featureInvoiceIsOverdue,
        ]);
    }
}
