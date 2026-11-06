<?php

namespace App\Support;

/**
 * Phone numbers as Zawaya stores and shows them.
 *
 * Stored form: Lebanese numbers as 8 national digits ("03123456",
 * "71123456", "01234567"); foreign numbers as "+" and digits ("+33612345678").
 * Display form: "03 123 456", "71 123 456"; foreign numbers stay as typed digits.
 */
class Phone
{
    private const string LEBANON_CODE = '961';

    /**
     * Normalize user input to the stored form, or null when it can't be a phone number.
     */
    public static function normalize(?string $input): ?string
    {
        if ($input === null || trim($input) === '') {
            return null;
        }

        $input = trim(strtr($input, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]));

        $international = str_starts_with($input, '+') || str_starts_with($input, '00');
        $digits = (string) preg_replace('/\D+/', '', $input);

        if ($international) {
            $digits = str_starts_with($input, '00') ? substr($digits, 2) : $digits;

            if (! str_starts_with($digits, self::LEBANON_CODE)) {
                return $digits === '' ? null : '+'.$digits;
            }

            $digits = substr($digits, strlen(self::LEBANON_CODE));
        }

        return self::toNational($digits);
    }

    /**
     * Whether the input normalizes to a plausible Lebanese or international number.
     */
    public static function isValid(?string $input): bool
    {
        $phone = self::normalize($input);

        if ($phone === null) {
            return false;
        }

        if (str_starts_with($phone, '+')) {
            return (bool) preg_match('/^\+[1-9]\d{7,14}$/', $phone);
        }

        return (bool) preg_match('/^(0[1-9]|7\d|8[1-9])\d{6}$/', $phone);
    }

    /**
     * Display form: "03 123 456" / "71 123 456"; foreign numbers unchanged.
     */
    public static function format(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        if (strlen($phone) === 8 && ctype_digit($phone)) {
            return substr($phone, 0, 2).' '.substr($phone, 2, 3).' '.substr($phone, 5);
        }

        return $phone;
    }

    /**
     * International digits for wa.me links, e.g. "9613123456".
     */
    public static function whatsapp(?string $phone): ?string
    {
        $international = self::international($phone);

        return $international === null ? null : ltrim($international, '+');
    }

    /**
     * Value for tel: links, e.g. "+9613123456".
     */
    public static function tel(?string $phone): ?string
    {
        return self::international($phone);
    }

    /**
     * Everything the UI needs to show a stored phone number.
     *
     * @return array{value: string, display: string, tel: string, whatsapp: string}|null
     */
    public static function present(?string $phone): ?array
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        return [
            'value' => $phone,
            'display' => (string) self::format($phone),
            'tel' => 'tel:'.self::tel($phone),
            'whatsapp' => 'https://wa.me/'.self::whatsapp($phone),
        ];
    }

    /**
     * The number in "+<country><number>" form.
     */
    private static function international(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        if (str_starts_with($phone, '+')) {
            return $phone;
        }

        return '+'.self::LEBANON_CODE.ltrim($phone, '0');
    }

    /**
     * Lebanese national form: 8 digits, restoring the 0 of old 7-digit numbers (3 123 456).
     */
    private static function toNational(string $digits): ?string
    {
        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 7 && preg_match('/^[1-9]/', $digits)) {
            return '0'.$digits;
        }

        return $digits;
    }
}
