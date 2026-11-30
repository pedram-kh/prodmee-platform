<?php

use App\Domain\Slate\Models\ProjectGroup;
use App\Domain\Tenancy\Models\GroupMember;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| CH-008: the database keeps groups inside their company (composite keys); every new table has an
| index that leads with company_id (tenancy contract 1, C3).
*/

test('a person of another company cannot join a group (the key to company_user)', function () {
    $company = makeCompany();
    $other = makeCompany();
    $group = makeGroup($company, 'Mexico');
    $sam = memberOf($other);

    expect(fn () => inCompany($company, fn () => GroupMember::query()->create(['group_id' => $group->id, 'user_id' => $sam->id])))
        ->toThrow(QueryException::class);
});

test('a group cannot be put on another company\'s project', function () {
    $company = makeCompany();
    $other = makeCompany();
    $ours = makeProject($company);
    $theirs = makeProject($other);
    $group = makeGroup($company, 'Mexico');

    // The valid row first: a refused insert aborts the test's transaction.
    expect(fn () => inCompany($company, fn () => ProjectGroup::query()->create(['project_id' => $ours->id, 'group_id' => $group->id])))
        ->not->toThrow(QueryException::class);
    expect(fn () => inCompany($company, fn () => ProjectGroup::query()->create(['project_id' => $theirs->id, 'group_id' => $group->id])))
        ->toThrow(QueryException::class);
});

test('C3: the indexes lead with company_id', function () {
    $lines = [];
    foreach (DB::select("select tablename, indexdef from pg_indexes where tablename in ('groups', 'group_members', 'project_groups')") as $row) {
        $r = (array) $row;
        $lines[] = (is_string($r['tablename'] ?? null) ? $r['tablename'] : '').': '.(is_string($r['indexdef'] ?? null) ? $r['indexdef'] : '');
    }
    $joined = implode("\n", $lines);

    expect($joined)->toContain('group_members_company_id_user_id_group_id_index ON public.group_members USING btree (company_id, user_id, group_id)')
        ->and($joined)->toContain('ON public.project_groups USING btree (company_id, project_id, group_id)')
        ->and($joined)->toContain('ON public.project_groups USING btree (company_id, group_id, project_id)')
        ->and($joined)->toContain('ON public.groups USING btree (company_id, lower((name)::text)) WHERE (deleted_at IS NULL)');
});

test('another company cannot put our group on its project', function () {
    $company = makeCompany();
    $other = makeCompany();
    $theirs = makeProject($other);
    $group = makeGroup($company, 'Mexico');

    expect(fn () => inCompany($other, fn () => ProjectGroup::query()->create(['project_id' => $theirs->id, 'group_id' => $group->id])))
        ->toThrow(QueryException::class);
});
