<?php

use App\Domain\Slate\Http\Controllers\TasksController;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Services\TaskAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| CH-010 K6: the menu's badge and Home's "due this week" are one indexed query each. With a handful
| of rows Postgres scans sequentially whatever the indexes, so the company is loaded with volume
| (20,000 tasks over 200 people and 500 projects; the member on five projects), analysed, and the two
| queries the routes run are explained as the member. Neither scans `tasks` sequentially; both use
| `tasks_company_id_assignee_id_status_due_on_index`. PRODMEE_PRINT_PLANS=1 prints them.
*/

test('K6: the badge and Home\'s block read tasks through the company-led assignee index', function () {
    $company = makeCompany(['name' => 'Big']);
    $mia = memberOf($company);
    $now = now();
    $people = [$mia->id];
    foreach (array_chunk(range(1, 199), 100) as $chunk) {
        $users = [];
        $memberships = [];
        foreach ($chunk as $i) {
            $id = (string) Str::uuid7();
            $people[] = $id;
            $users[] = ['id' => $id, 'name' => "P{$i}", 'email' => "p{$i}-".strtolower(Str::random(6)).'@example.test', 'locale' => 'en', 'created_at' => $now, 'updated_at' => $now];
            $memberships[] = ['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'user_id' => $id, 'role' => 'member', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('users')->insert($users);
        DB::table('company_user')->insert($memberships);
    }
    $projects = [];
    $rows = [];
    foreach (range(1, 500) as $i) {
        $id = (string) Str::uuid7();
        $projects[] = $id;
        $rows[] = ['id' => $id, 'company_id' => $company->id, 'title' => "P{$i}", 'format' => 'film', 'stage' => 'idea', 'stage_changed_at' => $now, 'origin' => 'internal', 'production_type' => 'proprietary', 'created_at' => $now, 'updated_at' => $now];
    }
    DB::table('projects')->insert($rows);
    foreach ([0, 1, 2, 3, 4] as $k) {
        DB::table('project_members')->insert(['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'project_id' => $projects[$k], 'user_id' => $mia->id, 'created_at' => $now, 'updated_at' => $now]);
    }
    $statuses = ['todo', 'in_progress', 'review', 'done'];
    foreach (array_chunk(range(0, 19999), 1000) as $chunk) {
        $tasks = [];
        foreach ($chunk as $i) {
            $tasks[] = ['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'title' => "T{$i}", 'assignee_id' => $people[$i % 200], 'project_id' => $i % 3 === 0 ? null : $projects[$i % 500],
                'due_on' => $now->copy()->addDays(($i % 40) - 20)->toDateString(), 'priority' => 'medium', 'status' => $statuses[$i % 4], 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('tasks')->insert($tasks);
    }
    foreach (['tasks', 'projects', 'project_members', 'company_user', 'users'] as $table) {
        DB::statement("analyze {$table}");
    }

    $plans = asMemberOf($company, $mia, function () use ($mia): array {
        $access = app(TaskAccess::class);
        $badge = $access->visible(Task::query())->where('tasks.assignee_id', $mia->id)->where('tasks.status', '!=', 'done')
            ->selectRaw('count(*) as open, count(*) filter (where tasks.due_on < ?) as overdue', [now()->toDateString()])->toRawSql();
        $home = $access->visible(Task::query())->where('tasks.assignee_id', $mia->id)->where('tasks.status', '!=', 'done')
            ->whereNotNull('tasks.due_on')->where('tasks.due_on', '<=', now()->addDays(7)->toDateString())
            ->orderByRaw('tasks.due_on asc nulls last')->limit(8)->toRawSql();
        $explain = function (string $sql): string {
            $lines = [];
            foreach (DB::select('explain (analyze, timing off, summary off) '.$sql) as $row) {
                $line = ((array) $row)['QUERY PLAN'] ?? '';
                $lines[] = is_string($line) ? $line : '';
            }

            return implode("\n", $lines);
        };

        return ['badge' => [$badge, $explain($badge)], 'home' => [$home, $explain($home)]];
    });

    foreach ($plans as $name => [$sql, $plan]) {
        if (getenv('PRODMEE_PRINT_PLANS') === '1') {
            fwrite(STDERR, "\n-- {$name}\n{$sql}\n\n{$plan}\n");
        }
        expect($plan)->not->toMatch('/Seq Scan on tasks\b/')
            ->and($plan)->toContain('tasks_company_id_assignee_id_status_due_on_index');
    }
    expect(class_exists(TasksController::class))->toBeTrue();
});
