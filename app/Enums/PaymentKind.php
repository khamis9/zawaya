<?php

namespace App\Enums;

/**
 * What a payment is for. Instalments arrive with customer accounts (Phase 2).
 */
enum PaymentKind: string
{
    case FirstPayment = 'first_payment';
    case Installment = 'installment';

    /**
     * All values as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
