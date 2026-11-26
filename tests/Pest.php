<?php

use App\Support\PdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // A PDF request raises PHP's time limit for itself (PrintController);
    // in the test process that would cut off every test after it.
    ->afterEach(fn () => set_time_limit(0))
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Stands in for headless Chromium. Returns what the renderer was asked for.
 *
 * @return object{url: ?string, cookies: ?array<string, string>}
 */
function fakePdfRenderer(): object
{
    $asked = (object) ['url' => null, 'cookies' => null];

    test()->mock(PdfRenderer::class, function ($mock) use ($asked) {
        $mock->shouldReceive('render')->andReturnUsing(function (string $url, array $cookies) use ($asked): string {
            $asked->url = $url;
            $asked->cookies = $cookies;

            return '%PDF-1.7 fake';
        });
    });

    return $asked;
}
