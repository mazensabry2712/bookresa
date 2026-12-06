<?php

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Customer\Actions\CreateCustomer;
use App\Domain\Customer\Models\Customer;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Staff\Actions\AddStaffMember;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

function customerWorkspaceOwner(string $name = 'Customer Workspace Owner'): array
{
    $user = User::factory()->create([
        'name' => $name,
    ]);

    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($user, $type, [
        'name' => 'Customer Clinic',
        'name_en' => 'Customer Clinic',
        'name_ar' => 'عيادة العملاء',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    return [$user, $tenant];
}

test('owner can list and create customers', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('Customers')
        ->assertSee(route('customers.create', ['tenant' => $tenant->slug]), false)
        ->assertDontSee('#customer-form')
        ->assertDontSee('id="customer-form"', false)
        ->assertDontSee('name="name"', false);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.create', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('name="name"', false)
        ->assertSee('name="phone"', false)
        ->assertSee('name="email"', false)
        ->assertSee('dir="ltr"', false)
        ->assertSee(route('customers.index', ['tenant' => $tenant->slug]), false);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('customers.store', ['tenant' => $tenant->slug]), [
            'name' => 'Ahmed Ali',
            'phone' => '010-1234-5678',
            'email' => 'ahmed@example.com',
            'is_vip' => '1',
        ])
        ->assertRedirect(route('customers.index', ['tenant' => $tenant->slug]));

    app(CurrentTenant::class)->set($tenant);

    $customer = Customer::query()->firstOrFail();

    expect($customer->name)->toBe('Ahmed Ali')
        ->and($customer->phone)->toBe('010-1234-5678')
        ->and($customer->normalized_phone)->toBe('201012345678')
        ->and($customer->email)->toBe('ahmed@example.com')
        ->and($customer->is_vip)->toBeTrue();
});

test('customer create rejects invalid VIP values instead of coercing them to regular', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    $createUrl = route('customers.create', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($createUrl)
        ->post(route('customers.store', ['tenant' => $tenant->slug]), [
            'name' => 'Invalid VIP Input Customer',
            'is_vip' => 'yes-maybe',
        ])
        ->assertRedirect($createUrl)
        ->assertSessionHasErrors('is_vip');

    app(CurrentTenant::class)->set($tenant);

    expect(Customer::query()->where('name', 'Invalid VIP Input Customer')->exists())->toBeFalse();
});

test('customer search matches name, email and normalized Egyptian phone', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    app(CreateCustomer::class)->handle([
        'name' => 'Searchable Name Customer',
        'phone' => '01012345678',
        'email' => 'searchable@example.com',
    ]);

    app(CreateCustomer::class)->handle([
        'name' => 'Unrelated Customer',
        'phone' => '01099999999',
        'email' => 'unrelated@example.com',
    ]);

    $searchUrl = route('customers.index', ['tenant' => $tenant->slug]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($searchUrl.'?search=Searchable%20Name')
        ->assertOk()
        ->assertSee('Searchable Name Customer')
        ->assertDontSee('Unrelated Customer');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($searchUrl.'?search=searchable%40example.com')
        ->assertOk()
        ->assertSee('Searchable Name Customer')
        ->assertDontSee('Unrelated Customer');

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get($searchUrl.'?search=%2B20%2010%201234%205678')
        ->assertOk()
        ->assertSee('Searchable Name Customer')
        ->assertDontSee('Unrelated Customer');
});

test('owner can start a booking with an existing customer prefilled', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    $customer = app(CreateCustomer::class)->handle([
        'name' => 'Ahmed Ali',
        'phone' => '01012345678',
        'email' => 'ahmed@example.com',
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('booking.management.create', [
            'tenant' => $tenant->slug,
            'customer_id' => $customer->id,
        ]))
        ->assertOk()
        ->assertSee('value="Ahmed Ali"', false)
        ->assertSee('value="01012345678"', false)
        ->assertSee('value="ahmed@example.com"', false);
});

test('owner can update customer details without changing tenant ownership', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    $customer = app(CreateCustomer::class)->handle([
        'name' => 'Old Name',
        'phone' => '01012345678',
        'email' => 'old@example.com',
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->put(route('customers.update', ['tenant' => $tenant->slug, 'customer' => $customer]), [
            'name' => 'New Name',
            'phone' => '+20 10 1234 5678',
            'email' => 'NEW@example.com',
            'is_vip' => '1',
        ])
        ->assertRedirect(route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]));

    app(CurrentTenant::class)->set($tenant);
    $customer->refresh();

    expect($customer->name)->toBe('New Name')
        ->and($customer->phone)->toBe('+20 10 1234 5678')
        ->and($customer->normalized_phone)->toBe('201012345678')
        ->and($customer->email)->toBe('new@example.com')
        ->and($customer->is_vip)->toBeTrue()
        ->and($customer->tenant_id)->toBe($tenant->id);
});

