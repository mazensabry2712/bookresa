<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Customer\Models\Customer;
use App\Domain\Identity\Services\TenantRoleProvisioner;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Staff\Enums\StaffStatus;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Module\Models\Module;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-27 08:00:00', 'Africa/Cairo'));
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    setPermissionsTeamId(null);
    app(CurrentTenant::class)->clear();
});

function dashboardWorkspace(): array
{
    $user = User::factory()->create([
        'name' => 'Dashboard Owner',
    ]);

    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($user, $type, [
        'name' => 'Dashboard Clinic',
        'name_en' => 'Dashboard Clinic',
        'name_ar' => 'عيادة لوحة التحكم',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    $settings = $tenant->settings ?? [];
    data_set($settings, 'onboarding.completed', true);
    data_set($settings, 'onboarding.step', 'ready');
    $tenant->forceFill(['settings' => $settings])->save();

    app(CurrentTenant::class)->set($tenant);

    $plan = Plan::query()->create([
        'name' => ['en' => 'Dashboard Plan', 'ar' => 'خطة لوحة التحكم'],
        'description' => ['en' => 'Dashboard test plan', 'ar' => 'خطة اختبار لوحة التحكم'],
        'price_minor' => 29900,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 20,
        'additional_customer_price_minor' => 500,
        'trial_days' => 0,
        'is_active' => true,
    ]);

    $subscription = app(CreateSubscription::class)->handle(
        $plan,
        CarbonImmutable::now(),
    );

    $subscription->forceFill([
        'payment_status' => PaymentStatus::Paid,
        'end_at' => CarbonImmutable::now('UTC')->addMonth(),
        'pricing_snapshot' => ['modules' => []],
    ])->save();

    return [$user, $tenant];
}

function dashboardCustomer(Tenant $tenant, string $name, string $phone): Customer
{
    app(CurrentTenant::class)->set($tenant);

    return Customer::query()->create([
        'tenant_id' => $tenant->id,
        'name' => $name,
        'phone' => $phone,
        'normalized_phone' => preg_replace('/\D+/', '', $phone),
        'first_seen_at' => CarbonImmutable::now('UTC'),
        'last_seen_at' => CarbonImmutable::now('UTC'),
    ]);
}

function dashboardBooking(Tenant $tenant, Customer $customer, string $reference, string $status): Booking
{
    app(CurrentTenant::class)->set($tenant);

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Consultation', 'ar' => 'كشف'],
        'price_minor' => 25000,
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
        'currency' => 'EGP',
    ]);

    $start = CarbonImmutable::parse('2026-09-28 10:00', 'Africa/Cairo');
    $end = $start->addMinutes(30);

    return Booking::query()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'staff_id' => null,
        'starts_at' => $start->utc(),
        'ends_at' => $end->utc(),
        'block_ends_at' => $end->utc(),
        'status' => $status,
        'payment_status' => 'unpaid',
        'booking_reference' => $reference,
    ]);
}

test('dashboard shows business identity and core operating metrics', function (): void {
    [$user, $tenant] = dashboardWorkspace();

    dashboardCustomer($tenant, 'Customer One', '01000000111');
    dashboardCustomer($tenant, 'Customer Two', '01000000222');
    dashboardBooking($tenant, Customer::query()->where('name', 'Customer One')->firstOrFail(), 'BR-DASH-001', BookingStatus::Confirmed->value);

    $activeStaffUser = User::factory()->create(['name' => 'Dashboard Active Staff']);
    StaffProfile::query()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $activeStaffUser->id,
        'display_name' => 'Dashboard Active Staff',
        'status' => StaffStatus::Active,
    ]);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Dashboard Clinic')
        ->assertSee('logo.png', false)
        ->assertSee('logodark.png', false)
        ->assertSee('data-bookresa-sidebar-collapse', false)
        ->assertSee('data-workspace-switcher', false)
        ->assertSee('data-bookresa-theme-toggle', false)
        ->assertSee('data-bookresa-theme-panel', false)
        ->assertSee('data-bookresa-language-toggle', false)
        ->assertSee('data-bookresa-language-panel', false)
        ->assertSee(__('app.workspace_nav_bookings'))
        ->assertSee(__('app.workspace_nav_customers'))
        ->assertSee(__('app.workspace_nav_resources'))
        ->assertSee(__('app.workspace_nav_finance'))
        ->assertSee(__('app.workspace_nav_analytics'))
        ->assertSee(__('app.workspace_nav_settings'))
        ->assertSee(__('app.customers'))
        ->assertSee('Customer One')
        ->assertSee('BR-DASH-001')
        ->assertSee(__('app.module_ui.feature_billing_overview'))
        ->assertSee(__('app.module_ui.feature_billing_no_selection'))
        ->assertDontSee('Dashboard Plan')
        ->assertDontSee(__('app.dashboard_ui.customer_usage'))
        ->assertSee('data-dashboard-metric="active-staff" data-metric-value="1"', false);
});

