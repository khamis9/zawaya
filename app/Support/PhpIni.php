<?php

namespace App\Support;

/**
 * Reads PHP size settings such as "2M" or "512M" as bytes.
 */
class PhpIni
{
    public static function bytes(string $setting): int
    {
        $value = trim((string) ini_get($setting));
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
