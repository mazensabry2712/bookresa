<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Service\Models\Service;
use App\Domain\Staff\Actions\AddStaffMember;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

function staffWorkspaceOwner(string $name = 'Staff Workspace Owner'): array
{
    $user = User::factory()->create([
        'name' => $name,
    ]);

    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($user, $type, [
        'name' => 'Staff Clinic',
        'name_en' => 'Staff Clinic',
        'name_ar' => 'عيادة الموظفين',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    $settings = $tenant->settings ?? [];
    data_set($settings, 'onboarding.step', 'ready');
    data_set($settings, 'onboarding.completed', true);
    $tenant->forceFill(['settings' => $settings])->save();

    app(CurrentTenant::class)->set($tenant);

    $plan = Plan::query()->create([
        'name' => ['en' => 'Test Core Plan'],
        'description' => ['en' => 'Test core plan'],
        'price_minor' => 0,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 100,
        'additional_customer_price_minor' => 0,
        'trial_days' => 0,
        'is_active' => true,
    ]);

    $subscription = app(CreateSubscription::class)->handle(
        $plan,
        CarbonImmutable::now(),
    );

    $subscription->forceFill([
        'payment_status' => PaymentStatus::Paid,
        'end_at' => CarbonImmutable::now()->addMonth(),
        'pricing_snapshot' => ['modules' => []],
    ])->save();

    return [$user, $tenant];
}

function staffService(Tenant $tenant, string $name): Service
{
    app(CurrentTenant::class)->set($tenant);

    return app(CreateService::class)->handle([
        'name' => ['en' => $name, 'ar' => $name],
        'price_minor' => 10000,
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
        'currency' => 'EGP',
    ]);
}

test('owner can add a staff member and assign services through workspace ui', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner();
    $staffUser = User::factory()->create([
        'name' => 'Dr. Staff',
        'email' => 'staff@example.com',
    ]);

    $serviceA = staffService($tenant, 'Consultation');
    $serviceB = staffService($tenant, 'Follow up');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Staff members')
        ->assertSee('create=1', false)
        ->assertDontSee('name="email"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug, 'create' => 1]))
        ->assertOk()
        ->assertSee('id="staff-form"', false)
        ->assertSee('name="email"', false)
        ->assertDontSee('id="staff-search"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->post(route('staff.store', ['tenant' => $tenant->slug, 'create' => 1]), [
            'email' => $staffUser->email,
            'display_name' => 'Dr. Staff',
            'phone' => '01012345678',
            'job_title' => 'Doctor',
            'role' => 'staff',
            'services' => [$serviceA->id],
        ])
        ->assertRedirect(route('staff.index', ['tenant' => $tenant->slug]));

    app(CurrentTenant::class)->set($tenant);
    setPermissionsTeamId($tenant->id);

    $staff = StaffProfile::query()->with('services')->where('user_id', $staffUser->id)->firstOrFail();

    expect($staff->display_name)->toBe('Dr. Staff')
        ->and($staff->phone)->toBe('01012345678')
        ->and($staff->services->pluck('id')->all())->toBe([$serviceA->id])
        ->and($staff->user->hasRole('staff'))->toBeTrue();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug, 'edit' => $staff->id]))
        ->assertOk()
        ->assertSee('id="staff-form"', false)
        ->assertSee('value="Dr. Staff"', false)
        ->assertSee('staff@example.com')
        ->assertDontSee('id="staff-search"', false)
        ->assertDontSee('name="email"', false);

    unset($serviceB);
});

