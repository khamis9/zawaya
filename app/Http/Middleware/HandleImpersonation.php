<?php

namespace App\Http\Middleware;

use App\Actions\Users\StopImpersonation;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\Toast;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks an impersonated session on every request, before anything else acts on
 * who is signed in:
 *
 * - it ends when the administrator or the employee may no longer take part;
 * - signing out ends both (the administrator's session is the one signed out);
 * - it never reaches user and role administration, nor the employee's password,
 *   two-factor settings, push devices or notification read state.
 *
 * It runs before the `auth` middleware (see bootstrap/app.php).
 */
class HandleImpersonation
{
    /**
     * Route URIs an impersonated session never reaches. `user/*` is Fortify's:
     * password confirmation and every two-factor route, secrets included.
     *
     * @var list<string>
     */
    public const array BLOCKED_URIS = [
        'admin/users', 'admin/users/*',
        'admin/roles', 'admin/roles/*',
        'user/*',
        'settings/security', 'settings/password',
    ];

    /**
     * Writes that belong to the employee alone.
     *
     * @var list<string>
     */
    public const array BLOCKED_ROUTES = [
        'notification-settings.update',
        'notification-settings.subscribe',
        'notification-settings.test',
        'notifications.read',
        'notifications.read-all',
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $state = Impersonation::state();

        if ($state === null) {
            return $next($request);
        }

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        // The state belongs to a session signed in as that employee, nothing else.
        if ((int) $request->session()->get($guard->getName()) !== $state['user_id']) {
            Impersonation::forget($request->session());

            return $next($request);
        }

        if (Impersonation::trustedImpersonator() === null) {
            StopImpersonation::handle($request);
            Toast::error('impersonation.session_ended');

            return Inertia::location(route('login'));
        }

        $employee = User::withTrashed()->find($state['user_id']);

        if ($employee === null || ! Impersonation::canBeUsed($employee)) {
            StopImpersonation::handle($request);
            Toast::error('impersonation.account_unavailable');

            return Inertia::location(route('admin.users.index'));
        }

        // Give the administrator their session back, then let the sign-out run on it.
        if ($request->routeIs('logout')) {
            StopImpersonation::handle($request);

            return $next($request);
        }

        abort_if($this->isBlocked($request), 403);

        return $next($request);
    }

    private function isBlocked(Request $request): bool
    {
        return Str::is(self::BLOCKED_URIS, (string) $request->route()?->uri())
            || $request->routeIs(...self::BLOCKED_ROUTES);
    }
}
