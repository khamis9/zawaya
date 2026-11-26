<?php

use App\Support\Bidi;

$isolated = fn (string $run): string => "\u{2066}{$run}\u{2069}";

test('numbers and amounts inside Arabic text keep their order', function () use ($isolated) {
    expect(Bidi::isolateLtrRuns('أُلغيت البروفورما #12'))->toBe('أُلغيت البروفورما '.$isolated('#12'))
        ->and(Bidi::isolateLtrRuns('سُجّلت دفعة بقيمة $1,250.00 على البروفورما #7'))
        ->toBe('سُجّلت دفعة بقيمة '.$isolated('$1,250.00').' على البروفورما '.$isolated('#7'))
        ->and(Bidi::isolateLtrRuns("المتبقي: \u{2212}\$30.00"))->toBe('المتبقي: '.$isolated("\u{2212}\$30.00"));
});

test('English text and runs already isolated are left alone', function () use ($isolated) {
    expect(Bidi::isolateLtrRuns('Preform #12 cancelled, $1,250.00 held'))->toBe('Preform #12 cancelled, $1,250.00 held')
        ->and(Bidi::isolateLtrRuns('البروفورما '.$isolated('#12')))->toBe('البروفورما '.$isolated('#12'));
});
