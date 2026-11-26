<?php

namespace App\Http\Middleware;

use App\Enums\RoleName;
use App\Models\User;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Changing a user's role asks for the password first (Laravel's
 * `password.confirm`, with its normal window). Other profile edits don't, so
 * this only steps in when the submitted role differs from the user's own. A
 * missing or unknown role is left to validation, which refuses it.
 */
class ConfirmPasswordForRoleChange
{
    public function __construct(private readonly RequirePassword $requirePassword) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->route('user');
        $input = $request->input('role');
        $role = is_string($input) ? RoleName::tryFrom($input) : null;

        if ($user instanceof User && $role !== null && $role !== $user->primaryRole()) {
            return $this->requirePassword->handle($request, $next);
        }

        return $next($request);
    }
}
