<?php

namespace App\Enums;

/**
 * What a payment row is. Money received (first payment, instalment) adds to
 * what a preform has been paid; a refund and the outgoing half of a transfer
 * take it away. `sign()` is the one place that says which, and
 * `signedAmountSql()` is built from it, so PHP and SQL always agree.
 */
enum PaymentKind: string
{
    case FirstPayment = 'first_payment';
    case Installment = 'installment';
    /** Money given back to the customer from a cancelled preform. */
    case Refund = 'refund';
    /** Money moved off a cancelled preform onto another of the customer's preforms. */
    case TransferOut = 'transfer_out';
    /** The receiving half of a transfer. */
    case TransferIn = 'transfer_in';

    /**
     * All values as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    /**
     * +1 when the row adds to what the preform was paid, -1 when it takes away.
     */
    public function sign(): int
    {
        return match ($this) {
            self::Refund, self::TransferOut => -1,
            default => 1,
        };
    }

    /**
     * Money the customer handed over (what "collected" counts).
     */
    public function isReceived(): bool
    {
        return $this === self::FirstPayment || $this === self::Installment;
    }

    /**
     * Money changed hands, so a receipt can be printed.
     */
    public function hasReceipt(): bool
    {
        return $this->isReceived() || $this === self::Refund;
    }

    public function isTransfer(): bool
    {
        return $this === self::TransferOut || $this === self::TransferIn;
    }

    /**
     * @return list<string>
     */
    public static function receivedValues(): array
    {
        return array_values(array_map(
            fn (self $case): string => $case->value,
            array_filter(self::cases(), fn (self $case): bool => $case->isReceived()),
        ));
    }

    /**
     * A payment's amount with its sign, as SQL over `payments` (for SUM). It
     * spells out sign(); PaymentKindTest keeps the two in step.
     */
    public const string SIGNED_AMOUNT_SQL = "CASE WHEN payments.kind IN ('refund', 'transfer_out') THEN -payments.amount ELSE payments.amount END";

    /**
     * Whether a payment is money received, as SQL over `payments`. It spells
     * out isReceived(); PaymentKindTest keeps the two in step.
     */
    public const string RECEIVED_SQL = "payments.kind IN ('first_payment', 'installment')";
}
