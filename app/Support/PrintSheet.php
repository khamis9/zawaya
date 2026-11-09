<?php

namespace App\Support;

/**
 * One physical sheet (or flowing document) of a print job: a Blade view under
 * resources/views/print and its data. A job is a list of these, rendered in
 * order by print/job.blade.php, each starting on a new page.
 */
final readonly class PrintSheet
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public string $view, public array $data = []) {}
}
