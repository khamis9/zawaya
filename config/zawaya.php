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

];
