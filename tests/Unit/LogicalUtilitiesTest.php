<?php

/*
 * The interface must mirror correctly in Arabic, so layout uses logical
 * utilities (ms-/me-, ps-/pe-, start-/end-, text-start, rounded-s, border-s).
 * Physical ones (ml-, pr-, left-, text-right, rounded-l, border-r…) are banned.
 */

const PHYSICAL_UTILITY = '/(?<![\w-])-?(?:m[lr]|p[lr]|left|right|inset-[lr]|scroll-[mp][lr])-[\w\[\].\/%()-]+'
    .'|(?<![\w-])text-(?:left|right)\b'
    .'|(?<![\w-])border-[lr](?:-[\w\[\]\/.]+)?(?![\w-])'
    .'|(?<![\w-])rounded-(?:[lr]|tl|tr|bl|br)(?:-[\w\[\]\/.]+)?(?![\w-])/';

test('the frontend uses only logical direction utilities', function () {
    $root = dirname(__DIR__, 2).'/resources/js';
    $generated = ['actions', 'routes', 'wayfinder'];
    $violations = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

        if (! preg_match('/\.(tsx?|jsx?)$/', $relative) || in_array(strtok($relative, '/'), $generated, true)) {
            continue;
        }

        foreach (file($file->getPathname()) as $number => $line) {
            if (preg_match_all(PHYSICAL_UTILITY, $line, $matches)) {
                foreach ($matches[0] as $utility) {
                    $violations[] = "{$relative}:".($number + 1)." {$utility}";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});
