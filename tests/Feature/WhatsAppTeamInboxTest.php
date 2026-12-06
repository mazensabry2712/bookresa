<?php

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\AssistantMessageSender;
use App\Domain\Assistant\Enums\WhatsAppMessageDeliveryStatus;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Models\WhatsAppMessageDelivery;
use App\Domain\Assistant\Services\ConversationManager;
use App\Domain\Assistant\Services\WhatsAppInboxHandoffNotifier;
use App\Domain\Assistant\Services\WhatsAppTeamInboxService;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Identity\Services\TenantRoleProvisioner;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Notifications\WhatsAppInboxHandoffNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 09:00:00', 'UTC'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    setPermissionsTeamId(null);
    app(CurrentTenant::class)->clear();
});

/**
 * @return array{0:User,1:Tenant}
 */
function createWhatsAppInboxWorkspace(string $slug): array
{
    $owner = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $type, [
        'name' => ucfirst($slug),
        'name_en' => ucfirst($slug),
        'name_ar' => ucfirst($slug),
        'timezone' => 'Africa/Cairo',
        'locale' => 'ar',
    ]);

    return [$owner, $tenant];
}

function connectWhatsAppInboxNumber(Tenant $tenant): TenantWhatsAppIntegration
{
    return app(CurrentTenant::class)->run($tenant, function () use ($tenant): TenantWhatsAppIntegration {
        return TenantWhatsAppIntegration::query()->create([
            'tenant_id' => $tenant->getKey(),
            'waba_id' => '987654321',
            'phone_number_id' => '123456789',
            'display_phone_number' => '+201000000001',
            'verified_name' => 'Inbox Clinic',
            'access_token' => 'test-whatsapp-inbox-token',
            'is_enabled' => true,
            'connected_at' => now(),
        ]);
    });
}

