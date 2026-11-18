<?php

use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Str;

/*
| The P2-04 tables (plan Part A; DA-T3, DA-T11, DA-T12, C1, C2): the database refuses a pitch, link
| or showcase that points into another company, a second live link for a project, a second live buyer
| with the same platform name, and a status it does not know. Documents are off by default.
*/

function buyerRow(Company $company, string $platform, ?string $deletedAt = null): string
{
    $id = (string) Str::uuid7();
    expect(sqlState('insert into buyers (id, company_id, platform, deleted_at, created_at, updated_at) values (?, ?, ?, ?, now(), now())', [$id, $company->id, $platform, $deletedAt]))->toBe('ok');

    return $id;
}

function pitchRow(string $companyId, string $projectId, string $buyerId, string $status = 'preparing'): string
{
    return sqlState('insert into pitches (id, company_id, project_id, buyer_id, status, created_at, updated_at) values (?, ?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $companyId, $projectId, $buyerId, $status]);
}

function shareRow(string $companyId, string $projectId, ?string $revokedAt = null): string
{
    return sqlState('insert into project_share_links (id, company_id, project_id, token_hash, token_encrypted, revoked_at, created_at, updated_at) values (?, ?, ?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $companyId, $projectId, hash('sha256', Str::random()), 'x', $revokedAt]);
}

test('a pitch joins a project and a buyer of its own company (23503); its status is one of six (23514)', function () {
    $acme = makeCompany();
    $other = makeCompany();
    $project = makeProject($acme);
    $buyer = buyerRow($acme, 'Netflix');

    expect(pitchRow($acme->id, $project->id, $buyer))->toBe('ok')
        ->and(pitchRow($acme->id, makeProject($other)->id, $buyer))->toBe('23503')
        ->and(pitchRow($acme->id, $project->id, buyerRow($other, 'HBO')))->toBe('23503')
        ->and(pitchRow($acme->id, $project->id, $buyer, 'won'))->toBe('23514')
        ->and(pitchRow($acme->id, $project->id, $buyer))->toBe('ok');
});

test('one live buyer per platform name in a company, ignoring case; a deleted one frees the name; another company may reuse it', function () {
    $acme = makeCompany();
    buyerRow($acme, 'Netflix');

    expect(sqlState('insert into buyers (id, company_id, platform, created_at, updated_at) values (?, ?, ?, now(), now())', [(string) Str::uuid7(), $acme->id, 'NETFLIX']))->toBe('23505');
    buyerRow($acme, 'Movistar+', now()->toDateTimeString());
    buyerRow($acme, 'movistar+');
    buyerRow(makeCompany(), 'Netflix');
});

test('at most one live share link per project (23505); revoked ones are kept; a link points at its own company\'s project', function () {
    $acme = makeCompany();
    $project = makeProject($acme);

    expect(shareRow($acme->id, $project->id, now()->toDateTimeString()))->toBe('ok')
        ->and(shareRow($acme->id, $project->id))->toBe('ok')
        ->and(shareRow($acme->id, $project->id))->toBe('23505')
        ->and(shareRow($acme->id, makeProject(makeCompany())->id))->toBe('23503');
});

test('C1: share links and showcases are created with documents off', function () {
    $acme = makeCompany();
    [$link] = makeShareLink(makeProject($acme));
    [$showcase] = makeShowcase($acme, [makeProject($acme)]);

    expect($link->fresh()?->share_documents)->toBeFalse()
        ->and(inCompany($acme, fn () => $showcase->fresh()?->share_documents))->toBeFalse();
});

test('a showcase holds only its own company\'s projects (23503), each once (23505)', function () {
    $acme = makeCompany();
    [$showcase] = makeShowcase($acme, []);
    $row = fn (string $projectId) => sqlState('insert into showcase_projects (id, company_id, showcase_id, project_id, position, created_at, updated_at) values (?, ?, ?, ?, 1, now(), now())', [(string) Str::uuid7(), $acme->id, $showcase->id, $projectId]);
    $mine = makeProject($acme);

    expect($row($mine->id))->toBe('ok')
        ->and($row($mine->id))->toBe('23505')
        ->and($row(makeProject(makeCompany())->id))->toBe('23503');
});
