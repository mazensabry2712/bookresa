<?php

use App\Domain\Booking\Actions\UpdateBookingStatus;
use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus as BookingPaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Customer\Models\Customer;
use App\Domain\Payment\Actions\RecordBookingCashMovement;
use App\Domain\Payment\Actions\RecordBookingCommissionRemittance;
use App\Domain\Payment\Models\BookingCashMovement;
use App\Domain\Payment\Models\BookingCommissionAllocation;
use App\Domain\Payment\Models\BookingCommissionRemittance;
use App\Domain\Payment\Services\BookingCashCommissionLedger;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

uses(RefreshDatabase::class);

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

function cashLedgerTestTenant(string $slug = 'cash-ledger-workspace'): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => 'Cash Ledger Clinic', 'ar' => 'عيادة سجل النقدية'],
        'timezone' => 'Africa/Cairo',
    ]);

    app(PlatformSettings::class)->put([
        'booking_commission_enabled' => '1',
        'commission_free_booking_limit' => '0',
        'monthly_booking_commission_rate_basis_points' => '1000',
    ]);

    return $tenant;
}

function cashLedgerTestBooking(Tenant $tenant, string $reference, int $amountMinor = 20000): Booking
{
    app(CurrentTenant::class)->set($tenant);

    $customer = Customer::query()->create([
        'name' => 'Cash Ledger Customer',
        'phone' => '01012345678',
        'normalized_phone' => '201012345678',
    ]);

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Cash Consultation', 'ar' => 'استشارة نقدية'],
        'price_minor' => $amountMinor,
        'currency' => 'EGP',
        'duration_minutes' => 30,
    ]);

    return Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'service_name_snapshot' => ['en' => 'Cash Consultation', 'ar' => 'استشارة نقدية'],
        'service_price_minor_snapshot' => $amountMinor,
        'service_currency_snapshot' => 'EGP',
        'service_duration_minutes_snapshot' => 30,
        'service_buffer_minutes_snapshot' => 0,
        'starts_at' => now()->addDays(2),
        'ends_at' => now()->addDays(2)->addMinutes(30),
        'block_ends_at' => now()->addDays(2)->addMinutes(30),
        'status' => BookingStatus::Pending,
        'payment_status' => BookingPaymentStatus::Unpaid,
        'payment_method' => 'cash',
        'booking_reference' => $reference,
    ]);
}

function confirmCashLedgerBooking(Booking $booking): BookingCommissionAllocation
{
    Notification::fake();

    app(UpdateBookingStatus::class)->handle($booking, BookingStatus::Confirmed);

    return BookingCommissionAllocation::query()
        ->where('booking_id', $booking->getKey())
        ->firstOrFail();
}

test('cash collections and refunds keep booking status and commission due in sync', function (): void {
    $tenant = cashLedgerTestTenant('cash-ledger-collection');
    $booking = cashLedgerTestBooking($tenant, 'BR-CASH-LEDGER-001');
    $allocation = confirmCashLedgerBooking($booking);

    $firstCollection = app(RecordBookingCashMovement::class)->handle(
        $booking,
        'collection',
        10000,
        'CASH-RECEIPT-001',
    );

    expect($firstCollection->amount_minor)->toBe(10000)
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::PartiallyPaid);

    app(RecordBookingCashMovement::class)->handle(
        $booking->fresh(),
        'collection',
        10000,
        'CASH-RECEIPT-002',
    );

    expect($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::Paid)
        ->and(BookingCashMovement::query()->where('booking_id', $booking->id)->count())->toBe(2);

    app(RecordBookingCashMovement::class)->handle(
        $booking->fresh(),
        'refund',
        2500,
        'CASH-REFUND-001',
    );

    $balance = app(BookingCashCommissionLedger::class)->balance($allocation);

    expect($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::PartiallyPaid)
        ->and($balance['collected_minor'])->toBe(17500)
        ->and($balance['commission_due_minor'])->toBe(1750)
        ->and($balance['remitted_minor'])->toBe(0)
        ->and($balance['outstanding_minor'])->toBe(1750);
});