function createWhatsAppInboxConversation(Tenant $tenant, string $contact = '201234567890'): AssistantConversation
{
    return app(CurrentTenant::class)->run($tenant, function () use ($tenant, $contact): AssistantConversation {
        $manager = app(ConversationManager::class);
        $conversation = $manager->start(AssistantConversationChannel::WhatsApp, $contact);
        $manager->recordCustomerMessage($conversation, 'محتاج أعرف تفاصيل الحجز.');
        $conversation = $manager->requestHumanHandoff($conversation);
        $now = now();

        DB::table('whatsapp_inbound_messages')->insert([
            'phone_number_id' => '123456789',
            'provider_message_id' => 'wamid.inbox.'.$tenant->getKey().'.'.$conversation->getKey(),
            'tenant_id' => $tenant->getKey(),
            'sender' => $contact,
            'status' => 'processed',
            'conversation_id' => $conversation->getKey(),
            'assistant_message_id' => null,
            'received_at' => CarbonImmutable::now('UTC')->subMinutes(15),
            'processed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $conversation->fresh();
    });
}

test('waiting filter excludes claimed chats and mine filter shows only the current member assignments', function (): void {
    [$owner, $tenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-work-queues');
    connectWhatsAppInboxNumber($tenant);

    $waitingConversation = createWhatsAppInboxConversation($tenant, '201234567891');
    $myConversation = createWhatsAppInboxConversation($tenant, '201234567892');

    app(CurrentTenant::class)->run($tenant, function () use ($myConversation, $owner): void {
        app(WhatsAppTeamInboxService::class)->claim($myConversation, $owner);
    });

    $waitingResponse = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('business.whatsapp.inbox.index', [
            'tenant' => $tenant->slug,
            'status' => 'waiting',
        ]));

    $waitingResponse->assertOk()
        ->assertSee('+'.$waitingConversation->external_contact_id)
        ->assertDontSee('+'.$myConversation->external_contact_id)
        ->assertViewHas('waitingCount', 1)
        ->assertViewHas('conversations', fn ($paginator): bool => $paginator->total() === 1);

    $mineResponse = $this->get(route('business.whatsapp.inbox.index', [
        'tenant' => $tenant->slug,
        'status' => 'mine',
    ]));

    $mineResponse->assertOk()
        ->assertSee('+'.$myConversation->external_contact_id)
        ->assertDontSee('+'.$waitingConversation->external_contact_id)
        ->assertViewHas('myCount', 1)
        ->assertViewHas('conversations', fn ($paginator): bool => $paginator->total() === 1);
});

test('workspace owner can view WhatsApp conversations without exposing another tenant', function (): void {
    [$owner, $tenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-owner');
    connectWhatsAppInboxNumber($tenant);
    $conversation = createWhatsAppInboxConversation($tenant);

    $response = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('business.whatsapp.inbox.index', ['tenant' => $tenant->slug]));

    $response->assertOk()
        ->assertSeeText(__('app.whatsapp_inbox_ui.heading'))
        ->assertSeeText('+'.$conversation->external_contact_id);

    [$otherOwner, $otherTenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-other');
    $otherResponse = $this->actingAs($otherOwner)
        ->withSession(['tenant_id' => $otherTenant->getKey()])
        ->get(route('business.whatsapp.inbox.show', [
            'tenant' => $otherTenant->slug,
            'conversation' => $conversation->getKey(),
        ]));

    $otherResponse->assertNotFound();
});

test('team member claims a WhatsApp conversation and sends an idempotent staff reply', function (): void {
    [$owner, $tenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-reply');
    connectWhatsAppInboxNumber($tenant);
    $conversation = createWhatsAppInboxConversation($tenant);

    Http::fake([
        'https://graph.facebook.com/v27.0/123456789/messages' => Http::response([
            'messaging_product' => 'whatsapp',
            'messages' => [['id' => 'wamid.staff.reply.001']],
        ]),
    ]);

    $showUrl = route('business.whatsapp.inbox.show', [
        'tenant' => $tenant->slug,
        'conversation' => $conversation->getKey(),
    ]);

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('business.whatsapp.inbox.claim', [
            'tenant' => $tenant->slug,
            'conversation' => $conversation->getKey(),
        ]))
        ->assertRedirect($showUrl);

    $clientMessageId = (string) Str::uuid();
    $payload = [
        'body' => 'أهلًا بيك، تحت أمرك.',
        'client_message_id' => $clientMessageId,
    ];
    $replyUrl = route('business.whatsapp.inbox.reply', [
        'tenant' => $tenant->slug,
        'conversation' => $conversation->getKey(),
    ]);

    $this->post($replyUrl, $payload)->assertRedirect($showUrl);
    $this->post($replyUrl, $payload)->assertRedirect($showUrl);

    $staffMessages = DB::table('assistant_messages')
        ->where('tenant_id', $tenant->getKey())
        ->where('conversation_id', $conversation->getKey())
        ->where('sender_type', AssistantMessageSender::Staff->value)
        ->count();

    $delivery = WhatsAppMessageDelivery::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('conversation_id', $conversation->getKey())
        ->firstOrFail();

    expect($staffMessages)->toBe(1)
        ->and($delivery->status)->toBe(WhatsAppMessageDeliveryStatus::Sent)
        ->and($delivery->provider_message_id)->toBe('wamid.staff.reply.001')
        ->and($conversation->fresh()->status)->toBe(AssistantConversationStatus::HumanHandoff)
        ->and((int) $conversation->fresh()->assigned_to_user_id)->toBe((int) $owner->getKey());

    Http::assertSentCount(1);
});

test('a second team member cannot claim a conversation already owned by another member', function (): void {
    [$owner, $tenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-assignment-lock');
    $conversation = createWhatsAppInboxConversation($tenant);
    $secondUser = User::factory()->create();

    DB::table('tenant_memberships')->insert([
        'tenant_id' => $tenant->getKey(),
        'user_id' => $secondUser->getKey(),
        'status' => 'active',
        'is_primary' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($conversation, $owner, $secondUser): void {
        $inbox = app(WhatsAppTeamInboxService::class);

        $inbox->claim($conversation, $owner);

        expect(fn () => $inbox->claim($conversation, $secondUser))
            ->toThrow(RuntimeException::class, __('app.whatsapp_inbox_ui.assigned_elsewhere'));
    });
});

test('staff cannot reply after the 24-hour WhatsApp service window expires', function (): void {
    [$owner, $tenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-expired');
    connectWhatsAppInboxNumber($tenant);
    $conversation = createWhatsAppInboxConversation($tenant);

    DB::table('whatsapp_inbound_messages')
        ->where('conversation_id', $conversation->getKey())
        ->update(['received_at' => CarbonImmutable::now('UTC')->subHours(25)]);

    app(CurrentTenant::class)->run($tenant, function () use ($conversation, $owner): void {
        app(WhatsAppTeamInboxService::class)->claim($conversation, $owner);
    });

    Http::fake();

    $response = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('business.whatsapp.inbox.reply', [
            'tenant' => $tenant->slug,
            'conversation' => $conversation->getKey(),
        ]), [
            'body' => 'أهلًا، تحت أمرك.',
            'client_message_id' => (string) Str::uuid(),
        ]);

    $response->assertSessionHasErrors('body');

    expect(DB::table('assistant_messages')
        ->where('conversation_id', $conversation->getKey())
        ->where('sender_type', AssistantMessageSender::Staff->value)
        ->count())->toBe(0);

    Http::assertNothingSent();
});

test('repeated WhatsApp handoff notification attempts create only one alert per member', function (): void {
    [$owner, $tenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-handoff-idempotency');
    $conversation = createWhatsAppInboxConversation($tenant);

    $notifier = app(WhatsAppInboxHandoffNotifier::class);

    $firstCount = $notifier->notify(
        $tenant,
        $conversation,
        (string) $conversation->external_contact_id,
    );

    $secondCount = $notifier->notify(
        $tenant,
        $conversation,
        (string) $conversation->external_contact_id,
    );

    $notificationCount = $owner->notifications()
        ->where('type', WhatsAppInboxHandoffNotification::class)
        ->where('data->tenant_id', (int) $tenant->getKey())
        ->where('data->conversation_id', (int) $conversation->getKey())
        ->count();

    expect($firstCount)
        ->toBe(1)
        ->and($secondCount)
        ->toBe(0)
        ->and($notificationCount)
        ->toBe(1);
});

test('WhatsApp human handoff notifications reach only active members with inbox access', function (): void {
    [$owner, $tenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-handoff-alert');
    $conversation = createWhatsAppInboxConversation($tenant);
    $receptionist = User::factory()->create(['email' => 'inbox-receptionist@example.test']);
    $staff = User::factory()->create(['email' => 'inbox-staff@example.test']);

    foreach ([$receptionist, $staff] as $member) {
        TenantMembership::query()->create([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => MembershipStatus::Active,
            'is_primary' => false,
        ]);
    }

    $roleProvisioner = app(TenantRoleProvisioner::class);
    $receptionistRole = $roleProvisioner->provisionRole($tenant, 'receptionist');
    $staffRole = $roleProvisioner->provisionRole($tenant, 'staff');
    $previousTeamId = getPermissionsTeamId();
    setPermissionsTeamId($tenant->getKey());

    try {
        $receptionist->assignRole($receptionistRole);
        $staff->assignRole($staffRole);
    } finally {
        setPermissionsTeamId($previousTeamId);
    }

    $notified = app(WhatsAppInboxHandoffNotifier::class)->notify(
        $tenant,
        $conversation,
        (string) $conversation->external_contact_id,
    );

    $ownerNotification = $owner->notifications()
        ->where('type', WhatsAppInboxHandoffNotification::class)
        ->firstOrFail();
    $receptionistNotification = $receptionist->notifications()
        ->where('type', WhatsAppInboxHandoffNotification::class)
        ->firstOrFail();

    expect($notified)->toBe(2)
        ->and($ownerNotification->data['type'])->toBe('whatsapp_handoff')
        ->and((int) $ownerNotification->data['conversation_id'])->toBe((int) $conversation->getKey())
        ->and($receptionistNotification->data['type'])->toBe('whatsapp_handoff')
        ->and($staff->notifications()->where('type', WhatsAppInboxHandoffNotification::class)->exists())->toBeFalse();

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('notifications.read', [
            'tenant' => $tenant->slug,
            'notification' => $ownerNotification->getKey(),
        ]))
        ->assertRedirect(route('business.whatsapp.inbox.show', [
            'tenant' => $tenant->slug,
            'conversation' => $conversation->getKey(),
        ]));

    expect($ownerNotification->fresh()->read_at)->not->toBeNull();
});

test('WhatsApp inbox reserves the free service allowance before staff replies', function (): void {
    [$owner, $tenant] = createWhatsAppInboxWorkspace('whatsapp-inbox-free-limit');
    $integration = connectWhatsAppInboxNumber($tenant);
    $conversation = createWhatsAppInboxConversation($tenant);

    DB::table('whatsapp_service_message_usages')->insert([
        'phone_number_id' => $integration->phone_number_id,
        'service_period' => now('Etc/GMT+12')->format('Y-m'),
        'reserved_messages' => 1000,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(CurrentTenant::class)->run($tenant, function () use ($conversation, $owner): void {
        app(WhatsAppTeamInboxService::class)->claim($conversation, $owner);
    });

    Http::fake();

    $response = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('business.whatsapp.inbox.reply', [
            'tenant' => $tenant->slug,
            'conversation' => $conversation->getKey(),
        ]), [
            'body' => 'أهلًا، تحت أمرك.',
            'client_message_id' => (string) Str::uuid(),
        ]);

    $response->assertSessionHasErrors('body');

    $delivery = WhatsAppMessageDelivery::withoutGlobalScopes()
        ->where('conversation_id', $conversation->getKey())
        ->firstOrFail();

    expect($delivery->status)->toBe(WhatsAppMessageDeliveryStatus::BlockedFreeTier);

    Http::assertNothingSent();
});
