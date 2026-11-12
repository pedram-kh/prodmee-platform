<?php

/*
| Architecture tests for rules the type system cannot enforce (STANDARDS §4.6).
*/

test('no debug calls in app', function () {
    expect('App')->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die', 'exit']);
});

/*
| Domain boundaries (STANDARDS §5.1): code in one domain may use another domain only through that
| domain's Services/ namespace, never its models, actions, jobs or HTTP layer. Replaces P0's
| "app/Domain is empty" test (P1-01, D10).
*/
test('a domain uses another domain only through its Services', function () {
    $domainRoot = dirname(__DIR__).'/app/Domain';
    $domains = array_values(array_filter(scandir($domainRoot) ?: [], fn ($d) => $d[0] !== '.' && is_dir("$domainRoot/$d")));

    $violations = [];
    foreach ($domains as $domain) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$domainRoot/$domain", FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            preg_match_all('/App\\\\Domain\\\\(\w+)\\\\(\w+)/', $source, $matches, PREG_SET_ORDER);
            foreach ($matches as [, $otherDomain, $layer]) {
                if ($otherDomain !== $domain && $layer !== 'Services') {
                    $violations[] = str_replace($domainRoot.'/', '', $file->getPathname())." uses App\\Domain\\$otherDomain\\$layer";
                }
            }
        }
    }

    expect($violations)->toBe([]);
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