test('customer update preserves VIP classification when the field is omitted', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    $customer = app(CreateCustomer::class)->handle([
        'name' => 'VIP Customer',
        'phone' => '01012345678',
        'is_vip' => true,
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->put(route('customers.update', ['tenant' => $tenant->slug, 'customer' => $customer]), [
            'name' => 'Updated VIP Customer',
            'phone' => '01012345678',
            'email' => null,
        ])
        ->assertRedirect(route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]));

    app(CurrentTenant::class)->set($tenant);

    expect($customer->fresh()->name)->toBe('Updated VIP Customer')
        ->and($customer->fresh()->is_vip)->toBeTrue();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->put(route('customers.update', ['tenant' => $tenant->slug, 'customer' => $customer]), [
            'name' => 'Updated Regular Customer',
            'phone' => '01012345678',
            'email' => null,
            'is_vip' => '0',
        ])
        ->assertRedirect(route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]));

    app(CurrentTenant::class)->set($tenant);

    expect($customer->fresh()->is_vip)->toBeFalse();
});

test('customer update rejects duplicate email when no phone identity is available', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    app(CreateCustomer::class)->handle([
        'name' => 'Existing Email Customer',
        'email' => 'known@example.com',
    ]);

    $customer = app(CreateCustomer::class)->handle([
        'name' => 'Target Customer',
        'email' => 'target@example.com',
    ]);

    $customerUrl = route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($customerUrl)
        ->put(route('customers.update', ['tenant' => $tenant->slug, 'customer' => $customer]), [
            'name' => 'Target Customer',
            'phone' => null,
            'email' => 'KNOWN@example.com',
        ])
        ->assertRedirect($customerUrl)
        ->assertSessionHasErrors([
            'customer' => __('app.customer_ui.duplicate_email'),
        ]);

    app(CurrentTenant::class)->set($tenant);

    expect($customer->fresh()->email)->toBe('target@example.com');
});

test('customer update rejects a phone number already used by another customer', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    app(CreateCustomer::class)->handle([
        'name' => 'Existing Phone Customer',
        'phone' => '01012345678',
    ]);

    $customer = app(CreateCustomer::class)->handle([
        'name' => 'Customer To Update',
        'phone' => '01087654321',
    ]);

    $customerUrl = route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($customerUrl)
        ->put(route('customers.update', ['tenant' => $tenant->slug, 'customer' => $customer]), [
            'name' => 'Customer To Update',
            'phone' => '+20 10 1234 5678',
            'email' => null,
        ])
        ->assertRedirect($customerUrl)
        ->assertSessionHasErrors([
            'customer' => __('app.customer_ui.duplicate_phone'),
        ]);

    app(CurrentTenant::class)->set($tenant);

    expect($customer->fresh()->phone)->toBe('01087654321')
        ->and($customer->fresh()->normalized_phone)->toBe('201087654321');
});

test('duplicate phone error is localized for Arabic workspaces', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    app(CreateCustomer::class)->handle([
        'name' => 'First Arabic Customer',
        'phone' => '01012345678',
    ]);

    $createUrl = route('customers.create', ['tenant' => $tenant->slug]).'?locale=ar';
    $storeUrl = route('customers.store', ['tenant' => $tenant->slug]).'?locale=ar';

    $response = $this->followingRedirects()
        ->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($createUrl)
        ->post($storeUrl, [
            'name' => 'Second Arabic Customer',
            'phone' => '+20 10 1234 5678',
        ])
        ->assertOk()
        ->assertSee('رقم الهاتف مستخدم بالفعل لدى عميل آخر.');

    expect(substr_count($response->getContent(), 'رقم الهاتف مستخدم بالفعل لدى عميل آخر.'))->toBe(1);
});

