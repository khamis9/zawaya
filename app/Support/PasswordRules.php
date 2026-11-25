<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * What Password::defaults() asks for, so the forms where an administrator sets
 * a password can show it and check it before sending. The server rule stays
 * the authority (the leaked-password check only happens there).
 */
class PasswordRules
{
    /**
     * @return array{min: int, mixed_case: bool, letters: bool, numbers: bool, symbols: bool, uncompromised: bool}
     */
    public static function describe(): array
    {
        $rules = Password::defaults()->appliedRules();

        return [
            'min' => (int) $rules['min'],
            'mixed_case' => (bool) $rules['mixedCase'],
            'letters' => (bool) $rules['letters'],
            'numbers' => (bool) $rules['numbers'],
            'symbols' => (bool) $rules['symbols'],
            'uncompromised' => (bool) $rules['uncompromised'],
        ];
    }
}
