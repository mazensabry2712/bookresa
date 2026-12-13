<?php

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus as BookingPaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerAccount;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Notifications\BookingNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

function linkedCustomerPortalTestFixture(string $slug, string $reference, string $email): array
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
        'name' => 'Linked Portal Customer '.ucfirst($slug),
        'phone' => '01012345678',
        'normalized_phone' => '201012345678',
        'email' => $email,
        'first_seen_at' => CarbonImmutable::now('UTC'),
        'last_seen_at' => CarbonImmutable::now('UTC'),
    ]);

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Signature Haircut', 'ar' => 'قصة شعر مميزة'],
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

    app(CurrentTenant::class)->clear();

    return [$tenant, $customer, $booking];
}

function linkedCustomerPortalTestAccount(string $name, string $email): CustomerAccount
{
    return CustomerAccount::query()->create([
        'name' => $name,
        'email' => $email,
        'email_verified_at' => now(),
        'password' => 'PortalPassword123',
        'is_active' => true,
    ]);
}

function linkCustomerPortalTestProfile(CustomerAccount $account, Customer $customer, Tenant $tenant): void
{
    DB::table('customer_account_customers')->insert([
        'customer_account_id' => $account->getKey(),
        'customer_id' => $customer->getKey(),
        'tenant_id' => $tenant->getKey(),
        'linked_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function linkedCustomerPortalTestUrl(Tenant $tenant, Booking $booking): string
{
    return URL::temporarySignedRoute(
        'customer.portal.claim',
        now()->addHours(72),
        ['tenant' => $tenant->slug, 'booking' => $booking->booking_reference],
    );
}

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

test('a guest reopening an already linked booking claim can sign in and resume the portal', function (): void {
    [$tenant, $customer, $booking] = linkedCustomerPortalTestFixture(
        'linked-guest-studio',
        'BR-PORTAL-LINKED-GUEST-001',
        'linked.guest@example.com',
    );

    $account = linkedCustomerPortalTestAccount('Linked Guest', 'linked.guest@example.com');
    linkCustomerPortalTestProfile($account, $customer, $tenant);

    $this->get(linkedCustomerPortalTestUrl($tenant, $booking))
        ->assertOk()
        ->assertSee(__('customer_portal.profile_already_linked_sign_in'))
        ->assertSee(route('customer.portal.login'));

    $this->assertSessionHas('customer_portal.pending_claim');

    $this->post(route('customer.portal.login.store'), [
        'email' => $account->email,
        'password' => 'PortalPassword123',
    ])->assertRedirect(route('customer.portal.claim.resume'));

    $this->get(route('customer.portal.claim.resume'))
        ->assertRedirect(route('customer.portal.dashboard'));

    $this->assertDatabaseCount('customer_account_customers', 1);
    $this->get(route('customer.portal.dashboard'))
        ->assertOk()
        ->assertSee($booking->booking_reference);
});

test('signing in with the wrong customer account does not transfer a linked profile', function (): void {
    [$tenant, $customer, $booking] = linkedCustomerPortalTestFixture(
        'linked-wrong-account-studio',
        'BR-PORTAL-LINKED-WRONG-001',
        'profile.owner@example.com',
    );

    $ownerAccount = linkedCustomerPortalTestAccount('Profile Owner', 'profile.owner@example.com');
    $differentAccount = linkedCustomerPortalTestAccount('Different Customer', 'different.customer@example.com');
    linkCustomerPortalTestProfile($ownerAccount, $customer, $tenant);

    $this->get(linkedCustomerPortalTestUrl($tenant, $booking))
        ->assertOk()
        ->assertSee(__('customer_portal.profile_already_linked_sign_in'));

    $this->post(route('customer.portal.login.store'), [
        'email' => $differentAccount->email,
        'password' => 'PortalPassword123',
    ])->assertRedirect(route('customer.portal.claim.resume'));

    $this->get(route('customer.portal.claim.resume'))
        ->assertRedirect(route('customer.portal.login'));

    $this->assertGuest('customer');
    $this->assertSessionHas('customer_portal.pending_claim');
    $this->assertDatabaseHas('customer_account_customers', [
        'customer_account_id' => $ownerAccount->getKey(),
        'customer_id' => $customer->getKey(),
        'tenant_id' => $tenant->getKey(),
    ]);
    $this->assertDatabaseMissing('customer_account_customers', [
        'customer_account_id' => $differentAccount->getKey(),
        'customer_id' => $customer->getKey(),
    ]);

    $this->post(route('customer.portal.login.store'), [
        'email' => $ownerAccount->email,
        'password' => 'PortalPassword123',
    ])->assertRedirect(route('customer.portal.claim.resume'));

    $this->get(route('customer.portal.claim.resume'))
        ->assertRedirect(route('customer.portal.dashboard'));

    $this->get(route('customer.portal.dashboard'))
        ->assertOk()
        ->assertSee($booking->booking_reference);
});

test('an already authenticated owner reopening a linked booking claim goes straight to the portal', function (): void {
    [$tenant, $customer, $booking] = linkedCustomerPortalTestFixture(
        'linked-owner-studio',
        'BR-PORTAL-LINKED-OWNER-001',
        'linked.owner@example.com',
    );

    $account = linkedCustomerPortalTestAccount('Linked Owner', 'linked.owner@example.com');
    linkCustomerPortalTestProfile($account, $customer, $tenant);

    $this->actingAs($account, 'customer')
        ->get(linkedCustomerPortalTestUrl($tenant, $booking))
        ->assertRedirect(route('customer.portal.dashboard'));
});

test('a different signed-in customer is offered a safe account switch for an already linked profile', function (): void {
    [$tenant, $customer, $booking] = linkedCustomerPortalTestFixture(
        'linked-switch-studio',
        'BR-PORTAL-LINKED-SWITCH-001',
        'linked.switch.owner@example.com',
    );

    $ownerAccount = linkedCustomerPortalTestAccount('Linked Switch Owner', 'linked.switch.owner@example.com');
    $differentAccount = linkedCustomerPortalTestAccount('Other Signed In Customer', 'other.signed.in@example.com');
    linkCustomerPortalTestProfile($ownerAccount, $customer, $tenant);

    $this->actingAs($differentAccount, 'customer')
        ->get(linkedCustomerPortalTestUrl($tenant, $booking))
        ->assertOk()
        ->assertSee(__('customer_portal.different_signed_in_account'))
        ->assertSee(__('customer_portal.sign_out_and_switch'));

    $this->post(route('customer.portal.logout'))
        ->assertRedirect(route('customer.portal.login'));

    $this->assertGuest('customer');
    $this->assertSessionHas('customer_portal.pending_claim');
    $this->assertDatabaseHas('customer_account_customers', [
        'customer_account_id' => $ownerAccount->getKey(),
        'customer_id' => $customer->getKey(),
        'tenant_id' => $tenant->getKey(),
    ]);
});

test('booking emails send already linked customers to the customer portal instead of another claim link', function (): void {
    [$tenant, $customer, $booking] = linkedCustomerPortalTestFixture(
        'linked-email-studio',
        'BR-PORTAL-LINKED-EMAIL-001',
        'linked.email@example.com',
    );

    $account = linkedCustomerPortalTestAccount('Linked Email', 'linked.email@example.com');
    linkCustomerPortalTestProfile($account, $customer, $tenant);

    $mail = (new BookingNotification($booking, 'created'))->toMail($customer);

    expect($mail->actionUrl)->toBe(route('customer.portal.login'))
        ->and($mail->actionText)->toBe(__('customer_portal.open_customer_portal'))
        ->and($mail->introLines)->toContain(__('customer_portal.linked_profile_booking_email'));
});
