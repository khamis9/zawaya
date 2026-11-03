<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleLocale
{
    /**
     * The session key holding a guest's chosen locale.
     */
    public const string SESSION_KEY = 'locale';

    /**
     * Apply the user's (or guest's) locale and share it with the root view.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        static::apply($request);

        return $next($request);
    }

    /**
     * Resolve the locale for the request, make it the app locale and share it
     * with the root view. Also used when rendering error pages, which may be
     * produced before this middleware runs.
     */
    public static function apply(Request $request): Locale
    {
        $locale = self::resolve($request);

        App::setLocale($locale->value);

        View::share('locale', $locale->value);
        View::share('direction', $locale->direction());

        return $locale;
    }

    /**
     * The user's saved preference, then the session, then the app default.
     */
    private static function resolve(Request $request): Locale
    {
        $user = $request->user();

        if ($user instanceof User) {
            return $user->locale;
        }

        if (! $request->hasSession()) {
            return Locale::default();
        }

        return Locale::tryFrom((string) $request->session()->get(self::SESSION_KEY)) ?? Locale::default();
    }
}
