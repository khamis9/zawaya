<?php

use App\Enums\PaymentKind;

/*
 * The SQL that sums payments spells out PaymentKind::sign() and isReceived(),
 * so every screen that computes in SQL agrees with every one that computes in PHP.
 */

test('the signed amount SQL subtracts exactly the kinds whose sign is negative', function () {
    $negative = array_values(array_map(
        fn (PaymentKind $kind): string => "'{$kind->value}'",
        array_filter(PaymentKind::cases(), fn (PaymentKind $kind): bool => $kind->sign() < 0),
    ));

    expect(PaymentKind::SIGNED_AMOUNT_SQL)
        ->toBe('CASE WHEN payments.kind IN ('.implode(', ', $negative).') THEN -payments.amount ELSE payments.amount END');
});

test('the received SQL lists exactly the kinds that are money received', function () {
    $received = array_map(fn (string $kind): string => "'{$kind}'", PaymentKind::receivedValues());

    expect(PaymentKind::RECEIVED_SQL)->toBe('payments.kind IN ('.implode(', ', $received).')');
});
