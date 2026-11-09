<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printed documents are in Arabic unless `?lang=en` asks otherwise, whatever
 * language the person works in on screen.
 */
class UsePrintLanguage
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $requested = $request->query('lang');
        $locale = (is_string($requested) ? Locale::tryFrom($requested) : null) ?? Locale::Ar;

        App::setLocale($locale->value);

        View::share('locale', $locale->value);
        View::share('direction', $locale->direction());

        return $next($request);
    }
}
