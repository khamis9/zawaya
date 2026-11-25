<?php

namespace Database\Seeders;

use App\Enums\Locale;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Create the first administrator from ADMIN_EMAIL / ADMIN_PASSWORD.
     *
     * An existing account is never overwritten, so a password changed in the app survives re-seeding.
     */
    public function run(): void
    {
        $email = config('zawaya.admin.email');
        $password = config('zawaya.admin.password');

        if (blank($email) || blank($password)) {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in your .env before seeding the administrator.');
        }

        $admin = User::query()->firstOrNew(
            ['email' => mb_strtolower((string) $email)],
            [
                'name' => (string) config('zawaya.admin.name'),
                'locale' => Locale::default(),
            ],
        );

        if (! $admin->exists) {
            $admin->setPassword((string) $password, null)->forceFill(['email_verified_at' => now()])->save();
        }

        $admin->assignRole(RoleName::Admin);
    }
}
