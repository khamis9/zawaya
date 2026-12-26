<?php

namespace App\Support;

/**
 * A dollar amount written out for receipts and vouchers, in the print
 * language: "ستمئة دولار أميركي فقط", "Six hundred US dollars only".
 */
class AmountInWords
{
    /** Counting a masculine noun (dollar, cent, thousand...). */
    private const array AR_UNITS = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];

    private const array AR_TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];

    private const array AR_HUNDREDS = ['', 'مئة', 'مئتان', 'ثلاثمئة', 'أربعمئة', 'خمسمئة', 'ستمئة', 'سبعمئة', 'ثمانمئة', 'تسعمئة'];

    /** One, two, three to ten, eleven to ninety-nine, and after a round hundred. */
    private const array AR_DOLLAR = ['دولار أميركي واحد', 'دولاران أميركيان', 'دولارات أميركية', 'دولاراً أميركياً', 'دولار أميركي'];

    private const array AR_CENT = ['سنت واحد', 'سنتان', 'سنتات', 'سنتاً', 'سنت'];

    private const array AR_SCALES = [
        1_000_000_000 => ['مليار', 'ملياران', 'مليارات', 'ملياراً', 'مليار'],
        1_000_000 => ['مليون', 'مليونان', 'ملايين', 'مليوناً', 'مليون'],
        1_000 => ['ألف', 'ألفان', 'آلاف', 'ألفاً', 'ألف'],
    ];

    private const array EN_UNITS = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const array EN_TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    private const array EN_SCALES = [1_000_000_000 => 'billion', 1_000_000 => 'million', 1_000 => 'thousand'];

    public static function dollars(?string $amount, ?string $locale = null): string
    {
        $cents = abs(Money::toCents($amount));
        $whole = intdiv($cents, 100);
        $rest = $cents % 100;

        return ($locale ?? app()->getLocale()) === 'ar' ? self::arabic($whole, $rest) : self::english($whole, $rest);
    }

    private static function arabic(int $dollars, int $cents): string
    {
        $parts = [];

        if ($dollars > 0) {
            $parts[] = self::arabicCounted($dollars, self::AR_DOLLAR);
        }

        if ($cents > 0) {
            $parts[] = self::arabicCounted($cents, self::AR_CENT);
        }

        return ($parts === [] ? 'صفر دولار أميركي' : implode(' و', $parts)).' فقط';
    }

    /**
     * A number with its noun in the right form.
     *
     * @param  array{string, string, string, string, string}  $noun
     */
    private static function arabicCounted(int $number, array $noun): string
    {
        if ($number === 1) {
            return $noun[0];
        }

        if ($number === 2) {
            return $noun[1];
        }

        $lastTwo = $number % 100;
        $form = match (true) {
            $lastTwo >= 3 && $lastTwo <= 10 => $noun[2],
            $lastTwo >= 11 => $noun[3],
            default => $noun[4],
        };

        // Right before the noun, "two hundred" and "two thousand" lose their last
        // letter, and "eleven thousand" its ending.
        $words = (string) preg_replace(
            ['/(مئت|ألف|مليون|مليار)ان$/u', '/(ألف|مليون|مليار)اً$/u'],
            ['$1ا', '$1'],
            self::arabicNumber($number),
        );

        return $words.' '.$form;
    }

    private static function arabicNumber(int $number): string
    {
        $parts = [];

        foreach (self::AR_SCALES as $scale => $noun) {
            if ($number >= $scale) {
                $parts[] = self::arabicCounted(intdiv($number, $scale), $noun);
                $number %= $scale;
            }
        }

        if ($number >= 100) {
            $parts[] = self::AR_HUNDREDS[intdiv($number, 100)];
            $number %= 100;
        }

        if ($number >= 20) {
            if ($number % 10 > 0) {
                $parts[] = self::AR_UNITS[$number % 10];
            }

            $parts[] = self::AR_TENS[intdiv($number, 10)];
        } elseif ($number > 0) {
            $parts[] = self::AR_UNITS[$number];
        }

        return implode(' و', $parts);
    }

    private static function english(int $dollars, int $cents): string
    {
        $parts = [];

        if ($dollars > 0 || $cents === 0) {
            $parts[] = ($dollars === 0 ? 'zero' : self::englishNumber($dollars)).($dollars === 1 ? ' US dollar' : ' US dollars');
        }

        if ($cents > 0) {
            $parts[] = self::englishNumber($cents).($cents === 1 ? ' cent' : ' cents');
        }

        return ucfirst(implode(' and ', $parts)).' only';
    }

    private static function englishNumber(int $number): string
    {
        $parts = [];

        foreach (self::EN_SCALES as $scale => $name) {
            if ($number >= $scale) {
                $parts[] = self::englishNumber(intdiv($number, $scale)).' '.$name;
                $number %= $scale;
            }
        }

        if ($number >= 100) {
            $parts[] = self::EN_UNITS[intdiv($number, 100)].' hundred';
            $number %= 100;
        }

        if ($number >= 20) {
            $parts[] = self::EN_TENS[intdiv($number, 10)].($number % 10 > 0 ? '-'.self::EN_UNITS[$number % 10] : '');
        } elseif ($number > 0) {
            $parts[] = self::EN_UNITS[$number];
        }

        return implode(' ', $parts);
    }
}
