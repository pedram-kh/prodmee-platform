<?php

use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\BelongsToCompany;
use App\Support\Tenancy\CompanyBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Tenancy rules the type system cannot enforce (P1-02, D3; STANDARDS §3.1, §3.2, §4.6).
| The allowed files come from the Files columns of docs/security/tenancy.md.
*/

/** @return list<string> table names with a company_id column */
function companyTables(): array
{
    $tables = [];
    foreach (DB::select("select table_name from information_schema.columns where table_schema = 'public' and column_name = 'company_id' order by 1") as $row) {
        $name = ((array) $row)['table_name'] ?? null;
        if (is_string($name)) {
            $tables[] = $name;
        }
    }

    return $tables;
}

/**
 * Files listed under one heading of tenancy.md (backticked api/app/... paths), relative to api/.
 *
 * @return list<string>
 */
function tenancyListedFiles(string $heading): array
{
    $markdown = (string) file_get_contents(dirname(__DIR__, 4).'/docs/security/tenancy.md');
    $section = explode('## '.$heading, $markdown, 2)[1] ?? '';
    $section = explode("\n## ", $section, 2)[0];
    preg_match_all('#`api/(app/[^`]+\.php)`#', $section, $m);

    return array_values(array_unique($m[1]));
}

/** @return array<string, string> path relative to api/ => source */
function appSources(): array
{
    $root = dirname(__DIR__, 3);
    $sources = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $sources[str_replace($root.'/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
        }
    }
    ksort($sources);

    return $sources;
}

test('tenancy.md lists files for its setters and its P1-02 allowlist rows, and they exist', function () {
    $setters = tenancyListedFiles('Who sets the current company');
    $allowlist = tenancyListedFiles('Cross-tenant allowlist');
    $writePaths = tenancyListedFiles('Write paths');
    expect($writePaths)->toBe(['app/Support/Tenancy/CompanyBuilder.php']);

    expect($setters)->toContain('app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php')
        ->and($allowlist)->toContain('app/Domain/Tenancy/Http/Middleware/SetCurrentCompany.php');
    foreach ([...$setters, ...$allowlist, ...$writePaths] as $path) {
        expect(file_exists(dirname(__DIR__, 3).'/'.$path))->toBeTrue("$path is listed in tenancy.md but does not exist");
    }
});

test('every company_id column is not null and leads an index', function () {
    $tables = companyTables();
    expect($tables)->toContain('company_user', 'invitations', 'company_settings');

    $offences = [];
    foreach ($tables as $table) {
        $nullable = DB::selectOne("select is_nullable from information_schema.columns where table_schema = 'public' and table_name = ? and column_name = 'company_id'", [$table]);
        if (((array) $nullable)['is_nullable'] !== 'NO') {
            $offences[] = "$table.company_id is nullable";
        }
        $leading = DB::selectOne("
            select count(*) as n from pg_index i
            join pg_attribute a on a.attrelid = i.indrelid and a.attnum = i.indkey[0]
            where i.indrelid = ?::regclass and a.attname = 'company_id'", [$table]);
        $count = ((array) $leading)['n'] ?? 0;
        if (! is_numeric($count) || (int) $count === 0) {
            $offences[] = "$table has no index led by company_id";
        }
    }

    expect($offences)->toBe([]);
});

test('every model on a company table uses BelongsToCompany, and every model using it has company_id', function () {
    $root = dirname(__DIR__, 3);
    $models = [];
    foreach (glob($root.'/app/Domain/*/Models/*.php') ?: [] as $path) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($path, strlen($root.'/app/')));
        // Abstract bases (for example ActivityRecord, P1-05) have no table of their own.
        if (class_exists($class) && is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract()) {
            $models[] = $class;
        }
    }
    expect($models)->not->toBeEmpty();

    $offences = [];
    foreach ($models as $class) {
        $table = (new $class)->getTable();
        $hasColumn = Schema::hasColumn($table, 'company_id');
        $usesTrait = in_array(BelongsToCompany::class, class_uses_recursive($class), true);
        if ($hasColumn !== $usesTrait) {
            $offences[] = $class.($hasColumn ? ' has company_id but does not use BelongsToCompany' : ' uses BelongsToCompany without company_id');
        }
    }

    expect($offences)->toBe([]);
});

test('withoutGlobalScope(s) appears only in files listed in tenancy.md', function () {
    $allowed = tenancyListedFiles('Cross-tenant allowlist');
    $offences = [];
    foreach (appSources() as $path => $source) {
        if (preg_match('/withoutGlobalScopes?\s*\(/', $source) === 1 && ! in_array($path, $allowed, true)) {
            $offences[] = $path;
        }
    }

    expect($offences)->toBe([]);
});

test('no raw SQL names a company table outside files listed in tenancy.md', function () {
    $allowed = tenancyListedFiles('Cross-tenant allowlist');
    $tables = implode('|', array_map(fn (string $t) => preg_quote($t, '/'), companyTables()));
    $pattern = '/DB::(table|select|selectOne|insert|update|delete|statement|unprepared|raw)\s*\(\s*[\'"][^\'"]*\b('.$tables.')\b/i';

    $offences = [];
    foreach (appSources() as $path => $source) {
        if (preg_match($pattern, $source) === 1 && ! in_array($path, $allowed, true)) {
            $offences[] = $path;
        }
    }

    expect($offences)->toBe([]);
});

test('the current company is set only by the setters listed in tenancy.md', function () {
    $allowed = [...tenancyListedFiles('Who sets the current company'), 'app/Support/Tenancy/CurrentCompany.php'];
    $offences = [];
    foreach (appSources() as $path => $source) {
        if (preg_match('/->\s*(runAs|enterAsMember)\s*\(/', $source) === 1 && ! in_array($path, $allowed, true)) {
            $offences[] = $path;
        }
    }

    expect($offences)->toBe([]);
});

test('quiet writes and builder escapes appear only in files listed under Write paths in tenancy.md', function () {
    // Review F1 (c): these switch off model events or step around CompanyBuilder.
    $allowed = tenancyListedFiles('Write paths');
    $pattern = '/(saveQuietly|createQuietly|updateQuietly|deleteQuietly|forceCreateQuietly|restoreQuietly|withoutEvents|unsetEventDispatcher|setEventDispatcher|flushEventListeners|toBase|getQuery|newQueryWithoutScopes)\s*\(/';

    $offences = [];
    foreach (appSources() as $path => $source) {
        if (preg_match($pattern, $source, $m) === 1 && ! in_array($path, $allowed, true)) {
            $offences[] = $path.' uses '.$m[1];
        }
    }

    expect($offences)->toBe([]);
});

test('every company-owned model queries through CompanyBuilder', function () {
    foreach ([Membership::class, Invitation::class, CompanySettings::class] as $class) {
        expect((new $class)->newQueryWithoutScopes())->toBeInstanceOf(CompanyBuilder::class);
    }
});

test('the company scope never reads the log Context', function () {
    $sources = appSources();

    expect($sources['app/Support/Tenancy/CompanyScope.php'])->not->toContain('Context')
        ->and($sources['app/Support/Tenancy/CurrentCompany.php'])->not->toContain('Context');
});
