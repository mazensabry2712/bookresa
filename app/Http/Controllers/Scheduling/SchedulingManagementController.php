<?php

namespace App\Http\Controllers\Scheduling;

use App\Domain\Scheduling\Actions\AddBusinessBreak;
use App\Domain\Scheduling\Actions\AddStaffAvailability;
use App\Domain\Scheduling\Actions\AddStaffDayOff;
use App\Domain\Scheduling\Actions\RemoveBusinessBreak;
use App\Domain\Scheduling\Actions\RemoveBusinessHoliday;
use App\Domain\Scheduling\Actions\RemoveSpecialWorkingHour;
use App\Domain\Scheduling\Actions\RemoveStaffAvailability;
use App\Domain\Scheduling\Actions\RemoveStaffDayOff;
use App\Domain\Scheduling\Actions\SetBusinessWorkingHours;
use App\Domain\Scheduling\Actions\SetStaffWorkingHours;
use App\Domain\Scheduling\Actions\UpsertBusinessHoliday;
use App\Domain\Scheduling\Actions\UpsertSpecialWorkingHour;
use App\Domain\Scheduling\Models\BusinessBreak;
use App\Domain\Scheduling\Models\BusinessHoliday;
use App\Domain\Scheduling\Models\BusinessWorkingHour;
use App\Domain\Scheduling\Models\SpecialWorkingHour;
use App\Domain\Scheduling\Models\StaffAvailability;
use App\Domain\Scheduling\Models\StaffDayOff;
use App\Domain\Scheduling\Models\StaffWorkingHour;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Http\Requests\Scheduling\StoreBusinessBreakRequest;
use App\Http\Requests\Scheduling\StoreBusinessHolidayRequest;
use App\Http\Requests\Scheduling\StoreSpecialWorkingHourRequest;
use App\Http\Requests\Scheduling\StoreStaffAvailabilityRequest;
use App\Http\Requests\Scheduling\StoreStaffDayOffRequest;
use App\Http\Requests\Scheduling\BulkUpdateStaffWorkingHoursRequest;
use App\Http\Requests\Scheduling\UpdateBusinessWorkingHoursRequest;
use App\Http\Requests\Scheduling\UpdateStaffWorkingHoursRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

final class SchedulingManagementController
{
    public function index(Request $request, CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get();

        abort_unless($tenant !== null, 404);

        $timezone = trim((string) data_get($tenant->profile, 'timezone'));
        $timezone = $timezone !== '' ? $timezone : (string) config('app.timezone', 'UTC');
        $today = CarbonImmutable::now($timezone)->toDateString();

        $staffMembers = StaffProfile::query()
            ->with(['user', 'workingHours'])
            ->orderBy('display_name')
            ->get();

        $selectedStaff = null;

        if ($request->filled('staff')) {
            $selectedStaff = StaffProfile::query()
                ->with(['workingHours', 'daysOff', 'availability'])
                ->findOrFail($request->integer('staff'));
        } elseif ($staffMembers->isNotEmpty()) {
            $selectedStaff = StaffProfile::query()
                ->with(['workingHours', 'daysOff', 'availability'])
                ->find($staffMembers->first()->getKey());
        }

        return view('scheduling.index', [
            'tenant' => $tenant,
            'today' => $today,
            'timezone' => $timezone,
            'businessHours' => BusinessWorkingHour::query()
                ->orderBy('day_of_week')
                ->get()
                ->keyBy(fn (BusinessWorkingHour $hour): int => $hour->day_of_week->value),
            'businessBreaks' => BusinessBreak::query()
                ->orderBy('day_of_week')
                ->orderBy('starts_at')
                ->get(),
            'businessHolidays' => BusinessHoliday::query()
                ->whereDate('holiday_date', '>=', $today)
                ->orderBy('holiday_date')
                ->limit(30)
                ->get(),
            'specialWorkingHours' => SpecialWorkingHour::query()
                ->whereDate('work_date', '>=', $today)
                ->orderBy('work_date')
                ->limit(30)
                ->get(),
            'staffMembers' => $staffMembers,
            'selectedStaff' => $selectedStaff,
            'selectedStaffHours' => $selectedStaff?->workingHours
                ->keyBy(fn (StaffWorkingHour $hour): int => $hour->day_of_week->value)
                ?? collect(),
            'selectedStaffDaysOff' => $selectedStaff?->daysOff
                ->sortBy('starts_on')
                ->values()
                ?? collect(),
            'selectedStaffAvailability' => $selectedStaff?->availability
                ->sortBy(fn (StaffAvailability $availability): string => $availability->available_date->format('Y-m-d').' '.(string) $availability->starts_at)
                ->values()
                ?? collect(),
        ]);
    }

