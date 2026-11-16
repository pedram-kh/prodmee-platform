<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\PartnerCodes;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Partnerships (P2-02 half 2, D7 with amendments a and b, D8, P6, P17, P20, C5, C8, C9).
*/

/**
 * A partner company with a code, and its owner.
 *
 * @return array{0: Company, 1: User, 2: string}
 */
function partnerWithCode(): array
{
    $partner = makeCompany(['name' => 'Beta Studio']);
    $owner = memberOf($partner, 'owner', ['name' => 'Bea']);
    $code = inCompany($partner, fn () => app(PartnerCodes::class)->rotate($owner->id));

    return [$partner, $owner, $code];
}

/** @return list<string> event names in a company's log, oldest first */
function logOf(Company $company): array
{
    /** @var list<string> */
    return inCompany($company, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->pluck('event')->all());
}

beforeEach(fn () => RateLimiter::clear('x'));

test('an owner or admin invites by code: one invited row, unnamed (P6), both logs, the partner\'s managers told', function (string $role) {
    $acme = makeCompany(['name' => 'Acme']);
    $inviter = memberOf($acme, $role, ['name' => 'Ana']);
    $project = makeProject($acme, ['title' => 'The Border']);
    [$partner, $bea, $code] = partnerWithCode();
    $admin = memberOf($partner, 'admin');
    memberOf($partner);

    $list = postJson("/api/v1/projects/{$project->id}/partners", ['code' => $code, 'access' => 'edit'], actingInCompany($inviter, $acme))
        ->assertCreated();

    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0.status'))->toBe('invited')->and($list->json('data.0.access'))->toBe('edit')->and($list->json('data.0.partner'))->toBeNull()
        ->and(logOf($acme))->toBe(['project.partner_invited'])
        ->and(logOf($partner))->toBe(['project.partner_invited'])
        ->and(Notification::query()->where('type', 'coproduction_invited')->pluck('user_id')->sort()->values()->all())->toEqual(collect([$bea->id, $admin->id])->sort()->values()->all())
        ->and(Notification::query()->where('type', 'coproduction_invited')->value('about_company_id'))->toBe($acme->id)
        // Walk G4: it opens in the recipient's own company (the partner's board).
        ->and(Notification::query()->where('type', 'coproduction_invited')->pluck('data')->all())->each->toEqual(['project' => $project->id, 'company' => $partner->id]);
})->with(['owner', 'admin']);

test('an unknown code, or the company\'s own, is 422 code_not_recognised: nothing created, the attempt logged (D7 a)', function (string $case) {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme);
    $own = inCompany($acme, fn () => app(PartnerCodes::class)->rotate($owner->id));
    $given = $case === 'own' ? $own : 'ZZZZ-ZZZZ-ZZZZ';

    postJson("/api/v1/projects/{$project->id}/partners", ['code' => $given, 'access' => 'read'], actingInCompany($owner, $acme))
        ->assertStatus(422)->assertJsonPath('error.code', 'code_not_recognised');

    expect(inCompany($acme, fn () => ProjectCompany::query()->count()))->toBe(0)
        ->and(logOf($acme))->toBe(['project.partner_code_failed'])
        ->and(json_encode(inCompany($acme, fn () => CompanyActivity::query()->where('event', 'project.partner_code_failed')->sole()->properties)))->not->toContain('ZZZZ');
})->with(['unknown', 'own']);

test('10 code attempts an hour per company, valid or not; the 11th is 429 with Retry-After (P7, P21 = A)', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme);
    [, , $code] = partnerWithCode();
    $headers = actingInCompany($owner, $acme);

    foreach (range(1, 9) as $i) {
        postJson("/api/v1/projects/{$project->id}/partners", ['code' => 'ZZZZ-ZZZZ-ZZZ'.($i % 10), 'access' => 'read'], $headers)->assertStatus(422);
    }
    postJson("/api/v1/projects/{$project->id}/partners", ['code' => $code, 'access' => 'read'], $headers)->assertCreated();
    postJson("/api/v1/projects/{$project->id}/partners", ['code' => $code, 'access' => 'read'], $headers)
        ->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');
});

test('only the owner company\'s owners and admins manage partners; an open invitation cannot be repeated; not on an archived project', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $member = memberOf($acme);
    $project = makeProject($acme, ['people' => [$member]]);
    [, , $code] = partnerWithCode();

    postJson("/api/v1/projects/{$project->id}/partners", ['code' => $code, 'access' => 'read'], actingInCompany($member, $acme))->assertForbidden();
    getJson("/api/v1/projects/{$project->id}/partners", actingInCompany($member, $acme))->assertForbidden();
    app('auth')->forgetGuards();
    $headers = actingInCompany($owner, $acme);
    postJson("/api/v1/projects/{$project->id}/partners", ['code' => $code, 'access' => 'read'], $headers)->assertCreated();
    postJson("/api/v1/projects/{$project->id}/partners", ['code' => $code, 'access' => 'edit'], $headers)->assertStatus(409)->assertJsonPath('error.code', 'partner_already_on');
    inCompany($acme, fn () => Project::query()->find($project->id)?->delete());
    postJson("/api/v1/projects/{$project->id}/partners", ['code' => $code, 'access' => 'read'], $headers)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
});

