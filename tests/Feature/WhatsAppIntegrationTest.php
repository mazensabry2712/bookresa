<?php

use App\Domain\Assistant\Exceptions\WhatsAppIntegrationException;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Services\WhatsAppIntegrationManager;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
