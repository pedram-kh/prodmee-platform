<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| A partner's writes (P2-02 half 2, D8, D11, P11, P13, C1, C5, C10): through setter S7 after the
| grant is re-read, recorded in the owner's log with the partner company; a read grant writes nothing.
*/

/** @return array{acme: Company, beta: Company, project: Project, ana: User, bea: User, headers: array<string, string>} */
function partnerWithGrant(string $access): array
{
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany(['name' => 'Beta Studio']);
    $ana = memberOf($acme, 'owner');
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme, ['title' => 'The Border', 'stage' => 'packaging', 'notes' => 'Secret note', 'origin' => 'external', 'people' => [$ana]]);
    makePartnership($project, $beta, $access);

    return ['acme' => $acme, 'beta' => $beta, 'project' => $project, 'ana' => $ana, 'bea' => $bea, 'headers' => actingInCompany($bea, $beta)];
}

/** @return list<array{event: string, actor_id: string|null, properties: mixed}> */
function ownerLog(Company $acme): array
{
    /** @var list<array{event: string, actor_id: string|null, properties: mixed}> */
    return inCompany($acme, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->get(['event', 'actor_id', 'properties'])->map(fn ($r) => ['event' => $r->event, 'actor_id' => $r->actor_id, 'properties' => $r->properties])->all());
}

test('a partner with edit changes fields, recorded in the owner\'s log with the person and the partner company (P13)', function () {
    $s = partnerWithGrant('edit');

    patchJson("/api/v1/projects/{$s['project']->id}", ['title' => 'La frontera', 'budgetTier' => '1_3m'], $s['headers'])
        ->assertOk()->assertJsonPath('data.title', 'La frontera')->assertJsonPath('data.notes', null)->assertJsonPath('data.audience', 'partner_edit');

    $row = inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id));
    expect([$row->title, $row->budget_tier, $row->notes])->toBe(['La frontera', '1_3m', 'Secret note'])
        ->and(ownerLog($s['acme']))->toEqual([['event' => 'project.updated', 'actor_id' => $s['bea']->id, 'properties' => ['fields' => ['title', 'budget_tier'], 'as_company_id' => $s['beta']->id]]]);
});

test('C10: a partner\'s update with notes or origin is 422 and writes nothing, even with an allowed field', function (array $body, string $field) {
    $s = partnerWithGrant('edit');

    patchJson("/api/v1/projects/{$s['project']->id}", $body, $s['headers'])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors($field, 'error.fields');

    $row = inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id));
    expect([$row->title, $row->notes, $row->origin])->toBe(['The Border', 'Secret note', 'external'])
        ->and(ownerLog($s['acme']))->toBe([]);
})->with([
    'notes' => [['notes' => 'Mine now'], 'notes'],
    'origin' => [['origin' => 'internal'], 'origin'],
    'mixed' => [['title' => 'Allowed', 'notes' => 'Not allowed'], 'notes'],
]);

test('a partner with edit ticks the checklist, adds and removes links, comments and deletes its own, and moves the stage (P11)', function () {
    $s = partnerWithGrant('edit');
    $id = $s['project']->id;
    $h = $s['headers'];
    $theirs = inCompany($s['acme'], fn () => ProjectComment::query()->create(['project_id' => $id, 'author_id' => $s['ana']->id, 'body' => 'Owner says']));

    putJson("/api/v1/projects/$id/checklist/dev_deck", ['done' => true], $h)->assertOk();
    $linkId = jsonString(postJson("/api/v1/projects/$id/links", ['url' => 'example.test/bible'], $h)->assertOk(), 'data.links.0.id');
    deleteJson("/api/v1/projects/$id/links/$linkId", [], $h)->assertOk();
    $mine = jsonString(postJson("/api/v1/projects/$id/comments", ['body' => 'Partner says'], $h)->assertCreated(), 'data.id');
    deleteJson("/api/v1/projects/$id/comments/{$theirs->id}", [], $h)->assertForbidden();
    deleteJson("/api/v1/projects/$id/comments/$mine", [], $h)->assertNoContent();
    postJson("/api/v1/projects/$id/stage", ['from' => 'packaging', 'to' => 'financing'], $h)->assertOk()->assertJsonPath('data.stage', 'financing')->assertJsonPath('data.notes', null);

    $events = array_map(fn (array $r) => $r['event'], ownerLog($s['acme']));
    expect(inCompany($s['acme'], fn () => ProjectChecklistItem::query()->where('project_id', $id)->where('done', true)->count()))->toBe(1)
        ->and(inCompany($s['acme'], fn () => ProjectLink::query()->withTrashed()->where('project_id', $id)->count()))->toBe(1)
        ->and(inCompany($s['acme'], fn () => ProjectComment::query()->withTrashed()->where('project_id', $id)->where('author_id', $s['bea']->id)->count()))->toBe(1)
        ->and($events)->toBe(['project.checklist_changed', 'project.link_added', 'project.link_removed', 'project.comment_deleted', 'project.stage_changed'])
        ->and(collect(ownerLog($s['acme']))->every(fn (array $r) => data_get($r, 'properties.as_company_id') === $s['beta']->id))->toBeTrue();
});

