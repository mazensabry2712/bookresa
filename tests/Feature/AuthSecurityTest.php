<?php

use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

uses(RefreshDatabase::class);

test('authenticated users can log out and the session is no longer authenticated', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect('/');

    expect(auth()->check())->toBeFalse();
});

test('authenticated users can update their password with the correct current password', function (): void {
    $user = User::factory()->create([
        'password' => 'old-password',
    ]);

    $this->actingAs($user)
        ->from(route('onboarding.business.create'))
        ->put(route('user-password.update'), [
            'current_password' => 'old-password',
            'password' => 'new-password-12345',
            'password_confirmation' => 'new-password-12345',
        ])
        ->assertRedirect(route('onboarding.business.create'))
        ->assertSessionHas('status', 'password-updated')
        ->assertSessionHasNoErrors();

    expect(Hash::check('new-password-12345', $user->fresh()->password))->toBeTrue();
});

test('password update rejects an incorrect current password', function (): void {
    $user = User::factory()->create([
        'password' => 'old-password',
    ]);

    $this->actingAs($user)
        ->from(route('onboarding.business.create'))
        ->put(route('user-password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password-12345',
            'password_confirmation' => 'new-password-12345',
        ])
        ->assertRedirect(route('onboarding.business.create'))
        ->assertSessionHasErrorsIn('updatePassword', 'current_password');

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

test('password confirmation page is guest protected and renders an accessible current password form', function (): void {
    $this->get(route('password.confirm'))
        ->assertRedirect(route('login'));

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('password.confirm'))
        ->assertOk()
        ->assertViewIs('auth.confirm-password')
        ->assertSee('data-bookresa-confirm-password-form', false)
        ->assertSee('data-bookresa-password-toggle', false)
        ->assertSee('password-confirmation.css?v=20261204-2', false)
        ->assertSee('autocomplete="current-password"', false)
        ->assertSee('action="'.route('password.confirm.store').'"', false)
        ->assertSee(__('Confirm your password'))
        ->assertSee(__('app.account_security'));
});

test('password confirmation rejects an incorrect password and accepts the correct password for sensitive account settings', function (): void {
    $admin = User::factory()->create([
        'password' => 'Strong-Password-123!',
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $admin->getKey(),
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.two-factor.index'))
        ->assertRedirect(route('password.confirm'));

    $this->from(route('password.confirm'))
        ->post(route('password.confirm.store'), [
            'password' => 'incorrect-password',
        ])
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHasErrors('password')
        ->assertSessionMissing('auth.password_confirmed_at');

    $this->post(route('password.confirm.store'), [
        'password' => 'Strong-Password-123!',
    ])
        ->assertRedirect(route('admin.two-factor.index'))
        ->assertSessionHas('auth.password_confirmed_at')
        ->assertSessionHasNoErrors();
});

test('two factor challenge cannot be opened without a pending two factor login', function (): void {
    $this->get(route('two-factor.login'))
        ->assertRedirect(route('login'));
});

test('two factor authentication is enabled with password confirmation while incomplete passkeys stay disabled', function (): void {
    expect(config('fortify.features'))->toContain('two-factor-authentication')
        ->and(in_array('passkeys', config('fortify.features'), true))->toBeFalse()
        ->and(config('fortify-options.two-factor-authentication.confirmPassword'))->toBeTrue();
});

test('confirmed two factor users must complete the authenticator challenge during login', function (): void {
    $user = User::factory()->create([
        'password' => 'Strong-Password-123!',
    ]);

    $user->forceFill([
        'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => Crypt::encryptString(json_encode(['backup-code'], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'Strong-Password-123!',
    ])->assertRedirect(route('two-factor.login'));

    expect(session('login.id'))->toBe($user->getKey());
});

test('platform administrators can enroll and confirm two factor authentication after password confirmation', function (): void {
    $admin = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $admin->getKey(),
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.two-factor.index'))
        ->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->get(route('admin.two-factor.index'))
        ->assertOk()
        ->assertSee('platform-two-factor.css?v=20261204-1', false)
        ->assertSee(__('Not enabled'))
        ->assertSee(__('Why enable two-factor authentication'))
        ->assertSee(__('Enable two-factor authentication'));

    $this->post(route('two-factor.enable'))->assertRedirect();

    expect($admin->fresh()->two_factor_secret)->not->toBeNull()
        ->and($admin->fresh()->two_factor_confirmed_at)->toBeNull();

    $this->get(route('admin.two-factor.index'))
        ->assertOk()
        ->assertSee('platform-two-factor.css?v=20261204-1', false)
        ->assertSee('Step 1 — Scan the QR code')
        ->assertSee('data-two-factor-action-form', false)
        ->assertSee('<svg', false)
        ->assertSee(__('Confirmation code'));

    $this->mock(TwoFactorAuthenticationProvider::class, function ($mock): void {
        $mock->shouldReceive('verify')->once()->andReturnTrue();
    });

    $this->post(route('two-factor.confirm'), [
        'code' => '123456',
    ])->assertRedirect();

    $confirmed = $admin->fresh();

    expect($confirmed->two_factor_confirmed_at)->not->toBeNull()
        ->and($confirmed->recoveryCodes())->toHaveCount(8);

    $this->get(route('admin.two-factor.index'))
        ->assertOk()
        ->assertSee(__('Recovery codes'))
        ->assertSee('data-bookresa-copy-recovery-codes', false)
        ->assertSee('data-recovery-code', false)
        ->assertSee(__('Disable two-factor authentication'));
});

test('regular workspace users cannot access platform account security settings', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.two-factor.index'))
        ->assertForbidden();
});
