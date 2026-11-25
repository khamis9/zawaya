<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\StartImpersonation;
use App\Actions\Users\StopImpersonation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StartImpersonationRequest;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\Toast;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Log in as" an employee, and "Return to my account". Both answer with a full
 * page load, so nothing the browser cached for one account is shown to the other.
 */
class ImpersonationController extends Controller
{
    public function store(StartImpersonationRequest $request, User $user): Response
    {
        /** @var User $admin */
        $admin = $request->user();

        StartImpersonation::handle($request, $admin, $user);

        return Inertia::location(route('dashboard'));
    }

    public function destroy(Request $request): Response
    {
        $state = Impersonation::state();

        // A second click or an old tab: there is nothing to return from.
        if ($state === null) {
            return Inertia::location(route('dashboard'));
        }

        if (! StopImpersonation::handle($request)) {
            return Inertia::location(route('login'));
        }

        Toast::success('impersonation.returned');

        return Inertia::location(route('admin.users.show', $state['user_id']));
    }
}
