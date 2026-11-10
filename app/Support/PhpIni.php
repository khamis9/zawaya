<?php

namespace App\Support;

/**
 * Reads PHP size settings such as "2M" or "512M" as bytes.
 */
class PhpIni
{
    public static function bytes(string $setting): int
    {
        return self::parse((string) ini_get($setting));
    }

    /**
     * A size written the way php.ini writes it ("512M", "2G", "-1").
     */
    public static function parse(string $size): int
    {
        $value = trim($size);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
