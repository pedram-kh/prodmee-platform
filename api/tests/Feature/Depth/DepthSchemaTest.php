<?php

use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Str;

/*
| The P2-05 tables (B-S1; tenancy.md P2-05 paragraph): the database refuses a row that points into
| another company, negative money, codes it never writes, a second linked department per list, a
| second pinned document per collection and a repeated distribution email (ignoring case).
*/

/** @param  array<string, mixed>  $values */
function depthInsert(string $table, array $values): string
{
    $values = $values + ['id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()];
    $columns = implode(', ', array_keys($values));
    $marks = implode(', ', array_fill(0, count($values), '?'));

    return sqlState("insert into {$table} ({$columns}) values ({$marks})", array_values($values));
}

function depthFile(Company $company): string
{
    $id = (string) Str::uuid7();
    expect(depthInsert('company_files', ['id' => $id, 'company_id' => $company->id, 'collection' => 'project_document', 'status' => 'ready', 'declared_type' => 'application/pdf', 'declared_bytes' => 10, 's3_key' => 'company-files/'.$company->id.'/'.$id, 'meta' => '{}']))->toBe('ok');

    return $id;
}

function planRow(string $companyId, string $projectId, string $currency = 'EUR'): string
{
    $id = (string) Str::uuid7();
    expect(depthInsert('budget_plans', ['id' => $id, 'company_id' => $companyId, 'project_id' => $projectId, 'currency' => $currency]))->toBe('ok');

    return $id;
}

test('a budget plan, department and line belong to a project of their own company (23503); one plan per project (23505)', function () {
    $acme = makeCompany();
    $other = makeCompany();
    $project = makeProject($acme);

    expect(depthInsert('budget_plans', ['company_id' => $acme->id, 'project_id' => makeProject($other)->id, 'currency' => 'EUR']))->toBe('23503');
    $plan = planRow($acme->id, $project->id);
    expect(depthInsert('budget_plans', ['company_id' => $acme->id, 'project_id' => $project->id, 'currency' => 'USD']))->toBe('23505')
        ->and(depthInsert('budget_plans', ['company_id' => $acme->id, 'project_id' => makeProject($acme)->id, 'currency' => 'eur']))->toBe('23514');

    $otherPlan = planRow($other->id, makeProject($other)->id);
    expect(depthInsert('budget_categories', ['company_id' => $acme->id, 'project_id' => $project->id, 'plan_id' => $otherPlan, 'name' => 'Cast', 'position' => 1]))->toBe('23503');
    $category = (string) Str::uuid7();
    expect(depthInsert('budget_categories', ['id' => $category, 'company_id' => $acme->id, 'project_id' => $project->id, 'plan_id' => $plan, 'name' => 'Cast', 'position' => 1, 'linked_list' => 'cast']))->toBe('ok')
        ->and(depthInsert('budget_categories', ['company_id' => $acme->id, 'project_id' => $project->id, 'plan_id' => $plan, 'name' => 'Cast 2', 'position' => 2, 'linked_list' => 'cast']))->toBe('23505')
        ->and(depthInsert('budget_categories', ['company_id' => $acme->id, 'project_id' => $project->id, 'plan_id' => $plan, 'name' => 'Odd', 'position' => 3, 'linked_list' => 'music']))->toBe('23514');

    $item = ['company_id' => $acme->id, 'project_id' => $project->id, 'category_id' => $category, 'label' => 'Lead', 'position' => 1];
    expect(depthInsert('budget_items', $item + ['budget_minor' => 150000, 'spent_minor' => 0]))->toBe('ok')
        ->and(depthInsert('budget_items', $item + ['budget_minor' => -1]))->toBe('23514')
        ->and(depthInsert('budget_items', $item + ['spent_minor' => -1]))->toBe('23514')
        ->and(depthInsert('budget_items', ['company_id' => $other->id] + $item))->toBe('23503');
});

test('a shortlist name and a pre-production item: own company, codes, never negative, never the owner as its partner (23503, 23514)', function () {
    $acme = makeCompany();
    $other = makeCompany();
    $project = makeProject($acme);
    $talent = ['company_id' => $acme->id, 'project_id' => $project->id, 'category' => 'cast', 'name' => 'Ana', 'position' => 1];

    expect(depthInsert('talent_candidates', $talent))->toBe('ok')
        ->and(depthInsert('talent_candidates', ['project_id' => makeProject($other)->id] + $talent))->toBe('23503')
        ->and(depthInsert('talent_candidates', ['category' => 'writer'] + $talent))->toBe('23514')
        ->and(depthInsert('talent_candidates', $talent + ['status' => 'maybe']))->toBe('23514')
        ->and(depthInsert('talent_candidates', $talent + ['source' => 'sicala']))->toBe('23514')
        ->and(depthInsert('talent_candidates', $talent + ['added_as_company_id' => $acme->id]))->toBe('23514')
        ->and(depthInsert('talent_candidates', $talent + ['note' => str_repeat('a', 2001)]))->toBe('23514');

    $item = ['company_id' => $acme->id, 'project_id' => $project->id, 'list' => 'crew', 'name' => 'Gaffer', 'position' => 1];
    expect(depthInsert('prepro_items', $item + ['cost_minor' => 0]))->toBe('ok')
        ->and(depthInsert('prepro_items', $item + ['cost_minor' => -5]))->toBe('23514')
        ->and(depthInsert('prepro_items', ['list' => 'catering'] + $item))->toBe('23514')
        ->and(depthInsert('prepro_items', ['project_id' => makeProject($other)->id] + $item))->toBe('23503');
});

test('a distribution contact: own company; a repeated email on one project refused ignoring case; no email is fine (23505)', function () {
    $acme = makeCompany();
    $project = makeProject($acme);
    $contact = ['company_id' => $acme->id, 'project_id' => $project->id, 'name' => 'Ana', 'audience_group' => 'cast'];

    expect(depthInsert('distribution_contacts', $contact + ['email' => 'ana@example.com']))->toBe('ok')
        ->and(depthInsert('distribution_contacts', $contact + ['email' => 'ANA@example.com']))->toBe('23505')
        ->and(depthInsert('distribution_contacts', $contact))->toBe('ok')
        ->and(depthInsert('distribution_contacts', $contact))->toBe('ok')
        ->and(depthInsert('distribution_contacts', ['project_id' => makeProject($acme)->id] + $contact + ['email' => 'ana@example.com']))->toBe('ok')
        ->and(depthInsert('distribution_contacts', ['audience_group' => 'group'] + $contact))->toBe('23514')
        ->and(depthInsert('distribution_contacts', ['project_id' => makeProject(makeCompany())->id] + $contact))->toBe('23503');
});

test('documents take the eight new collections; one pinned live document per project and collection (23505); links take post and delivery only', function () {
    $acme = makeCompany();
    $project = makeProject($acme);
    $doc = fn (string $collection, ?string $pinned = null) => depthInsert('project_documents', [
        'company_id' => $acme->id, 'project_id' => $project->id, 'file_id' => depthFile($acme), 'collection' => $collection, 'position' => 1, 'pinned_at' => $pinned,
    ]);

    foreach (['prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts', 'dailies', 'shooting_plans', 'post', 'delivery'] as $collection) {
        expect($doc($collection))->toBe('ok');
    }
    expect($doc('shooting_plans', now()->toDateTimeString()))->toBe('ok')
        ->and($doc('shooting_plans', now()->toDateTimeString()))->toBe('23505')
        ->and($doc('dailies', now()->toDateTimeString()))->toBe('ok')
        ->and($doc('masters'))->toBe('23514');

    $link = ['company_id' => $acme->id, 'project_id' => $project->id, 'url' => 'https://example.com', 'position' => 1];
    expect(depthInsert('project_links', $link + ['collection' => 'post']))->toBe('ok')
        ->and(depthInsert('project_links', $link + ['collection' => 'delivery']))->toBe('ok')
        ->and(depthInsert('project_links', $link))->toBe('ok')
        ->and(depthInsert('project_links', $link + ['collection' => 'dailies']))->toBe('23514');
});
