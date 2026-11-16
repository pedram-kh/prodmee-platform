<?php

use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Str;

/*
| The P2-03 tables (D13; tenancy.md P2-03 paragraph): the database refuses a document link or a cover
| that points into another company, and the codes it never writes.
*/

function fileRow(Company $company, string $collection = 'project_document'): string
{
    $id = (string) Str::uuid7();
    expect(sqlState(
        'insert into company_files (id, company_id, collection, status, declared_type, declared_bytes, s3_key, meta, created_at, updated_at) values (?, ?, ?, ?, ?, ?, ?, ?, now(), now())',
        [$id, $company->id, $collection, 'ready', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 10, 'company-files/'.$company->id.'/'.$id, '{}'],
    ))->toBe('ok');

    return $id;
}

function linkRow(string $companyId, string $projectId, string $fileId, string $collection = 'scripts', ?string $asCompany = null): string
{
    return sqlState(
        'insert into project_documents (id, company_id, project_id, file_id, collection, position, added_as_company_id, created_at, updated_at) values (?, ?, ?, ?, ?, 1, ?, now(), now())',
        [(string) Str::uuid7(), $companyId, $projectId, $fileId, $collection, $asCompany],
    );
}

test('company files take the new collections and long Office types; any other collection is refused', function () {
    $acme = makeCompany();

    fileRow($acme, 'project_cover');
    fileRow($acme, 'project_document');
    expect(sqlState(
        'insert into company_files (id, company_id, collection, status, declared_type, declared_bytes, s3_key, meta, created_at, updated_at) values (?, ?, ?, ?, ?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $acme->id, 'project_script', 'pending', 'application/pdf', 1, 'company-files/x/'.Str::uuid7(), '{}'],
    ))->toBe('23514');
});

test('a document link points at a project and a file of its own company (23503), one link per file (23505)', function () {
    $acme = makeCompany();
    $other = makeCompany();
    $project = makeProject($acme);
    $file = fileRow($acme);

    expect(linkRow($acme->id, makeProject($other)->id, $file))->toBe('23503')
        ->and(linkRow($acme->id, $project->id, fileRow($other)))->toBe('23503')
        ->and(linkRow($acme->id, $project->id, $file))->toBe('ok')
        ->and(linkRow($acme->id, $project->id, $file, 'bible'))->toBe('23505');
});

test('the collection is a code, and the adding partner is never the owner itself (23514)', function () {
    $acme = makeCompany();
    $project = makeProject($acme);

    expect(linkRow($acme->id, $project->id, fileRow($acme), 'deck'))->toBe('23514')
        ->and(linkRow($acme->id, $project->id, fileRow($acme), 'general', $acme->id))->toBe('23514')
        ->and(linkRow($acme->id, $project->id, fileRow($acme), 'general', makeCompany()->id))->toBe('ok');
});

test('a cover is a file of the project\'s own company (23503)', function () {
    $acme = makeCompany();
    $project = makeProject($acme);
    $set = fn (string $fileId) => sqlState('update projects set cover_file_id = ? where id = ?', [$fileId, $project->id]);

    expect($set(fileRow(makeCompany(), 'project_cover')))->toBe('23503')
        ->and($set(fileRow($acme, 'project_cover')))->toBe('ok');
});
