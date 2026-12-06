<?php

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\AssistantConversationStep;
use App\Domain\Assistant\Enums\WhatsAppMessageDeliveryStatus;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Models\AssistantMessage;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Models\WhatsAppMessageDelivery;
use App\Domain\Assistant\Services\ConversationManager;
use App\Domain\Booking\Models\Booking;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Identity\Services\TenantRoleProvisioner;
use App\Domain\Scheduling\Actions\SetBusinessWorkingHours;
use App\Domain\Scheduling\Enums\DayOfWeek;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Notifications\WhatsAppInboxHandoffNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 09:00:00', 'UTC'));
    config([
        'services.meta_whatsapp.app_secret' => 'bookresa-test-app-secret',
        'services.meta_whatsapp.verify_token' => 'bookresa-webhook-verify-token',
    ]);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(CurrentTenant::class)->clear();
});

/**
 * @return array{0:Tenant,1:TenantWhatsAppIntegration}
 */
function whatsappWebhookTenant(string $slug, string $phoneNumberId = '123456789'): array
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    $integration = app(CurrentTenant::class)->run($tenant, function () use ($tenant, $phoneNumberId): TenantWhatsAppIntegration {
        BusinessProfile::query()->create([
            'tenant_id' => $tenant->id,
            'name' => ['en' => 'Webhook Clinic', 'ar' => 'عيادة الاختبار'],
            'timezone' => 'Africa/Cairo',
            'locale' => 'ar',
        ]);

        return TenantWhatsAppIntegration::query()->create([
            'tenant_id' => $tenant->id,
            'waba_id' => '987654321',
            'phone_number_id' => $phoneNumberId,
            'display_phone_number' => '+201000000001',
            'verified_name' => 'Webhook Clinic',
            'access_token' => 'test-cloud-api-token',
            'is_enabled' => true,
            'service_message_period' => now('Etc/GMT+12')->format('Y-m'),
            'service_messages_reserved' => 0,
            'connected_at' => now(),
        ]);
    });

    return [$tenant, $integration];
}

/**
 * @param  array<string, mixed>  $payload
 * @return array{raw:string,signature:string}
 */
