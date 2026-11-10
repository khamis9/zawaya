<?php

return [

    /*
    |--------------------------------------------------------------------------
    | First Administrator
    |--------------------------------------------------------------------------
    |
    | Credentials for the administrator account created by the AdminUserSeeder.
    | They are read from the environment so no secret is ever committed.
    |
    */

    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrator'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo Data
    |--------------------------------------------------------------------------
    |
    | Password for the demo users created by `php artisan db:seed --class=DemoSeeder`
    | (local environment only).
    |
    */

    'demo_password' => env('DEMO_PASSWORD', 'password'),

    /*
    |--------------------------------------------------------------------------
    | PDF Rendering
    |--------------------------------------------------------------------------
    |
    | Printed documents can also be rendered to PDF on the server (Browsershot:
    | headless Chromium driven by Puppeteer), because iOS Safari applies its own
    | margins and page breaks to the browser's print page but prints PDFs as they
    | are. The paths are only needed when Node or Chromium are not found by
    | themselves; `no_sandbox` is needed when the web server runs as root (Docker).
    | `base_url` replaces the request's own host when the server cannot reach
    | itself by the address visitors use.
    |
    */

    'pdf' => [
        'node_binary' => env('BROWSERSHOT_NODE_BINARY'),
        'npm_binary' => env('BROWSERSHOT_NPM_BINARY'),
        'chrome_path' => env('BROWSERSHOT_CHROME_PATH'),
        'no_sandbox' => (bool) env('BROWSERSHOT_NO_SANDBOX', false),
        'timeout' => (int) env('BROWSERSHOT_TIMEOUT', 60),
        'memory_limit' => env('BROWSERSHOT_MEMORY_LIMIT', '512M'),
        'base_url' => env('BROWSERSHOT_BASE_URL'),
    ],

];
