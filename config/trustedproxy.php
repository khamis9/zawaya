<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Behind a reverse proxy or load balancer that ends HTTPS (nginx in front of
    | another server, Cloudflare, a tunnel), Laravel must trust its
    | X-Forwarded-* headers, or every request looks like plain http: asset URLs
    | come out as http:// on an https page and the browser blocks them. Set
    | TRUSTED_PROXIES to the proxy's addresses (comma separated), or to * when
    | only the proxy can reach PHP. Leave it empty when nginx and PHP-FPM serve
    | the app directly.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
