<?php

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Plan;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\CreateSubscription;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Models\Module;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Data\PaymentGatewayResult;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\SyncSubscriptionPaymentStatus;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Platform\Models\PlatformBroadcast;
use App\Domain\Support\Enums\SupportTicketPriority;
use App\Domain\Support\Enums\SupportTicketStatus;
use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\Models\SupportTicketMessage;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Notifications\PlatformBroadcastNotification;
use App\Notifications\SupportReplyNotification;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

function v2Admin(string $role = 'super_admin', array $permissions = []): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
        'role' => $role,
        'permissions' => $permissions,
    ]);

    return $user;
}

function v2Tenant(?User $owner = null): Tenant
{
    $owner ??= User::factory()->create(['email_verified_at' => now()]);
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    return app(CreateBusiness::class)->handle($owner, $type, [
        'name' => 'Super Admin V2 Clinic',
        'name_en' => 'Super Admin V2 Clinic',
        'name_ar' => 'عيادة المشرف',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);
}

test('platform role matrix limits platform routes and tenant permissions', function (): void {
    $viewer = v2Admin('viewer');
    $operations = v2Admin('operations_admin');
    $finance = v2Admin('finance_admin');
    $support = v2Admin('support_admin');
    $security = v2Admin('security_admin');
    $tenant = v2Tenant();

    expect(
        $this->actingAs($viewer)->get(route('admin.plans.index'))->status()
    )->toBe(403);

    $this->actingAs($operations)
        ->get(route('admin.businesses.create'))
        ->assertOk();

    $this->actingAs($operations)
        ->get(route('admin.plans.index'))
        ->assertForbidden();

    $this->actingAs($finance)
        ->get(route('admin.payments.index'))
        ->assertOk();

    $this->actingAs($finance)
        ->get(route('admin.support.index'))
        ->assertForbidden();

    $this->actingAs($support)
        ->get(route('admin.support.index'))
        ->assertOk();

    $this->actingAs($security)
        ->get(route('admin.security.index'))
        ->assertOk();

    app(CurrentTenant::class)->set($tenant);

    expect(Gate::forUser($operations)->allows('bookings.create'))->toBeTrue()
        ->and(Gate::forUser($operations)->allows('subscription.manage'))->toBeFalse()
        ->and(Gate::forUser($finance)->allows('subscription.manage'))->toBeFalse()
        ->and(Gate::forUser($support)->allows('customers.update'))->toBeTrue()
        ->and(Gate::forUser($viewer)->allows('bookings.update'))->toBeFalse();
});

test('platform administrator roles and permissions are localized in the user access controls', function (): void {
    $admin = v2Admin('super_admin');
    $target = v2Admin('operations_admin');

    app()->setLocale('ar');

    expect(__('platform.statuses.no_show'))->toBe('لم يحضر')
        ->and(__('platform.priorities.urgent'))->toBe('عاجلة')
        ->and(__('platform.permissions.workspaces.view'))->toBe('عرض مساحات العمل')
        ->and(__('platform.permissions.workspaces.create'))->toBe('إنشاء مساحات العمل');

    $this->actingAs($admin)
        ->get(route('admin.users.show', [$target, 'locale' => 'ar']))
        ->assertOk()
        ->assertSeeText('مسؤول العمليات')
        ->assertSeeText('مدير المنصة الأعلى')
        ->assertSeeText('عرض مساحات العمل')
        ->assertSeeText('إنشاء مساحات العمل');

    app()->setLocale('en');

    expect(__('platform.statuses.no_show'))->toBe('No-show')
        ->and(__('platform.priorities.urgent'))->toBe('Urgent')
        ->and(__('platform.permissions.workspaces.view'))->toBe('View workspaces')
        ->and(__('platform.permissions.workspaces.create'))->toBe('Create workspaces');

    $this->actingAs($admin)
        ->get(route('admin.users.show', [$target, 'locale' => 'en']))
        ->assertOk()
        ->assertSeeText('Operations Admin')
        ->assertSeeText('Super Admin')
        ->assertSeeText('View workspaces')
        ->assertSeeText('Create workspaces');
});

test('custom platform permissions can extend a read only role without changing the preset', function (): void {
    $viewer = v2Admin('viewer', ['plans.manage']);

    $this->actingAs($viewer)
        ->get(route('admin.plans.index'))
        ->assertOk();

    expect($viewer->fresh()->platformAdmin->role)->toBe('viewer')
        ->and($viewer->fresh()->platformAdmin->hasPlatformPermission('plans.manage'))->toBeTrue();
});

test('only super admins can change platform administrator roles', function (): void {
    $security = v2Admin('security_admin');
    $target = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($security)
        ->patch(route('admin.users.platform-admin-access', $target), [
            'role' => 'super_admin',
            'permissions' => [],
            'is_active' => 1,
        ])
        ->assertForbidden();

    $superAdmin = v2Admin('super_admin');

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.platform-admin-access', $target), [
            'role' => 'support_admin',
            'permissions' => ['broadcast.manage'],
            'is_active' => 1,
        ])
        ->assertRedirect();

    $admin = $target->fresh()->platformAdmin;

    expect($admin)->not->toBeNull()
        ->and($admin->role)->toBe('support_admin')
        ->and($admin->permissions)->toContain('broadcast.manage');
});

