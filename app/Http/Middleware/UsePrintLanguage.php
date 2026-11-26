<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Models\SystemSetting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printed documents are in the language asked for (`?lang=ar` or `?lang=en`),
 * else the default print language of the system settings (Arabic unless an
 * administrator changed it), whatever language the person works in on screen.
 */
class UsePrintLanguage
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $requested = $request->query('lang');
        $locale = (is_string($requested) ? Locale::tryFrom($requested) : null) ?? SystemSetting::current()->default_print_language;

        App::setLocale($locale->value);

        View::share('locale', $locale->value);
        View::share('direction', $locale->direction());

        return $next($request);
    }
}
