<?php

/*
| The undo arrow points the way the text reads, so it is mirrored in Arabic.
| `<UndoIcon>` does that; lucide's own `Undo2` (or `Undo`) must not be used
| anywhere else.
*/

test('the undo icon is mirrored right to left', function () {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/undo-icon.tsx');

    expect($source)->toContain('rtl:-scale-x-100');
});

test('every undo arrow is the mirrored component', function () {
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/js', FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if (! in_array($file->getExtension(), ['ts', 'tsx'], true) || $file->getFilename() === 'undo-icon.tsx') {
            continue;
        }

        // Imported from lucide under any of its names.
        if (preg_match('/import\s*\{[^}]*\b(Undo|Undo2|UndoDot|Undo2Icon|UndoIcon)\b[^}]*\}\s*from\s*\'lucide-react\'/', (string) file_get_contents($file->getPathname())) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});
