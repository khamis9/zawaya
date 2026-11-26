<?php

namespace App\Support;

use Inertia\Inertia;

/**
 * Flash a translated toast for the next Inertia response. A toast can carry
 * one action (Undo…): a button that makes an Inertia visit to a URL with data.
 *
 * @phpstan-type ToastAction array{label: string, url: string, method: 'post'|'put'|'patch'|'delete', data?: array<string, mixed>}
 */
class Toast
{
    /**
     * @param  array<string, string|int>  $replace
     * @param  ToastAction|null  $action
     */
    public static function success(string $key, array $replace = [], ?array $action = null): void
    {
        self::flash('success', $key, $replace, $action);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function error(string $key, array $replace = []): void
    {
        self::flash('error', $key, $replace, null);
    }

    /**
     * @param  array<string, string|int>  $replace
     * @param  ToastAction|null  $action
     */
    private static function flash(string $type, string $key, array $replace, ?array $action): void
    {
        Inertia::flash('toast', array_filter([
            'type' => $type,
            'message' => Bidi::isolateLtrRuns((string) __($key, $replace)),
            'action' => $action,
        ], fn (mixed $value): bool => $value !== null));
    }
}
