<?php

namespace App\Enums;

/**
 * What a manual cash box entry is. The direction is fixed by the type, except
 * for an adjustment, which the person says is in or out.
 */
enum CashBoxEntryType: string
{
    case OpeningBalance = 'opening_balance';
    case Deposit = 'deposit';
    case Expense = 'expense';
    case Advance = 'advance';
    case AdvanceReturn = 'advance_return';
    case Adjustment = 'adjustment';

    /**
     * @return 'in'|'out'|null
     */
    public function direction(): ?string
    {
        return match ($this) {
            self::OpeningBalance, self::Deposit, self::AdvanceReturn => 'in',
            self::Expense, self::Advance => 'out',
            self::Adjustment => null,
        };
    }

    public function needsEmployee(): bool
    {
        return $this === self::Advance || $this === self::AdvanceReturn;
    }

    /**
     * Money out that gets a payment voucher (سند صرف); a returned advance gets a receipt.
     */
    public function hasVoucher(): bool
    {
        return in_array($this, [self::Expense, self::Advance, self::AdvanceReturn], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
