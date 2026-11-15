<?php

use Illuminate\Support\Str;

/*
| The co-production tables (P2-02 half 2, D14, C6): the database refuses what the actions never write.
*/

test('a partner people row must point at a partnership of its own company (23503)', function () {
    $owner = makeCompany();
    $partner = makeCompany();
    $third = makeCompany();
    $row = makePartnership(makeProject($owner), $partner);
    $user = memberOf($partner);
    $insert = fn (string $companyId) => sqlState(
        'insert into partner_project_members (id, company_id, partnership_id, user_id, created_at, updated_at) values (?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $companyId, $row->id, $user->id],
    );

    expect($insert($third->id))->toBe('23503')
        ->and($insert($owner->id))->toBe('23503')
        ->and($insert($partner->id))->toBe('ok')
        ->and($insert($partner->id))->toBe('23505');
});

test('one open partnership per project and partner; never with itself; access and status are codes', function () {
    $owner = makeCompany();
    $partner = makeCompany();
    $project = makeProject($owner);
    $insert = fn (string $partnerId, string $access = 'read', string $status = 'invited') => sqlState(
        'insert into project_companies (id, company_id, project_id, partner_company_id, access, status, created_at, updated_at) values (?, ?, ?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $owner->id, $project->id, $partnerId, $access, $status],
    );

    expect($insert($partner->id))->toBe('ok')
        ->and($insert($partner->id, 'read', 'active'))->toBe('23505')
        ->and($insert($partner->id, 'read', 'declined'))->toBe('ok')
        ->and($insert($owner->id))->toBe('23514')
        ->and($insert(makeCompany()->id, 'admin'))->toBe('23514')
        ->and($insert(makeCompany()->id, 'read', 'pending'))->toBe('23514');
});

test('a partnership points at a project of its owner company (23503)', function () {
    $owner = makeCompany();
    $other = makeCompany();
    $projectOfOther = makeProject($other);

    expect(sqlState(
        'insert into project_companies (id, company_id, project_id, partner_company_id, access, status, created_at, updated_at) values (?, ?, ?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $owner->id, $projectOfOther->id, makeCompany()->id, 'read', 'invited'],
    ))->toBe('23503');
});
