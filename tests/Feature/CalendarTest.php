<?php

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Service\Models\Service;
use App\Domain\Staff\Enums\StaffStatus;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

afterEach(function (): void {
    setPermissionsTeamId(null);
    app(CurrentTenant::class)->clear();
});

function calendarTenant(string $slug): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => $slug, 'ar' => $slug],
        'timezone' => 'Africa/Cairo',
    ]);

    return $tenant;
}

function calendarUser(Tenant $tenant, string $email, bool $canView = true): User
{
    $user = User::factory()->create(['email' => $email]);

    TenantMembership::query()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'status' => MembershipStatus::Active,
        'is_primary' => true,
    ]);

    if ($canView) {
        setPermissionsTeamId($tenant->id);
        Permission::firstOrCreate([
            'name' => 'calendar.view',
            'guard_name' => 'web',
        ]);
        $role = Role::firstOrCreate([
            'name' => 'calendar-viewer',
            'guard_name' => 'web',
            'tenant_id' => $tenant->id,
        ]);
        $role->syncPermissions(['calendar.view']);
        $user->assignRole($role);
    }

    return $user;
}

function calendarBooking(Tenant $tenant, string $reference, string $localStart): Booking
{
    app(CurrentTenant::class)->set($tenant);

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Consultation', 'ar' => 'استشارة'],
        'price_minor' => 25000,
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
    ]);

    $phone = '010'.str_pad((string) (abs(crc32($reference)) % 100000000), 8, '0', STR_PAD_LEFT);

    $customer = Customer::query()->create([
        'name' => 'Calendar Customer',
        'phone' => $phone,
        'normalized_phone' => preg_replace('/\D+/', '', $phone),
    ]);

    $start = CarbonImmutable::parse($localStart, 'Africa/Cairo');
    $end = $start->addMinutes(30);

    return Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'starts_at' => $start->utc(),
        'ends_at' => $end->utc(),
        'block_ends_at' => $end->utc(),
        'status' => BookingStatus::Confirmed,
        'payment_status' => 'paid',
        'booking_reference' => $reference,
    ]);
}

test('calendar falls back to the application timezone when the workspace timezone is empty', function (): void {
    $tenant = calendarTenant('calendar-timezone-fallback');
    $profile = BusinessProfile::query()->firstOrFail();
    $profile->update(['timezone' => '']);
    $user = calendarUser($tenant, 'calendar-timezone-fallback@example.com');
    $expectedTimezone = (string) (config('app.timezone') ?: 'UTC');

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', ['tenant' => $tenant->slug, 'date' => '2026-09-28']))
        ->assertOk()
        ->assertViewHas('timezone', $expectedTimezone)
        ->assertSee('br-calendar-meta', false)
        ->assertSee($expectedTimezone);
});

test('authorized user can open the monthly calendar', function (): void {
    $tenant = calendarTenant('calendar-open');
    $user = calendarUser($tenant, 'calendar-open@example.com');
    $booking = calendarBooking($tenant, 'BR-CAL-OPEN', '2026-09-28 10:00');

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', ['tenant' => $tenant->slug, 'month' => '2026-09']))
        ->assertOk()
        ->assertSee('BR-CAL-OPEN')
        ->assertSee('Calendar Customer')
        ->assertSee('10:00')
        ->assertSee('Consultation')
        ->assertSee('br-direction-arrow')
        ->assertSee('br-calendar-month-compact', false)
        ->assertSee('br-calendar-month-desktop', false)
        ->assertSee('data-calendar-period-bookings', false)
        ->assertSee(__('app.calendar_ui.mobile_month_hint'))
        ->assertDontSee('href="'.route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $booking]).'"', false);
});

test('calendar day view renders the booking for its local start date', function (): void {
    $tenant = calendarTenant('calendar-day-view');
    $user = calendarUser($tenant, 'calendar-day-view@example.com');
    calendarBooking($tenant, 'BR-CAL-DAY', '2026-09-28 10:00');

    $response = $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', [
            'tenant' => $tenant->slug,
            'view' => 'day',
            'date' => '2026-09-28',
        ]));

    $response->assertOk()
        ->assertViewHas('bookingsByDate', fn ($bookingsByDate): bool => $bookingsByDate->has('2026-09-28'))
        ->assertSee('BR-CAL-DAY')
        ->assertSee('Calendar Customer')
        ->assertSee('10:00');
});

test('calendar week view renders bookings for local dates in the week', function (): void {
    $tenant = calendarTenant('calendar-week-view');
    $user = calendarUser($tenant, 'calendar-week-view@example.com');
    calendarBooking($tenant, 'BR-CAL-WEEK', '2026-09-28 10:00');

    $response = $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', [
            'tenant' => $tenant->slug,
            'view' => 'week',
            'date' => '2026-09-28',
        ]));

    $response->assertOk()
        ->assertViewHas('bookingsByDate', fn ($bookingsByDate): bool => $bookingsByDate->has('2026-09-28'))
        ->assertSee('Calendar Customer')
        ->assertSee('10:00')
        ->assertSee('br-calendar-week-compact', false)
        ->assertSee('br-calendar-week-desktop', false);
});

