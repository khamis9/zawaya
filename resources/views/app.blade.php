<!DOCTYPE html>
<html lang="{{ $locale ?? str_replace('_', '-', app()->getLocale()) }}" dir="{{ $direction ?? 'ltr' }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style so the page background matches the theme before CSS loads --}}
        <style>
            html {
                background-color: #fffdf0;
            }

            html.dark {
                background-color: #0f0e0c;
            }
        </style>

        <meta name="theme-color" content="#fffdf0" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0f0e0c" media="(prefers-color-scheme: dark)">

        <link rel="icon" href="/brand/favicon.ico" sizes="any">
        <link rel="icon" href="/brand/favicon-512.png" type="image/png" sizes="512x512">
        <link rel="apple-touch-icon" href="/brand/apple-touch-icon.png">
        {{-- Installable app (Home Screen on phones and tablets), needed for push on iPhone and iPad. --}}
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Zawaya">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Zawaya') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