test('duplicate normalized phone returns to the create page with one visible error', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    app(CreateCustomer::class)->handle([
        'name' => 'First Customer',
        'phone' => '01012345678',
    ]);

    $createUrl = route('customers.create', ['tenant' => $tenant->slug]);

    $response = $this->followingRedirects()
        ->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->from($createUrl)
        ->post(route('customers.store', ['tenant' => $tenant->slug]), [
            'name' => 'Second Customer',
            'phone' => '+20 10 1234 5678',
        ])
        ->assertOk()
        ->assertSee(__('app.customer_ui.duplicate_phone'));

    expect(substr_count($response->getContent(), __('app.customer_ui.duplicate_phone')))->toBe(1);
});

test('customers are tenant isolated for list and update', function (): void {
    [$ownerA, $tenantA] = customerWorkspaceOwner('Owner A');
    [$ownerB, $tenantB] = customerWorkspaceOwner('Owner B');

    app(CurrentTenant::class)->set($tenantA);
    $customerA = app(CreateCustomer::class)->handle([
        'name' => 'Tenant A Customer',
        'phone' => '01000000001',
    ]);

    $this->actingAs($ownerB)
        ->withSession(['tenant_id' => $tenantB->id])
        ->get(route('customers.index', ['tenant' => $tenantB->slug]))
        ->assertOk()
        ->assertDontSee('Tenant A Customer');

    $this->actingAs($ownerB)
        ->withSession(['tenant_id' => $tenantB->id])
        ->get(route('customers.show', ['tenant' => $tenantB->slug, 'customer' => $customerA]))
        ->assertNotFound();

    $this->actingAs($ownerB)
        ->withSession(['tenant_id' => $tenantB->id])
        ->put(route('customers.update', ['tenant' => $tenantB->slug, 'customer' => $customerA]), [
            'name' => 'Cross Tenant',
            'phone' => '01000000002',
        ])
        ->assertNotFound();

    app(CurrentTenant::class)->set($tenantA);
    expect($customerA->fresh()->name)->toBe('Tenant A Customer');
});

test('receptionist can view and manage customers', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    $receptionist = User::factory()->create([
        'name' => 'Front Desk',
        'email' => 'front-desk@example.com',
    ]);

    app(AddStaffMember::class)->handle($receptionist, 'receptionist');

    $this->actingAs($receptionist)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($receptionist)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.create', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($receptionist)
        ->withSession(['tenant_id' => $tenant->id])
        ->post(route('customers.store', ['tenant' => $tenant->slug]), [
            'name' => 'Walk In Customer',
        ])
        ->assertRedirect(route('customers.index', ['tenant' => $tenant->slug]));

    app(CurrentTenant::class)->set($tenant);
    expect(Customer::query()->where('name', 'Walk In Customer')->exists())->toBeTrue();

    unset($owner);
});

test('staff without customer permission is forbidden', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    $staff = User::factory()->create([
        'email' => 'staff-customer-forbidden@example.com',
    ]);

    app(AddStaffMember::class)->handle($staff, 'staff');

    $this->actingAs($staff)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.index', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    $this->actingAs($staff)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.create', ['tenant' => $tenant->slug]))
        ->assertForbidden();

    unset($owner);
});

test('customer management paginates large lists', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    Customer::factory()->count(21)->create([
        'tenant_id' => $tenant->id,
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertViewHas('customers', function ($customers): bool {
            return $customers->perPage() === 20
                && $customers->total() === 21;
        });
});

test('customer list shows workspace metrics and filters by VIP classification', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    app(CreateCustomer::class)->handle([
        'name' => 'VIP Customer',
        'phone' => '01000000011',
        'is_vip' => true,
    ]);

    app(CreateCustomer::class)->handle([
        'name' => 'Regular Customer',
        'phone' => '01000000012',
    ]);

    $vipResponse = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.index', ['tenant' => $tenant->slug, 'vip' => 'vip']))
        ->assertOk()
        ->assertSee('VIP Customer')
        ->assertDontSee('Regular Customer')
        ->assertSee('grid-cols-1 sm:grid-cols-3', false)
        ->assertViewHas('vipFilter', 'vip')
        ->assertViewHas('customerStats', function (array $stats): bool {
            return $stats['total'] === 2
                && $stats['vip'] === 1
                && $stats['withBookings'] === 0;
        });

    $regularResponse = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.index', ['tenant' => $tenant->slug, 'vip' => 'regular']))
        ->assertOk()
        ->assertSee('Regular Customer')
        ->assertDontSee('VIP Customer')
        ->assertViewHas('vipFilter', 'regular');

    unset($vipResponse, $regularResponse);
});

