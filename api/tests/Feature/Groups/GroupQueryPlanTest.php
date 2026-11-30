<?php

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| CH-008, condition C3: the indexes that lead with company_id carry the board's query for a member in
| several groups: no sequential scan on groups, group_members or project_groups. With a handful of rows
| Postgres scans sequentially whatever the indexes (with 300 groups it hashes the whole small groups
| table, cheaper than probing it; recorded in the CH-008 review), so this test loads one company with
| volume first (3,000 projects, 3,000 groups, 1,000 people in groups, 90,000 group-project rows) and a second company,
| then explains the board's own query (ProjectQuery, as the member) after ANALYZE. The plan is
| printed (PRODMEE_PRINT_PLANS=1) for the review.
*/

test('C3: the board for a member in five groups uses the company-led indexes, no sequential scan on the group tables', function () {
    $company = makeCompany(['name' => 'Big']);
    makeCompany(['name' => 'Other']);
    $mia = memberOf($company);
    $now = now();

    // 1,000 people of the company (users and memberships), 3,000 projects, 300 groups.
    $people = [];
    foreach (array_chunk(range(1, 1000), 500) as $chunk) {
        $users = [];
        $memberships = [];
        foreach ($chunk as $i) {
            $id = (string) Str::uuid7();
            $people[] = $id;
            $users[] = ['id' => $id, 'name' => "Person {$i}", 'email' => "p{$i}-".strtolower(Str::random(6)).'@example.test', 'locale' => 'en', 'created_at' => $now, 'updated_at' => $now];
            $memberships[] = ['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'user_id' => $id, 'role' => 'member', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('users')->insert($users);
        DB::table('company_user')->insert($memberships);
    }
    $projects = [];
    foreach (array_chunk(range(1, 3000), 500) as $chunk) {
        $rows = [];
        foreach ($chunk as $i) {
            $id = (string) Str::uuid7();
            $projects[] = $id;
            $rows[] = ['id' => $id, 'company_id' => $company->id, 'title' => "Project {$i}", 'format' => 'film', 'stage' => 'idea', 'stage_changed_at' => $now, 'origin' => 'internal', 'production_type' => 'proprietary', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('projects')->insert($rows);
    }
    $groups = [];
    $rows = [];
    foreach (range(1, 3000) as $i) {
        $id = (string) Str::uuid7();
        $groups[] = $id;
        $rows[] = ['id' => $id, 'company_id' => $company->id, 'name' => "Group {$i}", 'created_at' => $now, 'updated_at' => $now];
    }
    DB::table('groups')->insert($rows);
    // Each person in three groups; each group on thirty projects.
    $members = [];
    foreach ($people as $n => $userId) {
        foreach ([0, 1, 2] as $k) {
            $members[] = ['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'group_id' => $groups[($n * 3 + $k) % 3000], 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now];
        }
    }
    foreach (array_chunk($members, 1000) as $chunk) {
        DB::table('group_members')->insert($chunk);
    }
    $links = [];
    foreach ($groups as $g => $groupId) {
        foreach (range(0, 29) as $k) {
            $links[] = ['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'project_id' => $projects[($g * 10 + $k * 97) % 3000], 'group_id' => $groupId, 'created_at' => $now, 'updated_at' => $now];
        }
    }
    foreach (array_chunk(array_values(array_unique($links, SORT_REGULAR)), 1000) as $chunk) {
        DB::table('project_groups')->insertOrIgnore($chunk);
    }
    // Mia in five groups.
    foreach ([0, 50, 100, 150, 200] as $g) {
        DB::table('group_members')->insert(['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'group_id' => $groups[$g], 'user_id' => $mia->id, 'created_at' => $now, 'updated_at' => $now]);
    }
    foreach (['users', 'company_user', 'projects', 'project_members', 'groups', 'group_members', 'project_groups'] as $table) {
        DB::statement("analyze {$table}");
    }

    $sql = asMemberOf($company, $mia, fn (): string => app(ProjectQuery::class)->query([])->reorder()->select('projects.id')->toRawSql());
    $lines = [];
    foreach (DB::select('explain (analyze, timing off, summary off) '.$sql) as $row) {
        $line = ((array) $row)['QUERY PLAN'] ?? '';
        $lines[] = is_string($line) ? $line : '';
    }
    $plan = implode("\n", $lines);
    $count = asMemberOf($company, $mia, fn (): int => app(ProjectQuery::class)->query([])->count());

    if (getenv('PRODMEE_PRINT_PLANS') === '1') {
        fwrite(STDERR, "\n-- the board's query for a member in five groups (".$count." projects)\n".$sql."\n\n".$plan."\n");
    }
    expect($count)->toBeGreaterThan(0)
        ->and($plan)->not->toMatch('/Seq Scan on (groups|group_members|project_groups)\b/')
        ->and($plan)->toMatch('/Index (Only )?Scan using (group_members|project_groups)_company_id/');
    expect(Project::query()->withoutGlobalScopes()->count())->toBe(3000);
});
