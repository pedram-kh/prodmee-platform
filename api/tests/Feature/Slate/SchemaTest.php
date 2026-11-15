<?php

use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectLink;
use App\Support\Tenancy\NoCurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| What the database itself enforces for the Slate (P2-01, D2, C7; addendum A2). Each rule is
| tested with raw SQL, so it holds even if an action's own check were removed.
*/

function formatOption(string $companyId, string $name = 'Telenovela'): CompanyProjectFormat
{
    return inCompany($companyId, fn () => CompanyProjectFormat::query()->create(['name' => $name]));
}

function genreOption(string $companyId, string $name = 'Wuxia'): CompanyProjectGenre
{
    return inCompany($companyId, fn () => CompanyProjectGenre::query()->create(['name' => $name]));
}

/** A raw project insert; returns its SQLSTATE or 'ok'. */
function insertProject(string $companyId, ?string $format, ?string $formatOptionId = null, ?string $genre = null, ?string $genreOptionId = null): string
{
    return sqlState(
        'insert into projects (id, company_id, title, format, format_option_id, genre, genre_option_id, stage_changed_at, created_at, updated_at) values (?, ?, ?, ?, ?, ?, ?, now(), now(), now())',
        [(string) Str::uuid7(), $companyId, 'Raw', $format, $formatOptionId, $genre, $genreOptionId],
    );
}

test('the lists in the check constraints equal config/prodmee/slate.php', function () {
    $constraint = function (string $name): array {
        $definition = textOf(DB::scalar('select pg_get_constraintdef(oid) from pg_constraint where conname = ?', [$name]));
        preg_match_all("/'([a-z0-9_]+)'::/", $definition, $matches);

        return $matches[1];
    };
    /** @var array<string, list<string>> $phases */
    $phases = config('prodmee.slate.checklist');
    $checklist = array_merge(...array_values($phases));

    expect($constraint('projects_stage_check'))->toBe(config('prodmee.slate.stages'))
        ->and($constraint('projects_format_check'))->toBe(config('prodmee.slate.formats'))
        ->and($constraint('projects_genre_check'))->toBe(config('prodmee.slate.genres'))
        ->and($constraint('projects_budget_tier_check'))->toBe(config('prodmee.slate.budget_tiers'))
        ->and($constraint('project_checklist_items_key_check'))->toBe($checklist)
        ->and($checklist)->toHaveCount(27)
        ->and(config('prodmee.slate.formats'))->toHaveCount(8)
        ->and(config('prodmee.slate.genres'))->toHaveCount(24);
});

test('a project has exactly one format: a built-in code or a company option, never both and never neither', function () {
    $company = makeCompany();
    $option = formatOption($company->id);

    expect(insertProject($company->id, 'series'))->toBe('ok')
        ->and(insertProject($company->id, null, $option->id))->toBe('ok')
        ->and(insertProject($company->id, 'series', $option->id))->toBe('23514')
        ->and(insertProject($company->id, null))->toBe('23514');
});

test('a project can have no genre, a built-in genre or a company genre, but not both', function () {
    $company = makeCompany();
    $option = genreOption($company->id);

    expect(insertProject($company->id, 'film'))->toBe('ok')
        ->and(insertProject($company->id, 'film', null, 'drama'))->toBe('ok')
        ->and(insertProject($company->id, 'film', null, null, $option->id))->toBe('ok')
        ->and(insertProject($company->id, 'film', null, 'drama', $option->id))->toBe('23514');
});

test('a free-text format or genre is refused by the database', function () {
    $company = makeCompany();

    expect(insertProject($company->id, 'Series · Drama'))->toBe('23514')
        ->and(insertProject($company->id, 'series', null, 'Political thriller'))->toBe('23514');
});

test('a project cannot use another company\'s format or genre, even by a raw insert', function () {
    $a = makeCompany();
    $b = makeCompany();
    $formatOfB = formatOption($b->id);
    $genreOfB = genreOption($b->id);

    expect(insertProject($a->id, null, $formatOfB->id))->toBe('23503')
        ->and(insertProject($a->id, 'series', null, null, $genreOfB->id))->toBe('23503')
        // The same options are accepted in their own company: the only difference is the company.
        ->and(insertProject($b->id, null, $formatOfB->id, null, $genreOfB->id))->toBe('ok');
});

