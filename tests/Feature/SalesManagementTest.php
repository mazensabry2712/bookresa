<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureInvoiceStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Services\SyncWorkspaceFeatureInvoicePaymentStatus;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Sales\Models\SalesCommission;
use App\Domain\Sales\Models\SalesCommissionPayout;
use App\Domain\Sales\Models\SalesCommissionPolicy;
use App\Domain\Sales\Models\SalesLead;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Sales\Models\SalesRepresentativeCommissionPolicy;
use App\Domain\Sales\Models\SalesRepresentativePayable;
use App\Domain\Sales\Models\SalesRepresentativePayablePayoutItem;
use App\Domain\Sales\Services\CaptureSalesReferral;
use App\Domain\Sales\Services\RecordSalesCommission;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

function salesManagementAdmin(string $role = 'sales_admin'): User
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

function salesTransferProof(): UploadedFile
{
    return UploadedFile::fake()->create(
        'bank-transfer-proof.pdf',
        80,
        'application/pdf',
    );
}

function salesManagementWorkspace(string $slug, string $email): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $email): void {
        BusinessProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => ['en' => 'Sales Test Clinic', 'ar' => 'عيادة اختبار المبيعات'],
            'email' => $email,
            'phone' => '01000000000',
            'timezone' => 'Africa/Cairo',
            'locale' => 'ar',
        ]);
    });

    return $tenant;
}

function salesManagementApprovedCommissionPolicy(
    int $acquisitionRate = 2500,
    int $renewalRate = 1000,
    bool $subscriptionsEnabled = true,
    bool $featureInvoicesEnabled = false,
): SalesCommissionPolicy {
    return SalesCommissionPolicy::query()->create([
        'acquisition_rate_basis_points' => $acquisitionRate,
        'renewal_rate_basis_points' => $renewalRate,
        'renewal_limit' => 6,
        'renewal_window_months' => 6,
        'attribution_window_days' => 14,
        'subscriptions_enabled' => $subscriptionsEnabled,
        'feature_invoices_enabled' => $featureInvoicesEnabled,
        'effective_from' => CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
        'change_reason' => 'Explicit test fixture representing an approved and effective commission agreement.',
    ]);
}

function salesManagementRepresentative(string $code = 'BR-SALES-0001'): SalesRepresentative
{
    return SalesRepresentative::query()->create([
        'name' => 'Test Sales Representative',
        'email' => 'sales-rep-'.strtolower(str_replace('-', '', $code)).'@example.test',
        'phone' => '01111111111',
        'referral_code' => $code,
        'level' => 'trainee',
        'status' => 'active',
    ]);
}

function salesManagementSubscription(Tenant $tenant): Subscription
{
    $plan = Plan::query()->create([
        'name' => ['en' => 'Starter', 'ar' => 'المبتدئة'],
        'description' => ['en' => 'Starter subscription'],
        'price_minor' => 20000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 100000,
        'additional_customer_price_minor' => 0,
        'trial_days' => 0,
        'is_active' => true,
    ]);

    return app(CurrentTenant::class)->run($tenant, fn (): Subscription => Subscription::query()->create([
        'tenant_id' => $tenant->getKey(),
        'plan_id' => $plan->getKey(),
        'start_at' => CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
        'end_at' => CarbonImmutable::parse('2027-01-01 00:00:00', 'UTC'),
        'status' => SubscriptionStatus::Active,
        'payment_status' => PaymentStatus::Pending,
        'price_minor' => 20000,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 100000,
        'additional_customer_price_minor' => 0,
        'pricing_snapshot' => ['trial_days' => 0, 'modules' => []],
        'metadata' => [],
    ]));
}

function salesManagementCharge(
    Tenant $tenant,
    Subscription $subscription,
    string $reference,
    int $amountMinor = 20000,
): Payment {
    return app(CurrentTenant::class)->run($tenant, fn (): Payment => Payment::query()->create([
        'tenant_id' => $tenant->getKey(),
        'payable_type' => $subscription->getMorphClass(),
        'payable_id' => $subscription->getKey(),
        'reference' => $reference,
        'provider' => 'test',
        'provider_reference' => 'provider-'.$reference,
        'amount_minor' => $amountMinor,
        'refunded_amount_minor' => 0,
        'currency' => 'EGP',
        'status' => PaymentStatus::Processing,
        'metadata' => [],
    ]));
}


function salesManagementFeatureInvoice(
    Tenant $tenant,
    int $amountMinor,
    string $reference,
    CarbonImmutable $periodStart,
): WorkspaceFeatureInvoice {
    $periodEnd = $periodStart->addMonthNoOverflow();
    $account = app(CurrentTenant::class)->run($tenant, fn (): WorkspaceFeatureBillingAccount => WorkspaceFeatureBillingAccount::query()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'billing_anchor_at' => $periodStart,
        'current_period_start' => $periodStart,
        'current_period_end' => $periodEnd,
        'next_invoice_at' => $periodEnd,
    ]));

    return app(CurrentTenant::class)->run($tenant, fn (): WorkspaceFeatureInvoice => WorkspaceFeatureInvoice::query()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $account->getKey(),
        'reference' => 'WFI-'.$reference,
        'invoice_number' => 'BRF-'.$reference,
        'idempotency_key' => 'sales-test-feature-invoice-'.$reference,
        'status' => WorkspaceFeatureInvoiceStatus::Open,
        'currency' => 'EGP',
        'period_start' => $periodStart,
        'period_end' => $periodEnd,
        'subtotal_minor' => $amountMinor,
        'discount_minor' => 0,
        'adjustment_minor' => 0,
        'tax_minor' => 0,
        'total_minor' => $amountMinor,
        'refunded_minor' => 0,
        'issued_at' => $periodStart,
        'due_at' => $periodStart->addDays(7),
        'pricing_snapshot' => ['schema_version' => 1],
        'metadata' => [],
    ]));
}

function salesManagementSettleFeatureInvoice(
    Tenant $tenant,
    WorkspaceFeatureInvoice $invoice,
    string $reference,
    CarbonImmutable $paidAt,
): Payment {
    $payment = app(CurrentTenant::class)->run($tenant, fn (): Payment => Payment::query()->create([
        'tenant_id' => $tenant->getKey(),
        'payable_type' => $invoice->getMorphClass(),
        'payable_id' => $invoice->getKey(),
        'reference' => $reference,
        'provider' => 'test',
        'provider_reference' => 'provider-'.$reference,
        'amount_minor' => (int) $invoice->total_minor,
        'refunded_amount_minor' => 0,
        'currency' => $invoice->currency,
        'status' => PaymentStatus::Processing,
        'metadata' => [],
    ]));

    return app(CurrentTenant::class)->run($tenant, function () use ($payment, $invoice, $paidAt): Payment {
        $payment->forceFill([
            'status' => PaymentStatus::Paid,
            'paid_at' => $paidAt,
        ])->save();

        $invoice->forceFill([
            'status' => WorkspaceFeatureInvoiceStatus::Paid,
            'paid_at' => $paidAt,
            'metadata' => array_merge($invoice->metadata ?? [], [
                'paid_payment_id' => (int) $payment->getKey(),
            ]),
        ])->save();

        app(RecordSalesCommission::class)->sync($payment->fresh());

        return $payment->fresh();
    });
}

function salesManagementCollect(Payment $payment, CarbonImmutable $paidAt): Payment
{
    return app(CurrentTenant::class)->run(
        $payment->tenant,
        function () use ($payment, $paidAt): Payment {
            $payment->forceFill([
                'status' => PaymentStatus::Paid,
                'paid_at' => $paidAt,
            ])->save();

            return $payment->fresh();
        },
    );
}

test('sales admin can access the sales workspace while read only platform users cannot', function (): void {
    $salesAdmin = salesManagementAdmin('sales_admin');

    $this->withoutVite();

    $this->actingAs($salesAdmin)
        ->get(route('admin.sales.index'))
        ->assertOk()
        ->assertSee(__('sales.title'))
        ->assertSee('platform-sales.css', false)
        ->assertSee(__('sales.referral_link'));

    $viewer = salesManagementAdmin('viewer');

    $this->actingAs($viewer)
        ->get(route('admin.sales.index'))
        ->assertForbidden();
});

