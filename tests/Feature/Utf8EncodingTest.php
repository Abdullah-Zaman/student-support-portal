<?php

test('view and app source files are valid UTF-8', function (string $directory) {
    $invalid = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && ! mb_check_encoding(file_get_contents($file->getPathname()), 'UTF-8')) {
            $invalid[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    expect($invalid)->toBe([]);
})->with(['resources/views', 'app']);
