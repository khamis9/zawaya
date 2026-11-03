<?php

/**
 * lang/en.json is the source of truth for UI keys; Arabic must cover all of them.
 *
 * @return array<string, string>
 */
function loadTranslations(string $locale): array
{
    $path = dirname(__DIR__, 2)."/lang/{$locale}.json";

    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

test('every english key has an arabic translation', function () {
    $missing = array_diff_key(loadTranslations('en'), loadTranslations('ar'));

    expect(array_keys($missing))->toBe([]);
});

test('no translation is left empty', function (string $locale) {
    $empty = array_filter(loadTranslations($locale), fn (string $line) => trim($line) === '');

    expect(array_keys($empty))->toBe([]);
})->with(['en', 'ar']);

test('arabic keeps every placeholder of the english line', function () {
    $arabic = loadTranslations('ar');
    $mismatches = [];

    foreach (loadTranslations('en') as $key => $line) {
        preg_match_all('/:[a-z_]+/', $line, $english);
        preg_match_all('/:[a-z_]+/', $arabic[$key] ?? '', $translated);

        $expected = array_unique($english[0]);
        $actual = array_unique($translated[0]);
        sort($expected);
        sort($actual);

        if ($expected !== $actual) {
            $mismatches[] = $key;
        }
    }

    expect($mismatches)->toBe([]);
});
