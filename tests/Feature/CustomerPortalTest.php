<?php

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus as BookingPaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Actions\ClaimCustomerProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerAccount;
use App\Domain\Payment\Models\BookingCashMovement;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Notifications\Auth\CustomerAccountPasswordResetNotification;
use App\Notifications\BookingNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

function customerPortalFixture(string $slug, string $reference, string $email): array
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);
    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => ['en' => ucfirst($slug), 'ar' => 'نشاط '.ucfirst($slug)],
        'timezone' => 'Africa/Cairo',
    ]);

    $customer = Customer::query()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Portal Customer '.ucfirst($slug),
        'phone' => '01012345678',
        'normalized_phone' => '201012345678',
        'email' => $email,
        'first_seen_at' => CarbonImmutable::now('UTC'),
        'last_seen_at' => CarbonImmutable::now('UTC'),
    ]);

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Consultation', 'ar' => 'استشارة'],
        'price_minor' => 25000,
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
    ]);

    $startsAt = CarbonImmutable::now('UTC')->addDays(3)->startOfHour();
    $booking = Booking::query()->create([
        'tenant_id' => $tenant->getKey(),
        'customer_id' => $customer->getKey(),
        'service_id' => $service->getKey(),
        'staff_id' => null,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(30),
        'block_ends_at' => $startsAt->addMinutes(30),
        'status' => BookingStatus::Confirmed,
        'payment_status' => BookingPaymentStatus::Unpaid,
        'booking_reference' => $reference,
    ]);

    return [$tenant, $customer, $booking];
}

test('a customer can create an account from a signed booking email and claim only that profile', function (): void {
    [$tenant, $customer, $booking] = customerPortalFixture(
        'portal-clinic',
        'BR-PORTAL-CLAIM-001',
        'portal.customer@example.com',
    );

    $url = URL::temporarySignedRoute(
        'customer.portal.claim',
        now()->addHours(72),
        ['tenant' => $tenant->slug, 'booking' => $booking->booking_reference],
    );

    $this->get($url)
        ->assertOk()
        ->assertSee('portal.customer@example.com')
        ->assertSee('Create your customer account');

    $this->post($url, [
        'name' => $customer->name,
        'password' => 'PortalPassword123',
        'password_confirmation' => 'PortalPassword123',
    ])->assertRedirect(route('customer.portal.dashboard'));

    $account = CustomerAccount::query()->where('email', 'portal.customer@example.com')->firstOrFail();
    expect($account->email_verified_at)->not->toBeNull();

    $this->assertDatabaseHas('customer_account_customers', [
        'customer_account_id' => $account->getKey(),
        'customer_id' => $customer->getKey(),
        'tenant_id' => $tenant->getKey(),
    ]);

    app(CurrentTenant::class)->clear();
    $this->actingAs($account, 'customer')
        ->get(route('customer.portal.dashboard'))
        ->assertOk()
        ->assertSee('Portal-clinic')
        ->assertSee('BR-PORTAL-CLAIM-001')
        ->assertSee('Consultation');
});