test('platform user security operations update profile verify email password sessions and two factor state', function (): void {
    Notification::fake();

    $admin = v2Admin();
    $target = User::factory()->create([
        'email' => 'old-user@example.com',
        'email_verified_at' => now(),
        'two_factor_secret' => 'secret',
        'two_factor_recovery_codes' => 'codes',
        'two_factor_confirmed_at' => now(),
        'password' => 'OldPassword123!',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.users.update', $target), [
            'name' => 'Updated User',
            'email' => 'new-user@example.com',
        ])
        ->assertRedirect();

    expect($target->fresh()->name)->toBe('Updated User')
        ->and($target->fresh()->email)->toBe('new-user@example.com')
        ->and($target->fresh()->email_verified_at)->toBeNull();

    $this->actingAs($admin)
        ->post(route('admin.users.verify-email', $target))
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.users.reset-password', $target), [
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
        ->assertRedirect();

    expect(Hash::check('NewPassword123!', $target->fresh()->password))->toBeTrue();

    $this->actingAs($admin)
        ->post(route('admin.users.disable-two-factor', $target))
        ->assertRedirect();

    $fresh = $target->fresh();

    expect($fresh->email_verified_at)->not->toBeNull()
        ->and($fresh->two_factor_secret)->toBeNull()
        ->and($fresh->two_factor_recovery_codes)->toBeNull()
        ->and($fresh->two_factor_confirmed_at)->toBeNull();
});

test('workspace archive is reversible and retained in the platform control plane', function (): void {
    $admin = v2Admin();
    $tenant = v2Tenant();

    $this->actingAs($admin)
        ->delete(route('admin.businesses.destroy', $tenant))
        ->assertRedirect(route('admin.businesses.index'));

    expect(Tenant::withTrashed()->find($tenant->getKey())?->deleted_at)->not->toBeNull();

    $this->actingAs($admin)
        ->post(route('admin.businesses.restore', $tenant->getKey()))
        ->assertRedirect(route('admin.businesses.show', $tenant));

    expect(Tenant::find($tenant->getKey())?->deleted_at)->toBeNull();

    expect(Activity::query()
        ->where('description', 'platform.workspace_archived')
        ->exists())->toBeTrue()
        ->and(Activity::query()
            ->where('description', 'platform.workspace_restored')
            ->exists())->toBeTrue();
});