function signedWhatsAppWebhookPayload(array $payload, string $secret = 'bookresa-test-app-secret'): array
{
    $raw = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

    return [
        'raw' => $raw,
        'signature' => 'sha256='.hash_hmac('sha256', $raw, $secret),
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function sendWhatsAppWebhook(
    TestCase $testCase,
    array $payload,
    string $secret = 'bookresa-test-app-secret',
): TestResponse {
    $signed = signedWhatsAppWebhookPayload($payload, $secret);

    return $testCase->call(
        'POST',
        route('webhooks.whatsapp'),
        [],
        [],
        [],
        [
            'HTTP_X_HUB_SIGNATURE_256' => $signed['signature'],
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ],
        $signed['raw'],
    );
}

/**
 * @return array<string, mixed>
 */
function incomingWhatsAppText(
    string $phoneNumberId = '123456789',
    string $wabaId = '987654321',
    string $messageId = 'wamid.incoming.001',
    ?int $timestamp = null,
    string $body = 'السلام عليكم',
    string $from = '201234567890',
): array {
    return [
        'object' => 'whatsapp_business_account',
        'entry' => [
            [
                'id' => $wabaId,
                'changes' => [
                    [
                        'field' => 'messages',
                        'value' => [
                            'messaging_product' => 'whatsapp',
                            'metadata' => [
                                'display_phone_number' => '+201000000001',
                                'phone_number_id' => $phoneNumberId,
                            ],
                            'messages' => [
                                [
                                    'from' => $from,
                                    'id' => $messageId,
                                    'timestamp' => (string) ($timestamp ?? CarbonImmutable::now()->timestamp),
                                    'type' => 'text',
                                    'text' => ['body' => $body],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];
}

function fakeWhatsAppOutbound(string $phoneNumberId = '123456789', string $outboundId = 'wamid.outgoing.001'): void
{
    Http::fake([
        'https://graph.facebook.com/v27.0/'.$phoneNumberId.'/messages' => Http::response([
            'messaging_product' => 'whatsapp',
            'messages' => [['id' => $outboundId]],
        ]),
    ]);
}

test('account update webhooks refresh the matching workspace integration without crossing tenants', function (): void {
    [$tenant, $integration] = whatsappWebhookTenant('whatsapp-account-update');
    $payload = [
        'object' => 'whatsapp_business_account',
        'entry' => [
            [
                'id' => '987654321',
                'changes' => [
                    [
                        'field' => 'account_update',
                        'value' => [
                            'event' => 'PARTNER_ADDED',
                        ],
                    ],
                ],
            ],
        ],
    ];

    sendWhatsAppWebhook($this, $payload)->assertOk();

    $updated = TenantWhatsAppIntegration::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($updated->last_webhook_received_at)->not->toBeNull();
});

test('WhatsApp webhook verifies the Meta challenge and rejects an incorrect verify token', function (): void {
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=bookresa-webhook-verify-token&hub.challenge=challenge-123')
        ->assertOk()
        ->assertSeeText('challenge-123');

    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong-token&hub.challenge=challenge-123')
        ->assertForbidden();
});

test('WhatsApp webhook rejects requests with an invalid HMAC signature', function (): void {
    $payload = [
        'object' => 'whatsapp_business_account',
        'entry' => [],
    ];

    sendWhatsAppWebhook($this, $payload, 'wrong-app-secret')
        ->assertUnauthorized();

    expect(AssistantConversation::withoutGlobalScopes()->count())->toBe(0);
});

test('incoming WhatsApp text is routed to its tenant and answered once', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-webhook-tenant');
    fakeWhatsAppOutbound();

    sendWhatsAppWebhook($this, incomingWhatsAppText())->assertOk();

    expect(AssistantConversation::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sender_type', 'customer')->count())->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sender_type', 'assistant')->count())->toBe(1)
        ->and(WhatsAppMessageDelivery::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1);

    $delivery = WhatsAppMessageDelivery::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($delivery->status)->toBe(WhatsAppMessageDeliveryStatus::Sent)
        ->and($delivery->provider_message_id)->toBe('wamid.outgoing.001');

    Http::assertSentCount(1);
});

test('WhatsApp human handoff creates one in-app alert for the workspace owner', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-webhook-human-handoff');
    $owner = User::factory()->create();

    app(CurrentTenant::class)->run($tenant, function () use ($tenant, $owner): void {
        TenantMembership::query()->create([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'status' => MembershipStatus::Active,
            'is_primary' => true,
        ]);

        app(TenantRoleProvisioner::class)->provisionOwner($tenant, $owner);
    });

    fakeWhatsAppOutbound(outboundId: 'wamid.handoff.reply');

    $payload = incomingWhatsAppText(
        messageId: 'wamid.customer.handoff',
        body: 'ممكن اكلم موظف؟',
    );

    sendWhatsAppWebhook($this, $payload)->assertOk();

    $conversation = AssistantConversation::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->firstOrFail();

    $notification = $owner->notifications()
        ->where('type', WhatsAppInboxHandoffNotification::class)
        ->firstOrFail();

    expect($conversation->status)->toBe(AssistantConversationStatus::HumanHandoff)
        ->and($conversation->assigned_to_user_id)->toBeNull()
        ->and($notification->data['type'])->toBe('whatsapp_handoff')
        ->and((int) $notification->data['conversation_id'])->toBe((int) $conversation->getKey())
        ->and($owner->notifications()->where('type', WhatsAppInboxHandoffNotification::class)->count())->toBe(1);

    // Simulate an inbound event that failed after the assistant reply was stored
    // but before the handoff alert was durably recorded.
    $notification->delete();
    DB::table('whatsapp_inbound_messages')
        ->where('provider_message_id', 'wamid.customer.handoff')
        ->update([
            'status' => 'failed',
            'last_error' => 'inbound_processing_failed',
        ]);

    sendWhatsAppWebhook($this, $payload)->assertOk();

    expect($owner->notifications()->where('type', WhatsAppInboxHandoffNotification::class)->count())->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('sender_type', 'assistant')
            ->count())->toBe(1)
        ->and(DB::table('whatsapp_inbound_messages')
            ->where('provider_message_id', 'wamid.customer.handoff')
            ->value('status'))->toBe('processed');

    // A completed replay cannot create another alert or outbound reply.
    sendWhatsAppWebhook($this, $payload)->assertOk();

    expect($owner->notifications()->where('type', WhatsAppInboxHandoffNotification::class)->count())->toBe(1);

    Http::assertSentCount(1);
});

test('WhatsApp human handoff takes priority over an active booking step', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-webhook-handoff-during-booking');

    $owner = User::factory()->create();

    $conversation = app(CurrentTenant::class)->run(
        $tenant,
        function () use ($tenant, $owner): AssistantConversation {
            TenantMembership::query()->create([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
                'status' => MembershipStatus::Active,
                'is_primary' => true,
            ]);

            app(TenantRoleProvisioner::class)->provisionOwner($tenant, $owner);

            $conversation = app(ConversationManager::class)->start(
                AssistantConversationChannel::WhatsApp,
                '201234567890',
            );

            $conversation->forceFill([
                'current_step' => AssistantConversationStep::ChooseService,
                'state' => [
                    'booking_flow' => [
                        'service_options' => [123],
                    ],
                ],
            ])->save();

            return $conversation;
        },
    );

    fakeWhatsAppOutbound(outboundId: 'wamid.handoff.booking.reply');

    sendWhatsAppWebhook(
        $this,
        incomingWhatsAppText(
            messageId: 'wamid.booking.handoff',
            body: 'ممكن اكلم موظف؟',
        ),
    )->assertOk();

    $freshConversation = AssistantConversation::withoutGlobalScopes()
        ->findOrFail($conversation->getKey());

    $assistantReply = AssistantMessage::withoutGlobalScopes()
        ->where('conversation_id', $conversation->getKey())
        ->where('sender_type', 'assistant')
        ->firstOrFail();

    expect($freshConversation->status)
        ->toBe(AssistantConversationStatus::HumanHandoff)
        ->and($freshConversation->current_step)
        ->toBe(AssistantConversationStep::ChooseService)
        ->and(data_get($freshConversation->state, 'booking_flow.service_options'))
        ->toBe([123])
        ->and($assistantReply->body)
        ->toContain('تم تسجيل طلبك للتحدث مع أحد أفراد فريق الاستقبال.')
        ->not->toContain('اختار رقم خدمة صحيح');

    expect($owner->notifications()
        ->where('type', WhatsAppInboxHandoffNotification::class)
        ->count())->toBe(1);

    Http::assertSentCount(1);
});

test('stale WhatsApp processing webhooks are reclaimed after the lease expires', function (): void {
    [$tenant, $integration] = whatsappWebhookTenant('whatsapp-webhook-stale-processing');

    fakeWhatsAppOutbound(outboundId: 'wamid.stale.processing.reply');

    $messageId = 'wamid.stale.processing';
    $staleAt = now()->subMinutes(15);

    DB::table('whatsapp_inbound_messages')->insert([
        'phone_number_id' => $integration->phone_number_id,
        'provider_message_id' => $messageId,
        'tenant_id' => $tenant->getKey(),
        'sender' => '201234567890',
        'status' => 'processing',
        'received_at' => $staleAt,
        'processed_at' => null,
        'created_at' => $staleAt,
        'updated_at' => $staleAt,
    ]);

    sendWhatsAppWebhook(
        $this,
        incomingWhatsAppText(
            messageId: $messageId,
            timestamp: $staleAt->timestamp,
        ),
    )->assertOk();

    $inbound = DB::table('whatsapp_inbound_messages')
        ->where('phone_number_id', $integration->phone_number_id)
        ->where('provider_message_id', $messageId)
        ->first();

    expect($inbound->status)
        ->toBe('processed')
        ->and($inbound->processed_at)
        ->not->toBeNull()
        ->and(AssistantMessage::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('sender_type', 'customer')
            ->count())
        ->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('sender_type', 'assistant')
            ->count())
        ->toBe(1);

    Http::assertSentCount(1);
});

test('recent WhatsApp processing webhooks are not reclaimed while a handler may still be running', function (): void {
    [$tenant, $integration] = whatsappWebhookTenant('whatsapp-webhook-active-processing');

    Http::fake();

    $messageId = 'wamid.active.processing';
    $recentAt = now()->subMinutes(2);

    DB::table('whatsapp_inbound_messages')->insert([
        'phone_number_id' => $integration->phone_number_id,
        'provider_message_id' => $messageId,
        'tenant_id' => $tenant->getKey(),
        'sender' => '201234567890',
        'status' => 'processing',
        'received_at' => $recentAt,
        'processed_at' => null,
        'created_at' => $recentAt,
        'updated_at' => $recentAt,
    ]);

    sendWhatsAppWebhook(
        $this,
        incomingWhatsAppText(
            messageId: $messageId,
            timestamp: $recentAt->timestamp,
        ),
    )->assertOk();

    expect(DB::table('whatsapp_inbound_messages')
        ->where('phone_number_id', $integration->phone_number_id)
        ->where('provider_message_id', $messageId)
        ->value('status'))
        ->toBe('processing')
        ->and(AssistantConversation::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->count())
        ->toBe(0)
        ->and(AssistantMessage::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->count())
        ->toBe(0);

    Http::assertNothingSent();
});

test('replayed WhatsApp webhook events do not create or send duplicate assistant replies', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-webhook-duplicate');
    fakeWhatsAppOutbound();

    $payload = incomingWhatsAppText(messageId: 'wamid.same.inbound');

    sendWhatsAppWebhook($this, $payload)->assertOk();
    sendWhatsAppWebhook($this, $payload)->assertOk();

    expect(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sender_type', 'customer')->count())->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sender_type', 'assistant')->count())->toBe(1)
        ->and(WhatsAppMessageDelivery::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('whatsapp_inbound_messages')->where('phone_number_id', '123456789')->where('provider_message_id', 'wamid.same.inbound')->count())->toBe(1);

    Http::assertSentCount(1);
});

test('a replay after the original conversation closes cannot create a second conversation or reply', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-webhook-closed-replay');
    fakeWhatsAppOutbound();

    $payload = incomingWhatsAppText(messageId: 'wamid.closed.replay');

    sendWhatsAppWebhook($this, $payload)->assertOk();

    $conversation = AssistantConversation::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    app(CurrentTenant::class)->run($tenant, function () use ($conversation): void {
        app(ConversationManager::class)->close($conversation);
    });

    sendWhatsAppWebhook($this, $payload)->assertOk();

    expect(AssistantConversation::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sender_type', 'customer')->count())->toBe(1)
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sender_type', 'assistant')->count())->toBe(1)
        ->and(DB::table('whatsapp_inbound_messages')->where('provider_message_id', 'wamid.closed.replay')->count())->toBe(1);

    Http::assertSentCount(1);
});

test('suspended workspaces receive webhook events but do not create assistant conversations or send replies', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-webhook-suspended');
    $tenant->forceFill(['status' => TenantStatus::Suspended])->save();
    Http::fake();

    sendWhatsAppWebhook($this, incomingWhatsAppText(messageId: 'wamid.suspended.inbound'))->assertOk();

    expect(AssistantConversation::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(0)
        ->and(AssistantMessage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(0)
        ->and(DB::table('whatsapp_inbound_messages')
            ->where('provider_message_id', 'wamid.suspended.inbound')
            ->value('status'))->toBe('ignored');

    Http::assertNothingSent();
});

test('WhatsApp assistant creates a booking only after the customer confirms the selected service and time', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-booking-flow');

    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        BusinessProfile::query()
            ->where('tenant_id', $tenant->id)
            ->update([
                'booking_settings' => json_encode([
                    'payment_method_mode' => 'offline_only',
                ], JSON_THROW_ON_ERROR),
            ]);

        app(CreateService::class)->handle([
            'name' => ['en' => 'Consultation', 'ar' => 'كشف'],
            'price_minor' => 15000,
            'currency' => 'EGP',
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
            'is_active' => true,
        ]);

        app(SetBusinessWorkingHours::class)->handle([
            [
                'day_of_week' => DayOfWeek::Monday->value,
                'opens_at' => '09:00',
                'closes_at' => '17:00',
                'is_closed' => false,
            ],
        ]);
    });

    Http::fake([
        'https://graph.facebook.com/v27.0/123456789/messages' => Http::sequence()
            ->push(['messages' => [['id' => 'wamid.booking.reply.1']]])
            ->push(['messages' => [['id' => 'wamid.booking.reply.2']]])
            ->push(['messages' => [['id' => 'wamid.booking.reply.3']]])
            ->push(['messages' => [['id' => 'wamid.booking.reply.4']]])
            ->push(['messages' => [['id' => 'wamid.booking.reply.5']]])
            ->push(['messages' => [['id' => 'wamid.booking.reply.6']]]),
    ]);

    $date = CarbonImmutable::now('Africa/Cairo')->next('Monday')->toDateString();
    $messages = [
        ['id' => 'wamid.booking.1', 'body' => 'عايز احجز'],
        ['id' => 'wamid.booking.2', 'body' => '1'],
        ['id' => 'wamid.booking.3', 'body' => $date],
        ['id' => 'wamid.booking.4', 'body' => '1'],
        ['id' => 'wamid.booking.5', 'body' => 'محمود صبري'],
    ];

    foreach ($messages as $message) {
        sendWhatsAppWebhook($this, incomingWhatsAppText(
            messageId: $message['id'],
            body: $message['body'],
        ))->assertOk();
    }

    expect(Booking::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(0);

    $conversation = AssistantConversation::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($conversation->current_step->value)->toBe('await_confirmation');

    sendWhatsAppWebhook($this, incomingWhatsAppText(
        messageId: 'wamid.booking.6',
        body: 'تأكيد',
    ))->assertOk();

    $booking = Booking::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($booking->booking_reference)->toStartWith('BR-')
        ->and($booking->payment_method)->toBe('cash')
        ->and(DB::table('customers')->where('id', $booking->customer_id)->value('phone'))->toBe('201234567890')
        ->and($booking->starts_at->setTimezone('Africa/Cairo')->toDateString())->toBe($date)
        ->and(DB::table('assistant_conversations')->where('id', $conversation->getKey())->value('current_step'))->toBe('completed');

    Http::assertSentCount(6);
});

