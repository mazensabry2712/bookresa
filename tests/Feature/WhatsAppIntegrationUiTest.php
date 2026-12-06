<?php

use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

afterEach(function (): void {
    setPermissionsTeamId(null);
    app(CurrentTenant::class)->clear();
});

function createWhatsAppSettingsWorkspace(): array
{
    $user = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($user, $type, [
        'name' => 'WhatsApp Settings Clinic',
    ]);

    return [$user, $tenant];
}

test('workspace owner can open the WhatsApp self-service connection page', function (): void {
    [$owner, $tenant] = createWhatsAppSettingsWorkspace();

    $response = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('business.whatsapp.index', ['tenant' => $tenant->slug]));

    $response->assertOk()
        ->assertSeeText(__('app.whatsapp_ui.heading'))
        ->assertSeeText(__('app.whatsapp_ui.not_connected'))
        ->assertSeeText(__('app.whatsapp_ui.setup_required'));
});

test('disconnecting WhatsApp returns to the same workspace connection page', function (): void {
    [$owner, $tenant] = createWhatsAppSettingsWorkspace();

    app(CurrentTenant::class)->run($tenant, function () use ($tenant): void {
        TenantWhatsAppIntegration::query()->create([
            'tenant_id' => $tenant->id,
            'waba_id' => '987654321',
            'phone_number_id' => '123456789',
            'display_phone_number' => '+201000000001',
            'verified_name' => 'WhatsApp Settings Clinic',
            'access_token' => 'encrypted-workspace-token',
            'is_enabled' => true,
            'connected_at' => now(),
        ]);
    });

    $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('business.whatsapp.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.whatsapp_ui.open_inbox'));

    $response = $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->id])
        ->delete(route('business.whatsapp.destroy', ['tenant' => $tenant->slug]));

    $response->assertRedirect(route('business.whatsapp.index', ['tenant' => $tenant->slug]))
        ->assertSessionHas('status', __('app.whatsapp_ui.disconnect_success'));

    expect(
        DB::table('tenant_whatsapp_integrations')
            ->where('tenant_id', $tenant->id)
            ->exists()
    )->toBeFalse();
});

test('Embedded Signup rejects a stale session nonce without contacting Meta', function (): void {
    [$owner, $tenant] = createWhatsAppSettingsWorkspace();
    Http::fake();

    $sessionNonce = str_repeat('a', 64);
    $submittedNonce = str_repeat('b', 64);

    $response = $this->actingAs($owner)
        ->withSession([
            'tenant_id' => $tenant->id,
            'bookresa.whatsapp.embedded_signup_nonce.'.$tenant->id => $sessionNonce,
        ])
        ->postJson(route('business.whatsapp.embedded-signup', ['tenant' => $tenant->slug]), [
            'code' => 'short-lived-code',
            'waba_id' => '987654321',
            'phone_number_id' => '123456789',
            'pin' => '482916',
            'nonce' => $submittedNonce,
        ]);

    $response->assertStatus(419)
        ->assertJsonPath('message', __('app.whatsapp_ui.session_expired'));

    Http::assertNothingSent();
});
