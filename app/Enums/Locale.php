<?php

namespace App\Enums;

enum Locale: string
{
    case En = 'en';
    case Ar = 'ar';

    /**
     * The text direction used when rendering this locale.
     */
    public function direction(): string
    {
        return match ($this) {
            self::En => 'ltr',
            self::Ar => 'rtl',
        };
    }

    /**
     * The locale's name written in its own language.
     */
    public function nativeName(): string
    {
        return match ($this) {
            self::En => 'English',
            self::Ar => 'العربية',
        };
    }

    /**
     * Resolve the application's default locale.
     */
    public static function default(): self
    {
        return self::tryFrom((string) config('app.locale')) ?? self::En;
    }
}
