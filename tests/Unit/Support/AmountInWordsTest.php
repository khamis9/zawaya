<?php

use App\Support\AmountInWords;

test('writes a dollar amount in Arabic', function (string $amount, string $words) {
    expect(AmountInWords::dollars($amount, 'ar'))->toBe($words);
})->with([
    'one' => ['1.00', 'دولار أميركي واحد فقط'],
    'two' => ['2.00', 'دولاران أميركيان فقط'],
    'three to ten' => ['7.00', 'سبعة دولارات أميركية فقط'],
    'eleven to ninety-nine' => ['25.00', 'خمسة وعشرون دولاراً أميركياً فقط'],
    'round hundreds' => ['600.00', 'ستمئة دولار أميركي فقط'],
    'two hundred' => ['200.00', 'مئتا دولار أميركي فقط'],
    'with cents' => ['1250.50', 'ألف ومئتان وخمسون دولاراً أميركياً وخمسون سنتاً فقط'],
    'two thousand' => ['2000.00', 'ألفا دولار أميركي فقط'],
    'round thousands' => ['11000.00', 'أحد عشر ألف دولار أميركي فقط'],
    'thousands' => ['13400.00', 'ثلاثة عشر ألفاً وأربعمئة دولار أميركي فقط'],
    'cents only' => ['0.75', 'خمسة وسبعون سنتاً فقط'],
]);

test('writes a dollar amount in English', function (string $amount, string $words) {
    expect(AmountInWords::dollars($amount, 'en'))->toBe($words);
})->with([
    'one' => ['1.00', 'One US dollar only'],
    'hundreds' => ['600.00', 'Six hundred US dollars only'],
    'with cents' => ['1250.50', 'One thousand two hundred fifty US dollars and fifty cents only'],
    'hyphenated' => ['13421.00', 'Thirteen thousand four hundred twenty-one US dollars only'],
]);
