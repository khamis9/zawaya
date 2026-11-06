<?php

use App\Support\Phone;

test('normalizes the ways people type a phone number', function (string $input, ?string $stored) {
    expect(Phone::normalize($input))->toBe($stored);
})->with([
    'local with spaces' => ['03 123 456', '03123456'],
    'local with dashes' => ['71-123-456', '71123456'],
    'old 7-digit mobile' => ['3 123 456', '03123456'],
    'with +961' => ['+961 3 123 456', '03123456'],
    'with 00961' => ['00961 71 123 456', '71123456'],
    'landline' => ['01 234 567', '01234567'],
    'Arabic-Indic digits' => ['٠٣ ١٢٣ ٤٥٦', '03123456'],
    'foreign number' => ['+33 6 12 34 56 78', '+33612345678'],
    'foreign number with 00' => ['0033 6 12 34 56 78', '+33612345678'],
    'blank' => ['   ', null],
]);

test('accepts Lebanese and international numbers only', function (string $input, bool $valid) {
    expect(Phone::isValid($input))->toBe($valid);
})->with([
    'mobile 03' => ['03 123 456', true],
    'mobile 71' => ['71 123 456', true],
    'mobile 81' => ['81 123 456', true],
    'landline' => ['01 234 567', true],
    'too short' => ['123', false],
    'too long' => ['03 123 456 789', false],
    'starts with 00 prefix only' => ['00', false],
    'letters' => ['phone', false],
    'international' => ['+44 20 7946 0958', true],
    'international too short' => ['+44 12', false],
]);

test('formats stored numbers for display and links', function () {
    expect(Phone::format('03123456'))->toBe('03 123 456')
        ->and(Phone::format('+33612345678'))->toBe('+33612345678')
        ->and(Phone::tel('03123456'))->toBe('+9613123456')
        ->and(Phone::whatsapp('71123456'))->toBe('96171123456')
        ->and(Phone::whatsapp('+33612345678'))->toBe('33612345678')
        ->and(Phone::present(null))->toBeNull();
});