test('sales agreement listing is separate from the protected effective-dated agreement creation screen', function (): void {
    $salesAdmin = salesManagementAdmin('sales_admin');
    $defaultRepresentative = salesManagementRepresentative('BR-AGREEMENT-GLOBAL');
    $individualRepresentative = salesManagementRepresentative('BR-AGREEMENT-INDIVIDUAL');

    SalesCommissionPolicy::query()->create([
        'acquisition_rate_basis_points' => 2500,
        'renewal_rate_basis_points' => 1000,
        'renewal_limit' => 6,
        'renewal_window_months' => 6,
        'attribution_window_days' => 14,
        'subscriptions_enabled' => true,
        'feature_invoices_enabled' => false,
        'effective_from' => now('UTC')->subDay(),
        'change_reason' => 'Approved global default commission policy.',
        'created_by' => $salesAdmin->getKey(),
    ]);

    SalesRepresentativeCommissionPolicy::query()->create([
        'representative_id' => $individualRepresentative->getKey(),
        'acquisition_rate_basis_points' => 1850,
        'renewal_rate_basis_points' => 725,
        'renewal_limit' => 3,
        'renewal_window_months' => 4,
        'attribution_window_days' => 30,
        'subscriptions_enabled' => true,
        'feature_invoices_enabled' => false,
        'effective_from' => now('UTC')->subHour(),
        'change_reason' => 'Signed individual commission agreement.',
        'created_by' => $salesAdmin->getKey(),
    ]);

    $this->withoutVite()
        ->actingAs($salesAdmin);

    $listing = $this->get(route('admin.sales.index', ['section' => 'agreements']))
        ->assertOk()
        ->assertSee(__('sales.agreement_register_title'))
        ->assertSee(__('sales.add_agreement'))
        ->assertSee(__('sales.agreement_actions'))
        ->assertSee($defaultRepresentative->name)
        ->assertSee($individualRepresentative->name)
        ->assertSee(route('admin.sales.agreements.create', ['representative_id' => $individualRepresentative->getKey()]))
        ->assertDontSee('data-sales-agreement-select', false)
        ->assertDontSee('id="sales-agreement-form"', false);

    $creation = $this->get(route('admin.sales.agreements.create', [
        'representative_id' => $individualRepresentative->getKey(),
    ]))
        ->assertOk()
        ->assertSee(__('sales.agreement_form_title'))
        ->assertSee(__('sales.agreement_versioning_notice'))
        ->assertSee($defaultRepresentative->name)
        ->assertSee($individualRepresentative->name)
        ->assertSee('data-sales-agreement-select', false)
        ->assertSee('data-current-source="global"', false)
        ->assertSee('data-current-source="individual"', false)
        ->assertSee('data-acquisition-rate="25.00"', false)
        ->assertSee('data-acquisition-rate="18.50"', false)
        ->assertSee('data-next-effective-min=', false)
        ->assertSee('data-sales-agreement-form', false);

    expect(substr_count($listing->getContent(), 'id="sales-agreement-form"'))->toBe(0)
        ->and(substr_count($creation->getContent(), 'id="sales-agreement-form"'))->toBe(1);
});

test('sales referral copy controls support clipboard fallback and accessible feedback', function (): void {
    $salesAdmin = salesManagementAdmin('sales_admin');
    salesManagementRepresentative('BR-COPY-LINK');

    $this->withoutVite()
        ->actingAs($salesAdmin)
        ->get(route('admin.sales.index'))
        ->assertOk()
        ->assertSee('data-copy-success-text', false)
        ->assertSee('data-copy-failure-text', false)
        ->assertSee('aria-live="polite"', false)
        ->assertSee("document.execCommand('copy')", false)
        ->assertSee(__('sales.copied'))
        ->assertSee(__('sales.copy_failed'));
});

test('representative referral stores an encrypted first-touch cookie beyond the default session lifetime', function (): void {
    $representative = salesManagementRepresentative('BR-FIRST-CLICK');

    $response = $this->get(route('sales.referral', ['code' => $representative->referral_code]))
        ->assertRedirect('/register')
        ->assertSessionHas('bookresa_sales_referral_code', $representative->referral_code);

    $cookie = collect($response->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === 'bookresa_sales_referral');

    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now('UTC')->addDays(13)->timestamp)
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getValue())->not->toBe($representative->referral_code)
        ->and(Crypt::decryptString($cookie->getValue()))->toContain($representative->referral_code);

    $otherRepresentative = salesManagementRepresentative('BR-SECOND-CLICK');
    $request = Request::create('/', 'GET', [], [
        'bookresa_sales_referral' => $representative->referral_code,
    ]);
    $request->setLaravelSession(app('session')->driver());

    app(CaptureSalesReferral::class)->rememberFirstTouch($otherRepresentative->referral_code, $request);

    expect($request->session()->get('bookresa_sales_referral_code'))
        ->toBe($representative->referral_code);
});

test('business onboarding captures referral from the durable cookie after session expiry', function (): void {
    $representative = salesManagementRepresentative('BR-COOKIE-CAPTURE');
    $tenant = salesManagementWorkspace('sales-cookie-capture-workspace', 'cookie-capture@example.test');
    $owner = User::factory()->create(['email' => 'cookie-capture@example.test']);
    $request = Request::create('/', 'GET', [], [
        'bookresa_sales_referral' => $representative->referral_code,
    ]);
    $request->setLaravelSession(app('session')->driver());

    app(CaptureSalesReferral::class)->captureFromSession($request, $tenant, $owner);

    expect(SalesLead::query()->where('tenant_id', $tenant->getKey())->value('representative_id'))
        ->toBe($representative->getKey());
});

test('referral captures a new workspace only once and never claims a previously collected subscriber', function (): void {
    $representative = salesManagementRepresentative('BR-ATTRIBUTION');
    $tenant = salesManagementWorkspace('sales-attributed-workspace', 'attributed@example.test');
    $owner = User::factory()->create(['email' => 'attributed@example.test']);

    $lead = app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);

    expect($lead)->toBeInstanceOf(SalesLead::class)
        ->and($lead->representative_id)->toBe($representative->getKey())
        ->and($lead->tenant_id)->toBe($tenant->getKey())
        ->and($lead->source)->toBe('referral_link');

    expect(app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner))
        ->toBeNull()
        ->and(SalesLead::query()->where('tenant_id', $tenant->getKey())->count())->toBe(1);

    $paidTenant = salesManagementWorkspace('sales-existing-subscriber', 'existing@example.test');
    $paidOwner = User::factory()->create(['email' => 'existing@example.test']);
    $subscription = salesManagementSubscription($paidTenant);
    $payment = salesManagementCharge($paidTenant, $subscription, 'PAY-EXISTING-SUBSCRIBER');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-02 12:00:00', 'UTC'));

    expect(app(CaptureSalesReferral::class)->capture($representative->referral_code, $paidTenant, $paidOwner))
        ->toBeNull()
        ->and(SalesLead::query()->where('tenant_id', $paidTenant->getKey())->exists())->toBeFalse();
});