test('calendar filters by service and status', function (): void {
    $tenant = calendarTenant('calendar-filter');
    $user = calendarUser($tenant, 'calendar-filter@example.com');
    $booking = calendarBooking($tenant, 'BR-CAL-FILTER', '2026-09-28 10:00');

    app(CurrentTenant::class)->set($tenant);
    $service = Service::query()->firstOrFail();

    $other = calendarBooking($tenant, 'BR-CAL-OTHER', '2026-09-29 11:00');
    $other->update(['status' => BookingStatus::Cancelled]);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', [
            'tenant' => $tenant->slug,
            'month' => '2026-09',
            'service_id' => $service->id,
            'status' => 'confirmed',
        ]))
        ->assertOk()
        ->assertSee($booking->booking_reference)
        ->assertDontSee($other->booking_reference);
});

test('calendar is tenant isolated', function (): void {
    $tenantA = calendarTenant('calendar-a');
    $userA = calendarUser($tenantA, 'calendar-a@example.com');
    $bookingA = calendarBooking($tenantA, 'BR-CAL-A', '2026-09-28 10:00');

    $tenantB = calendarTenant('calendar-b');
    $bookingB = calendarBooking($tenantB, 'BR-CAL-B', '2026-09-28 11:00');

    $this->actingAs($userA)
        ->withSession(['tenant_id' => $tenantA->id])
        ->get(route('calendar.index', ['tenant' => $tenantA->slug, 'month' => '2026-09']))
        ->assertOk()
        ->assertSee($bookingA->booking_reference)
        ->assertDontSee($bookingB->booking_reference);
});

test('month navigation advances and retreats by a full month for end-of-month dates', function (): void {
    $tenant = calendarTenant('calendar-month-navigation');
    $user = calendarUser($tenant, 'calendar-month-navigation@example.com');

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', [
            'tenant' => $tenant->slug,
            'view' => 'month',
            'date' => '2026-01-31',
        ]))
        ->assertOk()
        ->assertSee(e(route('calendar.index', [
            'tenant' => $tenant->slug,
            'view' => 'month',
            'date' => '2025-12-01',
        ])), false)
        ->assertSee(e(route('calendar.index', [
            'tenant' => $tenant->slug,
            'view' => 'month',
            'date' => '2026-02-01',
        ])), false);
});

test('calendar navigation preserves active filters', function (): void {
    $tenant = calendarTenant('calendar-navigation-filters');
    $user = calendarUser($tenant, 'calendar-navigation-filters@example.com');
    $booking = calendarBooking($tenant, 'BR-CAL-NAV-FILTER', '2026-09-28 10:00');
    $today = CarbonImmutable::now('Africa/Cairo')->toDateString();

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', [
            'tenant' => $tenant->slug,
            'view' => 'month',
            'date' => '2026-09-28',
            'service_id' => $booking->service_id,
            'status' => 'confirmed',
        ]))
        ->assertOk()
        ->assertSee(e(route('calendar.index', [
            'tenant' => $tenant->slug,
            'view' => 'month',
            'date' => $today,
            'service_id' => $booking->service_id,
            'status' => 'confirmed',
        ])), false)
        ->assertSee(e(route('calendar.index', [
            'tenant' => $tenant->slug,
            'view' => 'day',
            'date' => '2026-09-28',
            'service_id' => $booking->service_id,
            'status' => 'confirmed',
        ])), false);
});

test('calendar filters reject service and staff records from another workspace', function (): void {
    $tenantA = calendarTenant('calendar-filter-scope-a');
    $userA = calendarUser($tenantA, 'calendar-filter-scope-a@example.com');

    $tenantB = calendarTenant('calendar-filter-scope-b');
    $foreignBooking = calendarBooking($tenantB, 'BR-CAL-FOREIGN-FILTER', '2026-09-28 10:00');
    $foreignStaffUser = User::factory()->create(['email' => 'calendar-foreign-staff@example.com']);
    $foreignStaff = StaffProfile::query()->create([
        'user_id' => $foreignStaffUser->id,
        'display_name' => 'Foreign Workspace Staff',
        'status' => StaffStatus::Active,
    ]);

    $this->actingAs($userA)
        ->withSession(['tenant_id' => $tenantA->id])
        ->get(route('calendar.index', [
            'tenant' => $tenantA->slug,
            'date' => '2026-09-28',
            'service_id' => $foreignBooking->service_id,
        ]))
        ->assertSessionHasErrors('service_id');

    $this->actingAs($userA)
        ->withSession(['tenant_id' => $tenantA->id])
        ->get(route('calendar.index', [
            'tenant' => $tenantA->slug,
            'date' => '2026-09-28',
            'staff_id' => $foreignStaff->getKey(),
        ]))
        ->assertSessionHasErrors('staff_id');
});

test('calendar requires calendar permission', function (): void {
    $tenant = calendarTenant('calendar-forbidden');
    $user = calendarUser($tenant, 'calendar-forbidden@example.com', false);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('calendar.index', ['tenant' => $tenant->slug, 'month' => '2026-09']))
        ->assertForbidden();
});
