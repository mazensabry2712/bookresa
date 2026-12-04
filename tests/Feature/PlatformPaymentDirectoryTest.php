<?php

use App\Domain\Billing\Models\Subscription;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function platformPaymentsAdminUser(string $role = 'super_admin'): User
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

function platformPaymentsTenant(string $slug, string $name, string $email): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($name, $email): void {
        BusinessProfile::query()->create([
            'name' => ['en' => $name, 'ar' => $name.' عربي'],
            'email' => $email,
            'phone' => '01012345678',
            'timezone' => 'Africa/Cairo',
        ]);
    });

    return $tenant;
}

function platformPaymentsRecord(
    Tenant $tenant,
    string $reference,
    PaymentStatus $status = PaymentStatus::Paid,
    int $amountMinor = 25000,
    int $refundedMinor = 0,
    string $currency = 'EGP',
    string $provider = 'kashier',
    bool $subscription = false,
): Payment {
    return app(CurrentTenant::class)->run($tenant, function () use (
        $reference,
        $status,
        $amountMinor,
        $refundedMinor,
        $currency,
        $provider,
        $subscription,
    ): Payment {
        return Payment::query()->create([
            'payable_type' => $subscription
                ? (new Subscription())->getMorphClass()
                : 'App\\Domain\\Booking\\Models\\Booking',
            'payable_id' => 1,
            'reference' => $reference,
            'provider' => $provider,
            'provider_reference' => 'provider-'.$reference,
            'amount_minor' => $amountMinor,
            'refunded_amount_minor' => $refundedMinor,
            'currency' => $currency,
            'status' => $status,
            'method' => 'card',
            'metadata' => ['test_reference' => $reference],
        ]);
    });
}

test('public payments alias redirects and preserves filters and locale', function (): void {
    $admin = platformPaymentsAdminUser();

    $this->actingAs($admin)
        ->get(route('admin.public-payments-alias', [
            'locale' => 'ar',
            'search' => 'PAY-100',
            'status' => 'paid',
            'provider' => 'kashier',
            'page' => 2,
        ]))
        ->assertRedirect(route('admin.payments.index', [
            'locale' => 'ar',
            'search' => 'PAY-100',
            'status' => 'paid',
            'provider' => 'kashier',
            'page' => 2,
        ]));
});

test('platform payment directory shows cross-workspace records, status metrics and responsive assets', function (): void {
    $admin = platformPaymentsAdminUser();
    $tenant = platformPaymentsTenant('cedar-medical', 'Cedar Medical', 'finance@cedar.example');
    $secondTenant = platformPaymentsTenant('nile-clinic', 'Nile Clinic', 'accounts@nile.example');

    platformPaymentsRecord($tenant, 'PAY-CEDAR-PAID', PaymentStatus::Paid, 25000);
    platformPaymentsRecord($tenant, 'PAY-CEDAR-PENDING', PaymentStatus::Pending, 12000);
    platformPaymentsRecord($secondTenant, 'PAY-NILE-FAILED', PaymentStatus::Failed, 9000);
    platformPaymentsRecord($secondTenant, 'PAY-NILE-REFUNDED', PaymentStatus::Refunded, 5000, 5000, 'USD');

    $this->actingAs($admin)
        ->get(route('admin.payments.index'))
        ->assertOk()
        ->assertSee('platform-payments.css', false)
        ->assertSee('br-payments-grid', false)
        ->assertSee('Cedar Medical')
        ->assertSee('Nile Clinic')
        ->assertSee('PAY-CEDAR-PAID')
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === 4
            && $stats['paid'] === 1
            && $stats['pending'] === 1
            && $stats['failed'] === 1
            && $stats['refunded'] === 1
            && $stats['cancelled'] === 0);
});

test('platform payment search matches provider references and workspace details', function (): void {
    $admin = platformPaymentsAdminUser();
    $cedar = platformPaymentsTenant('cedar-search', 'Cedar Dental', 'billing@cedar.example');
    $palm = platformPaymentsTenant('palm-search', 'Palm Salon', 'accounts@palm.example');

    platformPaymentsRecord($cedar, 'PAY-CEDAR-SEARCH', PaymentStatus::Paid);
    platformPaymentsRecord($palm, 'PAY-PALM-SEARCH', PaymentStatus::Pending);

    $this->actingAs($admin)
        ->get(route('admin.payments.index', ['search' => 'provider-PAY-CEDAR-SEARCH']))
        ->assertOk()
        ->assertSee('PAY-CEDAR-SEARCH')
        ->assertDontSee('PAY-PALM-SEARCH');

    $this->actingAs($admin)
        ->get(route('admin.payments.index', ['search' => 'billing@cedar.example']))
        ->assertOk()
        ->assertSee('Cedar Dental')
        ->assertDontSee('Palm Salon');

    $this->actingAs($admin)
        ->get(route('admin.payments.index', ['search' => 'palm-search']))
        ->assertOk()
        ->assertSee('PAY-PALM-SEARCH');
});