test('a read-only partner cannot write: every write route is 403 and nothing changes', function () {
    $s = partnerWithGrant('read');
    $id = $s['project']->id;
    $h = $s['headers'];
    $link = inCompany($s['acme'], fn () => ProjectLink::query()->create(['project_id' => $id, 'url' => 'https://example.test', 'position' => 1]));

    patchJson("/api/v1/projects/$id", ['title' => 'X'], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/stage", ['from' => 'packaging', 'to' => 'financing'], $h)->assertForbidden();
    putJson("/api/v1/projects/$id/checklist/dev_deck", ['done' => true], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/comments", ['body' => 'hi'], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/links", ['url' => 'https://example.test'], $h)->assertForbidden();
    deleteJson("/api/v1/projects/$id/links/{$link->id}", [], $h)->assertForbidden();

    expect(inCompany($s['acme'], fn () => Project::query()->findOrFail($id)->only(['title', 'stage'])))->toBe(['title' => 'The Border', 'stage' => 'packaging'])
        ->and(ownerLog($s['acme']))->toBe([]);
});

test('C1: a partner owner with edit cannot archive, restore, manage people or partners, or reach another project of the owner', function () {
    $s = partnerWithGrant('edit');
    $id = $s['project']->id;
    $h = $s['headers'];
    $other = makeProject($s['acme'], ['title' => 'Acme only']);
    $member = memberOf($s['acme']);

    postJson("/api/v1/projects/$id/archive", [], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/restore", [], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/people", ['membershipId' => membershipOf($s['acme'], $member)->id], $h)->assertForbidden();
    deleteJson("/api/v1/projects/$id/people/{$s['ana']->id}", [], $h)->assertForbidden();
    getJson("/api/v1/projects/$id/partners", $h)->assertForbidden();
    postJson("/api/v1/projects/$id/partners", ['code' => 'ZZZZ-ZZZZ-ZZZZ', 'access' => 'edit'], $h)->assertForbidden();
    patchJson("/api/v1/projects/{$other->id}", ['title' => 'X'], $h)->assertNotFound();
    getJson("/api/v1/projects/{$other->id}", $h)->assertNotFound();

    expect(inCompany($s['acme'], fn () => Project::query()->findOrFail($id)->deleted_at))->toBeNull()
        ->and(ownerLog($s['acme']))->toBe([]);
});

test('C5: every partner write on an archived shared project is 409 project_archived', function () {
    $s = partnerWithGrant('edit');
    $id = $s['project']->id;
    inCompany($s['acme'], fn () => Project::query()->find($id)?->delete());

    patchJson("/api/v1/projects/$id", ['title' => 'X'], $s['headers'])->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    putJson("/api/v1/projects/$id/checklist/dev_deck", ['done' => true], $s['headers'])->assertStatus(409);
    postJson("/api/v1/projects/$id/links", ['url' => 'https://example.test'], $s['headers'])->assertStatus(409);
});

test('a third company cannot write to a shared project (404)', function () {
    $s = partnerWithGrant('edit');
    $third = makeCompany();

    patchJson("/api/v1/projects/{$s['project']->id}", ['title' => 'X'], actingInCompany(memberOf($third, 'owner'), $third))->assertNotFound();
});

/*
| Walk G2 (P13 = B): a partner's write is also recorded in the partner's own log, written in the
| partner company after setter S7 (subject: the partnership); the title is read through PartnerAccess
| (X5f) while the partnership is pending or active.
*/

/** @return list<array{event: string, actor_id: string|null, subject_type: string|null, subject_id: string|null, properties: mixed}> */
function partnerLog(Company $company): array
{
    /** @var list<array{event: string, actor_id: string|null, subject_type: string|null, subject_id: string|null, properties: mixed}> */
    return inCompany($company, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->get()
        ->map(fn ($r) => ['event' => $r->event, 'actor_id' => $r->actor_id, 'subject_type' => $r->subject_type, 'subject_id' => $r->subject_id, 'properties' => $r->properties])->all());
}

function grantId(Project $project): string
{
    $id = inCompany($project->company_id, fn () => ProjectCompany::query()->where('project_id', $project->id)->valueOrFail('id'));
    assert(is_string($id));

    return $id;
}

test('G2: a partner\'s write is in both logs: the owner\'s with the partner company, the partner\'s own about the partnership', function () {
    $s = partnerWithGrant('edit');
    $grant = grantId($s['project']);
    $id = $s['project']->id;

    patchJson("/api/v1/projects/$id", ['title' => 'La frontera'], $s['headers'])->assertOk();
    postJson("/api/v1/projects/$id/stage", ['from' => 'packaging', 'to' => 'financing'], $s['headers'])->assertOk();

    expect(array_column(ownerLog($s['acme']), 'event'))->toBe(['project.updated', 'project.stage_changed'])
        ->and(partnerLog($s['beta']))->toEqual([
            ['event' => 'project.updated', 'actor_id' => $s['bea']->id, 'subject_type' => 'partnership', 'subject_id' => $grant, 'properties' => ['fields' => ['title']]],
            ['event' => 'project.stage_changed', 'actor_id' => $s['bea']->id, 'subject_type' => 'partnership', 'subject_id' => $grant, 'properties' => ['from' => 'packaging', 'to' => 'financing']],
        ]);

    // The partner's owners read it with the project's title (X5f), and nothing of the owner's log.
    getJson('/api/v1/company/activity', $s['headers'])->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.event', 'project.stage_changed')
        ->assertJsonPath('data.0.subject', ['type' => 'partnership', 'id' => $grant, 'label' => 'La frontera'])
        ->assertJsonPath('data.0.actor.name', $s['bea']->name)
        ->assertJsonPath('data.1.subject.label', 'La frontera');
});

test('G2: once the partnership has ended, or the owner is suspended, the partner\'s row has no title ("a project no longer shared")', function (string $how) {
    $s = partnerWithGrant('edit');
    $grant = grantId($s['project']);
    patchJson("/api/v1/projects/{$s['project']->id}", ['title' => 'La frontera'], $s['headers'])->assertOk();

    if ($how === 'removed') {
        inCompany($s['acme'], fn () => ProjectCompany::query()->whereKey($grant)->update(['status' => 'removed', 'ended_by' => 'owner', 'ended_at' => now()]));
    } else {
        $s['acme']->forceFill(['status' => 'suspended'])->save();
    }

    getJson('/api/v1/company/activity', $s['headers'])->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.subject', ['type' => 'partnership', 'id' => $grant, 'label' => null]);
})->with(['removed', 'owner suspended']);

test('G2: a refused write (read grant) is in neither log; a third company\'s log has nothing', function () {
    $s = partnerWithGrant('read');
    $third = makeCompany();
    $thirdOwner = memberOf($third, 'owner');

    patchJson("/api/v1/projects/{$s['project']->id}", ['title' => 'X'], $s['headers'])->assertForbidden();
    expect(ownerLog($s['acme']))->toBe([])->and(partnerLog($s['beta']))->toBe([]);

    inCompany($s['acme'], fn () => ProjectCompany::query()->where('project_id', $s['project']->id)->update(['access' => 'edit']));
    patchJson("/api/v1/projects/{$s['project']->id}", ['title' => 'La frontera'], $s['headers'])->assertOk();

    expect(partnerLog($third))->toBe([])
        ->and(count(partnerLog($s['beta'])))->toBe(1)
        ->and(count(ownerLog($s['acme'])))->toBe(1);
    getJson('/api/v1/company/activity', actingInCompany($thirdOwner, $third))->assertOk()->assertJsonCount(0, 'data');
});

test('G2: a partnership id in another company\'s log resolves no title (X5f reads the current company\'s partnerships only)', function () {
    $s = partnerWithGrant('edit');
    $grant = grantId($s['project']);
    patchJson("/api/v1/projects/{$s['project']->id}", ['title' => 'La frontera'], $s['headers'])->assertOk();

    $third = makeCompany();
    $owner = memberOf($third, 'owner');
    inCompany($third, fn () => CompanyActivity::query()->forceCreate(['actor_id' => $owner->id, 'event' => 'project.updated', 'subject_type' => 'partnership', 'subject_id' => $grant, 'properties' => ['fields' => ['title']]]));
    getJson('/api/v1/company/activity', actingInCompany($owner, $third))->assertOk()
        ->assertJsonPath('data.0.subject.label', null);
});
