<?php

use App\Domain\Identity\Models\User;
use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\PartnerProjectMember;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;

/*
| What a partner reads (P2-02 half 2, D9–D12, P12, P14, C5, C8; tenancy.md X5a–X5c), and that
| nobody else reads it: before acceptance, after decline, removal and leaving, and a third company.
*/

/**
 * Acme shares "The Border" with Beta.
 *
 * @return array{acme: Company, beta: Company, project: Project, row: ProjectCompany, ana: User, bea: User}
 */
function sharedBorder(string $access = 'read', string $status = 'active'): array
{
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany(['name' => 'Beta Studio']);
    $ana = memberOf($acme, 'owner', ['name' => 'Ana', 'email' => 'ana@example.test']);
    $bea = memberOf($beta, 'owner', ['name' => 'Bea', 'email' => 'bea@example.test']);
    $option = inCompany($acme, fn () => CompanyProjectFormat::query()->create(['name' => 'Telenovela']));
    $project = makeProject($acme, ['title' => 'The Border', 'format' => null, 'format_option_id' => $option->id, 'notes' => 'Secret note', 'origin' => 'external', 'budget_tier' => '5_10m', 'created_by' => $ana->id, 'people' => [$ana]]);
    inCompany($acme, function () use ($project, $ana) {
        ProjectChecklistItem::query()->create(['project_id' => $project->id, 'item_key' => 'dev_deck', 'done' => true, 'done_by' => $ana->id, 'done_at' => now()]);
        ProjectLink::query()->create(['project_id' => $project->id, 'label' => 'Bible', 'url' => 'https://example.test/bible', 'position' => 1]);
        ProjectComment::query()->create(['project_id' => $project->id, 'author_id' => $ana->id, 'body' => 'Internal thread']);
    });
    makeProject($acme, ['title' => 'Acme only']);
    $row = makePartnership($project, $beta, $access, $status);

    return ['acme' => $acme, 'beta' => $beta, 'project' => $project, 'row' => $row, 'ana' => $ana, 'bea' => $bea];
}

/** @return list<string> */
function boardTitles(User $user, Company $company, string $query = ''): array
{
    /** @var list<string> */
    return getJson('/api/v1/projects'.$query, actingInCompany($user, $company))->assertOk()->collect('data')->pluck('title')->sort()->values()->all();
}

test('the partner sees a shared project on its board with the owner\'s name and "Coprod"; the owner\'s card is marked too', function () {
    $s = sharedBorder();
    makeProject($s['beta'], ['title' => 'Beta own']);

    $partnerCards = getJson('/api/v1/projects', actingInCompany($s['bea'], $s['beta']))->assertOk()->collect('data')->keyBy('title');
    app('auth')->forgetGuards();
    $ownerCards = getJson('/api/v1/projects', actingInCompany($s['ana'], $s['acme']))->assertOk()->collect('data')->keyBy('title');

    expect($partnerCards->keys()->sort()->values()->all())->toBe(['Beta own', 'The Border'])
        ->and(data_get($partnerCards, 'The Border.sharedBy'))->toBe(['id' => $s['acme']->id, 'name' => 'Acme'])
        ->and(data_get($partnerCards, 'The Border.coprod'))->toBeTrue()
        ->and(data_get($partnerCards, 'The Border.audience'))->toBe('partner_read')
        ->and(data_get($partnerCards, 'The Border.budgetTier'))->toBe('5_10m')
        ->and(data_get($partnerCards, 'The Border.origin'))->toBeNull()
        ->and(data_get($partnerCards, 'The Border.format.name'))->toBe('Telenovela')
        ->and(data_get($partnerCards, 'The Border.checklist.done'))->toBe(1)
        ->and(data_get($partnerCards, 'Beta own.coprod'))->toBeFalse()
        ->and(data_get($partnerCards, 'Beta own.sharedBy'))->toBeNull()
        ->and(data_get($ownerCards, 'The Border.coprod'))->toBeTrue()
        ->and(data_get($ownerCards, 'The Border.sharedBy'))->toBeNull()
        ->and(data_get($ownerCards, 'Acme only.coprod'))->toBeFalse();
});

