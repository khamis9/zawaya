<?php

namespace Database\Seeders;

use App\Enums\Locale;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Create the first administrator from ADMIN_EMAIL / ADMIN_PASSWORD.
     *
     * Once an administrator exists nothing is read or changed, so the
     * credentials can be removed from .env after the first deploy (every
     * deploy re-runs `db:seed` for new permissions) and a password changed in
     * the app survives. The password must pass the same rules as the app's
     * forms (strict in production).
     */
    public function run(): void
    {
        if (User::withTrashed()->role(RoleName::Admin->value)->exists()) {
            return;
        }

        $email = config('zawaya.admin.email');
        $password = config('zawaya.admin.password');

        if (blank($email) || blank($password)) {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in your .env before seeding the administrator.');
        }

        $check = Validator::make(['password' => (string) $password], ['password' => [Password::defaults()]]);

        if ($check->fails()) {
            throw new RuntimeException('ADMIN_PASSWORD is too weak: '.implode(' ', $check->errors()->all()));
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
