<?php

namespace App\Support;

use Inertia\Inertia;

/**
 * Flash a translated toast for the next Inertia response.
 */
class Toast
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function success(string $key, array $replace = []): void
    {
        self::flash('success', $key, $replace);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function error(string $key, array $replace = []): void
    {
        self::flash('error', $key, $replace);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function flash(string $type, string $key, array $replace): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => __($key, $replace)]);
    }
}