test('WhatsApp assistant does not create a second booking when a completed customer confirms again', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-booking-no-duplicate');
    Http::fake();

    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        $conversation = AssistantConversation::query()->create([
            'tenant_id' => $tenant->id,
            'public_id' => (string) Str::uuid(),
            'channel' => 'whatsapp',
            'external_contact_id' => '201234567890',
            'status' => 'active',
            'current_step' => 'completed',
            'state' => [
                'booking_flow' => [
                    'booking_reference' => 'BR-123456',
                ],
            ],
        ]);
    });

    sendWhatsAppWebhook($this, incomingWhatsAppText(
        messageId: 'wamid.booking.completed.1',
        body: 'تأكيد',
    ))->assertOk();

    expect(Booking::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(0);

    Http::assertSentCount(1);
});

test('WhatsApp webhook never sends after the free monthly service limit is reached', function (): void {
    [$tenant, $integration] = whatsappWebhookTenant('whatsapp-webhook-free-limit');

    DB::table('whatsapp_service_message_usages')->insert([
        'phone_number_id' => $integration->phone_number_id,
        'service_period' => now('Etc/GMT+12')->format('Y-m'),
        'reserved_messages' => 1000,
    ]);

    Http::fake();

    sendWhatsAppWebhook($this, incomingWhatsAppText(messageId: 'wamid.over.limit'))->assertOk();

    $delivery = WhatsAppMessageDelivery::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($delivery->status)->toBe(WhatsAppMessageDeliveryStatus::BlockedFreeTier)
        ->and($delivery->last_error)->toBe('monthly_free_service_limit_reached');

    Http::assertNothingSent();
});