test('failed staff creation stays in the dedicated form and preserves attempted values', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner('Staff Create Validation Owner');
    $existingUser = User::factory()->create([
        'email' => 'already-staff@example.com',
        'name' => 'Existing Staff',
    ]);

    app(CurrentTenant::class)->set($tenant);
    app(AddStaffMember::class)->handle($existingUser, 'staff', [
        'display_name' => 'Existing Staff',
    ]);

    $response = $this->followingRedirects()
        ->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from(route('staff.index', ['tenant' => $tenant->slug, 'create' => 1]))
        ->post(route('staff.store', ['tenant' => $tenant->slug, 'create' => 1]), [
            '_form' => 'staff-create',
            'email' => $existingUser->email,
            'display_name' => 'Attempted Duplicate Staff',
            'phone' => '01011112222',
            'job_title' => 'Attempted title',
            'role' => 'staff',
            'services' => [],
        ]);

    $response->assertOk()
        ->assertSee('id="staff-form"', false)
        ->assertSee('value="already-staff@example.com"', false)
        ->assertSee('value="Attempted Duplicate Staff"', false)
        ->assertSee(__('app.staff_ui.already_staff'))
        ->assertDontSee('id="staff-search"', false);

    app(CurrentTenant::class)->set($tenant);

    expect(StaffProfile::query()->where('user_id', $existingUser->id)->count())->toBe(1);
});

test('staff list can search and filter by status', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner();
    $activeUser = User::factory()->create(['email' => 'alpha@example.com', 'name' => 'Active Staff']);
    $inactiveUser = User::factory()->create(['email' => 'beta@example.com', 'name' => 'Inactive Staff']);

    app(CurrentTenant::class)->set($tenant);
    app(AddStaffMember::class)->handle($activeUser, 'staff', ['display_name' => 'Active Staff']);
    $inactive = app(AddStaffMember::class)->handle($inactiveUser, 'staff', ['display_name' => 'Inactive Staff']);
    $inactive->forceFill(['status' => 'inactive'])->save();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug, 'search' => 'alpha@example.com']))
        ->assertOk()
        ->assertSee('Active Staff')
        ->assertDontSee('Inactive Staff');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug, 'status' => 'inactive']))
        ->assertOk()
        ->assertSee('Inactive Staff')
        ->assertDontSee('Active Staff');
});

test('manager can update staff role status and service assignments', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner();
    $staffUser = User::factory()->create([
        'email' => 'manager-target@example.com',
    ]);
    $serviceA = staffService($tenant, 'Primary');
    $serviceB = staffService($tenant, 'Secondary');

    app(CurrentTenant::class)->set($tenant);
    $staff = app(AddStaffMember::class)->handle($staffUser, 'staff', [
        'display_name' => 'Initial Staff',
        'job_title' => 'Assistant',
    ]);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->put(route('staff.update', ['tenant' => $tenant->slug, 'staff' => $staff]), [
            'display_name' => 'Updated Staff',
            'phone' => '01111111111',
            'job_title' => 'Senior Assistant',
            'role' => 'manager',
            'status' => 'inactive',
            'services' => [$serviceB->id],
        ])
        ->assertRedirect(route('staff.index', ['tenant' => $tenant->slug]));

    app(CurrentTenant::class)->set($tenant);
    setPermissionsTeamId($tenant->id);

    $staff = $staff->fresh(['user', 'services']);

    expect($staff->display_name)->toBe('Updated Staff')
        ->and($staff->status->value)->toBe('inactive')
        ->and($staff->services->pluck('id')->all())->toBe([$serviceB->id])
        ->and($staff->user->hasRole('manager'))->toBeTrue()
        ->and(TenantMembership::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $staffUser->id)
            ->value('status'))
        ->toBe(MembershipStatus::Suspended);

    unset($serviceA);
});

