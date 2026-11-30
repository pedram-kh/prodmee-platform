<?php

use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Services\PersonName;
use App\Domain\Sicala\Conversations\ContextBuilder;
use App\Domain\Sicala\Support\Scope;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| CH-007 F5 (Pedram 2026-11-30): one name everywhere. A person is shown by their profile's display
| name when it is set, otherwise by their account name: one rule on the server (PersonName, used by
| Accounts and Profiles), never per screen. The platform admin console shows both.
*/

test('the rule: the display name when set, otherwise the account name', function () {
    expect(PersonName::pick('Ana Shown', 'Ana Account'))->toBe('Ana Shown')
        ->and(PersonName::pick('  Ana Shown ', 'Ana Account'))->toBe('Ana Shown')
        ->and(PersonName::pick('   ', 'Ana Account'))->toBe('Ana Account')
        ->and(PersonName::pick(null, 'Ana Account'))->toBe('Ana Account');
});

test('a person with a display name is shown by it on every screen; one without, by the account name', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga Account']);
    $ana = memberOf($company, 'admin', ['name' => 'Ana Account']);
    $mia = memberOf($company, 'member', ['name' => 'Mia Account']);
    Profile::query()->create(['user_id' => $ana->id, 'display_name' => 'Ana Shown', 'visibility' => 'private']);
    $project = makeProject($company, ['title' => 'Norte']);
    onProject($project, $ana, $mia);

    // The signed-in person (sidebar and user menu).
    expect(getJson('/api/v1/me', actingInCompany($ana, $company))->json('data.name'))->toBe('Ana Shown')
        ->and(getJson('/api/v1/me', actingInCompany($ana, $company))->json('data.accountName'))->toBe('Ana Account')
        ->and(getJson('/api/v1/me', actingInCompany($mia, $company))->json('data.name'))->toBe('Mia Account');

    // Team.
    $members = collect((array) getJson('/api/v1/company/members', actingInCompany($owner, $company))->json('data'));
    expect(data_get($members->firstWhere('user.id', $ana->id), 'user.name'))->toBe('Ana Shown')
        ->and(data_get($members->firstWhere('user.id', $mia->id), 'user.name'))->toBe('Mia Account');

    // People on a project.
    $people = collect((array) getJson("/api/v1/projects/{$project->id}/people", actingInCompany($owner, $company))->json('data'));
    expect($people->pluck('name')->sort()->values()->all())->toBe(['Ana Shown', 'Mia Account']);

    // Comments.
    postJson("/api/v1/projects/{$project->id}/comments", ['body' => 'Hola'], actingInCompany($ana, $company))->assertCreated();
    expect(getJson("/api/v1/projects/{$project->id}/comments", actingInCompany($owner, $company))->json('data.0.author.name'))->toBe('Ana Shown');

    // The committee (votes and scores name people through the same Greenlight People service), a
    // notification's actor and the company's activity.
    postJson('/api/v1/greenlight/committee', ['userId' => $ana->id], actingInCompany($ana, $company))->assertNoContent();
    postJson('/api/v1/greenlight/committee', ['userId' => $mia->id], actingInCompany($ana, $company))->assertNoContent();
    expect(array_column((array) getJson('/api/v1/greenlight/committee', actingInCompany($owner, $company))->json('data.members'), 'name'))
        ->toBe(['Ana Shown', 'Mia Account']);
    expect(getJson('/api/v1/me/notifications', actingInCompany($mia, $company))->json('data.0.actor.name'))->toBe('Ana Shown');
    $activity = collect((array) getJson('/api/v1/company/activity', actingInCompany($owner, $company))->json('data'));
    expect($activity->where('actor.id', $ana->id)->pluck('actor.name')->unique()->values()->all())->toBe(['Ana Shown'])
        ->and($activity->where('person.id', $ana->id)->pluck('person.name')->unique()->values()->all())->toBe(['Ana Shown']);

    // Sícala's context.
    $blocks = app(ContextBuilder::class)->blocks(Scope::company($ana->id, $company->id, 'admin'), 'board');
    $context = (string) json_encode($blocks);
    expect(str_contains($context, 'Ana Shown'))->toBeTrue()
        ->and(str_contains($context, 'Ana Account'))->toBeFalse();
});

test('the platform admin console shows both names', function () {
    [$admin] = enrolledAdmin(['name' => 'Ops Admin']);
    $company = makeCompany(['name' => 'Acme']);
    $ana = memberOf($company, 'owner', ['name' => 'Ana Account', 'email' => 'ana@example.test']);
    Profile::query()->create(['user_id' => $ana->id, 'display_name' => 'Ana Shown', 'visibility' => 'private']);
    [$headers] = adminHeaders($admin);

    $row = collect((array) getJson('/api/v1/admin/users', $headers)->json('data'))->firstWhere('email', 'ana@example.test');
    expect(data_get($row, 'name'))->toBe('Ana Account')->and(data_get($row, 'displayName'))->toBe('Ana Shown')
        ->and(getJson("/api/v1/admin/users/{$ana->id}", $headers)->json('data.displayName'))->toBe('Ana Shown');
    $owners = getJson("/api/v1/admin/companies/{$company->id}", $headers)->json('data.company.owners')
        ?? getJson("/api/v1/admin/companies/{$company->id}", $headers)->json('data.owners');
    expect($owners)->toBe([['id' => $ana->id, 'name' => 'Ana Account', 'displayName' => 'Ana Shown', 'email' => 'ana@example.test']]);
});