test('customer portal only shows bookings from explicitly linked workspace profiles', function (): void {
    [$tenantA, $customerA] = customerPortalFixture('alpha-studio', 'BR-PORTAL-ALPHA-001', 'shared.customer@example.com');
    [$tenantB, $customerB] = customerPortalFixture('beta-clinic', 'BR-PORTAL-BETA-001', 'other.customer@example.com');

    $account = CustomerAccount::query()->create([
        'name' => 'Shared Customer',
        'email' => 'shared.customer@example.com',
        'email_verified_at' => now(),
        'password' => 'PortalPassword123',
        'is_active' => true,
    ]);

    DB::table('customer_account_customers')->insert([
        'customer_account_id' => $account->getKey(),
        'customer_id' => $customerA->getKey(),
        'tenant_id' => $tenantA->getKey(),
        'linked_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(CurrentTenant::class)->clear();
    $this->actingAs($account, 'customer')
        ->get(route('customer.portal.dashboard'))
        ->assertOk()
        ->assertSee('Alpha-studio')
        ->assertSee('BR-PORTAL-ALPHA-001')
        ->assertDontSee('Beta-clinic')
        ->assertDontSee('BR-PORTAL-BETA-001');

    expect($customerB->getKey())->not->toBe($customerA->getKey());
});

test('a customer profile cannot be claimed by an account with a different email', function (): void {
    [$tenant, $customer, $booking] = customerPortalFixture(
        'secure-studio',
        'BR-PORTAL-SECURE-001',
        'owner.of.profile@example.com',
    );

    CustomerAccount::query()->create([
        'name' => 'Owner of Email',
        'email' => 'owner.of.profile@example.com',
        'email_verified_at' => now(),
        'password' => 'PortalPassword123',
        'is_active' => true,
    ]);

    $otherAccount = CustomerAccount::query()->create([
        'name' => 'Different Person',
        'email' => 'different.person@example.com',
        'email_verified_at' => now(),
        'password' => 'PortalPassword123',
        'is_active' => true,
    ]);

    $url = URL::temporarySignedRoute(
        'customer.portal.claim.submit',
        now()->addHours(72),
        ['tenant' => $tenant->slug, 'booking' => $booking->booking_reference],
    );

    $this->actingAs($otherAccount, 'customer')
        ->post($url)
        ->assertRedirect()
        ->assertSessionHasErrors('claim');

    $this->assertDatabaseMissing('customer_account_customers', ['customer_id' => $customer->getKey()]);
});

test('expired booking claim links cannot open a customer profile', function (): void {
    [$tenant, , $booking] = customerPortalFixture(
        'expired-studio',
        'BR-PORTAL-EXPIRED-001',
        'expired.customer@example.com',
    );

    $url = URL::temporarySignedRoute(
        'customer.portal.claim',
        now()->subMinute(),
        ['tenant' => $tenant->slug, 'booking' => $booking->booking_reference],
    );

    $this->get($url)->assertForbidden();
});

test('customer payment totals include net cash collections and refunds by currency', function (): void {
    [$tenant, $customer, $booking] = customerPortalFixture(
        'cash-studio',
        'BR-PORTAL-CASH-001',
        'cash.customer@example.com',
    );

    BookingCashMovement::query()->create([
        'tenant_id' => $tenant->getKey(),
        'booking_id' => $booking->getKey(),
        'reference' => 'CASH-PORTAL-COLLECT',
        'type' => 'collection',
        'amount_minor' => 30000,
        'currency' => 'EGP',
        'recorded_at' => now(),
        'metadata' => ['source' => 'test'],
    ]);

    BookingCashMovement::query()->create([
        'tenant_id' => $tenant->getKey(),
        'booking_id' => $booking->getKey(),
        'reference' => 'CASH-PORTAL-REFUND',
        'type' => 'refund',
        'amount_minor' => 5000,
        'currency' => 'EGP',
        'recorded_at' => now(),
        'metadata' => ['source' => 'test'],
    ]);

    $account = CustomerAccount::query()->create([
        'name' => 'Cash Customer',
        'email' => 'cash.customer@example.com',
        'email_verified_at' => now(),
        'password' => 'PortalPassword123',
        'is_active' => true,
    ]);

    DB::table('customer_account_customers')->insert([
        'customer_account_id' => $account->getKey(),
        'customer_id' => $customer->getKey(),
        'tenant_id' => $tenant->getKey(),
        'linked_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(CurrentTenant::class)->clear();

    $this->actingAs($account, 'customer')
        ->get(route('customer.portal.dashboard'))
        ->assertOk()
        ->assertSee('250.00')
        ->assertSee('EGP');
});

test('one customer account can link another workspace profile with a different verified booking email', function (): void {
    [$firstTenant, , $firstBooking] = customerPortalFixture(
        'primary-studio',
        'BR-PORTAL-PRIMARY-001',
        'primary.customer@example.com',
    );
    [$secondTenant, $secondCustomer, $secondBooking] = customerPortalFixture(
        'secondary-clinic',
        'BR-PORTAL-SECONDARY-001',
        'secondary.contact@example.com',
    );

    $account = CustomerAccount::query()->create([
        'name' => 'One Customer',
        'email' => 'primary.customer@example.com',
        'email_verified_at' => now(),
        'password' => 'PortalPassword123',
        'is_active' => true,
    ]);

    app(ClaimCustomerProfile::class)->handle(
        $account,
        (int) $firstTenant->getKey(),
        $firstBooking->booking_reference,
    );

    $url = URL::temporarySignedRoute(
        'customer.portal.claim',
        now()->addHours(72),
        ['tenant' => $secondTenant->slug, 'booking' => $secondBooking->booking_reference],
    );

    $this->actingAs($account, 'customer')
        ->get($url)
        ->assertOk()
        ->assertSee('secondary.contact@example.com');

    $this->post($url)->assertRedirect(route('customer.portal.dashboard'));

    $this->assertDatabaseHas('customer_account_customers', [
        'customer_account_id' => $account->getKey(),
        'customer_id' => $secondCustomer->getKey(),
        'tenant_id' => $secondTenant->getKey(),
    ]);
});


test('customer portal redirects guests and signed-in customers to the correct guard pages', function (): void {
    $this->get(route('customer.portal.dashboard'))
        ->assertRedirect(route('customer.portal.login'));

    $account = CustomerAccount::query()->create([
        'name' => 'Portal Redirect Customer',
        'email' => 'portal.redirect@example.com',
        'email_verified_at' => now(),
        'password' => 'PortalPassword123',
        'is_active' => true,
    ]);

    $this->actingAs($account, 'customer')
        ->get(route('customer.portal.login'))
        ->assertRedirect(route('customer.portal.dashboard'));

    $this->post(route('customer.portal.logout'))
        ->assertRedirect(route('customer.portal.login'));

    $this->get(route('customer.portal.dashboard'))
        ->assertRedirect(route('customer.portal.login'));
});

test('customer booking notification contains a signed 72-hour customer portal claim link', function (): void {
    [$tenant, $customer, $booking] = customerPortalFixture(
        'claim-mail-studio',
        'BR-PORTAL-MAIL-001',
        'claim.mail@example.com',
    );

    $mail = (new BookingNotification($booking, 'created'))->toMail($customer);
    $claimUrl = $mail->actionUrl;

    expect($claimUrl)->toBeString()->toContain('signature=');

    parse_str((string) parse_url($claimUrl, PHP_URL_QUERY), $query);

    expect($query)->toHaveKeys(['expires', 'signature']);

    $expiresAt = CarbonImmutable::createFromTimestamp((int) $query['expires'], 'UTC');

    expect($expiresAt->greaterThanOrEqualTo(now('UTC')->addHours(71)))->toBeTrue()
        ->and($expiresAt->lessThanOrEqualTo(now('UTC')->addHours(72)))->toBeTrue();

    $this->get($claimUrl)
        ->assertOk()
        ->assertSee($tenant->slug)
        ->assertSee($customer->email)
        ->assertSee($booking->booking_reference);
});

test('customer portal password reset notification and token update the dedicated customer account', function (): void {
    $account = CustomerAccount::query()->create([
        'name' => 'Portal Password Customer',
        'email' => 'portal.password@example.com',
        'email_verified_at' => now(),
        'password' => 'OldPortalPassword123',
        'is_active' => true,
    ]);

    Notification::fake();

    $this->post(route('customer.portal.password.email'), [
        'email' => $account->email,
    ])->assertRedirect()
        ->assertSessionHas('status');

    Notification::assertSentTo($account, CustomerAccountPasswordResetNotification::class);

    $token = Password::broker('customer_accounts')->createToken($account);

    $this->post(route('customer.portal.password.update'), [
        'token' => $token,
        'email' => $account->email,
        'password' => 'NewPortalPassword456',
        'password_confirmation' => 'NewPortalPassword456',
    ])->assertRedirect(route('customer.portal.login'));

    $account->refresh();

    expect(Hash::check('NewPortalPassword456', $account->password))->toBeTrue();

    $this->post(route('customer.portal.login.store'), [
        'email' => $account->email,
        'password' => 'NewPortalPassword456',
    ])->assertRedirect(route('customer.portal.dashboard'));

    $this->get(route('customer.portal.dashboard'))->assertOk();
});