test('newly collected subscription payment earns acquisition and renewal commission exactly once', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    $representative = salesManagementRepresentative('BR-COMMISSION');
    $tenant = salesManagementWorkspace('sales-commission-workspace', 'commission@example.test');
    $owner = User::factory()->create(['email' => 'commission@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);

    $firstPayment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-FIRST');
    salesManagementCollect($firstPayment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

    $firstCommission = SalesCommission::query()->where('payment_id', $firstPayment->getKey())->firstOrFail();

    expect($firstCommission->commission_type)->toBe('acquisition')
        ->and($firstCommission->rate_basis_points)->toBe(2500)
        ->and($firstCommission->base_amount_minor)->toBe(20000)
        ->and($firstCommission->amount_minor)->toBe(5000)
        ->and($firstCommission->status)->toBe('pending');

    app(RecordSalesCommission::class)->sync($firstPayment);
    expect(SalesCommission::query()->where('payment_id', $firstPayment->getKey())->count())->toBe(1);

    $renewalPayment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-RENEWAL');
    salesManagementCollect($renewalPayment, CarbonImmutable::parse('2027-01-04 10:00:00', 'UTC'));

    $renewalCommission = SalesCommission::query()->where('payment_id', $renewalPayment->getKey())->firstOrFail();

    expect($renewalCommission->commission_type)->toBe('renewal')
        ->and($renewalCommission->rate_basis_points)->toBe(1000)
        ->and($renewalCommission->amount_minor)->toBe(2000)
        ->and(SalesCommission::query()->count())->toBe(2)
        ->and(SalesLead::query()->where('tenant_id', $tenant->getKey())->value('status'))->toBe('converted');
});

test('partial and full subscription refunds reconcile unpaid sales commission', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    $representative = salesManagementRepresentative('BR-REFUND');
    $tenant = salesManagementWorkspace('sales-refund-workspace', 'refund@example.test');
    $owner = User::factory()->create(['email' => 'refund@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);

    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-REFUND');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();

    app(CurrentTenant::class)->run($tenant, function () use ($payment): void {
        $payment->forceFill(['refunded_amount_minor' => 5000])->save();
    });

    $commission->refresh();
    expect($commission->base_amount_minor)->toBe(15000)
        ->and($commission->amount_minor)->toBe(3750)
        ->and($commission->status)->toBe('pending');

    app(CurrentTenant::class)->run($tenant, function () use ($payment): void {
        $payment->forceFill([
            'status' => PaymentStatus::Refunded,
            'refunded_amount_minor' => 20000,
        ])->save();
    });

    $commission->refresh();
    expect($commission->base_amount_minor)->toBe(0)
        ->and($commission->amount_minor)->toBe(0)
        ->and($commission->status)->toBe('void')
        ->and(SalesLead::query()->where('tenant_id', $tenant->getKey())->value('status'))->toBe('qualified');
});

test('refund after commission payout leaves an auditable finance review marker', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    $representative = salesManagementRepresentative('BR-PAID-REFUND');
    $tenant = salesManagementWorkspace('sales-paid-refund-workspace', 'paid-refund@example.test');
    $owner = User::factory()->create(['email' => 'paid-refund@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);

    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-PAID-REFUND');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();
    $commission->forceFill([
        'status' => 'paid',
        'payout_reference' => 'BANK-TRANSFER-001',
        'paid_at' => now(),
    ])->save();

    app(CurrentTenant::class)->run($tenant, function () use ($payment): void {
        $payment->forceFill([
            'status' => PaymentStatus::Refunded,
            'refunded_amount_minor' => 20000,
        ])->save();
    });

    $commission->refresh();
    expect($commission->status)->toBe('paid')
        ->and(data_get($commission->metadata, 'post_payout_refund_reviews.0.refunded_amount_minor'))->toBe(20000)
        ->and(data_get($commission->metadata, 'post_payout_refund_reviews.0.revised_commission_minor'))->toBe(0);
});

test('trial and non subscription payments never create sales commission', function (): void {
    $representative = salesManagementRepresentative('BR-TRIAL');
    $tenant = salesManagementWorkspace('sales-trial-workspace', 'trial@example.test');
    $owner = User::factory()->create(['email' => 'trial@example.test']);
    $lead = app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $plan = Plan::query()->create([
        'name' => ['en' => 'Trial', 'ar' => 'تجربة'],
        'price_minor' => 0,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 100000,
        'additional_customer_price_minor' => 0,
        'trial_days' => 14,
        'is_active' => true,
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $plan): void {
        Subscription::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'start_at' => now(),
            'end_at' => now()->addDays(14),
            'status' => SubscriptionStatus::Trial,
            'payment_status' => PaymentStatus::Pending,
            'price_minor' => 0,
            'currency' => 'EGP',
            'billing_period' => PlanBillingPeriod::Monthly,
            'included_customer_limit' => 100000,
            'additional_customer_price_minor' => 0,
            'pricing_snapshot' => ['trial_days' => 14],
            'metadata' => [],
        ]);
    });

    expect($lead->fresh()->status)->toBe('trial')
        ->and(SalesCommission::query()->count())->toBe(0);
});

test('zero commission rates pause accrual while collected subscription payments still convert the lead', function (): void {
    $zeroRatePolicy = salesManagementApprovedCommissionPolicy(0, 0);
    $representative = salesManagementRepresentative('BR-NO-RATE');
    $tenant = salesManagementWorkspace('sales-no-rate-workspace', 'no-rate@example.test');
    $owner = User::factory()->create(['email' => 'no-rate@example.test']);
    $lead = app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-NO-RATE');

    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

    expect($zeroRatePolicy->acquisition_rate_basis_points)->toBe(0)
        ->and($zeroRatePolicy->renewal_rate_basis_points)->toBe(0)
        ->and(config('sales.first_payment_rate_basis_points'))->toBe(2500)
        ->and(SalesCommission::query()->count())->toBe(0)
        ->and($lead?->fresh()->status)->toBe('converted');

    app(CurrentTenant::class)->run($tenant, function () use ($payment): void {
        $payment->forceFill([
            'status' => PaymentStatus::Refunded,
            'refunded_amount_minor' => 20000,
        ])->save();
    });

    expect($lead?->fresh()->status)->toBe('qualified');
});

test('existing workspaces outside the attribution window cannot be assigned to a representative', function (): void {
    $representative = salesManagementRepresentative('BR-OLD-WORKSPACE');
    $tenant = salesManagementWorkspace('sales-old-workspace', 'old-workspace@example.test');
    $tenant->forceFill(['created_at' => now('UTC')->subDays(15)])->save();
    $owner = User::factory()->create(['email' => 'old-workspace@example.test']);

    expect(app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner))
        ->toBeNull()
        ->and(SalesLead::query()->where('tenant_id', $tenant->getKey())->exists())->toBeFalse();
});

test('sales team can manage leads but only finance can record commission payouts', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);

    $representative = salesManagementRepresentative('BR-ROLE-SPLIT');
    $tenant = salesManagementWorkspace('sales-role-split-workspace', 'role-split@example.test');
    $owner = User::factory()->create(['email' => 'role-split@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-ROLE-SPLIT');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();
    Storage::fake('local');
    $salesAdmin = salesManagementAdmin('sales_admin');
    $financeMaker = salesManagementAdmin('finance_admin');
    $financeReviewer = salesManagementAdmin('finance_admin');

    $this->actingAs($salesAdmin)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '50.00'],
            'payout_reference' => 'BANK-SALES-ROLE-001',
            'payout_method' => 'bank_transfer',
            'proof' => salesTransferProof(),
        ])
        ->assertForbidden();

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '50.00'],
            'payout_reference' => 'BANK-SALES-ROLE-001',
            'payout_method' => 'bank_transfer',
            'proof' => salesTransferProof(),
        ])
        ->assertRedirect();

    $payout = SalesCommissionPayout::query()->firstOrFail();

    expect($commission->fresh()->status)->toBe('pending')
        ->and($commission->fresh()->paid_amount_minor)->toBe(0)
        ->and($payout->status)->toBe('pending_review');

    $this->actingAs($financeMaker)
        ->patch(route('admin.sales.payouts.review', $payout), [
            'decision' => 'approve',
        ])
        ->assertForbidden();

    $this->actingAs($financeReviewer)
        ->patch(route('admin.sales.payouts.review', $payout), [
            'decision' => 'approve',
        ])
        ->assertRedirect();

    expect($commission->fresh()->status)->toBe('paid')
        ->and($commission->fresh()->payout_reference)->toBe('BANK-SALES-ROLE-001')
        ->and($payout->fresh()->status)->toBe('transferred')
        ->and($payout->fresh()->reviewed_by)->toBe($financeReviewer->getKey());

    $this->actingAs($salesAdmin)
        ->get(route('admin.sales.index'))
        ->assertOk()
        ->assertSee('Sales Test Clinic');

    $this->actingAs($financeMaker)
        ->get(route('admin.sales.index'))
        ->assertOk()
        ->assertSee('PAY-SALES-ROLE-SPLIT')
        ->assertSee('Workspace #'.$tenant->getKey())
        ->assertDontSee('Sales Test Clinic');

    $this->actingAs($financeMaker)
        ->get(route('admin.sales.index', ['commission_search' => 'Sales Test Clinic']))
        ->assertOk()
        ->assertDontSee('PAY-SALES-ROLE-SPLIT')
        ->assertSee(__('sales.no_commissions'));

    $this->actingAs($financeMaker)
        ->get(route('admin.sales.index', ['commission_search' => 'PAY-SALES-ROLE-SPLIT']))
        ->assertOk()
        ->assertSee('PAY-SALES-ROLE-SPLIT')
        ->assertDontSee('Sales Test Clinic');
});