test('CH-011 X9: the owner\'s internal people get the active partners\' names; a partner, an external, an invited or removed partner get none', function () {
    $s = sharedBorder();
    $gamma = makeCompany(['name' => 'Gamma Films']);
    makePartnership($s['project'], $gamma, 'read', 'invited');
    $member = memberOf($s['acme'], 'member');
    $external = memberOf($s['acme'], 'external');
    onProject($s['project'], $member, $external);

    $cards = fn (User $user, Company $company) => tap(getJson('/api/v1/projects', actingInCompany($user, $company))->assertOk()->collect('data')->keyBy('title'), fn () => app('auth')->forgetGuards());

    expect(data_get($cards($s['ana'], $s['acme']), 'The Border.partners'))->toBe([['id' => $s['beta']->id, 'name' => 'Beta Studio']])
        ->and(data_get($cards($member, $s['acme']), 'The Border.partners'))->toBe([['id' => $s['beta']->id, 'name' => 'Beta Studio']])
        ->and(data_get($cards($s['ana'], $s['acme']), 'Acme only.partners'))->toBe([])
        ->and(data_get($cards($external, $s['acme']), 'The Border.partners'))->toBe([])
        ->and(data_get($cards($s['bea'], $s['beta']), 'The Border.partners'))->toBe([]);

    inCompany($s['acme'], fn () => ProjectCompany::query()->findOrFail($s['row']->id)->update(['status' => 'removed']));
    expect(data_get($cards($s['ana'], $s['acme']), 'The Border.partners'))->toBe([])
        ->and(data_get($cards($s['ana'], $s['acme']), 'The Border.coprod'))->toBeFalse();
});

test('partner_read: creative fields, links, checklist, budget, people; never notes, origin, comments or emails', function () {
    $s = sharedBorder('read');
    $headers = actingInCompany($s['bea'], $s['beta']);

    $page = getJson("/api/v1/projects/{$s['project']->id}", $headers)->assertOk();
    $people = getJson("/api/v1/projects/{$s['project']->id}/people", $headers)->assertOk();
    $body = (string) $page->getContent().$people->getContent();

    expect($page->json('data.audience'))->toBe('partner_read')
        ->and($page->json('data.sharedBy.name'))->toBe('Acme')
        ->and($page->json('data.partnership'))->toBe(['id' => $s['row']->id, 'access' => 'read'])
        ->and($page->json('data.budgetTier'))->toBe('5_10m')
        ->and($page->json('data.notes'))->toBeNull()
        ->and($page->json('data.origin'))->toBeNull()
        ->and($page->json('data.commentCount'))->toBe(0)
        ->and($page->json('data.links.0.label'))->toBe('Bible')
        ->and($page->json('data.checklist.items.0.doneBy.name'))->toBe('Ana')
        ->and($page->json('data.can'))->toBe(['update' => false, 'comment' => false, 'managePeople' => false, 'managePartners' => false, 'managePartnerPeople' => true, 'leave' => true, 'archive' => false, 'restore' => false, 'manageDocuments' => false, 'removeCover' => false, 'autofill' => false, 'share' => false, 'seeBudget' => true, 'editBudget' => false, 'seeShortlist' => true, 'editShortlist' => false, 'editPrepro' => false, 'seeMedia' => true, 'manageDistribution' => false])
        ->and($people->collect('data')->pluck('name')->all())->toBe(['Ana'])
        ->and($body)->not->toContain('Secret note')
        ->and($body)->not->toContain('@example.test')
        ->and($body)->not->toContain('Internal thread');
    getJson("/api/v1/projects/{$s['project']->id}/comments", $headers)->assertNotFound();
});

