<?php

use App\Domain\Assistant\Exceptions\WhatsAppIntegrationException;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Services\WhatsAppIntegrationManager;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
});

function whatsappIntegrationTestTenant(string $slug): Tenant
{
    $tenant = Tenant::query()->create(['slug' => $slug]);
    app(CurrentTenant::class)->set($tenant);

    return $tenant;
}

function fakeWhatsAppConnection(string $phoneNumberId, string $wabaId): void
{
    Http::fake([
        'https://graph.facebook.com/v27.0/'.$phoneNumberId.'*' => Http::response([
            'id' => $phoneNumberId,
            'display_phone_number' => '+201000000001',
            'verified_name' => 'BookResa Test Clinic',
        ]),
        'https://graph.facebook.com/v27.0/'.$wabaId.'/subscribed_apps' => Http::response([
            'success' => true,
        ]),
        'https://graph.facebook.com/v27.0/'.$wabaId.'*' => Http::response([
            'id' => $wabaId,
            'name' => 'BookResa Test WABA',
        ]),
    ]);
}

test('WhatsApp integration verifies credentials and encrypts the access token at rest', function (): void {
    $tenant = whatsappIntegrationTestTenant('whatsapp-encrypted');
    fakeWhatsAppConnection('123456789', '987654321');

    $integration = app(WhatsAppIntegrationManager::class)->connect(
        '987654321',
        '123456789',
        'test-system-user-token',
    );

    $stored = DB::table('tenant_whatsapp_integrations')
        ->where('tenant_id', $tenant->id)
        ->first();

    expect($integration->is_enabled)->toBeTrue()
        ->and($integration->display_phone_number)->toBe('+201000000001')
        ->and($integration->verified_name)->toBe('BookResa Test Clinic')
        ->and($integration->access_token)->toBe('test-system-user-token')
        ->and($stored?->access_token_encrypted)->not->toBe('test-system-user-token')
        ->and($stored?->access_token_encrypted)->not->toBeNull();

    Http::assertSentCount(3);
});


test('Embedded Signup exchanges the short lived code, subscribes the account, registers the phone, and encrypts the token', function (): void {
    $tenant = whatsappIntegrationTestTenant('whatsapp-embedded-signup');
    config([
        'services.meta_whatsapp.app_id' => 'bookresa-meta-app-id',
        'services.meta_whatsapp.app_secret' => 'bookresa-meta-app-secret',
    ]);

    Http::fake([
        'https://graph.facebook.com/v27.0/oauth/access_token*' => Http::response([
            'access_token' => 'embedded-business-token',
            'token_type' => 'bearer',
        ]),
        'https://graph.facebook.com/v27.0/987654321/subscribed_apps' => Http::response([
            'success' => true,
        ]),
        'https://graph.facebook.com/v27.0/123456789/register' => Http::response([
            'success' => true,
        ]),
        'https://graph.facebook.com/v27.0/123456789*' => Http::response([
            'id' => '123456789',
            'display_phone_number' => '+201000000001',
            'verified_name' => 'Embedded Signup Clinic',
        ]),
        'https://graph.facebook.com/v27.0/987654321*' => Http::response([
            'id' => '987654321',
            'name' => 'Embedded Signup Messaging Account',
        ]),
    ]);

    $integration = app(WhatsAppIntegrationManager::class)->connectFromEmbeddedSignup(
        'short-lived-meta-code',
        '987654321',
        '123456789',
        '482916',
    );

    $stored = DB::table('tenant_whatsapp_integrations')
        ->where('tenant_id', $tenant->id)
        ->first();

    expect($integration->is_enabled)->toBeTrue()
        ->and($integration->display_phone_number)->toBe('+201000000001')
        ->and($integration->verified_name)->toBe('Embedded Signup Clinic')
        ->and($integration->access_token)->toBe('embedded-business-token')
        ->and($stored?->access_token_encrypted)->not->toBe('embedded-business-token')
        ->and($stored?->access_token_encrypted)->not->toBeNull();

    Http::assertSentCount(5);
    Http::assertSent(fn ($request): bool => $request->method() === 'GET'
        && str_contains($request->url(), '/oauth/access_token')
        && $request['client_id'] === 'bookresa-meta-app-id'
        && $request['client_secret'] === 'bookresa-meta-app-secret'
        && $request['code'] === 'short-lived-meta-code');
    Http::assertSent(fn ($request): bool => $request->method() === 'POST'
        && str_contains($request->url(), '/123456789/register')
        && $request['messaging_product'] === 'whatsapp'
        && $request['pin'] === '482916');
});

