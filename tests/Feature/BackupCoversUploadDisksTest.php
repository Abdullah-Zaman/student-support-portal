<?php

it('keeps every local upload disk inside storage/app so the backup archive covers it', function () {
    $normalize = fn (string $path): string => str_replace('\\', '/', $path);

    $localRoots = collect(config('filesystems.disks'))
        ->where('driver', 'local')
        ->pluck('root');

    expect($localRoots)->not->toBeEmpty();

    foreach ($localRoots as $root) {
        expect($normalize($root))->toStartWith($normalize(storage_path('app')).'/');
    }
});
