<?php

namespace App\Support;

/**
 * Normalizes text for forgiving search: case-insensitive, and Arabic letter
 * variants that people type interchangeably are folded together.
 */
class SearchText
{
    /**
     * Arabic letter variants folded to one form.
     *
     * @var array<string, string>
     */
    private const array FOLD = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ة' => 'ه',
        'ى' => 'ي', 'ئ' => 'ي',
        'ؤ' => 'و',
    ];

    /**
     * Arabic-Indic (٠-٩) and Persian (۰-۹) digits as 0-9, so "١٦" finds preform 16.
     */
    public static function asciiDigits(?string $text): string
    {
        return strtr((string) $text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }

    /**
     * Lowercase, fold Arabic letter variants and digits, strip diacritics and
     * tatweel, and collapse whitespace.
     */
    public static function normalize(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = mb_strtolower(trim(self::asciiDigits($text)));

        // Harakat (U+064B to U+065F), superscript alef (U+0670) and tatweel (U+0640).
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);
        $text = strtr($text, self::FOLD);

        return (string) preg_replace('/\s+/u', ' ', $text);
    }

    /**
     * The words of a search term, normalized: each one has to be found, in any order.
     *
     * @return list<string>
     */
    public static function words(?string $text): array
    {
        return array_values(array_filter(explode(' ', self::normalize($text)), fn (string $word): bool => $word !== ''));
    }

    /**
     * Escape LIKE wildcards in user input so they match literally.
     */
    public static function escapeLike(string $text): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
    }
}