    public function updateBusinessHours(
        UpdateBusinessWorkingHoursRequest $request,
        Tenant $tenant,
        SetBusinessWorkingHours $action,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        try {
            $hours = array_values($request->validated('hours'));
            $tenant = $currentTenant->get() ?? $tenant;
            $onboardingCompleted = (bool) data_get($tenant->settings, 'onboarding.completed', false);
            $allDaysClosed = collect($hours)->every(fn (array $hour): bool => (bool) ($hour['is_closed'] ?? false));

            if ($onboardingCompleted === false && $allDaysClosed) {
                return back()
                    ->withErrors(['schedule' => __('app.scheduling_ui.at_least_one_open_day')])
                    ->withInput();
            }

            $action->handle($hours);

            if ($onboardingCompleted === false) {
                $hasServices = $tenant->services()->exists();
                $nextStep = $hasServices ? 'staff' : 'services';
                $settings = $tenant->settings ?? [];
                data_set($settings, 'onboarding.step', $nextStep);
                $tenant->forceFill(['settings' => $settings])->save();

                return $hasServices
                    ? to_route('staff.index', ['tenant' => $tenant->slug])->with('status', __('app.scheduling_ui.business_hours_updated'))
                    : to_route('services.index', ['tenant' => $tenant->slug])->with('status', __('app.scheduling_ui.business_hours_updated'));
            }

            return to_route('scheduling.index', ['tenant' => $tenant->slug, 'panel' => 'business-hours'])->with('status', __('app.scheduling_ui.business_hours_updated'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function storeBreak(
        StoreBusinessBreakRequest $request,
        Tenant $tenant,
        AddBusinessBreak $action,
    ): RedirectResponse {
        try {
            $action->handle($request->validated());

            return to_route('scheduling.index', ['tenant' => $tenant->slug, 'panel' => 'business-exceptions'])->with('status', __('app.scheduling_ui.break_added'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function destroyBreak(
        Tenant $tenant,
        BusinessBreak $break,
        RemoveBusinessBreak $action,
    ): RedirectResponse {
        try {
            $action->handle($break);

            return to_route('scheduling.index', ['tenant' => $tenant->slug, 'panel' => 'business-exceptions'])->with('status', __('app.scheduling_ui.break_removed'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function storeHoliday(
        StoreBusinessHolidayRequest $request,
        Tenant $tenant,
        UpsertBusinessHoliday $action,
    ): RedirectResponse {
        try {
            $action->handle($request->validated());

            return to_route('scheduling.index', ['tenant' => $tenant->slug, 'panel' => 'business-exceptions'])->with('status', __('app.scheduling_ui.holiday_saved'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function destroyHoliday(
        Tenant $tenant,
        BusinessHoliday $holiday,
        RemoveBusinessHoliday $action,
    ): RedirectResponse {
        try {
            $action->handle($holiday);

            return to_route('scheduling.index', ['tenant' => $tenant->slug, 'panel' => 'business-exceptions'])->with('status', __('app.scheduling_ui.holiday_removed'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function storeSpecialWorkingHour(
        StoreSpecialWorkingHourRequest $request,
        Tenant $tenant,
        UpsertSpecialWorkingHour $action,
    ): RedirectResponse {
        try {
            $action->handle($request->validated());

            return to_route('scheduling.index', ['tenant' => $tenant->slug, 'panel' => 'business-exceptions'])->with('status', __('app.scheduling_ui.special_hours_saved'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function destroySpecialWorkingHour(
        Tenant $tenant,
        SpecialWorkingHour $specialWorkingHour,
        RemoveSpecialWorkingHour $action,
    ): RedirectResponse {
        try {
            $action->handle($specialWorkingHour);

            return to_route('scheduling.index', ['tenant' => $tenant->slug, 'panel' => 'business-exceptions'])->with('status', __('app.scheduling_ui.special_hours_removed'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function updateStaffHours(
        UpdateStaffWorkingHoursRequest $request,
        Tenant $tenant,
        StaffProfile $staff,
        SetStaffWorkingHours $action,
    ): RedirectResponse {
        try {
            $action->handle($staff, array_values($request->validated('hours')));

            return $this->staffRedirect($tenant, $staff)->with('status', __('app.scheduling_ui.staff_hours_updated'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function bulkUpdateStaffHours(
        BulkUpdateStaffWorkingHoursRequest $request,
        Tenant $tenant,
        SetStaffWorkingHours $action,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $tenantId = $currentTenant->idOrFail();
        abort_unless((int) $tenant->getKey() === $tenantId, 404);

        $validated = $request->validated();
        $staffIds = array_values(array_unique(array_map('intval', $validated['staff_ids'])));
        $staffMembers = StaffProfile::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $staffIds)
            ->get();

        if ($staffMembers->count() !== count($staffIds)) {
            return back()
                ->withErrors(['staff_ids' => __('app.scheduling_ui.choose_staff_for_bulk')])
                ->withInput();
        }

        $hours = array_values($validated['hours']);

        try {
            DB::transaction(function () use ($staffMembers, $hours, $action): void {
                foreach ($staffMembers as $staffMember) {
                    $action->handle($staffMember, $hours);
                }
            });
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }

        return to_route('scheduling.index', ['tenant' => $tenant->slug, 'panel' => 'staff-schedule'])
            ->with('status', __('app.scheduling_ui.bulk_staff_hours_updated', ['count' => $staffMembers->count()]));
    }

    public function storeDayOff(
        StoreStaffDayOffRequest $request,
        Tenant $tenant,
        StaffProfile $staff,
        AddStaffDayOff $action,
    ): RedirectResponse {
        try {
            $action->handle($staff, $request->validated());

            return $this->staffRedirect($tenant, $staff, true)->with('status', __('app.scheduling_ui.staff_day_off_added'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function destroyDayOff(
        Tenant $tenant,
        StaffProfile $staff,
        StaffDayOff $dayOff,
        RemoveStaffDayOff $action,
    ): RedirectResponse {
        abort_unless((int) $dayOff->staff_id === (int) $staff->getKey(), 404);

        try {
            $action->handle($dayOff);

            return $this->staffRedirect($tenant, $staff, true)->with('status', __('app.scheduling_ui.staff_day_off_removed'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function storeAvailability(
        StoreStaffAvailabilityRequest $request,
        Tenant $tenant,
        StaffProfile $staff,
        AddStaffAvailability $action,
    ): RedirectResponse {
        try {
            $action->handle($staff, $request->validated());

            return $this->staffRedirect($tenant, $staff, true)->with('status', __('app.scheduling_ui.staff_availability_added'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    public function destroyAvailability(
        Tenant $tenant,
        StaffProfile $staff,
        StaffAvailability $availability,
        RemoveStaffAvailability $action,
    ): RedirectResponse {
        abort_unless((int) $availability->staff_id === (int) $staff->getKey(), 404);

        try {
            $action->handle($availability);

            return $this->staffRedirect($tenant, $staff, true)->with('status', __('app.scheduling_ui.staff_availability_removed'));
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()])->withInput();
        }
    }

    private function staffRedirect(Tenant $tenant, StaffProfile $staff, bool $showExceptions = false): RedirectResponse
    {
        $parameters = [
            'tenant' => $tenant->slug,
            'staff' => $staff->getKey(),
            'panel' => 'staff-schedule',
        ];

        if ($showExceptions) {
            $parameters['staff_exceptions'] = 1;
        }

        return to_route('scheduling.index', $parameters);
    }
}
