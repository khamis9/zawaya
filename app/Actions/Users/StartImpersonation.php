<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * An administrator logs in as an employee. Logged on the employee's activity
 * with the administrator as causer.
 */
class StartImpersonation
{
    /**
     * @throws ValidationException
     */
    public static function handle(Request $request, User $admin, User $employee): void
    {
        if (! Impersonation::allows($admin, $employee)) {
            throw ValidationException::withMessages(['user' => __('impersonation.errors.not_allowed')]);
        }

        activity('users')
            ->performedOn($employee)
            ->causedBy($admin)
            ->event('impersonation_started')
            ->log('impersonation_started');

        SwitchSignedInUser::handle($request, $employee);
        Impersonation::begin($request->session(), $admin, $employee);
    }
}
