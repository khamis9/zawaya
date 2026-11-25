<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sign the current session in as another user, quietly: unlike Auth::login()
 * it fires no Login event (the account's "last login" stays its owner's) and
 * touches no "remember me" token. Only impersonation uses this.
 */
class SwitchSignedInUser
{
    public static function handle(Request $request, User $user): void
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $session = $request->session();

        // Nothing one identity confirmed or was heading to carries over.
        $session->forget(['auth.password_confirmed_at', 'url.intended']);

        $session->put($guard->getName(), $user->id);
        $session->put('password_hash_web', $guard->hashPasswordForCookie($user->password));
        $session->regenerate(true);

        $guard->setUser($user);
    }
}
