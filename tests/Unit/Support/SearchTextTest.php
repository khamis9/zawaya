<?php

use App\Support\SearchText;

test('folds text so spelling variants match', function (string $input, string $normalized) {
    expect(SearchText::normalize($input))->toBe($normalized);
})->with([
    'case and spaces' => ['  Rami   HADDAD ', 'rami haddad'],
    'alef with hamza' => ['أحمد', 'احمد'],
    'alef with hamza below' => ['إيمان', 'ايمان'],
    'alef madda' => ['آمال', 'امال'],
    'taa marbuta' => ['فاطمة', 'فاطمه'],
    'alef maqsura' => ['مصطفى', 'مصطفي'],
    'diacritics and tatweel' => ['مُحـــمَّد', 'محمد'],
]);

test('escapes LIKE wildcards', function () {
    expect(SearchText::escapeLike('50%_off\\'))->toBe('50\\%\\_off\\\\');
});

test('turns Arabic and Persian digits into Western ones', function (?string $input, string $expected) {
    expect(SearchText::asciiDigits($input))->toBe($expected);
})->with([
    'Arabic-Indic' => ['٠١٢٣٤٥٦٧٨٩', '0123456789'],
    'Persian' => ['۰۱۲۳۴۵۶۷۸۹', '0123456789'],
    'mixed with text' => ['#١٦ حداد', '#16 حداد'],
    'Western untouched' => ['03 123 456', '03 123 456'],
    'null' => [null, ''],
]);

test('normalizing also folds the digits', function () {
    expect(SearchText::normalize('غرفة ٣'))->toBe('غرفه 3');
});

test('splits a term into normalized words', function (?string $term, array $words) {
    expect(SearchText::words($term))->toBe($words);
})->with([
    'two words' => ['  Rami   HADDAD ', ['rami', 'haddad']],
    'Arabic variants' => ['أحمد الأيوبي', ['احمد', 'الايوبي']],
    'empty' => ['   ', []],
    'null' => [null, []],
]);