test('a format option cannot be used as a genre, and the other way round', function () {
    $company = makeCompany();
    $format = formatOption($company->id);
    $genre = genreOption($company->id);

    expect(insertProject($company->id, 'series', null, null, $format->id))->toBe('23503')
        ->and(insertProject($company->id, null, $genre->id))->toBe('23503');
});

test('the database refuses deleting an option in use, archived projects included', function () {
    $company = makeCompany();
    $format = formatOption($company->id);
    $genre = genreOption($company->id);
    $project = makeProject($company, ['format' => null, 'format_option_id' => $format->id, 'genre_option_id' => $genre->id]);
    inCompany($company, fn () => $project->delete());

    expect(sqlState('delete from company_project_formats where id = ?', [$format->id]))->toBe('23503')
        ->and(sqlState('delete from company_project_genres where id = ?', [$genre->id]))->toBe('23503')
        ->and(DB::table('company_project_formats')->count())->toBe(1);
});

test('two options of one company cannot share a name in any case; another company may use it', function () {
    $a = makeCompany();
    $b = makeCompany();
    formatOption($a->id, 'Telenovela');

    expect(sqlState('insert into company_project_formats (id, company_id, name, created_at, updated_at) values (?, ?, ?, now(), now())', [(string) Str::uuid7(), $a->id, 'TELENOVELA']))->toBe('23505')
        ->and(sqlState('insert into company_project_formats (id, company_id, name, created_at, updated_at) values (?, ?, ?, now(), now())', [(string) Str::uuid7(), $b->id, 'Telenovela']))->toBe('ok');
});

test('a comment, link or checklist item cannot point at another company\'s project', function () {
    $a = makeCompany();
    $b = makeCompany();
    $projectOfB = makeProject($b);

    expect(sqlState('insert into project_comments (id, company_id, project_id, body, created_at, updated_at) values (?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $a->id, $projectOfB->id, 'x']))->toBe('23503')
        ->and(sqlState("insert into project_links (id, company_id, project_id, url, position, created_at, updated_at) values (?, ?, ?, 'https://example.test', 1, now(), now())", [(string) Str::uuid7(), $a->id, $projectOfB->id]))->toBe('23503')
        ->and(sqlState("insert into project_checklist_items (id, company_id, project_id, item_key, created_at, updated_at) values (?, ?, ?, 'dev_deck', now(), now())", [(string) Str::uuid7(), $a->id, $projectOfB->id]))->toBe('23503')
        ->and(sqlState('insert into project_comments (id, company_id, project_id, body, created_at, updated_at) values (?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $b->id, $projectOfB->id, 'x']))->toBe('ok');
});

test('a link must be http or https, and a ticked item must say when', function () {
    $company = makeCompany();
    $project = makeProject($company);

    expect(sqlState("insert into project_links (id, company_id, project_id, url, position, created_at, updated_at) values (?, ?, ?, 'javascript:alert(1)', 1, now(), now())", [(string) Str::uuid7(), $company->id, $project->id]))->toBe('23514')
        ->and(sqlState("insert into project_checklist_items (id, company_id, project_id, item_key, done, created_at, updated_at) values (?, ?, ?, 'dev_deck', true, now(), now())", [(string) Str::uuid7(), $company->id, $project->id]))->toBe('23514')
        ->and(sqlState("insert into project_checklist_items (id, company_id, project_id, item_key, created_at, updated_at) values (?, ?, ?, 'not_an_item', now(), now())", [(string) Str::uuid7(), $company->id, $project->id]))->toBe('23514');
});

test('every Slate model fails closed without a current company', function (string $model) {
    /** @var class-string<Model> $model */
    expect(fn () => $model::query()->count())->toThrow(NoCurrentCompany::class);
})->with([Project::class, ProjectComment::class, ProjectChecklistItem::class, ProjectLink::class, CompanyProjectFormat::class, CompanyProjectGenre::class]);

test('P2-02: a person is on a project once, and only on a project of that company', function () {
    $a = makeCompany();
    $b = makeCompany();
    $person = memberOf($a);
    $projectOfB = makeProject($b);
    $projectOfA = makeProject($a);
    $insert = fn (string $companyId, string $projectId) => sqlState(
        'insert into project_members (id, company_id, project_id, user_id, created_at, updated_at) values (?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $companyId, $projectId, $person->id],
    );

    expect($insert($a->id, $projectOfB->id))->toBe('23503')
        ->and($insert($a->id, $projectOfA->id))->toBe('ok')
        ->and($insert($a->id, $projectOfA->id))->toBe('23505');
});