test('customer overview metrics remain isolated to the active workspace', function (): void {
    [$ownerA, $tenantA] = customerWorkspaceOwner('Customer Owner A');
    [$ownerB, $tenantB] = customerWorkspaceOwner('Customer Owner B');

    app(CurrentTenant::class)->set($tenantA);
    app(CreateCustomer::class)->handle([
        'name' => 'Private Workspace Customer',
        'phone' => '01000000021',
        'is_vip' => true,
    ]);

    $this->actingAs($ownerB)
        ->withSession(['tenant_id' => $tenantB->id])
        ->get(route('customers.index', ['tenant' => $tenantB->slug]))
        ->assertOk()
        ->assertDontSee('Private Workspace Customer')
        ->assertViewHas('customerStats', function (array $stats): bool {
            return $stats['total'] === 0
                && $stats['vip'] === 0
                && $stats['withBookings'] === 0;
        });
});

test('customer spending totals remain separated by currency', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    $customer = app(CreateCustomer::class)->handle([
        'name' => 'Multi Currency Customer',
        'phone' => '01000000031',
    ]);

    $start = now('UTC')->subDays(3)->startOfHour();

    foreach ([
        ['currency' => 'EGP', 'amount' => 12000, 'refunded' => 2000, 'suffix' => 'EGP'],
        ['currency' => 'USD', 'amount' => 5000, 'refunded' => 0, 'suffix' => 'USD'],
    ] as $index => $paymentData) {
        $service = app(CreateService::class)->handle([
            'name' => [
                'en' => 'Consultation '.$paymentData['suffix'],
                'ar' => 'استشارة '.$paymentData['suffix'],
            ],
            'price_minor' => $paymentData['amount'],
            'currency' => $paymentData['currency'],
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
        ]);

        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'starts_at' => $start->copy()->addHours($index)->toDateTimeString(),
            'ends_at' => $start->copy()->addHours($index)->addMinutes(30)->toDateTimeString(),
            'block_ends_at' => $start->copy()->addHours($index)->addMinutes(30)->toDateTimeString(),
            'status' => BookingStatus::Completed,
            'payment_status' => 'paid',
            'booking_reference' => 'BR-CUSTOMER-'.$paymentData['suffix'],
        ]);

        Payment::query()->create([
            'tenant_id' => $tenant->id,
            'payable_type' => $booking->getMorphClass(),
            'payable_id' => $booking->id,
            'reference' => 'PAY-CUSTOMER-'.$paymentData['suffix'],
            'provider' => 'kashier',
            'provider_reference' => 'PROVIDER-CUSTOMER-'.$paymentData['suffix'],
            'amount_minor' => $paymentData['amount'],
            'refunded_amount_minor' => $paymentData['refunded'],
            'currency' => $paymentData['currency'],
            'status' => PaymentStatus::Paid,
        ]);
    }

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]))
        ->assertOk()
        ->assertSee('100.00 EGP')
        ->assertSee('50.00 USD')
        ->assertViewHas('metrics', function (array $metrics): bool {
            return $metrics['totalSpentByCurrency']->count() === 2;
        });

    app(CurrentTenant::class)->set($tenant);

    $receptionist = User::factory()->create([
        'name' => 'Customer Desk',
        'email' => 'customer-desk@example.com',
    ]);

    app(AddStaffMember::class)->handle($receptionist, 'receptionist');

    $this->actingAs($receptionist)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]))
        ->assertOk()
        ->assertDontSee('100.00 EGP')
        ->assertDontSee('50.00 USD')
        ->assertDontSee(__('app.customer_ui.total_spent'))
        ->assertDontSee(__('app.customer_ui.payment_history'))
        ->assertViewHas('metrics', function (array $metrics): bool {
            return !array_key_exists('totalSpentByCurrency', $metrics);
        });
});

test('customer detail page is resilient to long values on narrow screens', function (): void {
    [$owner, $tenant] = customerWorkspaceOwner();
    app(CurrentTenant::class)->set($tenant);

    $customer = app(CreateCustomer::class)->handle([
        'name' => 'Customer With A Long Display Name',
        'phone' => '+20 10 1234 5678',
        'email' => 'longcustomeraddresswithseveralparts@example.com',
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('customers.show', ['tenant' => $tenant->slug, 'customer' => $customer]))
        ->assertOk()
        ->assertSee('longcustomeraddresswithseveralparts@example.com')
        ->assertSee('break-all', false)
        ->assertSee('break-words', false)
        ->assertSee('min-w-0', false);
});