test('WhatsApp webhook does not send free-form replies outside the 24-hour service window', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-webhook-window');
    Http::fake();

    $oldTimestamp = CarbonImmutable::now()->subHours(25)->timestamp;

    sendWhatsAppWebhook($this, incomingWhatsAppText(
        messageId: 'wamid.expired.window',
        timestamp: $oldTimestamp,
    ))->assertOk();

    $delivery = WhatsAppMessageDelivery::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($delivery->status)->toBe(WhatsAppMessageDeliveryStatus::BlockedWindow)
        ->and($delivery->last_error)->toBe('service_window_expired');

    Http::assertNothingSent();
});

test('WhatsApp delivery status webhooks update sent messages without downgrading delivery state', function (): void {
    [$tenant] = whatsappWebhookTenant('whatsapp-webhook-status');
    fakeWhatsAppOutbound(outboundId: 'wamid.outgoing.status');

    sendWhatsAppWebhook($this, incomingWhatsAppText(messageId: 'wamid.status.inbound'))->assertOk();

    $statusPayload = [
        'object' => 'whatsapp_business_account',
        'entry' => [
            [
                'id' => '987654321',
                'changes' => [
                    [
                        'field' => 'messages',
                        'value' => [
                            'metadata' => ['phone_number_id' => '123456789'],
                            'statuses' => [
                                [
                                    'id' => 'wamid.outgoing.status',
                                    'status' => 'delivered',
                                    'timestamp' => (string) CarbonImmutable::now()->timestamp,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];

    sendWhatsAppWebhook($this, $statusPayload)->assertOk();

    $delivery = WhatsAppMessageDelivery::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($delivery->status)->toBe(WhatsAppMessageDeliveryStatus::Delivered)
        ->and($delivery->delivered_at)->not->toBeNull();
});