test('refunding an acquisition charge does not undo conversion when another subscription charge remains collected', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);

    $representative = salesManagementRepresentative('BR-RENEWAL-RETAIN');
    $tenant = salesManagementWorkspace('sales-renewal-retain-workspace', 'renewal-retain@example.test');
    $owner = User::factory()->create(['email' => 'renewal-retain@example.test']);
    $lead = app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);

    $first = salesManagementCharge($tenant, $subscription, 'PAY-SALES-RETAIN-FIRST');
    salesManagementCollect($first, CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));
    $renewal = salesManagementCharge($tenant, $subscription, 'PAY-SALES-RETAIN-RENEW');
    salesManagementCollect($renewal, CarbonImmutable::parse('2027-01-01 10:00:00', 'UTC'));

    app(CurrentTenant::class)->run($tenant, function () use ($first): void {
        $first->forceFill([
            'status' => PaymentStatus::Refunded,
            'refunded_amount_minor' => 20000,
        ])->save();
    });

    expect($lead?->fresh()->status)->toBe('converted')
        ->and(SalesCommission::query()->where('payment_id', $first->getKey())->value('status'))->toBe('void')
        ->and(SalesCommission::query()->where('payment_id', $renewal->getKey())->value('status'))->toBe('pending');
});

test('commission config defaults are not an approved effective financial policy', function (): void {
    expect(config('sales.first_payment_rate_basis_points'))->toBe(2500)
        ->and(config('sales.renewal_rate_basis_points'))->toBe(1000)
        ->and(SalesCommissionPolicy::effectiveAt(CarbonImmutable::now('UTC')))->toBeNull();
});

