<?php

namespace App\Http\Controllers\Booking;

use App\Domain\Booking\Actions\CreateBooking;
use App\Domain\Booking\Actions\UpdateBookingStatus;
use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Booking\Services\RescheduleBooking;
use App\Domain\Customer\Models\Customer;
use App\Domain\Payment\Models\BookingCommissionAllocation;
use App\Domain\Payment\Services\BookingCashCommissionLedger;
use App\Domain\Scheduling\Services\AvailabilityService;
use App\Domain\Service\Models\Service;
use App\Domain\Staff\Enums\StaffStatus;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Http\Requests\Booking\RescheduleBookingRequest;
use App\Http\Requests\Booking\StoreBookingManagementRequest;
use App\Http\Requests\Booking\UpdateBookingStatusRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use LogicException;
use RuntimeException;

class BookingManagementController
{
    public function create(Request $request, CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get();

        abort_unless($tenant !== null, 404);

        $selectedCustomer = $request->integer('customer_id') > 0
            ? Customer::query()->findOrFail($request->integer('customer_id'))
            : null;

        $customers = Customer::query()
            ->latest('last_seen_at')
            ->limit(50)
            ->get(['id', 'name', 'phone', 'email']);

        if ($selectedCustomer !== null && ! $customers->contains('id', $selectedCustomer->getKey())) {
            $customers->prepend($selectedCustomer);
        }

        return view('booking.management.create', [
            'tenant' => $tenant,
            'selectedCustomer' => $selectedCustomer,
            'services' => Service::query()
                ->where('is_active', true)
                ->with('staff:id,display_name,status')
                ->orderBy('id')
                ->get(['id', 'name', 'price_minor', 'currency', 'duration_minutes']),
            'staff' => StaffProfile::query()
                ->where('status', 'active')
                ->orderBy('display_name')
                ->get(['id', 'display_name']),
            'customers' => $customers,
            'timezone' => $this->timezone($tenant),
        ]);
    }