test('staff management is tenant isolated', function (): void {
    [$ownerA, $tenantA] = staffWorkspaceOwner('Owner A');
    [$ownerB, $tenantB] = staffWorkspaceOwner('Owner B');
    $staffUserA = User::factory()->create(['email' => 'tenant-a-staff@example.com']);

    app(CurrentTenant::class)->set($tenantA);
    $staffA = app(AddStaffMember::class)->handle($staffUserA, 'staff');

    $this->actingAs($ownerB)->withSession(['tenant_id' => $tenantB->id])
        ->get(route('staff.index', ['tenant' => $tenantB->slug]))
        ->assertOk()
        ->assertDontSee('tenant-a-staff@example.com');

    $this->actingAs($ownerB)->withSession(['tenant_id' => $tenantB->id])
        ->get(route('staff.index', ['tenant' => $tenantB->slug, 'edit' => $staffA->id]))
        ->assertNotFound();

    $this->actingAs($ownerB)->withSession(['tenant_id' => $tenantB->id])
        ->put(route('staff.update', ['tenant' => $tenantB->slug, 'staff' => $staffA]), [
            'display_name' => 'Cross Tenant',
            'phone' => '',
            'job_title' => '',
            'role' => 'staff',
            'status' => 'active',
            'services' => [],
        ])
        ->assertNotFound();

    unset($ownerA);
});

test('receptionist cannot access or manage staff', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner();
    $receptionist = User::factory()->create(['email' => 'receptionist@example.com']);

    app(CurrentTenant::class)->set($tenant);
    $receptionistProfile = app(AddStaffMember::class)->handle($receptionist, 'receptionist');

    $this->actingAs($receptionist)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    $this->actingAs($receptionist)->withSession(['tenant_id' => $tenant->id])
        ->post(route('staff.store', ['tenant' => $tenant->slug]), [
            'email' => User::factory()->create()->email,
            'role' => 'staff',
        ])
        ->assertForbidden();

    $this->actingAs($receptionist)->withSession(['tenant_id' => $tenant->id])
        ->patch(route('staff.status', ['tenant' => $tenant->slug, 'staff' => $receptionistProfile]), [
            'status' => 'inactive',
        ])
        ->assertForbidden();

    unset($owner);
});

test('staff view-only access cannot open create or edit forms', function (): void {
    [, $tenant] = staffWorkspaceOwner('Staff View Only Owner');

    $viewer = User::factory()->create([
        'name' => 'Staff Catalog Viewer',
        'email' => 'staff-catalog-viewer@example.com',
    ]);
    $target = User::factory()->create([
        'name' => 'Visible Staff Member',
        'email' => 'visible-staff@example.com',
    ]);

    app(CurrentTenant::class)->set($tenant);
    app(AddStaffMember::class)->handle($viewer, 'staff', [
        'display_name' => 'Staff Catalog Viewer',
    ]);
    $targetProfile = app(AddStaffMember::class)->handle($target, 'staff', [
        'display_name' => 'Visible Staff Member',
    ]);

    setPermissionsTeamId($tenant->id);
    $viewer->givePermissionTo('staff.view');
    setPermissionsTeamId(null);

    $this->actingAs($viewer)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('visible-staff@example.com')
        ->assertSee(__('app.staff_ui.view_only'))
        ->assertDontSee('create=1', false)
        ->assertDontSee('edit='.$targetProfile->id, false)
        ->assertDontSee('id="staff-form"', false);

    $this->actingAs($viewer)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug, 'create' => 1]))
        ->assertOk()
        ->assertSee('visible-staff@example.com')
        ->assertSee(__('app.staff_ui.view_only'))
        ->assertDontSee('id="staff-form"', false);

    $this->actingAs($viewer)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug, 'edit' => $targetProfile->id]))
        ->assertOk()
        ->assertSee('visible-staff@example.com')
        ->assertSee(__('app.staff_ui.view_only'))
        ->assertSee(__('app.staff_ui.edit_unavailable'))
        ->assertDontSee('id="staff-form"', false)
        ->assertDontSee('/status', false);
});

