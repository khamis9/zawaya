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
     * Lowercase, fold Arabic letter variants, strip diacritics and tatweel,
     * and collapse whitespace.
     */
    public static function normalize(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = mb_strtolower(trim($text));

        // Harakat (U+064B–U+065F), superscript alef (U+0670) and tatweel (U+0640).
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);
        $text = strtr($text, self::FOLD);

        return (string) preg_replace('/\s+/u', ' ', $text);
    }

    /**
     * Escape LIKE wildcards in user input so they match literally.
     */
    public static function escapeLike(string $text): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
    }
}
