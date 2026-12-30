<?php

/**
 * Production's PHP has the Swoole extension, whose global defer() kills the PHP worker (a 502 with
 * nothing in the log). Laravel only defines its global defer() when no other exists, so the app must
 * always import Illuminate\Support\defer.
 */
it('only uses Laravel\'s defer, never a global one', function () {
    $root = dirname(__DIR__, 2);
    $bare = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/app")) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $source = file_get_contents($file->getPathname());
        if (preg_match('/(?<![\\\\\w>:$])defer\(/', $source) && ! str_contains($source, 'use function Illuminate\Support\defer;')) {
            $bare[] = str_replace("{$root}/", '', $file->getPathname());
        }
    }

    expect($bare)->toBe([]);
});