    public function availability(
        Request $request,
        CurrentTenant $currentTenant,
        AvailabilityService $availability,
    ): JsonResponse {
        abort_unless($currentTenant->get() !== null, 404);

        $tenantId = $currentTenant->idOrFail();

        $validated = $request->validate([
            'service_id' => [
                'required',
                'integer',
                Rule::exists('services', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'staff_id' => [
                'nullable',
                'integer',
                Rule::exists('staff_profiles', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $tenant = $currentTenant->get();
        $timezone = $this->timezone($tenant);

        $service = Service::query()->findOrFail((int) $validated['service_id']);
        $hasStaffAssignments = $service->staff()->exists();
        $hasActiveStaffAssignments = $service->staff()->where('status', StaffStatus::Active->value)->exists();
        $staff = ! empty($validated['staff_id'])
            ? StaffProfile::query()->findOrFail((int) $validated['staff_id'])
            : null;
        $date = CarbonImmutable::createFromFormat(
            'Y-m-d',
            (string) $validated['date'],
            $timezone,
        );

        try {
            $slots = $availability->slots($service, $date, $staff);
        } catch (LogicException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $availableSlots = collect($slots)
            ->groupBy(fn (array $slot): string => $slot['start']->format('H:i'))
            ->map(function ($sameTimeSlots) use ($staff): array {
                $slot = $sameTimeSlots->first();
                $staffCount = $sameTimeSlots
                    ->pluck('staff_id')
                    ->filter()
                    ->unique()
                    ->count();

                return [
                    'date' => $slot['start']->toDateString(),
                    'time' => $slot['start']->format('H:i'),
                    'end_time' => $slot['end']->format('H:i'),
                    'staff_id' => $staff?->getKey(),
                    'available_staff_count' => $staffCount > 0 ? $staffCount : null,
                ];
            })
            ->values();

        $response = ['data' => $availableSlots];

        if ($availableSlots->isEmpty() && $hasStaffAssignments && ! $hasActiveStaffAssignments) {
            $response['reason'] = 'no_active_staff';
        }

        return response()->json($response);
    }

    public function store(
        StoreBookingManagementRequest $request,
        CurrentTenant $currentTenant,
        CreateBooking $createBooking,
    ): RedirectResponse {
        $tenant = $currentTenant->get();

        abort_unless($tenant !== null, 404);

        try {
            $service = Service::query()->findOrFail($request->integer('service_id'));
            $staff = $request->filled('staff_id')
                ? StaffProfile::query()->findOrFail($request->integer('staff_id'))
                : null;
            $existingCustomer = $request->filled('customer_id')
                ? Customer::query()->findOrFail($request->integer('customer_id'))
                : null;

            $timezone = $this->timezone($tenant);

            $startsAt = CarbonImmutable::createFromFormat(
                'Y-m-d H:i',
                $request->string('date').' '.$request->string('time'),
                $timezone,
            );

            $booking = $createBooking->handle(
                $service,
                $existingCustomer->name ?? $request->string('name')->toString(),
                $existingCustomer->phone ?? ($request->filled('phone') ? $request->string('phone')->toString() : null),
                $existingCustomer->email ?? ($request->filled('email') ? $request->string('email')->toString() : null),
                $startsAt,
                $staff,
                $request->filled('notes') ? $request->string('notes')->toString() : null,
                $existingCustomer,
                $request->validated('payment_method'),
            );

            return to_route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $booking])
                ->with('status', __('app.booking_ui.created_success'));
        } catch (RuntimeException|LogicException $exception) {
            return back()
                ->withErrors(['booking' => $exception->getMessage()])
                ->withInput();
        }
    }

    public function index(Request $request, CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get();

        abort_unless($tenant !== null, 404);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:pending,confirmed,completed,cancelled,rescheduled,no_show'],
            'payment_status' => ['nullable', 'string', 'in:unpaid,partially_paid,paid,refunded'],
            'service_id' => [
                'nullable',
                'integer',
                Rule::exists('services', 'id')->where(fn ($query) => $query->where('tenant_id', $tenant->getKey())),
            ],
            'staff_id' => [
                'nullable',
                'integer',
                Rule::exists('staff_profiles', 'id')->where(fn ($query) => $query->where('tenant_id', $tenant->getKey())),
            ],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => [
                'nullable',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    $fromDate = $request->input('from_date');

                    if (
                        ! is_string($fromDate)
                        || ! is_string($value)
                        || preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate) !== 1
                        || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1
                    ) {
                        return;
                    }

                    if ($value < $fromDate) {
                        $fail(__('app.booking_ui.date_range_invalid'));
                    }
                },
            ],
        ]);

        $timezone = $this->timezone($tenant);
        $staffUserId = $request->user()?->hasRole('staff') ? $request->user()->getKey() : null;
        $ownStaffId = $staffUserId === null ? null : StaffProfile::query()->where('user_id', $staffUserId)->value('id');

        $bookings = Booking::query()
            ->with([
                'customer:id,name,phone,email',
                'service:id,name,price_minor,currency,duration_minutes',
                'staff:id,display_name',
            ])
            ->when($validated['search'] ?? null, function ($query, string $search): void {
                $pattern = '%'.$search.'%';

                $query->where(function ($query) use ($pattern): void {
                    $query
                        ->where('booking_reference', 'like', $pattern)
                        ->orWhere('notes', 'like', $pattern)
                        ->orWhere('service_name_snapshot->en', 'like', $pattern)
                        ->orWhere('service_name_snapshot->ar', 'like', $pattern)
                        ->orWhereHas('customer', function ($query) use ($pattern): void {
                            $query
                                ->where('name', 'like', $pattern)
                                ->orWhere('phone', 'like', $pattern)
                                ->orWhere('email', 'like', $pattern);
                        })
                        ->orWhereHas('service', function ($query) use ($pattern): void {
                            $query
                                ->where('name->en', 'like', $pattern)
                                ->orWhere('name->ar', 'like', $pattern);
                        })
                        ->orWhereHas('staff', fn ($query) => $query->where('display_name', 'like', $pattern));
                });
            })
            ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($validated['payment_status'] ?? null, fn ($query, string $paymentStatus) => $query->where('payment_status', $paymentStatus))
            ->when($validated['service_id'] ?? null, fn ($query, int $serviceId) => $query->where('service_id', $serviceId))
            ->when($ownStaffId !== null, fn ($query) => $query->where('staff_id', $ownStaffId))
            ->when($ownStaffId === null, function ($query) use ($staffUserId): void {
                if ($staffUserId !== null) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->when($ownStaffId === null, fn ($query) => $query->when($validated['staff_id'] ?? null, fn ($query, int $staffId) => $query->where('staff_id', $staffId)))
            ->when($validated['from_date'] ?? null, function ($query, string $date) use ($timezone): void {
                $start = CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->startOfDay()->utc();

                $query->where('starts_at', '>=', $start);
            })
            ->when($validated['to_date'] ?? null, function ($query, string $date) use ($timezone): void {
                $end = CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->addDay()->startOfDay()->utc();

                $query->where('starts_at', '<', $end);
            })
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('booking.management.index', [
            'tenant' => $tenant,
            'bookings' => $bookings,
            'statuses' => BookingStatus::cases(),
            'services' => Service::query()
                ->orderBy('id')
                ->get(['id', 'name']),
            'staff' => StaffProfile::query()
                ->orderBy('display_name')
                ->get(['id', 'display_name']),
            'timezone' => $timezone,
        ]);
    }

    public function show(Tenant $tenant, Booking $booking, CurrentTenant $currentTenant): View
    {
        $activeTenant = $currentTenant->get();
        abort_unless($activeTenant !== null, 404);

        $this->authorizeStaffBooking($booking);

        $booking->load([
            'customer',
            'service',
            'staff',
            'payments' => fn ($query) => $query->latest('id'),
            'cashMovements' => fn ($query) => $query->with('recordedBy')->latest('recorded_at'),
            'statusHistory' => fn ($query) => $query->with('changedBy')->latest('created_at'),
        ]);

        $cashLedger = app(BookingCashCommissionLedger::class);
        $cashNetCollectedMinor = $cashLedger->netCollectedForBooking($booking);
        $cashRemainingMinor = max(
            0,
            (int) ($booking->service_price_minor_snapshot ?? 0) - $cashNetCollectedMinor,
        );
        $cashAllocation = BookingCommissionAllocation::query()
            ->where('booking_id', $booking->getKey())
            ->first();

        return view('booking.management.show', [
            'tenant' => $activeTenant,
            'booking' => $booking,
            'timezone' => $this->timezone($activeTenant),
            'staffMembers' => StaffProfile::query()->where('status', 'active')->orderBy('display_name')->get(['id', 'display_name']),
            'cashNetCollectedMinor' => $cashNetCollectedMinor,
            'cashRemainingMinor' => $cashRemainingMinor,
            'cashCommissionDueMinor' => $cashAllocation !== null
                ? $cashLedger->commissionDue($cashAllocation, $cashNetCollectedMinor)
                : 0,
        ]);
    }

    public function reschedule(
        RescheduleBookingRequest $request,
        Tenant $tenant,
        Booking $booking,
        RescheduleBooking $rescheduleBooking,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $this->authorizeStaffBooking($booking);

        try {
            $tenant = $currentTenant->get() ?? $tenant;
            $timezone = $this->timezone($tenant);
            $staff = $request->filled('staff_id')
                ? StaffProfile::query()->findOrFail($request->integer('staff_id'))
                : null;
            $startsAt = CarbonImmutable::createFromFormat(
                'Y-m-d H:i',
                $request->validated('date').' '.$request->validated('time'),
                $timezone,
            );

            $rescheduleBooking->handle($booking, $startsAt, $staff);

            return to_route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $booking])->with('status', __('app.booking_ui.rescheduled_success'));
        } catch (RuntimeException|LogicException $exception) {
            return back()->withErrors(['reschedule' => $exception->getMessage()])->withInput();
        }
    }

    private function authorizeStaffBooking(Booking $booking): void
    {
        $user = auth()->user();

        if ($user?->hasRole('staff')) {
            abort_unless(
                (int) $booking->staff?->user_id === (int) $user->getKey(),
                403,
            );
        }
    }

    public function status(
        UpdateBookingStatusRequest $request,
        Tenant $tenant,
        Booking $booking,
        UpdateBookingStatus $updateBookingStatus,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $this->authorizeStaffBooking($booking);

        $status = BookingStatus::from($request->validated('status'));

        $permission = match ($status) {
            BookingStatus::Cancelled => 'bookings.cancel',
            BookingStatus::Completed, BookingStatus::NoShow => 'bookings.complete',
            default => 'bookings.update',
        };

        abort_unless($request->user()?->can($permission), 403);

        try {
            $updateBookingStatus->handle(
                $booking,
                $status,
                $request->validated('reason'),
            );
        } catch (RuntimeException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return to_route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $booking])
            ->with('status', __('app.booking_ui.status_updated'));
    }
    private function timezone(Tenant $tenant): string
    {
        $profileTimezone = trim((string) data_get($tenant->profile, 'timezone'));

        return $profileTimezone !== ''
            ? $profileTimezone
            : (string) (config('app.timezone') ?: 'UTC');
    }
}