test('support center provides a real two way conversation and notifies the requester', function (): void {
    Notification::fake();

    $owner = User::factory()->create(['email_verified_at' => now()]);
    $tenant = v2Tenant($owner);
    $admin = v2Admin();

    $this->actingAs($owner)
        ->post(route('support.store', $tenant), [
            'subject' => 'Booking issue',
            'message' => 'Customers cannot see the morning slots.',
            'priority' => 'high',
        ])
        ->assertRedirect();

    $ticket = SupportTicket::query()->where('tenant_id', $tenant->getKey())->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.support.reply', $ticket->getKey()), [
            'message' => 'We are investigating this issue now.',
        ])
        ->assertRedirect();

    expect(SupportTicketMessage::query()->where('support_ticket_id', $ticket->getKey())->count())->toBe(2);

    Notification::assertSentTo(
        $owner,
        SupportReplyNotification::class,
    );
});

test('platform broadcast reaches active members and records delivery history', function (): void {
    Notification::fake();

    $admin = v2Admin();
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $tenant = v2Tenant($owner);
    $member = User::factory()->create(['email_verified_at' => now()]);

    TenantMembership::query()->create([
        'tenant_id' => $tenant->getKey(),
        'user_id' => $member->getKey(),
        'status' => MembershipStatus::Active,
        'is_primary' => false,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.broadcasts.store'), [
            'tenant_id' => $tenant->getKey(),
            'title_en' => 'Maintenance',
            'title_ar' => 'صيانة',
            'message_en' => 'Scheduled maintenance tonight.',
            'message_ar' => 'توجد صيانة مجدولة الليلة.',
        ])
        ->assertRedirect();

    $broadcast = PlatformBroadcast::query()->latest('id')->firstOrFail();

    expect($broadcast->status)->toBe('sent')
        ->and($broadcast->recipients_count)->toBe(2);

    Notification::assertSentTo($owner, PlatformBroadcastNotification::class);
    Notification::assertSentTo($member, PlatformBroadcastNotification::class);
});

test('platform finance can verify and refund a payment through the provider contract', function (): void {
    $admin = v2Admin();
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $tenant = v2Tenant($owner);

    $payment = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $owner): Payment {
        return Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'payable_type' => User::class,
            'payable_id' => $owner->getKey(),
            'reference' => 'PAY-SUPER-ADMIN-001',
            'provider' => 'test',
            'provider_reference' => 'PROVIDER-1',
            'amount_minor' => 5000,
            'currency' => 'EGP',
            'status' => PaymentStatus::Paid,
        ]);
    });

    $fakeGateway = Mockery::mock(PaymentGateway::class);
    $fakeGateway->shouldReceive('verifyPayment')
        ->once()
        ->with('PROVIDER-1')
        ->andReturn(new PaymentGatewayResult(PaymentStatus::Paid, 'PROVIDER-1'));
    $fakeGateway->shouldReceive('refundPayment')
        ->once()
        ->with('PROVIDER-1', 5000)
        ->andReturn(new PaymentGatewayResult(
            PaymentStatus::Refunded,
            'PROVIDER-1',
            metadata: ['refunded_amount_minor' => 5000],
        ));

    $this->app->instance(PaymentGateway::class, $fakeGateway);

    $this->actingAs($admin)
        ->post(route('admin.payments.verify', $payment->getKey()))
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.payments.refund', $payment->getKey()))
        ->assertRedirect();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Refunded);
});

