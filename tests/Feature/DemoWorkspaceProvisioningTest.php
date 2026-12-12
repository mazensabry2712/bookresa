<?php

use App\Domain\Billing\Models\Subscription;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Scheduling\Models\BusinessWorkingHour;
use App\Domain\Service\Models\Service;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

afterEach(function (): void {
    setPermissionsTeamId(null);
    app(CurrentTenant::class)->clear();
});

test('it provisions a separate public demo workspace with sample data and a read-only viewer', function (): void {
    $this->artisan('bookresa:demo-provision')
        ->assertExitCode(0)
        ->expectsOutputToContain('demo@bookresa.com')
        ->expectsOutputToContain('Read-only demo viewer');

    $tenant = Tenant::query()
        ->where('slug', 'bookresa-demo-salon')
        ->firstOrFail();

    $viewer = User::query()
        ->where('email', 'demo@bookresa.com')
        ->firstOrFail();

    $profile = BusinessProfile::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->firstOrFail();

    $originalPasswordHash = $viewer->password;

    $subscriptionCount = Subscription::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->count();

    $enabledModuleCount = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('enabled', true)
        ->count();

    $activeModuleCount = Module::query()->where('is_active', true)->count();

    $counts = app(CurrentTenant::class)->run($tenant, fn (): array => [
        'services' => Service::query()->count(),
        'staff' => StaffProfile::query()->count(),
        'customers' => Customer::query()->count(),
        'bookings' => Booking::query()->count(),
        'business_hours' => BusinessWorkingHour::query()->count(),
    ]);

    expect($tenant->businessType?->slug)->toBe('beauty-salon')
        ->and(data_get($tenant->settings, 'demo.enabled'))->toBeTrue()
        ->and(data_get($tenant->settings, 'onboarding.completed'))->toBeTrue()
        ->and($profile->timezone)->toBe('Africa/Cairo')
        ->and($profile->locale)->toBe('ar')
        ->and($subscriptionCount)->toBe(0)
        ->and($enabledModuleCount)->toBe($activeModuleCount)
        ->and($counts['services'])->toBe(5)
        ->and($counts['staff'])->toBe(2)
        ->and($counts['customers'])->toBe(4)
        ->and($counts['bookings'])->toBe(8)
        ->and($counts['business_hours'])->toBe(7);

    setPermissionsTeamId($tenant->getKey());
    $viewer->unsetRelation('roles')->unsetRelation('permissions');

    expect($viewer->hasRole('demo_viewer'))->toBeTrue()
        ->and($viewer->can('business.view'))->toBeTrue()
        ->and($viewer->can('billing.view'))->toBeTrue()
        ->and($viewer->can('inventory.view'))->toBeTrue()
        ->and($viewer->can('services.view'))->toBeTrue()
        ->and($viewer->can('staff.view'))->toBeTrue()
        ->and($viewer->can('customers.view'))->toBeTrue()
        ->and($viewer->can('bookings.view'))->toBeTrue()
        ->and($viewer->can('calendar.view'))->toBeTrue()
        ->and($viewer->can('reports.view'))->toBeTrue()
        ->and($viewer->can('services.create'))->toBeFalse()
        ->and($viewer->can('staff.manage'))->toBeFalse()
        ->and($viewer->can('customers.create'))->toBeFalse()
        ->and($viewer->can('bookings.create'))->toBeFalse()
        ->and($viewer->can('settings.manage'))->toBeFalse()
        ->and($viewer->can('subscription.manage'))->toBeFalse()
        ->and($viewer->can('inventory.products.manage'))->toBeFalse();

    $role = Role::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('name', 'demo_viewer')
        ->firstOrFail();

    expect($role->permissions->pluck('name')->sort()->values()->all())
        ->toBe(collect(config('bookresa.rbac.roles.demo_viewer'))->sort()->values()->all());

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('dashboard', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('business.modules.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.module_ui.feature_catalog_title'));

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('staff.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('booking.management.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('booking.management.create', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('notifications.read-all', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->put(route('user-password.update'), [])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->put(route('user-profile-information.update'), [])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->post(route('two-factor.enable'))
        ->assertForbidden();

    expect($viewer->fresh()->password)->toBe($originalPasswordHash);

    $this->actingAs($viewer)
        ->post(route('logout'))
        ->assertRedirect('/');

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('services.store', ['tenant' => $tenant->slug]), [
            'name_en' => 'Unauthorized service',
            'name_ar' => 'خدمة غير مصرح بها',
            'price' => '100.00',
            'currency' => 'EGP',
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
        ])
        ->assertForbidden();
});

test('it refuses to overwrite an existing tenant that uses the reserved demo slug', function (): void {
    $existing = Tenant::query()->create([
        'slug' => 'bookresa-demo-salon',
    ]);

    $this->artisan('bookresa:demo-provision')
        ->assertExitCode(1)
        ->expectsOutputToContain('already exists');

    expect(Tenant::query()->whereKey($existing->getKey())->exists())->toBeTrue()
        ->and(User::query()->where('email', 'demo@bookresa.com')->exists())->toBeFalse();
});

test('it refuses to reuse a reserved demo email address', function (): void {
    User::factory()->create([
        'email' => 'demo@bookresa.com',
    ]);

    $this->artisan('bookresa:demo-provision')
        ->assertExitCode(1)
        ->expectsOutputToContain('reserved demo email');

    expect(Tenant::query()->where('slug', 'bookresa-demo-salon')->exists())->toBeFalse();
});
