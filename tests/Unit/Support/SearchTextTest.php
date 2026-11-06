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
