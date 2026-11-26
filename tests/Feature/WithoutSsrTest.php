<?php

use Illuminate\Support\Env;
use Illuminate\Support\Facades\Http;

test('server-side rendering is off unless asked for', function () {
    $repository = Env::getRepository();
    $before = $repository->get('INERTIA_SSR_ENABLED');
    $repository->clear('INERTIA_SSR_ENABLED');

    try {
        $config = require config_path('inertia.php');
    } finally {
        if ($before !== null) {
            $repository->set('INERTIA_SSR_ENABLED', $before);
        }
    }

    expect($config['ssr']['enabled'])->toBeFalse()
        ->and(file_get_contents(base_path('.env.example')))->toContain('INERTIA_SSR_ENABLED=false');
});

test('a page is served for the browser to render, without calling an SSR server', function () {
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
    Http::fake();

    $this->get(route('login'))
        ->assertOk()
        // The empty mount point and the page's data beside it.
        ->assertSee('<div id="app"></div>', escape: false)
        ->assertSee('data-page="app"', escape: false);

    Http::assertNothingSent();
});
