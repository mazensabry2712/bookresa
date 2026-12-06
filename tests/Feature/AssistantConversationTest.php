<?php

use App\Domain\Assistant\Enums\AssistantConversationChannel;
use App\Domain\Assistant\Enums\AssistantConversationStatus;
use App\Domain\Assistant\Enums\AssistantIntent;
use App\Domain\Assistant\Enums\AssistantMessageSender;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Assistant\Services\ConversationManager;
use App\Domain\Assistant\Services\IntentResolver;
use App\Domain\Assistant\Services\MessageNormalizer;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;

uses(RefreshDatabase::class);

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

function assistantConversationTestTenant(string $slug): Tenant
{
    $tenant = Tenant::query()->create([
        'slug' => $slug,
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    return $tenant;
}


test('external channel conversations can be resolved by tenant-scoped contact identity', function (): void {
    $tenant = assistantConversationTestTenant('assistant-whatsapp-contact');
    $manager = app(ConversationManager::class);

    $conversation = $manager->start(AssistantConversationChannel::WhatsApp, '201001234567');

    expect($conversation->channel)->toBe(AssistantConversationChannel::WhatsApp)
        ->and($conversation->external_contact_id)->toBe('201001234567')
        ->and($manager->findOpenForExternalContact(AssistantConversationChannel::WhatsApp, '201001234567')?->is($conversation))->toBeTrue();

    $tenantB = Tenant::query()->create([
        'slug' => 'assistant-whatsapp-contact-other',
        'status' => TenantStatus::Active,
    ]);
    app(CurrentTenant::class)->set($tenantB);

    expect($manager->findOpenForExternalContact(AssistantConversationChannel::WhatsApp, '201001234567'))->toBeNull();
});

test('a conversation is created inside the current tenant context', function (): void {
    $tenant = assistantConversationTestTenant('assistant-conversation-owner');

    $conversation = app(ConversationManager::class)->start();

    expect($conversation->tenant_id)->toBe($tenant->getKey())
        ->and($conversation->public_id)->not->toBeEmpty()
        ->and($conversation->status)->toBe(AssistantConversationStatus::Active)
        ->and($conversation->messages)->toBeEmpty();
});

test('assistant conversations require a current tenant', function (): void {
    expect(fn () => app(ConversationManager::class)->start())
        ->toThrow(LogicException::class);
});

test('tenant scopes prevent another workspace from listing or changing a conversation', function (): void {
    $tenantA = assistantConversationTestTenant('assistant-conversation-a');
    $conversation = app(ConversationManager::class)->start();

    $tenantB = Tenant::query()->create([
        'slug' => 'assistant-conversation-b',
        'status' => TenantStatus::Active,
    ]);
    app(CurrentTenant::class)->set($tenantB);

    expect(AssistantConversation::query()->count())->toBe(0);

    expect(fn () => app(ConversationManager::class)->recordCustomerMessage($conversation, 'Hello'))
        ->toThrow(LogicException::class);

    app(CurrentTenant::class)->set($tenantA);

    expect(AssistantConversation::query()->whereKey($conversation->getKey())->exists())->toBeTrue();
});

test('customer messages are trimmed and update the conversation activity timestamp', function (): void {
    assistantConversationTestTenant('assistant-message-trim');
    $manager = app(ConversationManager::class);
    $conversation = $manager->start();

    $message = $manager->recordCustomerMessage($conversation, '  I need an appointment  ');

    expect($message->body)->toBe('I need an appointment')
        ->and($message->sender_type)->toBe(AssistantMessageSender::Customer)
        ->and($conversation->fresh()->last_message_at)->not->toBeNull();
});

test('duplicate customer message identifiers are idempotent', function (): void {
    assistantConversationTestTenant('assistant-message-idempotency');
    $manager = app(ConversationManager::class);
    $conversation = $manager->start();

    $first = $manager->recordCustomerMessage($conversation, 'Book an appointment', 'browser-message-001');
    $duplicate = $manager->recordCustomerMessage($conversation, 'Book an appointment', 'browser-message-001');

    expect($duplicate->is($first))->toBeTrue()
        ->and($conversation->messages()->count())->toBe(1);
});

test('a client message identifier cannot be reused with different content', function (): void {
    assistantConversationTestTenant('assistant-message-idempotency-content');
    $manager = app(ConversationManager::class);
    $conversation = $manager->start();

    $manager->recordCustomerMessage($conversation, 'First message', 'browser-message-002');

    expect(fn () => $manager->recordCustomerMessage($conversation, 'Different content', 'browser-message-002'))
        ->toThrow(LogicException::class);
});

test('assistant replies stop after a human takes over while staff replies are allowed', function (): void {
    assistantConversationTestTenant('assistant-human-handoff');
    $manager = app(ConversationManager::class);
    $conversation = $manager->start();

    $manager->recordCustomerMessage($conversation, 'Please connect me to a person');
    $conversation = $manager->requestHumanHandoff($conversation);

    expect($conversation->status)->toBe(AssistantConversationStatus::HumanHandoff)
        ->and($conversation->handoff_requested_at)->not->toBeNull();

    expect(fn () => $manager->recordAssistantMessage($conversation, 'I can help with that.'))
        ->toThrow(LogicException::class);

    $staffMessage = $manager->recordStaffMessage($conversation, 'Hello, our team is here to help.');

    expect($staffMessage->sender_type)->toBe(AssistantMessageSender::Staff);
});

test('customer messages can continue during a human handoff', function (): void {
    assistantConversationTestTenant('assistant-handoff-customer-message');
    $manager = app(ConversationManager::class);
    $conversation = $manager->start();
    $manager->requestHumanHandoff($conversation);

    $message = $manager->recordCustomerMessage($conversation, 'I am still here.');

    expect($message->sender_type)->toBe(AssistantMessageSender::Customer);
});

test('closed conversations cannot receive messages or be transferred', function (): void {
    assistantConversationTestTenant('assistant-conversation-closed');
    $manager = app(ConversationManager::class);
    $conversation = $manager->close($manager->start());

    expect($conversation->status)->toBe(AssistantConversationStatus::Closed)
        ->and($conversation->closed_at)->not->toBeNull();

    expect(fn () => $manager->recordCustomerMessage($conversation, 'Are you there?'))
        ->toThrow(LogicException::class);

    expect(fn () => $manager->requestHumanHandoff($conversation))
        ->toThrow(LogicException::class);
});

test('arabic messages normalize whitespace diacritics and arabic numerals', function (): void {
    $normalized = app(MessageNormalizer::class)->normalize('  أَهْلًا   يا سامي ١٢٣  ');

    expect($normalized)->toBe('اهلا يا سامي 123');
});

dataset('assistant message intents', [
    'arabic greeting' => ['السلام عليكم', AssistantIntent::Greeting],
    'arabic service list' => ['عايز اعرف الاسعار والخدمات', AssistantIntent::ListServices],
    'arabic price question' => ['بكام الكشف؟', AssistantIntent::ListServices],
    'arabic availability' => ['هل فيه مواعيد متاحة يوم السبت؟', AssistantIntent::CheckAvailability],
    'arabic booking' => ['عايز احجز ميعاد', AssistantIntent::BookAppointment],
    'arabic human handoff' => ['ممكن اكلم موظف؟', AssistantIntent::HumanHandoff],
    'english booking' => ['I need a booking appointment', AssistantIntent::BookAppointment],
    'unknown message' => ['The weather is nice today', AssistantIntent::Unknown],
]);

test('the rule based intent resolver identifies common arabic and english requests', function (
    string $message,
    AssistantIntent $expected,
): void {
    expect(app(IntentResolver::class)->resolve($message))->toBe($expected);
})->with('assistant message intents');

test('the database rejects a message linked to a conversation from another tenant', function (): void {
    $tenantA = assistantConversationTestTenant('assistant-message-fk-a');
    $conversation = app(ConversationManager::class)->start();

    $tenantB = Tenant::query()->create([
        'slug' => 'assistant-message-fk-b',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenantB);

    expect(fn () => DB::table('assistant_messages')->insert([
        'tenant_id' => $tenantB->getKey(),
        'conversation_id' => $conversation->getKey(),
        'sender_type' => AssistantMessageSender::Customer->value,
        'body' => 'Cross-tenant attempt',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    app(CurrentTenant::class)->set($tenantA);

    expect($conversation->messages()->count())->toBe(0);
});