test('a payment without an effective policy converts the lead but cannot be reclassified as acquisition later', function (): void {
    $representative = salesManagementRepresentative('BR-NO-APPROVED-POLICY');
    $tenant = salesManagementWorkspace('sales-no-approved-policy', 'no-policy@example.test');
    $owner = User::factory()->create(['email' => 'no-policy@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $firstPayment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-NO-APPROVED-POLICY');

    salesManagementCollect($firstPayment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

    expect(SalesCommissionPolicy::effectiveAt(CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC')))->toBeNull()
        ->and(SalesCommission::query()->where('payment_id', $firstPayment->getKey())->exists())->toBeFalse()
        ->and(SalesLead::query()->where('tenant_id', $tenant->getKey())->value('status'))->toBe('converted');

    SalesCommissionPolicy::query()->create([
        'acquisition_rate_basis_points' => 2500,
        'renewal_rate_basis_points' => 500,
        'renewal_limit' => 6,
        'renewal_window_months' => 6,
        'attribution_window_days' => 14,
        'subscriptions_enabled' => true,
        'feature_invoices_enabled' => false,
        'effective_from' => CarbonImmutable::parse('2026-12-10 00:00:00', 'UTC'),
        'change_reason' => 'A signed commission agreement becomes effective after the original customer payment.',
    ]);

    $renewalPayment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-POLICY-ACTIVATED-RENEWAL');
    salesManagementCollect($renewalPayment, CarbonImmutable::parse('2026-12-11 10:00:00', 'UTC'));

    $renewalCommission = SalesCommission::query()
        ->where('payment_id', $renewalPayment->getKey())
        ->firstOrFail();

    expect($renewalCommission->commission_type)->toBe('renewal')
        ->and($renewalCommission->rate_basis_points)->toBe(500)
        ->and($renewalCommission->base_amount_minor)->toBe(20000)
        ->and($renewalCommission->amount_minor)->toBe(1000)
        ->and(SalesCommission::query()->count())->toBe(1);
});


test('a trial lead moves to the ended state when its trial subscription expires', function (): void {
    $representative = salesManagementRepresentative('BR-TRIAL-END');
    $tenant = salesManagementWorkspace('sales-trial-ended-workspace', 'trial-ended@example.test');
    $owner = User::factory()->create(['email' => 'trial-ended@example.test']);
    $lead = app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);

    $plan = Plan::query()->create([
        'name' => ['en' => 'Trial', 'ar' => 'تجربة'],
        'price_minor' => 0,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 100000,
        'additional_customer_price_minor' => 0,
        'trial_days' => 14,
        'is_active' => true,
    ]);

    $trial = app(CurrentTenant::class)->run($tenant, fn (): Subscription => Subscription::query()->create([
        'tenant_id' => $tenant->getKey(),
        'plan_id' => $plan->getKey(),
        'start_at' => CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
        'end_at' => CarbonImmutable::parse('2026-12-15 00:00:00', 'UTC'),
        'status' => SubscriptionStatus::Trial,
        'payment_status' => PaymentStatus::Pending,
        'price_minor' => 0,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 100000,
        'additional_customer_price_minor' => 0,
        'pricing_snapshot' => ['trial_days' => 14],
        'metadata' => [],
    ]));

    expect($lead?->fresh()->status)->toBe('trial');

    app(CurrentTenant::class)->run($tenant, function () use ($trial): void {
        $trial->forceFill(['status' => SubscriptionStatus::Expired])->save();
    });

    expect($lead?->fresh()->status)->toBe('trial_expired');
});

test('sales admin can promote representatives and team leaders with active members cannot be demoted', function (): void {
    $salesAdmin = salesManagementAdmin('sales_admin');
    $leader = salesManagementRepresentative('BR-TEAM-LEADER');
    $member = salesManagementRepresentative('BR-TEAM-MEMBER');
    $leader->forceFill(['level' => 'team_leader'])->save();
    $member->forceFill(['manager_id' => $leader->getKey()])->save();

    $this->actingAs($salesAdmin)
        ->patch(route('admin.sales.representatives.level', $member), [
            'level' => 'senior',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('sales_representatives', [
        'id' => $member->getKey(),
        'level' => 'senior',
    ]);

    $this->patch(route('admin.sales.representatives.level', $leader), [
        'level' => 'senior',
    ])->assertUnprocessable();

    $this->patch(route('admin.sales.representatives.level', $leader), [
        'level' => 'team_leader',
    ])->assertRedirect();
});

test('sales commission is limited to the first payment and up to six renewals in six months', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);

    $representative = salesManagementRepresentative('BR-RENEWAL-LIMIT');
    $tenant = salesManagementWorkspace('sales-renewal-limit-workspace', 'renewal-limit@example.test');
    $owner = User::factory()->create(['email' => 'renewal-limit@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);

    $charges = [
        ['PAY-LIMIT-FIRST', '2026-12-04 10:00:00'],
        ['PAY-LIMIT-RENEW-1', '2026-12-10 10:00:00'],
        ['PAY-LIMIT-RENEW-2', '2027-01-10 10:00:00'],
        ['PAY-LIMIT-RENEW-3', '2027-02-10 10:00:00'],
        ['PAY-LIMIT-RENEW-4', '2027-03-10 10:00:00'],
        ['PAY-LIMIT-RENEW-5', '2027-04-10 10:00:00'],
        ['PAY-LIMIT-RENEW-6', '2027-05-10 10:00:00'],
        ['PAY-LIMIT-RENEW-7', '2027-06-05 10:00:00'],
    ];

    foreach ($charges as [$reference, $paidAt]) {
        $payment = salesManagementCharge($tenant, $subscription, $reference);
        salesManagementCollect($payment, CarbonImmutable::parse($paidAt, 'UTC'));
    }

    expect(SalesCommission::query()->count())->toBe(7)
        ->and(SalesCommission::query()->where('commission_type', 'acquisition')->count())->toBe(1)
        ->and(SalesCommission::query()->where('commission_type', 'renewal')->count())->toBe(6)
        ->and(SalesCommission::query()->where('payment_id', Payment::withoutGlobalScopes()->where('reference', 'PAY-LIMIT-RENEW-7')->value('id'))->exists())->toBeFalse();
});

test('partial refund received before commission synchronization earns only on the net collected amount', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);

    $representative = salesManagementRepresentative('BR-EARLY-REFUND');
    $tenant = salesManagementWorkspace('sales-early-refund-workspace', 'early-refund@example.test');
    $owner = User::factory()->create(['email' => 'early-refund@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-EARLY-REFUND');

    app(CurrentTenant::class)->run($tenant, function () use ($payment): void {
        $payment->forceFill([
            'status' => PaymentStatus::Paid,
            'paid_at' => CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'),
            'refunded_amount_minor' => 5000,
        ])->save();
    });

    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();

    expect($commission->base_amount_minor)->toBe(15000)
        ->and($commission->amount_minor)->toBe(3750)
        ->and($commission->status)->toBe('pending')
        ->and(SalesCommission::query()->count())->toBe(1);
});

test('manual sales lead cannot be attached to a workspace with unrelated contact details', function (): void {
    $salesAdmin = salesManagementAdmin('sales_admin');
    $representative = salesManagementRepresentative('BR-MISMATCHED-LEAD');
    $tenant = salesManagementWorkspace('sales-mismatched-workspace', 'workspace-owner@example.test');

    $lead = SalesLead::query()->create([
        'representative_id' => $representative->getKey(),
        'business_name' => 'Cairo Studio',
        'email' => 'different-contact@example.test',
        'phone' => '01099999999',
        'source' => 'field_visit',
        'status' => 'new',
    ]);

    $this->actingAs($salesAdmin)
        ->from(route('admin.sales.index'))
        ->patch(route('admin.sales.leads.workspace', $lead), [
            'tenant_id' => $tenant->getKey(),
        ])
        ->assertRedirect(route('admin.sales.index'))
        ->assertSessionHasErrors('tenant_id');

    expect($lead->fresh()->tenant_id)->toBeNull();
});

test('manual lead can be attached when its Egyptian contact phone matches the workspace profile', function (): void {
    $salesAdmin = salesManagementAdmin('sales_admin');
    $representative = salesManagementRepresentative('BR-MATCHED-PHONE');
    $tenant = salesManagementWorkspace('sales-matched-phone-workspace', 'different-email@example.test');

    $lead = SalesLead::query()->create([
        'representative_id' => $representative->getKey(),
        'business_name' => 'Cairo Studio',
        'email' => 'other-contact@example.test',
        'phone' => '+20 100 000 0000',
        'source' => 'field_visit',
        'status' => 'new',
    ]);

    $this->actingAs($salesAdmin)
        ->patch(route('admin.sales.leads.workspace', $lead), [
            'tenant_id' => $tenant->getKey(),
        ])
        ->assertRedirect();

    expect($lead->fresh()->tenant_id)->toBe($tenant->getKey())
        ->and($lead->fresh()->status)->toBe('qualified');
});

test('sales CRM prevents duplicate lead contact details', function (): void {
    $salesAdmin = salesManagementAdmin('sales_admin');
    $representative = salesManagementRepresentative('BR-DUPLICATE-LEAD');

    $payload = [
        'representative_id' => $representative->getKey(),
        'business_name' => 'Cairo Studio',
        'contact_name' => 'Studio Owner',
        'email' => 'studio-owner@example.test',
        'phone' => '01012345678',
        'business_type' => 'salon',
        'source' => 'field_visit',
    ];

    $this->actingAs($salesAdmin)
        ->from(route('admin.sales.index'))
        ->post(route('admin.sales.leads.store'), $payload)
        ->assertRedirect(route('admin.sales.index', ['section' => 'leads']));

    $this->from(route('admin.sales.index'))
        ->post(route('admin.sales.leads.store'), array_merge($payload, [
            'business_name' => 'Duplicate Studio Record',
        ]))
        ->assertSessionHasErrors('email');

    $this->from(route('admin.sales.index'))
        ->post(route('admin.sales.leads.store'), array_merge($payload, [
            'business_name' => 'Phone Duplicate Studio',
            'email' => 'different-owner@example.test',
        ]))
        ->assertSessionHasErrors('phone');

    expect(SalesLead::query()->count())->toBe(1);
});

test('finance can reserve and independently approve partial payouts without duplicate allocation', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    Storage::fake('local');

    $representative = salesManagementRepresentative('BR-PARTIAL-PAYOUT');
    $tenant = salesManagementWorkspace('sales-partial-payout-workspace', 'partial-payout@example.test');
    $owner = User::factory()->create(['email' => 'partial-payout@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);

    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-PARTIAL-PAYOUT');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));
    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();
    $financeMaker = salesManagementAdmin('finance_admin');
    $financeReviewer = salesManagementAdmin('finance_admin');

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '10.00'],
            'payout_reference' => 'BANK-SALES-PARTIAL-001',
            'payout_method' => 'bank_transfer',
            'notes' => 'First installment',
            'proof' => salesTransferProof(),
        ])
        ->assertRedirect();

    $firstPayout = SalesCommissionPayout::query()->firstOrFail();

    expect($commission->fresh()->status)->toBe('pending')
        ->and($commission->fresh()->paid_amount_minor)->toBe(0)
        ->and($firstPayout->status)->toBe('pending_review')
        ->and($firstPayout->total_amount_minor)->toBe(1000);

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '45.00'],
            'payout_reference' => 'BANK-SALES-PARTIAL-OVERBOOK',
            'payout_method' => 'bank_transfer',
            'proof' => salesTransferProof(),
        ])
        ->assertUnprocessable();

    expect(SalesCommissionPayout::query()->count())->toBe(1);

    $this->actingAs($financeReviewer)
        ->patch(route('admin.sales.payouts.review', $firstPayout), [
            'decision' => 'approve',
        ])
        ->assertRedirect();

    expect($commission->fresh()->status)->toBe('partially_paid')
        ->and($commission->fresh()->paid_amount_minor)->toBe(1000);

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '40.00'],
            'payout_reference' => 'BANK-SALES-PARTIAL-002',
            'payout_method' => 'mobile_wallet',
            'proof' => salesTransferProof(),
        ])
        ->assertRedirect();

    $secondPayout = SalesCommissionPayout::query()->where('payout_reference', 'BANK-SALES-PARTIAL-002')->firstOrFail();

    $this->actingAs($financeReviewer)
        ->patch(route('admin.sales.payouts.review', $secondPayout), [
            'decision' => 'approve',
        ])
        ->assertRedirect();

    expect($commission->fresh()->status)->toBe('paid')
        ->and($commission->fresh()->paid_amount_minor)->toBe(5000)
        ->and(SalesCommissionPayout::query()->count())->toBe(2)
        ->and(SalesCommissionPayout::query()->sum('total_amount_minor'))->toBe(5000);

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '1.00'],
            'payout_reference' => 'BANK-SALES-PARTIAL-003',
            'payout_method' => 'cash',
            'proof' => salesTransferProof(),
        ])
        ->assertUnprocessable();

    expect(SalesCommissionPayout::query()->count())->toBe(2);
});

