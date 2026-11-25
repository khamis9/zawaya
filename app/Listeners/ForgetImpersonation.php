<?php

namespace App\Listeners;

use App\Support\Impersonation;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/**
 * A real sign-in or sign-out ends any impersonation left in the session.
 * Without this, an employee signing in on a session an administrator had used
 * to impersonate them could "return" into the administrator's account.
 * (Impersonation itself switches users without these events.)
 */
class ForgetImpersonation
{
    public function handle(Login|Logout $event): void
    {
        $request = request();

        if ($request->hasSession()) {
            Impersonation::forget($request->session());
        }
    }
}