test('same user can be staff in multiple tenants without moving their profile', function (): void {
    [$ownerA, $tenantA] = staffWorkspaceOwner('Owner A');
    [$ownerB, $tenantB] = staffWorkspaceOwner('Owner B');
    $sharedUser = User::factory()->create(['email' => 'shared@example.com']);

    app(CurrentTenant::class)->set($tenantA);
    $staffA = app(AddStaffMember::class)->handle($sharedUser, 'manager', [
        'display_name' => 'Tenant A Staff',
    ]);

    app(CurrentTenant::class)->set($tenantB);
    $staffB = app(AddStaffMember::class)->handle($sharedUser, 'receptionist', [
        'display_name' => 'Tenant B Staff',
    ]);

    expect($staffA->tenant_id)->toBe($tenantA->id)
        ->and($staffB->tenant_id)->toBe($tenantB->id)
        ->and($staffA->id)->not->toBe($staffB->id)
        ->and(StaffProfile::withoutGlobalScopes()->where('user_id', $sharedUser->id)->count())->toBe(2);

    setPermissionsTeamId($tenantA->id);
    $sharedUser->unsetRelation('roles')->unsetRelation('permissions');
    expect($sharedUser->hasRole('manager'))->toBeTrue()
        ->and($sharedUser->hasRole('receptionist'))->toBeFalse();

    setPermissionsTeamId($tenantB->id);
    $sharedUser->unsetRelation('roles')->unsetRelation('permissions');
    expect($sharedUser->hasRole('receptionist'))->toBeTrue()
        ->and($sharedUser->hasRole('manager'))->toBeFalse();

    unset($ownerA, $ownerB);
});

test('workspace owner cannot be added as staff', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner();

    app(CurrentTenant::class)->set($tenant);

    expect(fn () => app(AddStaffMember::class)->handle($owner, 'staff'))
        ->toThrow(RuntimeException::class);
});

test('staff management paginates large staff lists', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner('Pagination Owner');

    app(CurrentTenant::class)->set($tenant);

    for ($i = 1; $i <= 21; $i++) {
        $user = User::factory()->create([
            'email' => 'pagination-staff-'.$i.'@example.com',
            'name' => 'Pagination Staff '.$i,
        ]);

        app(AddStaffMember::class)->handle($user, 'staff', [
            'display_name' => 'Pagination Staff '.$i,
        ]);
    }

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Pagination Staff 21')
        ->assertDontSee('>Pagination Staff 1<', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug, 'page' => 2]))
        ->assertOk()
        ->assertSee('Pagination Staff 1');
});

test('failed staff updates keep attempted values in the correct editor only', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner('Staff Form Owner');
    $staffUser = User::factory()->create(['email' => 'form-target@example.com']);

    app(CurrentTenant::class)->set($tenant);
    $staff = app(AddStaffMember::class)->handle($staffUser, 'staff', [
        'display_name' => 'Original Staff Name',
        'job_title' => 'Original title',
    ]);

    [$otherOwner, $otherTenant] = staffWorkspaceOwner('Other Staff Form Owner');
    $foreignService = staffService($otherTenant, 'Foreign service');

    $response = $this->followingRedirects()
        ->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from(route('staff.index', ['tenant' => $tenant->slug, 'edit' => $staff->id]))
        ->put(route('staff.update', ['tenant' => $tenant->slug, 'staff' => $staff, 'edit' => $staff->id]), [
            '_form' => 'staff-update-'.$staff->id,
            'display_name' => 'Attempted Staff Name',
            'phone' => '01000000000',
            'job_title' => 'Attempted title',
            'role' => 'staff',
            'status' => 'inactive',
            'services' => [$foreignService->id],
        ]);

    $response->assertOk()
        ->assertSee('value="Attempted Staff Name"', false)
        ->assertSee('id="staff-form"', false)
        ->assertDontSee('id="staff-search"', false);

    $html = $response->getContent();
    $editorMarker = strpos($html, 'value="staff-update-'.$staff->id.'"');
    $attemptedValue = strpos($html, 'value="Attempted Staff Name"');

    expect(is_int($editorMarker))->toBeTrue()
        ->and(is_int($attemptedValue))->toBeTrue()
        ->and($attemptedValue)->toBeGreaterThan($editorMarker)
        ->and(substr_count($html, 'value="Attempted Staff Name"'))->toBe(1);

    app(CurrentTenant::class)->set($tenant);

    expect($staff->fresh()->display_name)->toBe('Original Staff Name')
        ->and($staff->fresh()->status->value)->toBe('active');

    unset($otherOwner);
});