test('partner_edit reads the comments (D11)', function () {
    $s = sharedBorder('edit');
    $headers = actingInCompany($s['bea'], $s['beta']);

    expect(getJson("/api/v1/projects/{$s['project']->id}", $headers)->json('data.commentCount'))->toBe(1)
        ->and(getJson("/api/v1/projects/{$s['project']->id}/comments", $headers)->assertOk()->json('data.0.body'))->toBe('Internal thread');
});

test('a partner member sees a shared project only when the partner put them on it; an external of the partner never (D9, P16 = B)', function () {
    $s = sharedBorder();
    $on = memberOf($s['beta']);
    $off = memberOf($s['beta']);
    $external = memberOf($s['beta'], 'external');
    inCompany($s['beta'], fn () => PartnerProjectMember::query()->create(['partnership_id' => $s['row']->id, 'user_id' => $on->id]));

    expect(boardTitles($on, $s['beta']))->toBe(['The Border']);
    app('auth')->forgetGuards();
    expect(boardTitles($off, $s['beta']))->toBe([]);
    getJson("/api/v1/projects/{$s['project']->id}", actingInCompany($off, $s['beta']))->assertNotFound();
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$s['project']->id}", actingInCompany($external, $s['beta']))->assertNotFound();
    app('auth')->forgetGuards();
    expect(boardTitles(memberOf($s['beta'], 'admin'), $s['beta']))->toBe(['The Border']);
});

test('nothing is shared before acceptance, after a decline, a removal or leaving', function (string $status) {
    $s = sharedBorder('edit', $status);
    $headers = actingInCompany($s['bea'], $s['beta']);

    expect(boardTitles($s['bea'], $s['beta']))->toBe([]);
    getJson("/api/v1/projects/{$s['project']->id}", $headers)->assertNotFound();
    getJson("/api/v1/projects/{$s['project']->id}/people", $headers)->assertNotFound();
    getJson("/api/v1/projects/{$s['project']->id}/comments", $headers)->assertNotFound();
})->with(['invited', 'declined', 'removed']);

test('a third company sees nothing of a shared project', function () {
    $s = sharedBorder('edit');
    $third = makeCompany();
    $carl = memberOf($third, 'owner');
    $headers = actingInCompany($carl, $third);

    expect(boardTitles($carl, $third))->toBe([])
        ->and(getJson('/api/v1/projects/people', $headers)->assertOk()->json('data'))->toBe([]);
    getJson("/api/v1/projects/{$s['project']->id}", $headers)->assertNotFound();
    getJson("/api/v1/projects/{$s['project']->id}/comments", $headers)->assertNotFound();
});

test('C8: a suspended owner\'s shared project leaves the partner\'s board and its page is 404; a suspended partner is refused at its door', function () {
    $s = sharedBorder();
    $s['acme']->forceFill(['status' => 'suspended'])->save();

    expect(boardTitles($s['bea'], $s['beta']))->toBe([]);
    getJson("/api/v1/projects/{$s['project']->id}", actingInCompany($s['bea'], $s['beta']))->assertNotFound();

    $s['acme']->forceFill(['status' => 'active'])->save();
    $s['beta']->forceFill(['status' => 'suspended'])->save();
    app('auth')->forgetGuards();
    getJson('/api/v1/projects', actingInCompany($s['bea'], $s['beta']))->assertForbidden()->assertJsonPath('error.code', 'company_access_denied');
    getJson("/api/v1/projects/{$s['project']->id}", actingInCompany($s['bea'], $s['beta']))->assertForbidden();
});

test('C5: an archived shared project is read-only for the partner and listed only with "Archived only"', function () {
    $s = sharedBorder('edit');
    inCompany($s['acme'], fn () => Project::query()->find($s['project']->id)?->delete());
    $headers = actingInCompany($s['bea'], $s['beta']);

    expect(boardTitles($s['bea'], $s['beta']))->toBe([])
        ->and(boardTitles($s['bea'], $s['beta'], '?filter[archived]=only'))->toBe(['The Border'])
        ->and(getJson("/api/v1/projects/{$s['project']->id}", $headers)->assertOk()->json('data.can.update'))->toBeFalse();
});