test('sales admins cannot record payouts and a payout cannot mix different representatives', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    $firstRepresentative = salesManagementRepresentative('BR-PAYOUT-REP-A');
    $firstTenant = salesManagementWorkspace('sales-payout-workspace-a', 'payout-a@example.test');
    $firstOwner = User::factory()->create(['email' => 'payout-a@example.test']);
    app(CaptureSalesReferral::class)->capture($firstRepresentative->referral_code, $firstTenant, $firstOwner);
    $firstSubscription = salesManagementSubscription($firstTenant);
    $firstPayment = salesManagementCharge($firstTenant, $firstSubscription, 'PAY-SALES-PAYOUT-A');
    salesManagementCollect($firstPayment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));
    $firstCommission = SalesCommission::query()->where('payment_id', $firstPayment->getKey())->firstOrFail();

    $secondRepresentative = salesManagementRepresentative('BR-PAYOUT-REP-B');
    $secondTenant = salesManagementWorkspace('sales-payout-workspace-b', 'payout-b@example.test');
    $secondOwner = User::factory()->create(['email' => 'payout-b@example.test']);
    app(CaptureSalesReferral::class)->capture($secondRepresentative->referral_code, $secondTenant, $secondOwner);
    $secondSubscription = salesManagementSubscription($secondTenant);
    $secondPayment = salesManagementCharge($secondTenant, $secondSubscription, 'PAY-SALES-PAYOUT-B');
    salesManagementCollect($secondPayment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));
    $secondCommission = SalesCommission::query()->where('payment_id', $secondPayment->getKey())->firstOrFail();

    $salesAdmin = salesManagementAdmin('sales_admin');
    $this->actingAs($salesAdmin)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$firstCommission->getKey()],
            'amounts' => [$firstCommission->getKey() => '50.00'],
            'payout_reference' => 'BANK-SALES-DENIED-01',
            'payout_method' => 'bank_transfer',
        ])
        ->assertForbidden();

    $financeAdmin = salesManagementAdmin('finance_admin');
    $this->actingAs($financeAdmin)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$firstCommission->getKey(), $secondCommission->getKey()],
            'amounts' => [
                $firstCommission->getKey() => '50.00',
                $secondCommission->getKey() => '50.00',
            ],
            'payout_reference' => 'BANK-SALES-MIXED-01',
            'payout_method' => 'bank_transfer',
            'proof' => salesTransferProof(),
        ])
        ->assertUnprocessable();

    expect(SalesCommissionPayout::query()->count())->toBe(0);
});

test('sales admins can create effective-dated commission policy versions without changing earned commission snapshots', function (): void {
    $salesAdmin = salesManagementAdmin('sales_admin');
    $firstPolicy = SalesCommissionPolicy::query()->create([
        'acquisition_rate_basis_points' => 2500,
        'renewal_rate_basis_points' => 1000,
        'renewal_limit' => 6,
        'renewal_window_months' => 6,
        'attribution_window_days' => 14,
        'subscriptions_enabled' => true,
        'feature_invoices_enabled' => false,
        'effective_from' => CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
        'change_reason' => 'Initial approved policy.',
    ]);

    $representative = salesManagementRepresentative('BR-POLICY-SNAPSHOT');
    $tenant = salesManagementWorkspace('sales-policy-workspace', 'policy@example.test');
    $owner = User::factory()->create(['email' => 'policy@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-POLICY-SNAPSHOT');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));
    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();

    expect($commission->rate_basis_points)->toBe(2500)
        ->and(data_get($commission->metadata, 'policy_snapshot.policy_id'))->toBe($firstPolicy->getKey());

    $this->actingAs($salesAdmin)
        ->post(route('admin.sales.policy.store'), [
            'acquisition_rate_percent' => '12.50',
            'renewal_rate_percent' => '5.00',
            'renewal_limit' => 4,
            'renewal_window_months' => 8,
            'attribution_window_days' => 21,
            'subscriptions_enabled' => '1',
            'change_reason' => 'Founder approved updated sales economics.',
        ])
        ->assertRedirect();

    $firstPolicy->refresh();
    $newPolicy = SalesCommissionPolicy::query()
        ->where('id', '<>', $firstPolicy->getKey())
        ->latest('effective_from')
        ->firstOrFail();

    expect($firstPolicy->effective_until)->not->toBeNull()
        ->and($newPolicy->acquisition_rate_basis_points)->toBe(1250)
        ->and($newPolicy->renewal_rate_basis_points)->toBe(500)
        ->and($newPolicy->subscriptions_enabled)->toBeTrue()
        ->and($newPolicy->feature_invoices_enabled)->toBeFalse()
        ->and($commission->fresh()->rate_basis_points)->toBe(2500);
});