test('audit export returns a bounded CSV report', function (): void {
    $admin = v2Admin();

    app(AuditLogger::class)->log(
        'platform.super_admin_v2_test',
        $admin,
        ['tenant_id' => null],
    );

    $response = $this->actingAs($admin)
        ->get(route('admin.audit.export', ['search' => 'platform.super_admin_v2_test']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($response->streamedContent())
        ->toContain('platform.super_admin_v2_test');
});

test('super admin can control the global module catalog while protecting core modules', function (): void {
    $admin = v2Admin();
    $payments = Module::query()->where('key', 'payments')->firstOrFail();
    $appointments = Module::query()->where('key', 'appointments')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $payments), [
            'name_en' => 'Payments',
            'name_ar' => 'المدفوعات',
            'description_en' => 'Customer payments',
            'description_ar' => 'مدفوعات العملاء',
            'is_active' => 0,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('is_active');

    expect($payments->fresh()->is_active)->toBeTrue();

    $this->actingAs($admin)
        ->put(route('admin.modules.update', $appointments), [
            'name_en' => 'Appointments',
            'name_ar' => 'المواعيد',
            'description_en' => 'Appointments',
            'description_ar' => 'المواعيد',
            'is_active' => 0,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('is_active');

    expect($appointments->fresh()->is_active)->toBeTrue();
});

test('tenant cannot reply to a closed support ticket', function (): void {
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $tenant = v2Tenant($owner);

    $ticket = SupportTicket::query()->create([
        'tenant_id' => $tenant->getKey(),
        'requester_user_id' => $owner->getKey(),
        'subject' => 'Closed ticket',
        'message' => 'This ticket is closed.',
        'status' => SupportTicketStatus::Closed,
        'priority' => SupportTicketPriority::Normal,
    ]);

    $this->actingAs($owner)
        ->post(route('support.reply', [$tenant, $ticket->getKey()]), [
            'message' => 'New reply',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('message');

    expect(SupportTicketMessage::query()->where('support_ticket_id', $ticket->getKey())->count())->toBe(0);
});

test('platform suspension restores a trial and payment webhooks cannot bypass the suspension', function (): void {
    $admin = v2Admin();
    $tenant = v2Tenant();
    $currentTenant = app(CurrentTenant::class);
    $currentTenant->set($tenant);

    $plan = Plan::query()->create([
        'name' => ['en' => 'Trial Starter', 'ar' => 'الخطة التجريبية'],
        'description' => ['en' => 'Trial starter'],
        'price_minor' => 19900,
        'currency' => 'EGP',
        'billing_period' => PlanBillingPeriod::Monthly,
        'included_customer_limit' => 10,
        'additional_customer_price_minor' => 500,
        'trial_days' => 14,
        'is_active' => true,
    ]);

    $subscription = app(CreateSubscription::class)->handle(
        $plan,
        CarbonImmutable::now('UTC')->subHour(),
    );

    $currentTenant->clear();

    $this->actingAs($admin)
        ->patch(route('admin.subscriptions.toggle-status', $subscription->getKey()))
        ->assertRedirect();

    expect(Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey())->status)->toBe(SubscriptionStatus::Suspended)
        ->and(data_get(Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey())->metadata, 'platform_suspended_from_status'))->toBe(SubscriptionStatus::Trial->value);

    $currentTenant->set($tenant);

    $payment = Payment::query()->create([
        'tenant_id' => $tenant->getKey(),
        'payable_type' => $subscription->getMorphClass(),
        'payable_id' => $subscription->getKey(),
        'reference' => 'PAY-PLATFORM-SUSPENDED-TRIAL',
        'provider' => 'kashier',
        'amount_minor' => $subscription->price_minor,
        'currency' => $subscription->currency,
        'status' => PaymentStatus::Processing,
        'idempotency_key' => 'platform-suspended-trial',
        'metadata' => ['subscription_start' => $subscription->start_at->toIso8601String()],
    ]);

    app(SyncSubscriptionPaymentStatus::class)->handle($payment, PaymentStatus::Paid);

    expect(Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey())->status)->toBe(SubscriptionStatus::Suspended)
        ->and(Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey())->payment_status)->toBe(PaymentStatus::Paid);

    $currentTenant->clear();

    $this->actingAs($admin)
        ->patch(route('admin.subscriptions.toggle-status', $subscription->getKey()))
        ->assertRedirect();

    $restored = Subscription::withoutGlobalScopes()->findOrFail($subscription->getKey());

    expect($restored->status)->toBe(SubscriptionStatus::Trial)
        ->and($restored->isUsable())->toBeTrue()
        ->and(data_get($restored->metadata, 'platform_suspended_from_status'))->toBeNull();
});

test('platform finance refunds only the outstanding balance after a partial refund', function (): void {
    $admin = v2Admin();
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $tenant = v2Tenant($owner);

    $payment = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $owner): Payment {
        return Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'payable_type' => User::class,
            'payable_id' => $owner->getKey(),
            'reference' => 'PAY-REFUND-REMAINDER-001',
            'provider' => 'test',
            'provider_reference' => 'PROVIDER-REMAINDER-1',
            'amount_minor' => 5000,
            'refunded_amount_minor' => 2000,
            'currency' => 'EGP',
            'status' => PaymentStatus::Paid,
        ]);
    });

    $fakeGateway = Mockery::mock(PaymentGateway::class);
    $fakeGateway->shouldReceive('refundPayment')
        ->once()
        ->with('PROVIDER-REMAINDER-1', 3000)
        ->andReturn(new PaymentGatewayResult(
            PaymentStatus::Refunded,
            'PROVIDER-REMAINDER-1',
            metadata: ['refunded_amount_minor' => 3000],
        ));

    $this->app->instance(PaymentGateway::class, $fakeGateway);

    $this->actingAs($admin)
        ->post(route('admin.payments.refund', $payment->getKey()))
        ->assertRedirect();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($payment->fresh()->refunded_amount_minor)->toBe(5000);
});

