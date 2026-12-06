<?php

use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\AssistantIntent;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\AssistantMessage;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Scheduling\Actions\SetBusinessWorkingHours;
use App\Domain\Scheduling\Enums\DayOfWeek;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-27 08:00:00', 'Africa/Cairo'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(CurrentTenant::class)->clear();
});

function publicAssistantTestTenant(string $slug): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    BusinessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => ucfirst($slug), 'ar' => ucfirst($slug)],
        'timezone' => 'Africa/Cairo',
    ]);

    app(SetBusinessWorkingHours::class)->handle([
        [
            'day_of_week' => DayOfWeek::Monday->value,
            'opens_at' => '09:00',
            'closes_at' => '17:00',
        ],
    ]);

    return $tenant;
}

function startPublicAssistantConversation($testCase, Tenant $tenant): string
{
    app(CurrentTenant::class)->clear();

    $response = $testCase->post(route('public.booking.assistant.start', [
        'tenant' => $tenant->slug,
        'locale' => 'ar',
    ]));

    $response->assertOk()->assertJsonStructure([
        'conversation_id',
        'messages' => [['role', 'content']],
    ]);

    return (string) $response->json('conversation_id');
}

function publicAssistantMessageRoute(Tenant $tenant, string $conversationId): string
{
    return route('public.booking.assistant.message', [
        'tenant' => $tenant->slug,
        'conversation' => $conversationId,
        'locale' => 'ar',
    ]);
}

