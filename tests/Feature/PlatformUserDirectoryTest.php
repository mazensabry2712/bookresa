<?php

use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function userDirectorySuperAdmin(): User
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $user->getKey(),
        'is_active' => true,
        'role' => 'super_admin',
        'permissions' => [],
    ]);

    return $user;
}

test('platform user directory renders responsive account cards and filters users', function (): void {
    $admin = userDirectorySuperAdmin();

    User::factory()->create([
        'name' => 'Directory Customer',
        'email' => 'directory.customer@example.com',
        'email_verified_at' => now(),
    ]);

    $platformAdmin = User::factory()->create([
        'name' => 'Directory Platform Admin',
        'email' => 'directory.admin@example.com',
        'email_verified_at' => now(),
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $platformAdmin->getKey(),
        'is_active' => true,
        'role' => 'support_admin',
        'permissions' => [],
    ]);

    User::factory()->unverified()->create([
        'name' => 'Directory Unverified',
        'email' => 'directory.unverified@example.com',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['search' => 'directory.customer']))
        ->assertOk()
        ->assertSee('br-users-page', false)
        ->assertSee('br-users-stats', false)
        ->assertSee('br-users-card', false)
        ->assertSee('platform-users.css', false)
        ->assertSee('Directory Customer')
        ->assertViewHas('users', fn ($users): bool => $users->total() === 1);

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['filter' => 'admins']))
        ->assertOk()
        ->assertViewHas('users', fn ($users): bool => $users->getCollection()->contains(
            fn (User $user): bool => $user->email === 'directory.admin@example.com',
        ));

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['filter' => 'unverified']))
        ->assertOk()
        ->assertViewHas('users', fn ($users): bool => $users->total() === 1
            && $users->first()->email === 'directory.unverified@example.com');
});

test('public users alias preserves search filters and locale and rejects unauthorized accounts', function (): void {
    $admin = userDirectorySuperAdmin();

    $this->actingAs($admin)
        ->get('/public/admin/users?locale=ar&search=Directory&filter=unverified&page=2')
        ->assertRedirect(route('admin.users.index', [
            'locale' => 'ar',
            'search' => 'Directory',
            'filter' => 'unverified',
            'page' => '2',
        ]))
        ->assertSessionHas('locale', 'ar');

    auth()->logout();

    $this->get('/public/admin/users')->assertRedirect(route('login'));

    $regularUser = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($regularUser)
        ->get('/public/admin/users')
        ->assertForbidden();

    $inactiveAdmin = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    PlatformAdmin::query()->create([
        'user_id' => $inactiveAdmin->getKey(),
        'is_active' => false,
        'role' => 'super_admin',
        'permissions' => [],
    ]);

    $this->actingAs($inactiveAdmin)
        ->get('/public/admin/users')
        ->assertForbidden();
});

test('users directory hides membership and platform security actions from read only platform roles', function (): void {
    $admin = userDirectorySuperAdmin();
    $admin->platformAdmin()->update(['role' => 'support_admin']);

    $target = User::factory()->create([
        'name' => 'Read Only Directory Target',
        'email' => 'read-only-target@example.com',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee('href="'.route('admin.users.show', $target).'"', false)
        ->assertDontSee('action="'.route('admin.users.platform-admin-toggle', $target).'"', false);
});

test('quick platform admin activation requires a verified email', function (): void {
    $admin = userDirectorySuperAdmin();
    $unverified = User::factory()->unverified()->create([
        'email' => 'unverified-admin-target@example.com',
    ]);

    $this->actingAs($admin)
        ->patch(route('admin.users.platform-admin-toggle', $unverified))
        ->assertRedirect()
        ->assertSessionHasErrors('user');

    expect(PlatformAdmin::query()->where('user_id', $unverified->getKey())->exists())->toBeFalse();
});

test('super admin directory protects the currently signed in administrator from quick deactivation', function (): void {
    $admin = userDirectorySuperAdmin();

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee(__('Your own platform admin access is protected'))
        ->assertDontSee('action="'.route('admin.users.platform-admin-toggle', $admin).'"', false);
});

test('public users alias enforces the users view permission for active platform admins', function (): void {
    $admin = userDirectorySuperAdmin();
    $admin->platformAdmin()->update(['role' => 'finance_admin']);

    $this->actingAs($admin)
        ->get('/public/admin/users')
        ->assertForbidden();
});