test('C9: a pending invitation shows the partner exactly the inviting company, the title, the inviter, the access and the date', function () {
    $acme = makeCompany(['name' => 'Acme']);
    $ana = memberOf($acme, 'owner', ['name' => 'Ana']);
    $project = makeProject($acme, ['title' => 'The Border', 'logline' => 'A secret logline', 'notes' => 'Secret note']);
    [$partner, $bea, $code] = partnerWithCode();
    postJson("/api/v1/projects/{$project->id}/partners", ['code' => $code, 'access' => 'edit'], actingInCompany($ana, $acme))->assertCreated();
    app('auth')->forgetGuards();

    $response = getJson('/api/v1/company/partner-invitations', actingInCompany($bea, $partner))->assertOk();
    $invitation = $response->json('data.0');
    assert(is_array($invitation));
    $body = (string) $response->getContent();

    expect(array_keys($invitation))->toBe(['id', 'ownerCompany', 'projectTitle', 'invitedBy', 'access', 'invitedAt'])
        ->and($response->json('data.0.ownerCompany'))->toBe(['id' => $acme->id, 'name' => 'Acme'])
        ->and($response->json('data.0.projectTitle'))->toBe('The Border')
        ->and($response->json('data.0.invitedBy'))->toBe(['id' => $ana->id, 'name' => 'Ana'])
        ->and($response->json('data.0.access'))->toBe('edit')
        ->and($body)->not->toContain('A secret logline')
        ->and($body)->not->toContain('Secret note');
    app('auth')->forgetGuards();
    getJson('/api/v1/company/partner-invitations', actingInCompany(memberOf($partner), $partner))->assertForbidden();
    app('auth')->forgetGuards();
    $third = makeCompany();
    expect(getJson('/api/v1/company/partner-invitations', actingInCompany(memberOf($third, 'owner'), $third))->assertOk()->json('data'))->toBe([]);
});

test('the partner\'s owners and admins accept (D7 b); its members cannot; the owner is told and now sees its name', function (string $role) {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner');
    $project = makeProject($acme);
    [$partner, , $code] = partnerWithCode();
    $row = inCompany($acme, fn () => ProjectCompany::query()->create(['project_id' => $project->id, 'partner_company_id' => $partner->id, 'access' => 'read', 'status' => 'invited', 'invited_by' => $ana->id]));
    $decider = memberOf($partner, $role);

    $response = postJson("/api/v1/company/partner-invitations/{$row->id}/accept", [], actingInCompany($decider, $partner));

    if ($role === 'member') {
        $response->assertForbidden();
        expect($row->refresh()->status)->toBe('invited');

        return;
    }
    $response->assertOk()->assertJsonPath('data', []);
    app('auth')->forgetGuards();
    expect(inCompany($acme, fn () => ProjectCompany::query()->findOrFail($row->id)->status))->toBe('active')
        ->and(getJson("/api/v1/projects/{$project->id}/partners", actingInCompany($ana, $acme))->json('data.0.partner.name'))->toBe('Beta Studio')
        ->and(Notification::query()->where('user_id', $ana->id)->where('type', 'coproduction_accepted')->value('about_company_id'))->toBe($partner->id)
        ->and(Notification::query()->where('user_id', $ana->id)->where('type', 'coproduction_accepted')->value('data'))->toEqual(['project' => $project->id, 'company' => $acme->id])
        ->and(logOf($acme))->toBe(['project.partner_accepted'])
        ->and(logOf($partner))->toContain('project.partner_accepted')
        ->and(asMemberOf($partner, $decider, fn () => array_keys(app(PartnerAccess::class)->grants())))->toBe([$project->id]);
})->with(['owner', 'admin', 'member']);

test('declining shares nothing; the owner sees "declined" without the name, and is told without it (P6)', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner');
    $project = makeProject($acme);
    [$partner, $bea] = partnerWithCode();
    $row = makePartnership($project, $partner, 'read', 'invited');

    postJson("/api/v1/company/partner-invitations/{$row->id}/decline", [], actingInCompany($bea, $partner))->assertOk();
    app('auth')->forgetGuards();

    $listed = getJson("/api/v1/projects/{$project->id}/partners", actingInCompany($ana, $acme));
    $told = Notification::query()->where('user_id', $ana->id)->where('type', 'coproduction_declined')->sole();
    expect($listed->json('data.0.status'))->toBe('declined')->and($listed->json('data.0.partner'))->toBeNull()
        ->and($told->about_company_id)->toBe($acme->id)->and($told->actor_id)->toBeNull()->and($told->data)->toEqual(['project' => $project->id, 'company' => $acme->id])
        ->and(asMemberOf($partner, $bea, fn () => app(PartnerAccess::class)->grants()))->toBe([]);
});