test('platform payment filters support status and provider and ignore invalid values', function (): void {
    $admin = platformPaymentsAdminUser();
    $tenant = platformPaymentsTenant('filter-workspace', 'Filter Workspace', 'filters@example.test');

    platformPaymentsRecord($tenant, 'PAY-FILTER-KASHIER', PaymentStatus::Paid, 25000, 0, 'EGP', 'kashier');
    platformPaymentsRecord($tenant, 'PAY-FILTER-OTHER', PaymentStatus::Paid, 15000, 0, 'EGP', 'manual');
    platformPaymentsRecord($tenant, 'PAY-FILTER-PENDING', PaymentStatus::Pending, 10000, 0, 'EGP', 'kashier');

    $this->actingAs($admin)
        ->get(route('admin.payments.index', ['status' => 'paid', 'provider' => 'kashier']))
        ->assertOk()
        ->assertSee('PAY-FILTER-KASHIER')
        ->assertDontSee('PAY-FILTER-OTHER')
        ->assertDontSee('PAY-FILTER-PENDING')
        ->assertViewHas('payments', fn ($payments): bool => $payments->total() === 1);

    $this->actingAs($admin)
        ->get(route('admin.payments.index', ['status' => 'invalid', 'provider' => 'not-a-provider']))
        ->assertOk()
        ->assertSee('PAY-FILTER-KASHIER')
        ->assertSee('PAY-FILTER-OTHER')
        ->assertViewHas('activeStatus', '')
        ->assertViewHas('activeProvider', '');
});

test('platform payment details show workspace profile and remaining refund balance', function (): void {
    $admin = platformPaymentsAdminUser();
    $tenant = platformPaymentsTenant('detail-workspace', 'Detail Workspace', 'payments@detail.example');
    $payment = platformPaymentsRecord($tenant, 'PAY-DETAIL-001', PaymentStatus::Paid, 30000, 10000);

    $this->actingAs($admin)
        ->get(route('admin.payments.show', $payment->getKey()))
        ->assertOk()
        ->assertSee('Detail Workspace')
        ->assertSee('payments@detail.example')
        ->assertSee('300.00')
        ->assertSee('100.00')
        ->assertSee('200.00')
        ->assertSee(__('Verify payment'))
        ->assertSee(__('Refund remaining balance'))
        ->assertSee('Payment metadata');
});

test('finance viewers can review payment records but cannot verify or refund them', function (): void {
    $viewer = platformPaymentsAdminUser('viewer');
    $tenant = platformPaymentsTenant('read-only-workspace', 'Read Only Workspace', 'readonly@workspace.example');
    $payment = platformPaymentsRecord($tenant, 'PAY-READONLY-001', PaymentStatus::Paid);

    $this->actingAs($viewer)
        ->get(route('admin.public-payments-alias'))
        ->assertRedirect(route('admin.payments.index'));

    $this->actingAs($viewer)
        ->get(route('admin.payments.index'))
        ->assertOk()
        ->assertSee('Read Only Workspace')
        ->assertSee(__('Your role can review payment records but cannot verify or refund payments.'));

    $this->actingAs($viewer)
        ->get(route('admin.payments.show', $payment->getKey()))
        ->assertOk()
        ->assertSee(__('Your role can review payment records but cannot verify or refund payments.'))
        ->assertDontSee(route('admin.payments.refund', $payment->getKey()), false);

    $this->actingAs($viewer)
        ->post(route('admin.payments.verify', $payment->getKey()))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->post(route('admin.payments.refund', $payment->getKey()))
        ->assertForbidden();
});

test('pending and fully refunded payments do not show a refund action', function (): void {
    $admin = platformPaymentsAdminUser();
    $tenant = platformPaymentsTenant('refund-state-workspace', 'Refund State Workspace', 'refunds@example.test');
    $pending = platformPaymentsRecord($tenant, 'PAY-NOT-PAID', PaymentStatus::Pending);
    $refunded = platformPaymentsRecord($tenant, 'PAY-FULLY-REFUNDED', PaymentStatus::Paid, 20000, 20000);

    $this->actingAs($admin)
        ->get(route('admin.payments.show', $pending->getKey()))
        ->assertOk()
        ->assertSee(__('Only paid payments can be refunded.'))
        ->assertDontSee(__('Refund remaining balance'));

    $this->actingAs($admin)
        ->get(route('admin.payments.show', $refunded->getKey()))
        ->assertOk()
        ->assertSee(__('This payment has no refundable balance left.'));
});