test('Embedded Signup never saves a connection when Meta rejects phone registration', function (): void {
    $tenant = whatsappIntegrationTestTenant('whatsapp-embedded-register-failed');
    config([
        'services.meta_whatsapp.app_id' => 'bookresa-meta-app-id',
        'services.meta_whatsapp.app_secret' => 'bookresa-meta-app-secret',
    ]);

    Http::fake([
        'https://graph.facebook.com/v27.0/oauth/access_token' => Http::response([
            'access_token' => 'embedded-business-token',
        ]),
        'https://graph.facebook.com/v27.0/987654321/subscribed_apps' => Http::response([
            'success' => true,
        ]),
        'https://graph.facebook.com/v27.0/123456789/register' => Http::response([
            'error' => ['message' => 'Invalid registration PIN'],
        ], 400),
    ]);

    expect(fn () => app(WhatsAppIntegrationManager::class)->connectFromEmbeddedSignup(
        'short-lived-meta-code',
        '987654321',
        '123456789',
        '482916',
    ))->toThrow(WhatsAppIntegrationException::class);

    expect(
        TenantWhatsAppIntegration::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->exists()
    )->toBeFalse();
});

test('the monthly free service allowance survives disconnecting and reconnecting a phone number', function (): void {
    whatsappIntegrationTestTenant('whatsapp-quota-persistence');
    fakeWhatsAppConnection('123456789', '987654321');

    $manager = app(WhatsAppIntegrationManager::class);
    $manager->connect('987654321', '123456789', 'test-system-user-token');
    $period = now('Etc/GMT+12')->format('Y-m');

    DB::table('whatsapp_service_message_usages')->insert([
        'phone_number_id' => '123456789',
        'service_period' => $period,
        'reserved_messages' => 1000,
    ]);

    $manager->disconnect();

    $reconnected = $manager->connect('987654321', '123456789', 'test-system-user-token');

    expect($manager->reserveFreeServiceMessage($reconnected))->toBeFalse()
        ->and(DB::table('whatsapp_service_message_usages')
            ->where('phone_number_id', '123456789')
            ->where('service_period', $period)
            ->value('reserved_messages'))->toBe(1000);
});

test('WhatsApp credentials are not saved when the Meta WABA webhook subscription fails', function (): void {
    $tenant = whatsappIntegrationTestTenant('whatsapp-subscription-failed');
    Http::fake([
        'https://graph.facebook.com/v27.0/123456789*' => Http::response([
            'id' => '123456789',
            'display_phone_number' => '+201000000001',
            'verified_name' => 'BookResa Test Clinic',
        ]),
        'https://graph.facebook.com/v27.0/987654321/subscribed_apps' => Http::response([
            'error' => ['message' => 'Permission denied'],
        ], 403),
        'https://graph.facebook.com/v27.0/987654321*' => Http::response([
            'id' => '987654321',
            'name' => 'BookResa Test WABA',
        ]),
    ]);

    expect(fn () => app(WhatsAppIntegrationManager::class)->connect(
        '987654321',
        '123456789',
        'token-without-webhook-permission',
    ))->toThrow(WhatsAppIntegrationException::class);

    expect(
        TenantWhatsAppIntegration::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->exists()
    )->toBeFalse();
});

test('a WhatsApp phone number cannot be claimed by two workspaces', function (): void {
    whatsappIntegrationTestTenant('whatsapp-tenant-one');
    fakeWhatsAppConnection('123456789', '987654321');

    app(WhatsAppIntegrationManager::class)->connect('987654321', '123456789', 'token-one');

    $tenantTwo = whatsappIntegrationTestTenant('whatsapp-tenant-two');

    expect(fn () => app(WhatsAppIntegrationManager::class)->connect(
        '987654321',
        '123456789',
        'token-two',
    ))->toThrow(WhatsAppIntegrationException::class);

    expect(
        TenantWhatsAppIntegration::withoutGlobalScopes()
            ->where('tenant_id', $tenantTwo->id)
            ->exists()
    )->toBeFalse();
});

test('a Meta connection outage is handled as a safe integration failure without saving credentials', function (): void {
    $tenant = whatsappIntegrationTestTenant('whatsapp-network-unavailable');

    Http::fake([
        'https://graph.facebook.com/*' => function (): never {
            throw new ConnectionException('Meta is temporarily unreachable.');
        },
    ]);

    expect(fn () => app(WhatsAppIntegrationManager::class)->connect(
        '987654321',
        '123456789',
        'temporary-network-token',
    ))->toThrow(WhatsAppIntegrationException::class);

    expect(
        TenantWhatsAppIntegration::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->exists()
    )->toBeFalse();
});

test('invalid Meta credentials are never saved', function (): void {
    $tenant = whatsappIntegrationTestTenant('whatsapp-invalid');
    Http::fake([
        'https://graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid token']], 400),
    ]);

    expect(fn () => app(WhatsAppIntegrationManager::class)->connect(
        '987654321',
        '123456789',
        'invalid-token',
    ))->toThrow(WhatsAppIntegrationException::class);

    expect(
        TenantWhatsAppIntegration::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->exists()
    )->toBeFalse();
});
