<?php

use App\Domain\Billing\Models\Subscription;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockMovement;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Payment\Models\BookingCashMovement;
use App\Domain\Payment\Models\Payment;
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

    $enabledModuleIds = TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('enabled', true)
        ->pluck('module_id');

    $enabledModuleKeys = Module::query()
        ->whereIn('id', $enabledModuleIds)
        ->orderBy('key')
        ->pluck('key')
        ->all();

    $expectedDemoModuleKeys = collect(config('bookresa.demo.modules'))->sort()->values()->all();

    $counts = app(CurrentTenant::class)->run($tenant, fn (): array => [
        'services' => Service::query()->count(),
        'staff' => StaffProfile::query()->count(),
        'customers' => Customer::query()->count(),
        'bookings' => Booking::query()->count(),
        'business_hours' => BusinessWorkingHour::query()->count(),
    ]);

    $disabledDemoModuleKeys = Module::query()
        ->whereIn('key', ['branches', 'invoices'])
        ->whereNotIn('id', $enabledModuleIds)
        ->orderBy('key')
        ->pluck('key')
        ->all();

    expect($disabledDemoModuleKeys)->toBe(['branches', 'invoices']);

    expect($tenant->businessType?->slug)->toBe('beauty-salon')
        ->and(data_get($tenant->settings, 'demo.enabled'))->toBeTrue()
        ->and(data_get($tenant->settings, 'onboarding.completed'))->toBeTrue()
        ->and($profile->timezone)->toBe('Africa/Cairo')
        ->and($profile->locale)->toBe('ar')
        ->and($subscriptionCount)->toBe(0)
        ->and($enabledModuleKeys)->toBe($expectedDemoModuleKeys)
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
        ->and($viewer->can('inventory.reports.view'))->toBeTrue()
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

    expect($role->permissions->pluck('name')->all())->toBe(config('bookresa.rbac.roles.demo_viewer'));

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
        ->get(route('inventory.products.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.product_list'));

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.categories.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.category_list'));

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.reports.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.stock_health'));

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.categories.create', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    foreach (['receipt', 'issue', 'adjustment'] as $movementType) {
        $this->actingAs($viewer)
            ->withSession(['tenant_id' => $tenant->getKey()])
            ->get(route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => $movementType]))
            ->assertForbidden();
    }

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('payments.index', ['tenant' => $tenant->slug]))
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

test('it enriches the existing demo with a complete, labelled and repeatable showcase dataset', function (): void {
    $this->artisan('bookresa:demo-provision')->assertExitCode(0);

    $this->artisan('bookresa:demo-enrich')
        ->assertExitCode(0)
        ->expectsOutputToContain('demo showcase is ready')
        ->expectsOutputToContain('No payment provider was called');

    $tenant = Tenant::query()->where('slug', 'bookresa-demo-salon')->firstOrFail();
    $viewer = User::query()->where('email', 'demo@bookresa.com')->firstOrFail();

    $snapshot = app(CurrentTenant::class)->run($tenant, function (): array {
        return [
            'services' => Service::query()->count(),
            'staff' => StaffProfile::query()->count(),
            'customers' => Customer::query()->count(),
            'bookings' => Booking::query()->count(),
            'no_show_bookings' => Booking::query()->where('status', 'no_show')->count(),
            'inventory_categories' => InventoryCategory::query()->count(),
            'inventory_products' => InventoryProduct::query()->count(),
            'inventory_movements' => InventoryStockMovement::query()->count(),
            'payments' => Payment::query()->where('provider', 'demo')->count(),
            'pending_demo_payments' => Payment::query()->where('provider', 'demo')->where('status', 'pending')->count(),
            'paid_demo_payments' => Payment::query()->where('provider', 'demo')->where('status', 'paid')->count(),
            'cash_movements' => BookingCashMovement::query()->count(),
        ];
    });

    expect($snapshot['services'])->toBe(8)
        ->and($snapshot['staff'])->toBe(2)
        ->and($snapshot['customers'])->toBe(8)
        ->and($snapshot['bookings'])->toBe(18)
        ->and($snapshot['no_show_bookings'])->toBe(1)
        ->and($snapshot['inventory_categories'])->toBe(3)
        ->and($snapshot['inventory_products'])->toBe(6)
        ->and($snapshot['inventory_movements'])->toBe(12)
        ->and($snapshot['payments'])->toBe(3)
        ->and($snapshot['pending_demo_payments'])->toBe(1)
        ->and($snapshot['paid_demo_payments'])->toBe(0)
        ->and($snapshot['cash_movements'])->toBe(4);

    $notificationsBefore = DB::table('notifications')
        ->where('notifiable_type', $viewer->getMorphClass())
        ->where('notifiable_id', $viewer->getKey())
        ->count();

    $this->artisan('bookresa:demo-enrich')->assertExitCode(0);

    $after = app(CurrentTenant::class)->run($tenant, fn (): array => [
        'services' => Service::query()->count(),
        'customers' => Customer::query()->count(),
        'bookings' => Booking::query()->count(),
        'inventory_products' => InventoryProduct::query()->count(),
        'inventory_movements' => InventoryStockMovement::query()->count(),
        'payments' => Payment::query()->where('provider', 'demo')->count(),
        'cash_movements' => BookingCashMovement::query()->count(),
    ]);

    expect($after['services'])->toBe($snapshot['services'])
        ->and($after['customers'])->toBe($snapshot['customers'])
        ->and($after['bookings'])->toBe($snapshot['bookings'])
        ->and($after['inventory_products'])->toBe($snapshot['inventory_products'])
        ->and($after['inventory_movements'])->toBe($snapshot['inventory_movements'])
        ->and($after['payments'])->toBe($snapshot['payments'])
        ->and($after['cash_movements'])->toBe($snapshot['cash_movements']);

    expect(DB::table('notifications')
        ->where('notifiable_type', $viewer->getMorphClass())
        ->where('notifiable_id', $viewer->getKey())
        ->count())->toBe($notificationsBefore);

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.movements.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText('DEMO-STOCK-');

    $cashBooking = app(CurrentTenant::class)->run($tenant, fn () => Booking::query()
        ->where('booking_reference', 'BR-DEMO-00001')
        ->firstOrFail());

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('booking.management.show', ['tenant' => $tenant->slug, 'booking' => $cashBooking]))
        ->assertOk()
        ->assertSeeText('DEMO-CASH-COLLECTION-001')
        ->assertSeeText('DEMO-CASH-REFUND-001')
        ->assertSeeText('DEMO SAMPLE ONLY');

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('booking.management.cash-movements.store', ['tenant' => $tenant->slug, 'booking' => $cashBooking]), [
            'type' => 'collection',
            'amount' => '1.00',
            'external_reference' => 'UNAUTHORIZED-DEMO-COLLECTION',
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.products.create', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('payments.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.payment_ui.demo_sample_badge'))
        ->assertSeeText('BRDEMO-TRY-0001')
        ->assertSeeText('BRDEMO-TRY-0003');

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('notifications.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.notification_ui.notifications'))
        ->assertSeeText(__('app.inventory_ui.title'))
        ->assertDontSeeText(__('app.notification_ui.mark_all_read'))
        ->assertDontSeeText(__('app.notification_ui.open_notification'));

    $this->actingAs($viewer)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('reports.business', ['tenant' => $tenant->slug]))
        ->assertOk();

    setPermissionsTeamId($tenant->getKey());

    expect($viewer->can('inventory.products.manage'))->toBeFalse();

    setPermissionsTeamId(null);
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
