<?php

use Illuminate\Support\Facades\DB;

/*
| STANDARDS §5.5 / P1-01 P7 = A: every column of a user-linked table is registered in
| docs/security/pii-map.md, either as personal data or under "Reviewed, not personal".
*/

/**
 * @return array<string, true> "table.column" => true
 */
function registeredColumns(): array
{
    $markdown = (string) file_get_contents(dirname(__DIR__, 4).'/docs/security/pii-map.md');
    $registered = [];

    foreach (explode("\n", $markdown) as $line) {
        if (! preg_match('/^\|\s*([a-z0-9_]+)\.([a-z0-9_*]+)((?:\s*,\s*[a-z0-9_]+)*)\s*\|/', $line, $m)) {
            continue;
        }
        $table = $m[1];
        $columns = array_merge([$m[2]], array_filter(array_map('trim', explode(',', $m[3]))));
        foreach ($columns as $column) {
            $registered["$table.$column"] = true;
        }
    }

    return $registered;
}

/**
 * @return list<string>
 */
function userLinkedTables(): array
{
    $tables = DB::select("
        select distinct c.table_name
        from information_schema.columns c
        where c.table_schema = 'public'
          and (
            c.table_name = 'users'
            or c.column_name = 'email'
            or c.column_name like '%able_id'
            or c.table_name in (
              select tc.table_name
              from information_schema.table_constraints tc
              join information_schema.constraint_column_usage ccu on ccu.constraint_name = tc.constraint_name
              where tc.constraint_type = 'FOREIGN KEY' and ccu.table_name = 'users'
            )
          )
        order by 1
    ");

    $names = [];
    foreach ($tables as $row) {
        $name = ((array) $row)['table_name'] ?? null;
        if (is_string($name)) {
            $names[] = $name;
        }
    }

    return $names;
}

test('every user-linked column is registered in the personal-data map', function () {
    $registered = registeredColumns();
    $tables = userLinkedTables();
    expect($tables)->toContain('users');

    $unregistered = [];
    foreach ($tables as $table) {
        $columns = DB::select('select column_name from information_schema.columns where table_schema = ? and table_name = ? order by ordinal_position', ['public', $table]);
        foreach ($columns as $column) {
            $name = ((array) $column)['column_name'] ?? null;
            assert(is_string($name));
            $key = $table.'.'.$name;
            if (! isset($registered[$key]) && ! isset($registered["$table.*"])) {
                $unregistered[] = $key;
            }
        }
    }

    expect($unregistered)->toBe([], 'Add these columns to docs/security/pii-map.md');
});
