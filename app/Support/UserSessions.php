<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Signs a user out everywhere: their stored sessions are removed and their
 * "remember me" token is rotated so old cookies stop working.
 *
 * EnsureUserIsActive also logs out deactivated users on their next request,
 * which covers session drivers that can't be cleared by user.
 */
class UserSessions
{
    public static function invalidate(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }

        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
