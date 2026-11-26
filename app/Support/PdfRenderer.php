<?php

namespace App\Support;

use Spatie\Browsershot\Browsershot;

/**
 * Renders one of our own print pages to PDF with headless Chromium, so the
 * file is the page as the browser lays it out: same @page size and margins,
 * same fonts, same photos. Nothing is laid out twice.
 *
 * The page is fetched as the signed-in person (their session cookie goes with
 * it), so it passes through the same routes, permissions and options as the
 * print page. Tests replace this class.
 */
class PdfRenderer
{
    /**
     * @param  array<string, string>  $cookies  the visitor's session cookie (name => raw value)
     *
     * @throws \Throwable when Chromium can't render the page in time
     */
    public function render(string $url, #[\SensitiveParameter] array $cookies): string
    {
        $settings = config('zawaya.pdf');

        $browsershot = Browsershot::url($url)
            ->setNodeModulePath(base_path('node_modules'))
            // The options carry the visitor's session cookie: keep them off the
            // command line, where a failure would copy them into the log.
            ->writeOptionsToFile()
            // Set for the page's own host only: Chromium never sends it to any
            // other address the page or a redirect leads to.
            ->useCookies($cookies)
            ->timeout($settings['timeout'])
            ->waitUntilNetworkIdle()
            // The print page marks itself ready once fonts are in and short
            // documents have stretched to fill the page (print/job.blade.php).
            ->waitForSelector('[data-sheet]')
            ->waitForFunction("document.documentElement.dataset.ready === '1'")
            ->emulateMedia('print')
            ->showBackground()
            ->setOption('preferCSSPageSize', true);

        if ($settings['node_binary']) {
            $browsershot->setNodeBinary($settings['node_binary']);
        }

        if ($settings['npm_binary']) {
            $browsershot->setNpmBinary($settings['npm_binary']);
        }

        if ($settings['chrome_path']) {
            $browsershot->setChromePath($settings['chrome_path']);
        }

        if ($settings['no_sandbox']) {
            $browsershot->noSandbox();
        }

        return $browsershot->pdf();
    }
}