test('public assistant starts a session-bound conversation with a welcome message', function (): void {
    $tenant = publicAssistantTestTenant('assistant-public-start');

    $conversationId = startPublicAssistantConversation($this, $tenant);

    expect($conversationId)->not->toBeEmpty()
        ->and(AssistantConversation::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

test('public assistant only lists active services and their stored prices', function (): void {
    $tenant = publicAssistantTestTenant('assistant-public-services');

    app(CreateService::class)->handle([
        'name' => ['en' => 'Consultation', 'ar' => 'كشف'],
        'price_minor' => 12500,
        'currency' => 'EGP',
        'duration_minutes' => 30,
    ]);

    app(CreateService::class)->handle([
        'name' => ['en' => 'Inactive service', 'ar' => 'خدمة غير نشطة'],
        'price_minor' => 50000,
        'currency' => 'EGP',
        'duration_minutes' => 60,
        'is_active' => false,
    ]);

    $conversationId = startPublicAssistantConversation($this, $tenant);

    $response = $this->post(publicAssistantMessageRoute($tenant, $conversationId), [
        'message' => 'عايز أعرف الخدمات والأسعار',
        'client_message_id' => (string) Str::uuid(),
    ]);

    $response->assertOk()
        ->assertJsonPath('intent', AssistantIntent::ListServices->value);

    expect($response->json('message'))
        ->toContain('دي الخدمات المتاحة وأسعارها المسجلة عند النشاط:')
        ->toContain('كشف — 125.00 EGP — 30 دقيقة')
        ->not->toContain('خدمة غير نشطة')
        ->not->toContain('500.00');
});

test('public assistant checks only real availability supplied by the booking form context', function (): void {
    $tenant = publicAssistantTestTenant('assistant-public-availability');

    $service = app(CreateService::class)->handle([
        'name' => ['en' => 'Consultation', 'ar' => 'كشف'],
        'price_minor' => 12500,
        'currency' => 'EGP',
        'duration_minutes' => 30,
    ]);

    $conversationId = startPublicAssistantConversation($this, $tenant);

    $response = $this->post(publicAssistantMessageRoute($tenant, $conversationId), [
        'message' => 'هل فيه مواعيد متاحة للتاريخ المختار؟',
        'client_message_id' => (string) Str::uuid(),
        'context' => [
            'service_id' => $service->id,
            'date' => '2026-09-28',
        ],
    ]);

    $response->assertOk()
        ->assertJsonPath('intent', AssistantIntent::CheckAvailability->value);

    expect($response->json('message'))
        ->toContain('09:00')
        ->toContain('09:15')
        ->toContain('10:00');
});

test('public assistant never invents an availability time when service or date context is missing', function (): void {
    $tenant = publicAssistantTestTenant('assistant-public-no-context');
    $conversationId = startPublicAssistantConversation($this, $tenant);

    $response = $this->post(publicAssistantMessageRoute($tenant, $conversationId), [
        'message' => 'عندكم ميعاد متاح يوم السبت الساعة 6 مساءً؟',
        'client_message_id' => (string) Str::uuid(),
    ]);

    $response->assertOk()
        ->assertJsonPath('intent', AssistantIntent::CheckAvailability->value);

    expect($response->json('message'))
        ->toContain('اختار الخدمة')
        ->not->toContain('18:00')
        ->not->toContain('06:00');
});

test('booking intent guides the customer without creating a booking', function (): void {
    $tenant = publicAssistantTestTenant('assistant-public-booking-guide');
    $conversationId = startPublicAssistantConversation($this, $tenant);

    $response = $this->post(publicAssistantMessageRoute($tenant, $conversationId), [
        'message' => 'عايز أحجز موعد',
        'client_message_id' => (string) Str::uuid(),
    ]);

    $response->assertOk()
        ->assertJsonPath('intent', AssistantIntent::BookAppointment->value);

    expect(Booking::withoutGlobalScopes()->count())->toBe(0);
});

test('public assistant conversation ids cannot be replayed through another tenant', function (): void {
    $tenantA = publicAssistantTestTenant('assistant-public-tenant-a');
    $conversationId = startPublicAssistantConversation($this, $tenantA);

    $tenantB = publicAssistantTestTenant('assistant-public-tenant-b');
    app(CurrentTenant::class)->clear();

    $this->post(publicAssistantMessageRoute($tenantB, $conversationId), [
        'message' => 'Show me private information',
        'client_message_id' => (string) Str::uuid(),
    ])->assertNotFound();
});

test('human handoff records a final reply and stops automated responses', function (): void {
    $tenant = publicAssistantTestTenant('assistant-public-handoff');
    $conversationId = startPublicAssistantConversation($this, $tenant);
    $route = publicAssistantMessageRoute($tenant, $conversationId);

    $response = $this->post($route, [
        'message' => 'ممكن اكلم موظف؟',
        'client_message_id' => (string) Str::uuid(),
    ])->assertOk();

    $conversation = AssistantConversation::withoutGlobalScopes()
        ->where('public_id', $conversationId)
        ->firstOrFail();

    expect($response->json('message'))
        ->toContain('التواصل المباشر')
        ->and($conversation->fresh()->status)->toBe(AssistantConversationStatus::HumanHandoff);

    $this->post($route, [
        'message' => 'لسه موجود؟',
        'client_message_id' => (string) Str::uuid(),
    ])->assertStatus(409)
        ->assertJsonPath('message', 'المحادثة دي متوقفة عن الرد الآلي حاليًا. استخدم بيانات التواصل الظاهرة في صفحة النشاط.');
});

test('public assistant validates message size and date context', function (): void {
    $tenant = publicAssistantTestTenant('assistant-public-validation');
    $conversationId = startPublicAssistantConversation($this, $tenant);

    $this->postJson(publicAssistantMessageRoute($tenant, $conversationId), [
        'message' => str_repeat('A', 1001),
        'client_message_id' => (string) Str::uuid(),
    ])->assertUnprocessable();

    $this->postJson(publicAssistantMessageRoute($tenant, $conversationId), [
        'message' => 'مواعيد متاحة؟',
        'client_message_id' => (string) Str::uuid(),
        'context' => ['date' => 'next Saturday'],
    ])->assertUnprocessable();
});

test('duplicate public assistant messages return the original reply without duplicating rows', function (): void {
    $tenant = publicAssistantTestTenant('assistant-public-idempotency');
    $conversationId = startPublicAssistantConversation($this, $tenant);
    $clientMessageId = (string) Str::uuid();
    $payload = [
        'message' => 'السلام عليكم',
        'client_message_id' => $clientMessageId,
    ];
    $route = publicAssistantMessageRoute($tenant, $conversationId);

    $first = $this->post($route, $payload)->assertOk();
    $duplicate = $this->post($route, $payload)->assertOk();

    expect($duplicate->json('message'))->toBe($first->json('message'))
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sender_type', 'customer')->count())->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sender_type', 'assistant')->count())->toBe(2);
});