test('super admin sidebar organizes pages into localized operational specialties', function (): void {
    $admin = v2Admin();

    $arabicResponse = $this->actingAs($admin)
        ->get(route('admin.dashboard', ['locale' => 'ar']))
        ->assertOk()
        ->assertSeeText('إدارة مساحات العمل')
        ->assertSeeText('المالية والاشتراكات')
        ->assertSeeText('المبيعات والنمو')
        ->assertSeeText('تجربة العملاء والدعم')
        ->assertSeeText('التحليلات والتقارير')
        ->assertSeeText('المنتج وتشغيل المنصة')
        ->assertSeeText('الأمان والحوكمة')
        ->assertSeeText('مساحات العمل')
        ->assertSeeText('الاشتراكات')
        ->assertSeeText('عمولات الحجوزات والتسويات')
        ->assertSeeText('الإعلانات والتنبيهات');

    expect(substr_count($arabicResponse->getContent(), 'data-nav-group-icon'))->toBe(7);

    $this->actingAs($admin)
        ->get(route('admin.dashboard', ['locale' => 'en']))
        ->assertOk()
        ->assertSeeText('Workspace Management')
        ->assertSeeText('Finance & Billing')
        ->assertSeeText('Sales & Growth')
        ->assertSeeText('Customer Experience & Support')
        ->assertSeeText('Analytics & Reporting')
        ->assertSeeText('Product & Platform Operations')
        ->assertSeeText('Security & Governance')
        ->assertSeeText('Booking Commissions & Settlements');

    $salesResponse = $this->actingAs($admin)
        ->get(route('admin.sales.index', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('data-nav-group="sales-growth"', false)
        ->assertSee('aria-current="page"', false);

    expect(preg_match('/<details\\b(?=[^>]*data-nav-group="sales-growth")(?=[^>]*data-active="true")(?=[^>]*\\bopen(?:\\s|>))[^>]*>/s', $salesResponse->getContent()))->toBe(1);

    $salesAdmin = v2Admin('sales_admin');

    $salesAdminResponse = $this->actingAs($salesAdmin)
        ->get(route('admin.sales.index', ['locale' => 'en']))
        ->assertOk()
        ->assertSeeText('Sales & Growth')
        ->assertDontSeeText('Finance & Billing')
        ->assertDontSeeText('Workspace Management')
        ->assertSee('data-nav-group="sales-growth"', false);

    expect(preg_match('/<details\\b(?=[^>]*data-nav-group="sales-growth")(?=[^>]*data-active="true")(?=[^>]*\\bopen(?:\\s|>))[^>]*>/s', $salesAdminResponse->getContent()))->toBe(1);
});
