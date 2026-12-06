<?php

use Illuminate\Support\Facades\DB;

/*
| Append-only, structurally (P1-05, D2): every activity table carries both refusing triggers, and
| only the recorder and the read service touch the activity models.
*/

test('every activity table has the append-only triggers', function () {
    /** @var list<string> $tables */
    $tables = array_map(fn ($r) => ((array) $r)['table_name'], DB::select("select table_name from information_schema.tables where table_schema = 'public' and table_name like '%\\_activity' order by 1"));
    expect($tables)->toBe(['account_activity', 'company_activity', 'platform_activity']);

    foreach ($tables as $table) {
        $triggers = array_map(fn ($r) => ((array) $r)['tgname'], DB::select('select tgname from pg_trigger where tgrelid = ?::regclass and not tgisinternal order by 1', [$table]));
        expect($triggers)->toBe(["{$table}_no_truncate", "{$table}_no_update_delete"], $table);
    }
});

test('only the recorder and the read service use the activity models', function () {
    $root = dirname(__DIR__, 3).'/app';
    $allowed = [
        'Domain/Platform/Models/ActivityRecord.php',
        'Domain/Platform/Models/CompanyActivity.php',
        'Domain/Platform/Models/AccountActivity.php',
        'Domain/Platform/Models/PlatformActivity.php',
        'Domain/Platform/Services/Activity.php',
        'Domain/Platform/Services/ActivityLog.php',
        // P4 run 2: names company_activity in setter S10's list of tables it lets a write reach
        // (a guard; it neither reads nor writes the table). The recorder still writes the row.
        'Support/Tenancy/CurrentCompany.php',
    ];
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }
        $path = str_replace($root.'/', '', $file->getPathname());
        $source = (string) file_get_contents($file->getPathname());
        if (! in_array($path, $allowed, true) && preg_match('/Platform\\\\Models\\\\(Company|Account|Platform)Activity|\\b(company|account|platform)_activity\\b/', $source)) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});
