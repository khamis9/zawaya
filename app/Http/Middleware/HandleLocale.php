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
        $locale = $this->resolveLocale($request);

        App::setLocale($locale->value);

        View::share('locale', $locale->value);
        View::share('direction', $locale->direction());

        return $next($request);
    }

    /**
     * Resolve the locale: the user's saved preference, then the session, then the app default.
     */
    private function resolveLocale(Request $request): Locale
    {
        $user = $request->user();

        if ($user instanceof User) {
            return $user->locale;
        }

        return Locale::tryFrom((string) $request->session()->get(self::SESSION_KEY)) ?? Locale::default();
    }
}
