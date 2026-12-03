<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}">
    <head>
        <meta charset="utf-8">
        {{-- A fixed layout viewport the size of the sheet (A4 at 96dpi: 794px, landscape 1123px; A5: 559px),
             not the device's width, so a phone lays the page out like the paper and the print matches the preview. --}}
        @php($paper ??= 'a4')
        <meta name="viewport" content="width={{ $paper === 'a5' ? 559 : ($orientation === 'landscape' ? 1123 : 794) }}">
        <meta name="robots" content="noindex">
        <title>{{ $title }}</title>
        <link rel="icon" href="/brand/favicon.ico" sizes="any">

        @fonts
        @vite('resources/css/print.css')
        @if ($paper === 'a5')
            <style>
                @page { size: A5 portrait; }
            </style>
        @elseif ($orientation === 'landscape')
            <style>
                @page { size: A4 landscape; }
            </style>
        @endif
    </head>
    <body>
        <nav class="toolbar" style="--toolbar-zoom: {{ $paper === 'a5' ? 1.5 : ($orientation === 'landscape' ? 2.75 : 2) }}">
            <button type="button" id="print-now">{{ __('print.action') }}</button>
            <a href="{{ request()->fullUrlWithQuery(['lang' => $locale === 'ar' ? 'en' : 'ar']) }}">
                {{ $locale === 'ar' ? __('print.language_en') : __('print.language_ar') }}
            </a>
            @if ($photosOption)
                <a href="{{ request()->fullUrlWithQuery(['photos' => $withPhotos ? '0' : null]) }}">
                    {{ $withPhotos ? __('print.without_photos') : __('print.with_photos') }}
                </a>
            @endif
            @if ($pricesOption ?? false)
                <a href="{{ request()->fullUrlWithQuery(['prices' => $withPrices ? null : '1']) }}">
                    {{ $withPrices ? __('print.hide_prices') : __('print.show_prices') }}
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
                <section @class(['sheet', 'sheet-landscape' => $paper !== 'a5' && $orientation === 'landscape', 'sheet-a5' => $paper === 'a5']) data-sheet>
                    @include($sheet->view, $sheet->data)
                </section>
            @endforeach
        </main>

        <script>
            (function () {
                var MILLIMETRE = 96 / 25.4;
                // The height a page-filling document stretches to: 19mm short of the printable 277mm,
                // so browser-added margins never push it onto a second sheet (see print.css).
                var FULL_PAGE = 258 * MILLIMETRE;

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
                        // Read by the server-side PDF render (PdfRenderer): the layout is final.
                        document.documentElement.dataset.ready = '1';

                        // A browser driven by a program (the PDF render) has no dialog to open.
                        if (!navigator.webdriver) {
                            window.setTimeout(function () {
                                window.print();
                            }, 200);
                        }
                    });
                });
            })();
        </script>
    </body>
</html>
