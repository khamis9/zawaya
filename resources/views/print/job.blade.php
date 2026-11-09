<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=820">
        <meta name="robots" content="noindex">
        <title>{{ $title }}</title>
        <link rel="icon" href="/brand/favicon.ico" sizes="any">

        @fonts
        @vite('resources/css/print.css')
        @if ($orientation === 'landscape')
            <style>
                @page { size: A4 landscape; }
            </style>
        @endif
    </head>
    <body>
        <nav class="toolbar">
            <button type="button" id="print-now">{{ __('print.action') }}</button>
            <a href="{{ request()->fullUrlWithQuery(['lang' => $locale === 'ar' ? 'en' : null]) }}">
                {{ $locale === 'ar' ? __('print.language_en') : __('print.language_ar') }}
            </a>
            @if ($photosOption)
                <a href="{{ request()->fullUrlWithQuery(['photos' => $withPhotos ? '0' : null]) }}">
                    {{ $withPhotos ? __('print.without_photos') : __('print.with_photos') }}
                </a>
            @endif
            @if ($amountsOption)
                <a href="{{ request()->fullUrlWithQuery(['amounts' => $withAmounts ? '0' : null]) }}">
                    {{ $withAmounts ? __('print.hide_amounts') : __('print.show_amounts') }}
                </a>
            @endif
        </nav>

        <main>
            @foreach ($sheets as $sheet)
                <section @class(['sheet', 'sheet-landscape' => $orientation === 'landscape']) data-sheet>
                    @include($sheet->view, $sheet->data)
                </section>
            @endforeach
        </main>

        <script>
            (function () {
                var MILLIMETRE = 96 / 25.4;
                var FULL_PAGE = 272 * MILLIMETRE;

                // A short preform stretches down the page, like the paper form.
                function fillShortDocuments() {
                    document.querySelectorAll('[data-fills-page]').forEach(function (documentBody) {
                        var filler = documentBody.querySelector('[data-filler]');
                        var free = FULL_PAGE - documentBody.offsetHeight;

                        if (filler && free > 0) {
                            filler.style.height = free + 'px';
                        }
                    });
                }

                document.getElementById('print-now').addEventListener('click', function () {
                    window.print();
                });

                // Images are in by the load event; fonts may still be arriving.
                window.addEventListener('load', function () {
                    (document.fonts ? document.fonts.ready : Promise.resolve()).then(function () {
                        fillShortDocuments();
                        window.setTimeout(function () {
                            window.print();
                        }, 200);
                    });
                });
            })();
        </script>
    </body>
</html>