test('C5: an invitation to an archived project waits for a restore; declining it is allowed', function () {
    $acme = makeCompany();
    $project = makeProject($acme);
    [$partner, $bea] = partnerWithCode();
    $first = makePartnership($project, $partner, 'read', 'invited');
    inCompany($acme, fn () => Project::query()->find($project->id)?->delete());
    $headers = actingInCompany($bea, $partner);

    postJson("/api/v1/company/partner-invitations/{$first->id}/accept", [], $headers)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    inCompany($acme, fn () => Project::query()->withTrashed()->find($project->id)?->restore());
    postJson("/api/v1/company/partner-invitations/{$first->id}/accept", [], $headers)->assertOk();

    $other = makeProject($acme);
    $second = makePartnership($other, $partner, 'read', 'invited');
    inCompany($acme, fn () => Project::query()->find($other->id)?->delete());
    postJson("/api/v1/company/partner-invitations/{$second->id}/decline", [], $headers)->assertOk();
});

test('C8: a suspended owner company\'s invitations are not shown and cannot be accepted; reactivated, they are back', function () {
    $acme = makeCompany();
    $project = makeProject($acme);
    [$partner, $bea] = partnerWithCode();
    $row = makePartnership($project, $partner, 'read', 'invited');
    $acme->forceFill(['status' => 'suspended'])->save();
    $headers = actingInCompany($bea, $partner);

    expect(getJson('/api/v1/company/partner-invitations', $headers)->assertOk()->json('data'))->toBe([]);
    postJson("/api/v1/company/partner-invitations/{$row->id}/accept", [], $headers)->assertNotFound();
    $acme->forceFill(['status' => 'active'])->save();
    expect(getJson('/api/v1/company/partner-invitations', $headers)->json('data.0.id'))->toBe($row->id);
});

test('the owner changes the access and removes a partner; the partner is told, and its access ends at once', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner');
    $project = makeProject($acme);
    [$partner, $bea] = partnerWithCode();
    $row = makePartnership($project, $partner, 'read');
    $headers = actingInCompany($ana, $acme);

    patchJson("/api/v1/projects/{$project->id}/partners/{$row->id}", ['access' => 'edit'], $headers)->assertOk()->assertJsonPath('data.0.access', 'edit');
    expect(asMemberOf($partner, $bea, fn () => app(PartnerAccess::class)->grantFor($project->id)?->access))->toBe('edit');
    deleteJson("/api/v1/projects/{$project->id}/partners/{$row->id}", [], $headers)->assertOk()->assertJsonPath('data.0.status', 'removed');
    deleteJson("/api/v1/projects/{$project->id}/partners/{$row->id}", [], $headers)->assertNotFound();

    expect(asMemberOf($partner, $bea, fn () => app(PartnerAccess::class)->grants()))->toBe([])
        ->and(Notification::query()->where('user_id', $bea->id)->where('type', 'coproduction_removed')->sole()->data)->toEqual(['project' => $project->id, 'company' => $partner->id])
        ->and(logOf($acme))->toBe(['project.partner_access_changed', 'project.partner_removed']);
});

test('the partner\'s owners and admins leave; its members cannot; the owner is told (D7 b)', function (string $role) {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner');
    $project = makeProject($acme);
    [$partner] = partnerWithCode();
    $person = memberOf($partner, $role);
    $row = makePartnership($project, $partner, 'read', 'active', $role === 'member' ? [$person] : []);

    $response = postJson("/api/v1/company/partnerships/{$row->id}/leave", [], actingInCompany($person, $partner));

    if ($role === 'member') {
        $response->assertForbidden();
        expect($row->refresh()->status)->toBe('active');

        return;
    }
    $response->assertNoContent();
    expect(inCompany($acme, fn () => ProjectCompany::query()->findOrFail($row->id)->only(['status', 'ended_by'])))->toBe(['status' => 'removed', 'ended_by' => 'partner'])
        ->and(Notification::query()->where('user_id', $ana->id)->where('type', 'coproduction_left')->sole()->data)->toEqual(['project' => $project->id, 'company' => $acme->id]);
})->with(['owner', 'admin', 'member']);

test('C5, P20: archiving and restoring a shared project keeps the partnership and tells the partner in the app only', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner');
    $project = makeProject($acme);
    [$partner, $bea] = partnerWithCode();
    $row = makePartnership($project, $partner, 'edit');
    $headers = actingInCompany($ana, $acme);

    postJson("/api/v1/projects/{$project->id}/archive", [], $headers)->assertOk();
    postJson("/api/v1/projects/{$project->id}/restore", [], $headers)->assertOk();

    expect($row->refresh()->status)->toBe('active')
        ->and(Notification::query()->where('user_id', $bea->id)->orderBy('created_at')->pluck('type')->all())->toBe(['coproduction_archived', 'coproduction_restored'])
        ->and(Notification::query()->where('user_id', $bea->id)->whereNotNull('emailed_at')->count())->toBe(0)
        ->and(Notification::query()->where('user_id', $bea->id)->pluck('data')->all())->each->toEqual(['project' => $project->id, 'company' => $partner->id]);
});
