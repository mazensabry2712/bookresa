<?php

use App\Domain\Sales\Models\SalesLead;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Sales\Models\SalesRepresentativePayable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function salesPortalRepresentative(string $name, string $email, string $code, bool $enabled = true): SalesRepresentative
{
    return SalesRepresentative::query()->create([
        'name' => $name,
        'email' => $email,
        'referral_code' => $code,
        'level' => 'representative',
        'status' => 'active',
        'portal_access_enabled' => $enabled,
    ]);
}

test('verified representative can claim the matching enabled account and sees only their own leads', function (): void {
    $representative = salesPortalRepresentative('First Rep', 'first.rep@example.test', 'BR-PORTAL-001');
    $otherRepresentative = salesPortalRepresentative('Second Rep', 'second.rep@example.test', 'BR-PORTAL-002');

    SalesLead::query()->create([
        'representative_id' => $representative->getKey(),
        'business_name' => 'My Assigned Clinic',
        'source' => 'manual',
        'status' => 'new',
    ]);

    SalesRepresentativePayable::query()->create([
        'representative_id' => $representative->getKey(),
        'type' => 'bonus',
        'description' => 'December activation bonus',
        'amount_minor' => 15000,
        'paid_amount_minor' => 0,
        'currency' => 'EGP',
        'status' => 'pending',
    ]);

    SalesLead::query()->create([
        'representative_id' => $otherRepresentative->getKey(),
        'business_name' => 'Private Other Clinic',
        'source' => 'manual',
        'status' => 'new',
    ]);

    $user = User::factory()->create([
        'name' => 'First Rep User',
        'email' => 'first.rep@example.test',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('sales.portal.index'))
        ->assertOk()
        ->assertSee('My Assigned Clinic')
        ->assertSee('December activation bonus')
        ->assertDontSee('Private Other Clinic')
        ->assertSee('BR-PORTAL-001');

    expect($representative->fresh()->user_id)->toBe($user->getKey())
        ->and($otherRepresentative->fresh()->user_id)->toBeNull();
});

test('representative portal rejects disabled access and mismatched email addresses', function (): void {
    $disabled = salesPortalRepresentative('Disabled Rep', 'disabled.rep@example.test', 'BR-PORTAL-003', false);
    $wrongEmail = User::factory()->create([
        'email' => 'someone.else@example.test',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($wrongEmail)
        ->get(route('sales.portal.index'))
        ->assertForbidden();

    $disabledUser = User::factory()->create([
        'email' => $disabled->email,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($disabledUser)
        ->get(route('sales.portal.index'))
        ->assertForbidden();
});

test('disabling portal access immediately revokes a linked representative account', function (): void {
    $representative = salesPortalRepresentative('Revoked Rep', 'revoked.rep@example.test', 'BR-PORTAL-004');
    $user = User::factory()->create([
        'email' => $representative->email,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('sales.portal.index'))
        ->assertOk();

    $representative->forceFill(['portal_access_enabled' => false])->save();

    $this->get(route('sales.portal.index'))->assertForbidden();
});
