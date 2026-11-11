<?php

/*
| Architecture tests for rules the type system cannot enforce (STANDARDS §4.6).
*/

test('no debug calls in app', function () {
    expect('App')->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die', 'exit']);
});

test('app/Domain contains no PHP classes yet', function () {
    // P0-01: the folder exists with a README only. Phase 1 replaces this test
    // with domain-boundary rules (STANDARDS §5.1).
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(dirname(__DIR__).'/app/Domain', FilesystemIterator::SKIP_DOTS),
    );

    $php = [];
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $php[] = $file->getPathname();
        }
    }

    expect($php)->toBe([]);
});

test('migrations contain no row writes', function () {
    // STANDARDS §2.2: a migration changes structure only; it never writes a row.
    $forbidden = [
        '/DB::table\s*\(.*?\)\s*->\s*(insert|insertOrIgnore|insertGetId|upsert|update|updateOrInsert|delete|truncate)\s*\(/s',
        '/DB::(insert|update|delete)\s*\(/i',
        '/DB::(statement|unprepared)\s*\(\s*[\'"]\s*(insert|update|delete|truncate)\b/i',
        '/::\s*(create|insert|upsert|updateOrCreate|firstOrCreate|query)\s*\(/',
        '/->\s*(save|update|delete|forceDelete)\s*\(/',
    ];

    $offences = [];
    foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $path) {
        $source = (string) file_get_contents($path);
        // Schema::create(...) is structure, not a row write.
        $source = (string) preg_replace('/Schema::create\s*\(/', 'Schema::__structure(', $source);
        foreach ($forbidden as $pattern) {
            if (preg_match($pattern, $source) === 1) {
                $offences[] = basename($path).' matches '.$pattern;
            }
        }
    }

    expect($offences)->toBe([]);
});
