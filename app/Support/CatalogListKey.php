<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Str;

/**
 * The permanent key of a new category or size. Records store it, so it never
 * changes after creation, whatever the names become.
 */
class CatalogListKey
{
    /**
     * A slug of the English name, or `<fallback>_N` when there is none (or it
     * has no letters or digits), unique among the keys `$taken` reports.
     *
     * @param  Closure(string): bool  $taken
     */
    public static function make(?string $english, string $fallback, int $maxLength, Closure $taken): string
    {
        $slug = Str::of((string) $english)->ascii()->slug('_')->toString();
        $slug = rtrim(substr($slug, 0, $maxLength - 4), '_');
        $base = $slug !== '' ? $slug : $fallback;

        if ($slug !== '' && ! $taken($slug)) {
            return $slug;
        }

        for ($number = $slug !== '' ? 2 : 1; ; $number++) {
            $key = $base.'_'.$number;

            if (! $taken($key)) {
                return $key;
            }
        }
    }
}
