<?php

namespace App\Http\Responses;

use App\Http\Middleware\HandleLocale;
use Illuminate\Support\Facades\Log;
use Inertia\ExceptionResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Renders branded, translated Inertia error pages (403, 404, 419, 429, 500, 503)
 * for both full page loads and Inertia visits.
 */
class ErrorPage
{
    /**
     * The status codes that get a branded page.
     *
     * @var list<int>
     */
    public const array STATUSES = [403, 404, 419, 429, 500, 503];

    /**
     * Turn an exception response into the error page, or return null to keep
     * Laravel's own response (other statuses, JSON clients, debug-mode 500s).
     */
    public static function respond(ExceptionResponse $response): ?Response
    {
        $status = $response->statusCode();
        $request = $response->request;

        if (! in_array($status, self::STATUSES, true)) {
            return null;
        }

        // Keep the detailed exception page while developing.
        if ($status === 500 && config('app.debug')) {
            return null;
        }

        // API clients get JSON; Inertia visits and browsers get the page.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return null;
        }

        try {
            HandleLocale::apply($request);

            return $response
                ->render('errors/error', ['status' => $status])
                ->withSharedData()
                ->toResponse($request);
        } catch (Throwable $exception) {
            // Never let the error page itself hide the original error.
            Log::warning('The branded error page could not be rendered.', ['exception' => $exception]);

            return null;
        }
    }
}