test('dashboard keeps paid revenue separate by currency and subtracts refunds', function (): void {
    [$user, $tenant] = dashboardWorkspace();
    $customer = dashboardCustomer($tenant, 'Currency Customer', '01000000991');

    $egpBooking = dashboardBooking($tenant, $customer, 'BR-DASH-REV-EGP', BookingStatus::Confirmed->value);
    $usdBooking = dashboardBooking($tenant, $customer, 'BR-DASH-REV-USD', BookingStatus::Confirmed->value);
    $usdBooking->service()->update(['currency' => 'USD']);

    Payment::query()->create([
        'tenant_id' => $tenant->id,
        'payable_type' => $egpBooking->getMorphClass(),
        'payable_id' => $egpBooking->id,
        'reference' => 'DASH-EGP-001',
        'provider' => 'test',
        'amount_minor' => 30000,
        'refunded_amount_minor' => 5000,
        'currency' => 'EGP',
        'status' => PaymentStatus::Paid,
        'paid_at' => CarbonImmutable::now('UTC'),
    ]);

    Payment::query()->create([
        'tenant_id' => $tenant->id,
        'payable_type' => $usdBooking->getMorphClass(),
        'payable_id' => $usdBooking->id,
        'reference' => 'DASH-USD-001',
        'provider' => 'test',
        'amount_minor' => 12500,
        'refunded_amount_minor' => 0,
        'currency' => 'USD',
        'status' => PaymentStatus::Paid,
        'paid_at' => CarbonImmutable::now('UTC'),
    ]);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('250.00 EGP')
        ->assertSee('125.00 USD')
        ->assertDontSee('375.00 EGP');
});

test('dashboard highlights overdue feature billing instead of legacy package cancellation', function (): void {
    [$user, $tenant] = dashboardWorkspace();

    WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::PastDue,
        'next_invoice_at' => CarbonImmutable::now('UTC')->subDay(),
    ]);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee(__('app.module_ui.feature_billing_past_due'))
        ->assertSee(route('business.modules.index', ['tenant' => $tenant->slug]))
        ->assertDontSee(__('app.dashboard_ui.status_cancellation_scheduled'))
        ->assertDontSee('Dashboard Plan');
});


test('dashboard shows selected feature count and the next consolidated invoice date', function (): void {
    [$user, $tenant] = dashboardWorkspace();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $nextInvoiceAt = CarbonImmutable::now('UTC')->addDays(12)->startOfSecond();

    $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'current_period_start' => CarbonImmutable::now('UTC')->subMonth(),
        'current_period_end' => $nextInvoiceAt,
        'next_invoice_at' => $nextInvoiceAt,
    ]);

    WorkspaceFeatureSelection::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'module_id' => $module->getKey(),
        'reference' => 'WFS-DASHBOARD-INVENTORY',
        'status' => WorkspaceFeatureSelectionStatus::Active,
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => ['id' => (int) $module->getKey(), 'key' => $module->key, 'name' => $module->name],
            'price' => ['amount_minor' => 25000, 'currency' => 'EGP', 'billing_period' => 'monthly'],
            'billing_model' => 'consolidated_workspace_invoice',
        ],
        'selected_at' => CarbonImmutable::now('UTC')->subDay(),
        'activated_at' => CarbonImmutable::now('UTC')->subDay(),
        'current_period_start' => CarbonImmutable::now('UTC')->subDay(),
        'current_period_end' => $nextInvoiceAt,
        'next_invoice_at' => $nextInvoiceAt,
    ]);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee(__('app.module_ui.feature_billing_active'))
        ->assertSee(__('app.module_ui.feature_billing_selected_count'))
        ->assertSee('data-feature-selection-count="1"', false)
        ->assertSee($nextInvoiceAt->format('Y-m-d'))
        ->assertDontSee('Dashboard Plan');
});