test('feature invoice payments earn commission only when the active policy enables that payment source', function (): void {
    $representative = salesManagementRepresentative('BR-FEATURE-INVOICE-COMMISSION');
    $tenant = salesManagementWorkspace('sales-feature-invoice-workspace', 'feature-invoice@example.test');
    $owner = User::factory()->create(['email' => 'feature-invoice@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);

    SalesCommissionPolicy::query()->create([
        'acquisition_rate_basis_points' => 1500,
        'renewal_rate_basis_points' => 500,
        'renewal_limit' => 6,
        'renewal_window_months' => 6,
        'attribution_window_days' => 14,
        'subscriptions_enabled' => true,
        'feature_invoices_enabled' => true,
        'effective_from' => CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
        'change_reason' => 'Feature invoice commissions enabled for a controlled test.',
    ]);

    $invoice = salesManagementFeatureInvoice(
        $tenant,
        10000,
        'FEATURE-COMMISSION',
        CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
    );
    $payment = salesManagementSettleFeatureInvoice(
        $tenant,
        $invoice,
        'PAY-SALES-FEATURE-INVOICE',
        CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'),
    );

    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();

    expect($commission->subscription_id)->toBeNull()
        ->and($commission->payable_type)->toBe((new WorkspaceFeatureInvoice)->getMorphClass())
        ->and($commission->payable_id)->toBe((int) $invoice->getKey())
        ->and($commission->rate_basis_points)->toBe(1500)
        ->and($commission->amount_minor)->toBe(1500)
        ->and(data_get($commission->metadata, 'policy_snapshot.feature_invoices_enabled'))->toBeTrue();
});




test('duplicate successful feature invoice settlement is not commissionable and remains visible for finance review', function (): void {
    salesManagementApprovedCommissionPolicy(1500, 500, true, true);

    $representative = salesManagementRepresentative('BR-FEATURE-DUPLICATE-SETTLEMENT');
    $tenant = salesManagementWorkspace('sales-feature-invoice-duplicate', 'feature-duplicate@example.test');
    $owner = User::factory()->create(['email' => 'feature-duplicate@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);

    $invoice = salesManagementFeatureInvoice(
        $tenant,
        10000,
        'FEATURE-DUPLICATE-SETTLEMENT',
        CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
    );
    $firstPayment = salesManagementSettleFeatureInvoice(
        $tenant,
        $invoice,
        'PAY-SALES-FEATURE-FIRST-SETTLEMENT',
        CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'),
    );

    $secondPayment = app(CurrentTenant::class)->run($tenant, fn (): Payment => Payment::query()->create([
        'tenant_id' => $tenant->getKey(),
        'payable_type' => $invoice->getMorphClass(),
        'payable_id' => $invoice->getKey(),
        'reference' => 'PAY-SALES-FEATURE-DUPLICATE-SETTLEMENT',
        'provider' => 'test',
        'provider_reference' => 'provider-feature-duplicate-settlement',
        'amount_minor' => (int) $invoice->total_minor,
        'refunded_amount_minor' => 0,
        'currency' => $invoice->currency,
        'status' => PaymentStatus::Processing,
        'metadata' => [],
    ]));

    app(CurrentTenant::class)->run($tenant, function () use ($secondPayment): void {
        $secondPayment->forceFill([
            'status' => PaymentStatus::Paid,
            'paid_at' => CarbonImmutable::parse('2026-12-04 10:05:00', 'UTC'),
        ])->save();

        app(SyncWorkspaceFeatureInvoicePaymentStatus::class)->handle(
            $secondPayment->fresh(),
            PaymentStatus::Paid,
        );
    });

    $review = data_get($secondPayment->fresh()->metadata, 'workspace_feature_invoice_settlement_review');
    $commission = SalesCommission::query()->where('payment_id', $firstPayment->getKey())->firstOrFail();

    expect($commission->amount_minor)->toBe(1500)
        ->and(SalesCommission::query()->count())->toBe(1)
        ->and((int) data_get($invoice->fresh()->metadata, 'paid_payment_id'))->toBe((int) $firstPayment->getKey())
        ->and($secondPayment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($review['status'])->toBe('required')
        ->and($review['reason'])->toBe('invoice_already_paid_by_another_payment')
        ->and((int) $review['original_payment_id'])->toBe((int) $firstPayment->getKey());
});
test('a disabled feature invoice commission source does not turn the first subscription charge into a renewal', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000, true, false);

    $representative = salesManagementRepresentative('BR-FEATURE-INVOICE-SOURCE-DISABLED');
    $tenant = salesManagementWorkspace('sales-feature-invoice-source-disabled', 'feature-source-disabled@example.test');
    $owner = User::factory()->create(['email' => 'feature-source-disabled@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);

    $featureInvoice = salesManagementFeatureInvoice(
        $tenant,
        10000,
        'FEATURE-SOURCE-DISABLED',
        CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'),
    );
    $featureInvoicePayment = salesManagementSettleFeatureInvoice(
        $tenant,
        $featureInvoice,
        'PAY-SALES-FEATURE-SOURCE-DISABLED',
        CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'),
    );

    expect(SalesCommission::query()->where('payment_id', $featureInvoicePayment->getKey())->exists())->toBeFalse();

    $subscription = salesManagementSubscription($tenant);
    $subscriptionPayment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-FIRST-SUBSCRIPTION-AFTER-ADDON');
    salesManagementCollect($subscriptionPayment, CarbonImmutable::parse('2026-12-05 10:00:00', 'UTC'));

    $commission = SalesCommission::query()->where('payment_id', $subscriptionPayment->getKey())->firstOrFail();

    expect($commission->commission_type)->toBe('acquisition')
        ->and($commission->rate_basis_points)->toBe(2500)
        ->and($commission->amount_minor)->toBe(5000);
});

test('representative-specific commission rates override effective global rates and are snapshotted', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    $representative = salesManagementRepresentative('BR-REP-RATE-OVERRIDE');
    $representative->forceFill([
        'acquisition_rate_basis_points_override' => 4000,
        'renewal_rate_basis_points_override' => 2000,
    ])->save();

    $tenant = salesManagementWorkspace('sales-rep-rate-workspace', 'rep-rate@example.test');
    $owner = User::factory()->create(['email' => 'rep-rate@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-REP-RATE');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));

    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();

    expect($commission->rate_basis_points)->toBe(4000)
        ->and(data_get($commission->metadata, 'policy_snapshot.representative_acquisition_override'))->toBe(4000);
});

test('finance can create and independently approve partial manual payable payouts', function (): void {
    Storage::fake('local');

    $representative = salesManagementRepresentative('BR-MANUAL-PAYABLE');
    $financeMaker = salesManagementAdmin('finance_admin');
    $financeReviewer = salesManagementAdmin('finance_admin');

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payables.store'), [
            'representative_id' => $representative->getKey(),
            'type' => 'bonus',
            'description' => 'December activation bonus',
            'amount' => '120.00',
            'currency' => 'EGP',
            'notes' => 'Approved against the December performance review.',
            'due_at' => '2026-12-20',
        ])
        ->assertRedirect(route('admin.sales.index', ['section' => 'payables']));

    $payable = SalesRepresentativePayable::query()->firstOrFail();

    expect($payable->amount_minor)->toBe(12000)
        ->and($payable->paid_amount_minor)->toBe(0)
        ->and($payable->status)->toBe('pending')
        ->and($payable->representative_id)->toBe($representative->getKey());

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'payable_ids' => [$payable->getKey()],
            'payable_amounts' => [$payable->getKey() => '45.00'],
            'payout_reference' => 'BANK-MANUAL-PAYABLE-001',
            'payout_method' => 'bank_transfer',
            'notes' => 'First installment already transferred.',
            'proof' => salesTransferProof(),
        ])
        ->assertRedirect();

    $firstPayout = SalesCommissionPayout::query()->firstOrFail();

    expect($payable->fresh()->status)->toBe('pending')
        ->and($payable->fresh()->paid_amount_minor)->toBe(0)
        ->and($firstPayout->status)->toBe('pending_review')
        ->and(SalesRepresentativePayablePayoutItem::query()->sum('amount_minor'))->toBe(4500);

    $this->actingAs($financeReviewer)
        ->patch(route('admin.sales.payouts.review', $firstPayout), [
            'decision' => 'approve',
        ])
        ->assertRedirect();

    expect($payable->fresh()->status)->toBe('partially_paid')
        ->and($payable->fresh()->paid_amount_minor)->toBe(4500);

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'payable_ids' => [$payable->getKey()],
            'payable_amounts' => [$payable->getKey() => '75.00'],
            'payout_reference' => 'BANK-MANUAL-PAYABLE-002',
            'payout_method' => 'mobile_wallet',
            'proof' => salesTransferProof(),
        ])
        ->assertRedirect();

    $secondPayout = SalesCommissionPayout::query()
        ->where('payout_reference', 'BANK-MANUAL-PAYABLE-002')
        ->firstOrFail();

    $this->actingAs($financeReviewer)
        ->patch(route('admin.sales.payouts.review', $secondPayout), [
            'decision' => 'approve',
        ])
        ->assertRedirect();

    expect($payable->fresh()->status)->toBe('paid')
        ->and($payable->fresh()->paid_amount_minor)->toBe(12000)
        ->and(SalesCommissionPayout::query()->count())->toBe(2)
        ->and(SalesCommissionPayout::query()->sum('total_amount_minor'))->toBe(12000);

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'payable_ids' => [$payable->getKey()],
            'payable_amounts' => [$payable->getKey() => '0.01'],
            'payout_reference' => 'BANK-MANUAL-PAYABLE-003',
            'payout_method' => 'cash',
            'proof' => salesTransferProof(),
        ])
        ->assertUnprocessable();

    expect(SalesCommissionPayout::query()->count())->toBe(2);
});

test('sales administrators cannot create or settle manual payables', function (): void {
    $representative = salesManagementRepresentative('BR-MANUAL-PAYABLE-DENIED');
    $salesAdmin = salesManagementAdmin('sales_admin');

    $this->actingAs($salesAdmin)
        ->post(route('admin.sales.payables.store'), [
            'representative_id' => $representative->getKey(),
            'type' => 'reimbursement',
            'description' => 'Travel expenses',
            'amount' => '50.00',
            'currency' => 'EGP',
        ])
        ->assertForbidden();

    expect(SalesRepresentativePayable::query()->count())->toBe(0);
});

test('representative policies are versioned and apply every effective rule to new commissions', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    $representative = salesManagementRepresentative('BR-REP-VERSIONED');
    $salesAdmin = salesManagementAdmin('sales_admin');
    $effectiveFrom = now(config('app.timezone'))->addMinutes(5);
    $paidAt = CarbonImmutable::parse($effectiveFrom, config('app.timezone'))->utc()->addMinute();

    $this->actingAs($salesAdmin)
        ->post(route('admin.sales.representatives.commission-policy', $representative), [
            'acquisition_rate_percent' => '18.50',
            'renewal_rate_percent' => '7.25',
            'renewal_limit' => 3,
            'renewal_window_months' => 4,
            'attribution_window_days' => 30,
            'effective_from' => $effectiveFrom->format('Y-m-d\\TH:i'),
            'subscriptions_enabled' => 1,
            'change_reason' => 'Signed representative agreement approved.',
        ])
        ->assertRedirect(route('admin.sales.index', ['section' => 'agreements']));

    $version = $representative->commissionPolicies()->firstOrFail();

    expect($version->acquisition_rate_basis_points)->toBe(1850)
        ->and($version->renewal_rate_basis_points)->toBe(725)
        ->and($version->renewal_limit)->toBe(3)
        ->and($version->renewal_window_months)->toBe(4)
        ->and($version->attribution_window_days)->toBe(30)
        ->and($version->subscriptions_enabled)->toBeTrue()
        ->and($version->feature_invoices_enabled)->toBeFalse();

    $tenant = salesManagementWorkspace('sales-rep-versioned-policy-workspace', 'rep-versioned@example.test');
    $owner = User::factory()->create(['email' => 'rep-versioned@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-REP-VERSIONED');
    salesManagementCollect($payment, $paidAt);

    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();

    expect($commission->rate_basis_points)->toBe(1850)
        ->and(data_get($commission->metadata, 'policy_snapshot.representative_policy_id'))->toBe($version->getKey())
        ->and(data_get($commission->metadata, 'policy_snapshot.representative_renewal_limit'))->toBe(3)
        ->and(data_get($commission->metadata, 'policy_snapshot.representative_attribution_window_days'))->toBe(30);
});

