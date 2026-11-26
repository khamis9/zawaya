<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's "confirm your password" endpoint has no limit of its own, so a
 * session left open on a shared tablet could be used to guess the password
 * (and then reach two-factor settings). Six tries a minute per user and
 * address; nobody honest needs more.
 */
class ThrottlePasswordConfirmation
{
    public const int MAX_ATTEMPTS = 6;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('post') || ! $request->routeIs('password.confirm.store')) {
            return $next($request);
        }

        $key = 'confirm-password:'.$request->user()?->getAuthIdentifier().'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}