test('staff overview shows tenant-scoped totals and preloads roles for staff cards', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner('Staff Overview Owner');

    $activeUser = User::factory()->create(['email' => 'overview-active@example.com']);
    $inactiveUser = User::factory()->create(['email' => 'overview-inactive@example.com']);

    app(CurrentTenant::class)->set($tenant);
    app(AddStaffMember::class)->handle($activeUser, 'manager', [
        'display_name' => 'Overview Active',
    ]);
    $inactive = app(AddStaffMember::class)->handle($inactiveUser, 'staff', [
        'display_name' => 'Overview Inactive',
    ]);
    $inactive->forceFill(['status' => 'inactive'])->save();

    [, $otherTenant] = staffWorkspaceOwner('Other Staff Overview Owner');
    $otherTenantUser = User::factory()->create(['email' => 'overview-other@example.com']);
    app(CurrentTenant::class)->set($otherTenant);
    app(AddStaffMember::class)->handle($otherTenantUser, 'staff', [
        'display_name' => 'Other Tenant Staff',
    ]);
    app(CurrentTenant::class)->set($tenant);

    $response = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', ['tenant' => $tenant->slug]));

    $response->assertOk()
        ->assertSee(__('app.staff_ui.team_overview'))
        ->assertSee(__('app.staff_ui.total_members'))
        ->assertSee(__('app.staff_ui.active_members'))
        ->assertSee(__('app.staff_ui.inactive_members'))
        ->assertSee(__('app.staff_ui.deactivate_staff'))
        ->assertSee(__('app.staff_ui.activate_staff'))
        ->assertSee('/staff/'.$inactive->id.'/status', false)
        ->assertSee('sm:grid-cols-3', false)
        ->assertSee('xl:grid-cols-2 2xl:grid-cols-3', false)
        ->assertViewHas('totalStaffCount', 2)
        ->assertViewHas('activeStaffCount', 1)
        ->assertViewHas('inactiveStaffCount', 1)
        ->assertViewHas('staffMembers', function ($staffMembers): bool {
            $first = $staffMembers->first();

            return $first instanceof StaffProfile
                && $first->relationLoaded('user')
                && $first->user->relationLoaded('roles')
                && $first->relationLoaded('services');
        });
});

test('staff status endpoint synchronizes the profile and workspace membership', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner('Staff Status Owner');
    $staffUser = User::factory()->create(['email' => 'status-target@example.com']);

    app(CurrentTenant::class)->set($tenant);
    $staff = app(AddStaffMember::class)->handle($staffUser, 'staff', [
        'display_name' => 'Status Target',
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->patch(route('staff.status', ['tenant' => $tenant->slug, 'staff' => $staff]), [
            'status' => 'inactive',
        ])
        ->assertRedirect();

    app(CurrentTenant::class)->set($tenant);

    expect($staff->fresh()->status->value)->toBe('inactive')
        ->and(TenantMembership::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $staffUser->id)
            ->value('status'))
        ->toBe(MembershipStatus::Suspended);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->patch(route('staff.status', ['tenant' => $tenant->slug, 'staff' => $staff]), [
            'status' => 'active',
        ])
        ->assertRedirect();

    app(CurrentTenant::class)->set($tenant);

    expect($staff->fresh()->status->value)->toBe('active')
        ->and(TenantMembership::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $staffUser->id)
            ->value('status'))
        ->toBe(MembershipStatus::Active);
});

test('staff search shows a dedicated empty state with a reset action', function (): void {
    [$owner, $tenant] = staffWorkspaceOwner('Staff Empty Search Owner');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('staff.index', [
            'tenant' => $tenant->slug,
            'search' => 'not-a-real-staff-member',
        ]))
        ->assertOk()
        ->assertSee(__('app.staff_ui.no_results'))
        ->assertSee(__('app.staff_ui.no_results_help'))
        ->assertSee(__('app.staff_ui.reset'))
        ->assertDontSee(__('app.staff_ui.no_staff'));
});
