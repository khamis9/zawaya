<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * End an impersonation. The administrator gets their own account back, as long
 * as it is still theirs to get back; otherwise the whole session is signed out.
 * Either way the employee's activity records that it ended.
 */
class StopImpersonation
{
    /**
     * @return bool whether the administrator is signed in again
     */
    public static function handle(Request $request): bool
    {
        $state = Impersonation::state();

        if ($state === null) {
            return false;
        }

        $admin = Impersonation::trustedImpersonator();
        $employee = User::withTrashed()->find($state['user_id']);
        $causer = $admin ?? User::withTrashed()->find($state['impersonator_id']);

        // Forgotten first: this entry is the administrator's own act.
        Impersonation::forget($request->session());

        if ($admin !== null) {
            SwitchSignedInUser::handle($request, $admin);
        } else {
            // "Current device" keeps the employee's own remembered devices signed in.
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($employee !== null) {
            $entry = activity('users')->performedOn($employee)->event('impersonation_stopped');
            ($causer === null ? $entry->causedByAnonymous() : $entry->causedBy($causer))->log('impersonation_stopped');
        }

        return $admin !== null;
    }
}
