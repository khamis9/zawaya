<?php

namespace App\Support;

/**
 * Inside Arabic text the bidi algorithm puts `#` and `$` on the wrong side of
 * the digits that follow ("12#", "671.00$"). Each preform number or amount is
 * wrapped in a left-to-right isolate (U+2066 … U+2069) so it reads as
 * written. English text is returned unchanged. The browser applies the same
 * rule to its own translations (`isolateLtrRuns` in resources/js/lib/i18n.ts).
 */
class Bidi
{
    private const string ARABIC = '/[\x{0600}-\x{06FF}]/u';

    private const string LTR_RUN = '/(?<!\x{2066})(#\s?\d[\d,]*|\x{2212}?\$\s?\d[\d,]*(?:\.\d+)?)/u';

    public static function isolateLtrRuns(string $text): string
    {
        if (preg_match(self::ARABIC, $text) !== 1) {
            return $text;
        }

        return (string) preg_replace(self::LTR_RUN, "\u{2066}$1\u{2069}", $text);
    }
}
