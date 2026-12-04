<?php

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\BookingCommission;
use App\Domain\Payment\Models\BookingCashMovement;
use App\Domain\Payment\Models\BookingCommissionAllocation;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\WorkspacePayout;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

function platformCommissionUiAdmin(string $role = 'finance_admin'): User
{
    $user = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
        'role' => $role,
        'permissions' => [],
    ]);

    return $user;
}

function platformCommissionUiWorkspace(string $slug, string $name, string $email): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $name, $email): void {
        BusinessProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => ['en' => $name, 'ar' => $name.' عربي'],
            'email' => $email,
            'timezone' => 'Africa/Cairo',
        ]);
    });

    return $tenant;
}

function platformCommissionUiBooking(Tenant $tenant, string $reference, string $paymentMethod): Booking
{
    return app(CurrentTenant::class)->run($tenant, function () use ($tenant, $reference, $paymentMethod): Booking {
        $phone = '010'.str_pad((string) (abs(crc32($reference)) % 100000000), 8, '0', STR_PAD_LEFT);
        $serviceSuffix = strtoupper(substr(hash('sha256', $reference), 0, 6));

        $customer = Customer::query()->create([
            'name' => 'Commission Directory Customer',
            'phone' => $phone,
            'normalized_phone' => '2'.substr($phone, 1),
        ]);

        $service = app(CreateService::class)->handle([
            'name' => ['en' => 'Directory Consultation '.$serviceSuffix, 'ar' => 'استشارة '.$serviceSuffix],
            'price_minor' => 10000,
            'currency' => 'EGP',
            'duration_minutes' => 30,
        ]);

        $startsAt = CarbonImmutable::parse('2026-12-04 09:00:00', 'Africa/Cairo')->utc();

        return Booking::query()->create([
            'tenant_id' => $tenant->getKey(),
            'customer_id' => $customer->getKey(),
            'service_id' => $service->getKey(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(30),
            'block_ends_at' => $startsAt->addMinutes(30),
            'status' => BookingStatus::Pending,
            'payment_status' => 'unpaid',
            'payment_method' => $paymentMethod,
            'booking_reference' => $reference,
        ]);
    });
}

function platformCommissionUiOnlineEntry(
    Tenant $tenant,
    string $bookingReference,
    string $paymentReference,
    string $currency,
    int $commissionMinor,
    int $workspaceNetMinor,
): BookingCommission {
    $booking = platformCommissionUiBooking($tenant, $bookingReference, 'online');

    return app(CurrentTenant::class)->run($tenant, function () use (
        $tenant,
        $booking,
        $paymentReference,
        $currency,
        $commissionMinor,
        $workspaceNetMinor,
    ): BookingCommission {
        $payment = Payment::query()->create([
            'payable_type' => $booking->getMorphClass(),
            'payable_id' => $booking->getKey(),
            'reference' => $paymentReference,
            'provider' => 'fake',
            'amount_minor' => $commissionMinor + $workspaceNetMinor,
            'currency' => $currency,
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'metadata' => [],
        ]);

        return BookingCommission::query()->create([
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'booking_ordinal' => 1001,
            'free_booking_allowance' => 1000,
            'commission_policy_version' => 'monthly-booking-v1',
            'customer_id' => $booking->customer_id,
            'customer_ordinal' => 1001,
            'included_customer_limit' => 1000,
            'eligible' => true,
            'rate_basis_points' => 1000,
            'gross_amount_minor' => $commissionMinor + $workspaceNetMinor,
            'refunded_amount_minor' => 0,
            'commission_amount_minor' => $commissionMinor,
            'workspace_net_minor' => $workspaceNetMinor,
            'currency' => $currency,
            'status' => 'accrued',
            'metadata' => [],
        ]);
    });
}

function platformCommissionUiCashAllocation(Tenant $tenant, string $bookingReference): BookingCommissionAllocation
{
    $booking = platformCommissionUiBooking($tenant, $bookingReference, 'cash');

    return app(CurrentTenant::class)->run($tenant, function () use ($tenant, $booking): BookingCommissionAllocation {
        $allocation = BookingCommissionAllocation::query()->create([
            'tenant_id' => $tenant->getKey(),
            'booking_id' => $booking->getKey(),
            'period_start' => CarbonImmutable::parse('2026-12-01')->toDateString(),
            'period_end' => CarbonImmutable::parse('2026-12-31')->toDateString(),
            'timezone' => 'Africa/Cairo',
            'booking_ordinal' => 1001,
            'free_booking_allowance' => 1000,
            'commission_enabled' => true,
            'eligible' => true,
            'rate_basis_points' => 1000,
            'booking_amount_minor_snapshot' => 10000,
            'commission_amount_minor_snapshot' => 1000,
            'currency' => 'EGP',
            'policy_version' => 'monthly-booking-v1',
            'qualified_at' => now(),
            'metadata' => [],
        ]);

        BookingCashMovement::query()->create([
            'tenant_id' => $tenant->getKey(),
            'booking_id' => $booking->getKey(),
            'reference' => 'CASH-DIRECTORY-'.$booking->getKey(),
            'type' => 'collection',
            'amount_minor' => 6000,
            'currency' => 'EGP',
            'recorded_at' => now(),
            'metadata' => [],
        ]);

        return $allocation;
    });
}

test('commission workspace presents currency-separated totals and responsive finance sections', function (): void {
    $admin = platformCommissionUiAdmin();
    $egpWorkspace = platformCommissionUiWorkspace('commission-egp', 'Commission EGP Clinic', 'finance-egp@example.test');
    $usdWorkspace = platformCommissionUiWorkspace('commission-usd', 'Commission USD Studio', 'finance-usd@example.test');

    platformCommissionUiOnlineEntry($egpWorkspace, 'BR-COMMISSION-EGP-001', 'PAY-COMMISSION-EGP-001', 'EGP', 500, 9500);
    platformCommissionUiOnlineEntry($usdWorkspace, 'BR-COMMISSION-USD-001', 'PAY-COMMISSION-USD-001', 'USD', 250, 4750);

    WorkspacePayout::query()->create([
        'tenant_id' => $egpWorkspace->getKey(),
        'reference' => 'PAYOUT-COMMISSION-EGP',
        'currency' => 'EGP',
        'amount_minor' => 1000,
        'status' => 'paid',
        'payout_method' => 'Bank transfer',
        'payout_reference' => 'EXT-COMMISSION-EGP',
        'created_by' => $admin->getKey(),
        'paid_at' => now(),
        'metadata' => [],
    ]);

    WorkspacePayout::query()->create([
        'tenant_id' => $usdWorkspace->getKey(),
        'reference' => 'PAYOUT-COMMISSION-USD',
        'currency' => 'USD',
        'amount_minor' => 750,
        'status' => 'pending',
        'payout_method' => 'Bank transfer',
        'created_by' => $admin->getKey(),
        'metadata' => [],
    ]);

    app(CurrentTenant::class)->clear();

    $this->actingAs($admin)
        ->get(route('admin.commissions.index'))
        ->assertOk()
        ->assertSee('platform-commissions.css', false)
        ->assertSee('br-commissions-stats', false)
        ->assertSee('br-commission-balance-card', false)
        ->assertSee('Commission EGP Clinic')
        ->assertSee('Commission USD Studio')
        ->assertViewHas('currencySummaries', function ($summaries): bool {
            $egp = $summaries->firstWhere('currency', 'EGP');
            $usd = $summaries->firstWhere('currency', 'USD');

            return $summaries->count() === 2
                && $egp['commission_minor'] === 500
                && $egp['paid_out_minor'] === 1000
                && $usd['commission_minor'] === 250
                && $usd['paid_out_minor'] === 0;
        })
        ->assertViewHas('stats', fn (array $stats): bool => $stats['commission_records'] === 2
            && $stats['paid_payouts'] === 1
            && $stats['pending_payouts'] === 1);
});

test('commission payout cash and online ledgers have independent server-side search filters', function (): void {
    $admin = platformCommissionUiAdmin();
    $egpWorkspace = platformCommissionUiWorkspace('commission-filter-egp', 'Filter Commission Clinic', 'filter-egp@example.test');
    $usdWorkspace = platformCommissionUiWorkspace('commission-filter-usd', 'Filter Commission Studio', 'filter-usd@example.test');

    platformCommissionUiOnlineEntry($egpWorkspace, 'BR-FILTER-EGP-001', 'PAY-FILTER-EGP-001', 'EGP', 500, 9500);
    platformCommissionUiOnlineEntry($usdWorkspace, 'BR-FILTER-USD-001', 'PAY-FILTER-USD-001', 'USD', 250, 4750);
    platformCommissionUiCashAllocation($egpWorkspace, 'BR-CASH-FILTER-001');

    WorkspacePayout::query()->create([
        'tenant_id' => $egpWorkspace->getKey(),
        'reference' => 'PAYOUT-FILTER-EGP',
        'currency' => 'EGP',
        'amount_minor' => 1000,
        'status' => 'paid',
        'payout_method' => 'Bank transfer',
        'payout_reference' => 'EXT-FILTER-EGP-001',
        'created_by' => $admin->getKey(),
        'paid_at' => now(),
        'metadata' => [],
    ]);

    WorkspacePayout::query()->create([
        'tenant_id' => $usdWorkspace->getKey(),
        'reference' => 'PAYOUT-FILTER-USD',
        'currency' => 'USD',
        'amount_minor' => 500,
        'status' => 'pending',
        'payout_method' => 'Wallet',
        'created_by' => $admin->getKey(),
        'metadata' => [],
    ]);

    app(CurrentTenant::class)->clear();

    $this->actingAs($admin)
        ->get(route('admin.commissions.index', ['commission_search' => 'PAY-FILTER-USD-001']))
        ->assertOk()
        ->assertViewHas('commissions', fn ($records): bool => $records->total() === 1)
        ->assertViewHas('commissionSearch', 'PAY-FILTER-USD-001');

    $this->actingAs($admin)
        ->get(route('admin.commissions.index', ['payout_search' => 'EXT-FILTER-EGP-001', 'payout_status' => 'paid']))
        ->assertOk()
        ->assertViewHas('payouts', fn ($records): bool => $records->total() === 1)
        ->assertViewHas('payoutStatus', 'paid');

    $this->actingAs($admin)
        ->get(route('admin.commissions.index', ['cash_search' => 'BR-CASH-FILTER-001']))
        ->assertOk()
        ->assertViewHas('cashReceivables', fn ($records): bool => $records->total() === 1)
        ->assertSee('BR-CASH-FILTER-001');
});

test('finance view-only admins cannot access commission management actions page', function (): void {
    $viewer = platformCommissionUiAdmin('viewer');

    $this->actingAs($viewer)
        ->get(route('admin.commissions.index'))
        ->assertForbidden();
});