test('filters: coprod yes and no; origin ignores shared rows; the people filter finds a partner\'s person', function () {
    $s = sharedBorder();
    $beaPerson = memberOf($s['beta']);
    inCompany($s['beta'], fn () => PartnerProjectMember::query()->create(['partnership_id' => $s['row']->id, 'user_id' => $beaPerson->id]));
    makeProject($s['beta'], ['title' => 'Beta own', 'origin' => 'internal']);
    // CH-009 F11c: the old co-production filter is read as the production type, which the owner
    // sets (here, as the invite's box or the command would have).
    inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id)->update(['production_type' => 'coproduction']));

    expect(boardTitles($s['bea'], $s['beta'], '?filter[coprod]=yes'))->toBe(['The Border'])
        ->and(boardTitles($s['bea'], $s['beta'], '?filter[coprod]=no'))->toBe(['Beta own'])
        ->and(boardTitles($s['bea'], $s['beta'], '?filter[origin]=internal'))->toBe(['Beta own', 'The Border'])
        ->and(boardTitles($s['bea'], $s['beta'], '?filter[origin]=external'))->toBe(['The Border']);
    app('auth')->forgetGuards();
    expect(boardTitles($s['ana'], $s['acme'], '?filter[people][]='.$beaPerson->id))->toBe(['The Border'])
        ->and(boardTitles($s['ana'], $s['acme'], '?filter[coprod]=yes'))->toBe(['The Border'])
        ->and(getJson("/api/v1/projects/{$s['project']->id}/people", actingInCompany($s['ana'], $s['acme']))->collect('data')->pluck('name')->count())->toBe(2);
});

test('walk G1: the people list names its companies, the owner first; each person carries their company; a partner never learns of another partner', function () {
    $s = sharedBorder('edit');
    $gamma = makeCompany(['name' => 'Gamma Pictures']);
    $gala = memberOf($gamma, 'owner', ['name' => 'Gala']);
    $beaMember = memberOf($s['beta'], 'member', ['name' => 'Berta']);
    inCompany($s['beta'], fn () => PartnerProjectMember::query()->create(['partnership_id' => $s['row']->id, 'user_id' => $beaMember->id]));
    makePartnership($s['project'], $gamma, 'read', 'active', [$gala]);

    $owner = getJson("/api/v1/projects/{$s['project']->id}/people", actingInCompany($s['ana'], $s['acme']))->assertOk();
    expect($owner->json('meta.companies'))->toBe([
        ['id' => $s['acme']->id, 'name' => 'Acme'],
        ['id' => $s['beta']->id, 'name' => 'Beta Studio'],
        ['id' => $gamma->id, 'name' => 'Gamma Pictures'],
    ])->and($owner->json('data.*.name'))->toBe(['Ana', 'Berta', 'Gala'])
        ->and($owner->json('data.*.companyId'))->toBe([$s['acme']->id, $s['beta']->id, $gamma->id]);

    app('auth')->forgetGuards();
    $partner = getJson("/api/v1/projects/{$s['project']->id}/people", actingInCompany($s['bea'], $s['beta']))->assertOk();
    expect($partner->json('meta.companies'))->toBe([
        ['id' => $s['acme']->id, 'name' => 'Acme'],
        ['id' => $s['beta']->id, 'name' => 'Beta Studio'],
    ])->and($partner->collect('data')->pluck('name')->all())->toBe(['Ana', 'Berta'])
        ->and((string) $partner->getContent())->not->toContain('Gamma')
        ->and((string) $partner->getContent())->not->toContain('@');
});

test('walk G1: a project with no partner lists one company', function () {
    $acme = makeCompany(['name' => 'Acme']);
    $ana = memberOf($acme, 'owner', ['name' => 'Ana']);
    $project = makeProject($acme, ['people' => [$ana]]);

    expect(getJson("/api/v1/projects/{$project->id}/people", actingInCompany($ana, $acme))->assertOk()->json('meta.companies'))
        ->toBe([['id' => $acme->id, 'name' => 'Acme']]);
});