test('dashboard excludes terminal bookings from upcoming list', function (): void {
    [$user, $tenant] = dashboardWorkspace();
    $customer = dashboardCustomer($tenant, 'Terminal Customer', '01000000333');

    $upcoming = dashboardBooking($tenant, $customer, 'BR-DASH-UPCOMING', BookingStatus::Confirmed->value);
    $completed = dashboardBooking($tenant, $customer, 'BR-DASH-COMPLETED', BookingStatus::Completed->value);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee($upcoming->booking_reference)
        ->assertDontSee($completed->booking_reference);
});

test('dashboard remains accessible during incomplete onboarding', function (): void {
    [$user, $tenant] = dashboardWorkspace();

    $settings = $tenant->fresh()->settings ?? [];
    data_set($settings, 'onboarding.completed', false);
    data_set($settings, 'onboarding.step', 'services');
    $tenant->forceFill(['settings' => $settings])->save();

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee(__('app.your_setup'))
        ->assertSee(__('app.onboarding_steps.services'))
        ->assertSee(route('services.index', ['tenant' => $tenant->slug]), false);
});

test('staff dashboard is scoped to assigned operations and hides billing metrics', function (): void {
    [, $tenant] = dashboardWorkspace();

    $staffUser = User::factory()->create([
        'name' => 'Dashboard Staff',
    ]);

    TenantMembership::query()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $staffUser->id,
        'status' => MembershipStatus::Active,
        'is_primary' => false,
    ]);

    $staffRole = app(TenantRoleProvisioner::class)->provisionRole($tenant, 'staff');

    setPermissionsTeamId($tenant->id);
    $staffUser->assignRole($staffRole);

    app(CurrentTenant::class)->set($tenant);

    $staffProfile = StaffProfile::query()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $staffUser->id,
        'display_name' => 'Dashboard Staff',
        'status' => StaffStatus::Active,
    ]);

    $assignedCustomer = dashboardCustomer($tenant, 'Assigned Customer', '01000000444');
    $otherCustomer = dashboardCustomer($tenant, 'Other Customer', '01000000555');

    $assignedBooking = dashboardBooking(
        $tenant,
        $assignedCustomer,
        'BR-DASH-STAFF-001',
        BookingStatus::Confirmed->value,
    );
    $assignedBooking->update(['staff_id' => $staffProfile->id]);

    dashboardBooking(
        $tenant,
        $otherCustomer,
        'BR-DASH-STAFF-002',
        BookingStatus::Confirmed->value,
    );

    $this->actingAs($staffUser)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee($assignedBooking->booking_reference)
        ->assertDontSee('BR-DASH-STAFF-002')
        ->assertSee('data-dashboard-metric="customers" data-metric-value="1"', false)
        ->assertDontSee('data-dashboard-metric="today-revenue"', false)
        ->assertDontSee('data-dashboard-metric="active-staff"', false)
        ->assertDontSee(__('app.dashboard_ui.no_active_subscription'))
        ->assertDontSee(__('app.dashboard_ui.customer_usage'));
});

test('staff account without a profile cannot open the dashboard', function (): void {
    [$owner, $tenant] = dashboardWorkspace();

    $staffUser = User::factory()->create([
        'name' => 'Unprovisioned Staff',
    ]);

    TenantMembership::query()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $staffUser->id,
        'status' => MembershipStatus::Active,
        'is_primary' => false,
    ]);

    $staffRole = app(TenantRoleProvisioner::class)->provisionRole($tenant, 'staff');

    setPermissionsTeamId($tenant->id);
    $staffUser->assignRole($staffRole);

    $this->actingAs($staffUser)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertForbidden();
});

test('dashboard canonical URL contains the tenant slug and legacy dashboard redirects to it', function (): void {
    [$user, $tenant] = dashboardWorkspace();

    $canonical = route('dashboard', ['tenant' => $tenant->slug]);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/dashboard')
        ->assertRedirect($canonical);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($canonical)
        ->assertOk();
});

test('workspace dashboard rejects a tenant the authenticated user does not belong to', function (): void {
    [$user, $tenant] = dashboardWorkspace();

    $otherTenant = Tenant::query()->create([
        'slug' => 'other-dashboard-workspace',
        'status' => TenantStatus::Active,
        'settings' => [
            'onboarding' => [
                'completed' => true,
                'step' => 'ready',
            ],
        ],
    ]);

    expect($otherTenant->id)->not->toBe($tenant->id);

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('dashboard', ['tenant' => $otherTenant->slug]))
        ->assertForbidden();
});

test('legacy dashboard subpaths redirect to the tenant canonical workspace path', function (): void {
    [$user, $tenant] = dashboardWorkspace();

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get('/dashboard/bookings')
        ->assertRedirect(route('booking.management.index', ['tenant' => $tenant->slug]));
});