test('sales commission backfill is dry-run by default and idempotent when explicitly executed', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    $representative = salesManagementRepresentative('BR-BACKFILL');
    $tenant = salesManagementWorkspace('sales-backfill-workspace', 'backfill@example.test');
    $owner = User::factory()->create(['email' => 'backfill@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-BACKFILL');
    $paidAt = CarbonImmutable::parse('2026-12-05 10:00:00', 'UTC');
    salesManagementCollect($payment, $paidAt);

    SalesCommission::query()->where('payment_id', $payment->getKey())->delete();

    $date = $paidAt->format('Y-m-d');

    $this->artisan('bookresa:backfill-sales-commissions', [
        '--from' => $date,
        '--to' => $date,
    ])
        ->expectsOutputToContain('Dry run only')
        ->assertExitCode(0);

    expect(SalesCommission::query()->where('payment_id', $payment->getKey())->exists())->toBeFalse();

    $this->artisan('bookresa:backfill-sales-commissions', [
        '--from' => $date,
        '--to' => $date,
        '--execute' => true,
    ])->assertExitCode(0);

    expect(SalesCommission::query()->where('payment_id', $payment->getKey())->count())->toBe(1);

    $this->artisan('bookresa:backfill-sales-commissions', [
        '--from' => $date,
        '--to' => $date,
        '--execute' => true,
    ])->assertExitCode(0);

    expect(SalesCommission::query()->where('payment_id', $payment->getKey())->count())->toBe(1);
});

test('one finance payout can combine commissions and manual payables with private proof and dual approval', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    Storage::fake('local');

    $representative = salesManagementRepresentative('BR-UNIFIED-PAYOUT');
    $tenant = salesManagementWorkspace('sales-unified-payout-workspace', 'unified-payout@example.test');
    $owner = User::factory()->create(['email' => 'unified-payout@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);

    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-UNIFIED-PAYOUT');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));
    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();

    $financeMaker = salesManagementAdmin('finance_admin');
    $financeReviewer = salesManagementAdmin('finance_admin');
    $salesAdmin = salesManagementAdmin('sales_admin');

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payables.store'), [
            'representative_id' => $representative->getKey(),
            'type' => 'performance_reward',
            'description' => 'December target reward',
            'amount' => '30.00',
            'currency' => 'EGP',
        ])
        ->assertRedirect();

    $payable = SalesRepresentativePayable::query()->firstOrFail();

    $this->actingAs($financeMaker)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '50.00'],
            'payable_ids' => [$payable->getKey()],
            'payable_amounts' => [$payable->getKey() => '30.00'],
            'payout_reference' => 'BANK-SALES-UNIFIED-001',
            'payout_method' => 'bank_transfer',
            'notes' => 'Combined monthly settlement.',
            'proof' => salesTransferProof(),
        ])
        ->assertRedirect();

    $payout = SalesCommissionPayout::query()->firstOrFail();

    expect($payout->total_amount_minor)->toBe(8000)
        ->and($payout->items()->count())->toBe(1)
        ->and($payout->payableItems()->count())->toBe(1)
        ->and($commission->fresh()->paid_amount_minor)->toBe(0)
        ->and($payable->fresh()->paid_amount_minor)->toBe(0)
        ->and($payout->status)->toBe('pending_review');

    $this->actingAs($salesAdmin)
        ->get(route('admin.sales.payouts.proof', $payout))
        ->assertForbidden();

    $this->actingAs($financeReviewer)
        ->get(route('admin.sales.payouts.proof', $payout))
        ->assertOk();

    $this->actingAs($financeMaker)
        ->patch(route('admin.sales.payouts.review', $payout), [
            'decision' => 'approve',
        ])
        ->assertForbidden();

    $this->actingAs($financeReviewer)
        ->patch(route('admin.sales.payouts.review', $payout), [
            'decision' => 'approve',
            'review_notes' => 'Evidence matched the bank statement.',
        ])
        ->assertRedirect();

    expect($payout->fresh()->status)->toBe('transferred')
        ->and($payout->fresh()->reviewed_by)->toBe($financeReviewer->getKey())
        ->and($commission->fresh()->status)->toBe('paid')
        ->and($commission->fresh()->paid_amount_minor)->toBe(5000)
        ->and($payable->fresh()->status)->toBe('paid')
        ->and($payable->fresh()->paid_amount_minor)->toBe(3000);
});

test('rejecting a payout preserves balances and releases its reserved allocations', function (): void {
    salesManagementApprovedCommissionPolicy(2500, 1000);
    Storage::fake('local');

    $representative = salesManagementRepresentative('BR-REJECT-PAYOUT');
    $tenant = salesManagementWorkspace('sales-reject-payout-workspace', 'reject-payout@example.test');
    $owner = User::factory()->create(['email' => 'reject-payout@example.test']);
    app(CaptureSalesReferral::class)->capture($representative->referral_code, $tenant, $owner);
    $subscription = salesManagementSubscription($tenant);
    $payment = salesManagementCharge($tenant, $subscription, 'PAY-SALES-REJECT-PAYOUT');
    salesManagementCollect($payment, CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));
    $commission = SalesCommission::query()->where('payment_id', $payment->getKey())->firstOrFail();

    $maker = salesManagementAdmin('finance_admin');
    $reviewer = salesManagementAdmin('finance_admin');

    $this->actingAs($maker)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '10.00'],
            'payout_reference' => 'BANK-SALES-REJECT-001',
            'payout_method' => 'bank_transfer',
            'proof' => salesTransferProof(),
        ])
        ->assertRedirect();

    $payout = SalesCommissionPayout::query()->firstOrFail();

    $this->actingAs($reviewer)
        ->patch(route('admin.sales.payouts.review', $payout), [
            'decision' => 'reject',
            'review_notes' => 'The beneficiary name does not match.',
        ])
        ->assertRedirect();

    expect($payout->fresh()->status)->toBe('requires_correction')
        ->and($commission->fresh()->status)->toBe('pending')
        ->and($commission->fresh()->paid_amount_minor)->toBe(0);

    // The original external transfer is still being reconciled; the reservation must not be released.
    $this->actingAs($maker)
        ->post(route('admin.sales.payouts.store'), [
            'commission_ids' => [$commission->getKey()],
            'amounts' => [$commission->getKey() => '50.00'],
            'payout_reference' => 'BANK-SALES-REJECT-002',
            'payout_method' => 'bank_transfer',
            'proof' => salesTransferProof(),
        ])
        ->assertUnprocessable();

    $this->actingAs($maker)
        ->patch(route('admin.sales.payouts.proof.update', $payout), [
            'proof' => salesTransferProof(),
            'notes' => 'Corrected bank reference and supporting statement.',
        ])
        ->assertRedirect();

    expect($payout->fresh()->status)->toBe('pending_review')
        ->and(SalesCommissionPayout::query()->count())->toBe(1)
        ->and(SalesCommission::query()->whereKey($commission->getKey())->value('paid_amount_minor'))->toBe(0);

    $this->actingAs($reviewer)
        ->patch(route('admin.sales.payouts.review', $payout), [
            'decision' => 'approve',
            'review_notes' => 'Corrected evidence reconciles to the bank statement.',
        ])
        ->assertRedirect();

    expect($payout->fresh()->status)->toBe('transferred')
        ->and($commission->fresh()->status)->toBe('partially_paid')
        ->and($commission->fresh()->paid_amount_minor)->toBe(1000);
});