test('cash movements cannot exceed the booking balance or refund more than collected', function (): void {
    $tenant = cashLedgerTestTenant('cash-ledger-limits');
    $booking = cashLedgerTestBooking($tenant, 'BR-CASH-LEDGER-002');
    confirmCashLedgerBooking($booking);

    app(RecordBookingCashMovement::class)->handle($booking, 'collection', 15000, 'CASH-LIMIT-001');

    expect(fn () => app(RecordBookingCashMovement::class)->handle(
        $booking->fresh(),
        'collection',
        5001,
        'CASH-LIMIT-002',
    ))->toThrow(RuntimeException::class, 'Cash collection exceeds the remaining booking balance.');

    expect(fn () => app(RecordBookingCashMovement::class)->handle(
        $booking->fresh(),
        'refund',
        15001,
        'CASH-LIMIT-003',
    ))->toThrow(RuntimeException::class, 'Cash refund exceeds the amount actually collected.');

    expect(BookingCashMovement::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and($booking->fresh()->payment_status)->toBe(BookingPaymentStatus::PartiallyPaid);
});

test('cash commission remittances are capped at the receivable and retain transfer references', function (): void {
    $tenant = cashLedgerTestTenant('cash-ledger-remittance');
    $booking = cashLedgerTestBooking($tenant, 'BR-CASH-LEDGER-003');
    $allocation = confirmCashLedgerBooking($booking);

    app(RecordBookingCashMovement::class)->handle(
        $booking,
        'collection',
        20000,
        'CASH-RECEIPT-003',
    );

    $recorder = app(RecordBookingCommissionRemittance::class);
    $first = $recorder->handle(
        (int) $allocation->getKey(),
        'received',
        750,
        'BANK-CASH-COMMISSION-001',
    );

    expect($first->amount_minor)->toBe(750)
        ->and($first->external_reference)->toBe('BANK-CASH-COMMISSION-001');

    expect(fn () => $recorder->handle(
        (int) $allocation->getKey(),
        'received',
        1251,
        'BANK-CASH-COMMISSION-OVER',
    ))->toThrow(RuntimeException::class, 'Remittance exceeds the outstanding cash commission receivable.');

    $recorder->handle(
        (int) $allocation->getKey(),
        'received',
        1250,
        'BANK-CASH-COMMISSION-002',
    );

    $recorder->handle(
        (int) $allocation->getKey(),
        'refunded',
        250,
        'BANK-CASH-COMMISSION-REFUND-001',
    );

    $balance = app(BookingCashCommissionLedger::class)->balance($allocation);

    expect(BookingCommissionRemittance::query()->where('booking_commission_allocation_id', $allocation->id)->count())->toBe(3)
        ->and($balance['collected_minor'])->toBe(20000)
        ->and($balance['commission_due_minor'])->toBe(2000)
        ->and($balance['remitted_minor'])->toBe(1750)
        ->and($balance['outstanding_minor'])->toBe(250);
});

test('cash ledger rejects duplicate external receipt references within a workspace', function (): void {
    $tenant = cashLedgerTestTenant('cash-ledger-duplicate-ref');
    $booking = cashLedgerTestBooking($tenant, 'BR-CASH-LEDGER-004');
    confirmCashLedgerBooking($booking);

    $recorder = app(RecordBookingCashMovement::class);
    $recorder->handle($booking, 'collection', 5000, 'RECEIPT-DUPLICATE-001');

    expect(fn () => $recorder->handle(
        $booking->fresh(),
        'collection',
        5000,
        'RECEIPT-DUPLICATE-001',
    ))->toThrow(RuntimeException::class, 'This external cash reference has already been recorded in this workspace.');

    expect(BookingCashMovement::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

test('finance admin can view cash commission receivables and record an external remittance', function (): void {
    $tenant = cashLedgerTestTenant('cash-ledger-finance-ui');
    $booking = cashLedgerTestBooking($tenant, 'BR-CASH-FINANCE-001');
    $allocation = confirmCashLedgerBooking($booking);

    app(RecordBookingCashMovement::class)->handle(
        $booking,
        'collection',
        20000,
        'CASH-FINANCE-RECEIPT-001',
    );

    $admin = User::factory()->create(['email' => 'cash-finance-admin@example.com']);
    PlatformAdmin::query()->create([
        'user_id' => $admin->id,
        'is_active' => true,
        'role' => 'finance_admin',
        'permissions' => [],
    ]);

    app(CurrentTenant::class)->clear();

    $this->actingAs($admin)
        ->get(route('admin.commissions.index'))
        ->assertOk()
        ->assertSee('Cash commission receivables')
        ->assertSee('BR-CASH-FINANCE-001')
        ->assertSee('20.00 EGP');

    $this->actingAs($admin)
        ->post(route('admin.commissions.cash-remittances.store', [
            'allocation' => $allocation->getKey(),
        ]), [
            'type' => 'received',
            'amount' => '20.00',
            'external_reference' => 'BANK-CASH-FINANCE-001',
            'notes' => 'Verified transfer from workspace',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'Cash commission remittance recorded.');

    expect(BookingCommissionRemittance::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('booking_commission_allocation_id', $allocation->getKey())
        ->where('external_reference', 'BANK-CASH-FINANCE-001')
        ->value('amount_minor'))->toBe(2000);
});
