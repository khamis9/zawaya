<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('print.pdf_failed_title') }}</title>
        <link rel="icon" href="/brand/favicon.ico" sizes="any">
        <style>
            body { margin: 0; padding: 2rem 1rem; background: #fffdf0; color: #111; font: 16px/1.6 system-ui, sans-serif; text-align: center; }
            main { max-width: 28rem; margin: 10vh auto 0; }
            h1 { margin: 0 0 .5rem; font-size: 1.4rem; }
            p { margin: 0 0 1.5rem; color: #6b6258; }
            a { display: inline-block; padding: .7rem 1.2rem; border-radius: .75rem; background: #ca9768; color: #111; font-weight: 600; text-decoration: none; }
        </style>
    </head>
    <body>
        <main>
            <h1>{{ __('print.pdf_failed_title') }}</h1>
            <p>{{ __('print.pdf_failed_text') }}</p>
            <a href="{{ $printUrl }}">{{ __('print.open_print_page') }}</a>
        </main>
    </body>
</html>
