<?php

namespace App\Support;

/**
 * USD arithmetic in integer cents, so stored amounts never pass through floats.
 * Amounts stay decimal strings ("1250.50") everywhere else.
 */
class Money
{
    public static function toCents(?string $amount): int
    {
        $text = trim((string) $amount);

        if ($text === '') {
            return 0;
        }

        $negative = str_starts_with($text, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '+-'), 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $negative ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $cents < 0 ? '-' : '', intdiv($absolute, 100), $absolute % 100);
    }

    /**
     * A percentage of an amount, rounded half up to the cent.
     */
    public static function percentOf(int $cents, string $percent): int
    {
        return intdiv($cents * self::toCents($percent) + 5000, 10000);
    }
}
