<?php

namespace Database\Seeders;

use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower(trim((string) config('bookresa.super_admin.email', '')));
        $password = (string) config('bookresa.super_admin.password', '');

        if ($email === '' && $password === '') {
            $this->command?->info('Platform Super Admin bootstrap skipped; configure explicit credentials to create the initial account.');

            return;
        }

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || $password === ''
            || strlen($password) < 24
        ) {
            throw new RuntimeException(
                'Set a valid BOOKRESA_SUPER_ADMIN_EMAIL and a unique BOOKRESA_SUPER_ADMIN_PASSWORD of at least 24 characters before bootstrapping the initial administrator.',
            );
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => 'BookResa Super Admin',
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ],
        );

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->saveQuietly();
        }

        $platformAdmin = PlatformAdmin::query()->firstOrCreate(
            ['user_id' => $user->getKey()],
            ['is_active' => true, 'role' => 'super_admin', 'permissions' => []],
        );

        if ($platformAdmin->wasRecentlyCreated) {
            $this->command?->info("Initial Platform Super Admin created: {$email}");

            return;
        }

        if (! $platformAdmin->is_active) {
            $this->command?->warn('The configured administrator already exists but is disabled; the seeder left that access unchanged.');

            return;
        }

        $this->command?->info("Platform Super Admin already exists: {$email}");
    }
}
