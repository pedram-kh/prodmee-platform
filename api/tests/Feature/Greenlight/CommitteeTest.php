<?php

use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| The company's greenlight committee (P3, A2; prototype L1716–L1724, L6257–L6274): owners and admins
| seat and remove active owners, admins and members; members read it; externals and partners do not.
| No silent seed (I10 row 11). C2: the last member who counts cannot be removed under an open vote.
*/

test('an admin seats a member: the member is told, the log names them, and the list shows them', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $mia = memberOf($company, 'member', ['name' => 'Mia']);

    postJson('/api/v1/greenlight/committee', ['userId' => $mia->id], actingInCompany($admin, $company))->assertNoContent();
    postJson('/api/v1/greenlight/committee', ['userId' => $mia->id], actingInCompany($admin, $company))->assertNoContent();

    $list = getJson('/api/v1/greenlight/committee', actingInCompany($mia, $company))->assertOk();
    expect($list->json('data.members'))->toBe([['id' => $mia->id, 'name' => 'Mia', 'counts' => true]])
        ->and($list->json('data.candidates'))->toBe([])
        ->and($list->json('data.can.manage'))->toBeFalse()
        ->and(inCompany($company, fn () => CommitteeMember::query()->count()))->toBe(1)
        ->and(Notification::query()->where('type', 'greenlight_committee_added')->where('user_id', $mia->id)->count())->toBe(1)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'greenlight.committee_added')->sole()->only(['actor_id', 'subject_type', 'subject_id', 'properties'])))
        ->toEqual(['actor_id' => $admin->id, 'subject_type' => 'user', 'subject_id' => $mia->id, 'properties' => ['person' => $mia->id]]);
});

test('an owner sees who may be seated; an empty committee is empty (no silent seed)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga']);
    memberOf($company, 'member', ['name' => 'Mia']);
    memberOf($company, 'external', ['name' => 'Ext']);
    memberOf($company, 'member', ['name' => 'Gone'], 'disabled');

    $list = getJson('/api/v1/greenlight/committee', actingInCompany($owner, $company))->assertOk();
    /** @var list<array{name: string}> $candidates */
    $candidates = $list->json('data.candidates');
    expect($list->json('data.members'))->toBe([])
        ->and(array_column($candidates, 'name'))->toBe(['Olga', 'Mia'])
        ->and($list->json('data.can.manage'))->toBeTrue();
});

test('only an active owner, admin or member can be seated', function (string $role, string $status) {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $person = memberOf($company, $role, [], $status);

    postJson('/api/v1/greenlight/committee', ['userId' => $person->id], actingInCompany($admin, $company))->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['userId']]]);
    expect(inCompany($company, fn () => CommitteeMember::query()->count()))->toBe(0);
})->with([['external', 'active'], ['member', 'disabled']]);

test('a person of another company cannot be seated', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $other = memberOf(makeCompany());

    postJson('/api/v1/greenlight/committee', ['userId' => $other->id], actingInCompany($admin, $company))->assertStatus(422);
    postJson('/api/v1/greenlight/committee', ['userId' => (string) Str::uuid7()], actingInCompany($admin, $company))->assertStatus(422);
});

test('a member, an external or a partner may not change the committee; an external may not read it', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $external = memberOf($company, 'external');
    $mia = memberOf($company);

    postJson('/api/v1/greenlight/committee', ['userId' => $mia->id], actingInCompany($member, $company))->assertForbidden();
    postJson('/api/v1/greenlight/committee', ['userId' => $mia->id], actingInCompany($external, $company))->assertForbidden();
    getJson('/api/v1/greenlight/committee', actingInCompany($external, $company))->assertForbidden();
    expect(inCompany($company, fn () => CommitteeMember::query()->count()))->toBe(0);
});

test('an admin removes a member; removing someone not seated changes nothing', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $mia = memberOf($company);
    $leo = memberOf($company);
    seat($company, $mia, $leo);

    deleteJson("/api/v1/greenlight/committee/{$mia->id}", [], actingInCompany($admin, $company))->assertNoContent();
    deleteJson("/api/v1/greenlight/committee/{$mia->id}", [], actingInCompany($admin, $company))->assertNoContent();
    deleteJson("/api/v1/greenlight/committee/{$leo->id}", [], actingInCompany(memberOf($company), $company))->assertForbidden();

    expect(inCompany($company, fn () => CommitteeMember::query()->pluck('user_id')->all()))->toBe([$leo->id])
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'greenlight.committee_removed')->count()))->toBe(1);
});

test('C2: the last member who counts cannot be removed while a Quadrant or Committee vote is open', function (string $stage) {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $mia = memberOf($company);
    $gone = memberOf($company, 'member', [], 'disabled');
    seat($company, $mia, $gone);
    DB::insert('insert into greenlights (id, company_id, project_id, stage, status, created_at, updated_at) values (?, ?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $company->id, makeProject($company)->id, $stage, 'open']);

    deleteJson("/api/v1/greenlight/committee/{$mia->id}", [], actingInCompany($admin, $company))->assertStatus(409)->assertJsonPath('error.code', 'greenlight_pool_empty');
    // Someone who no longer counts can always be removed.
    deleteJson("/api/v1/greenlight/committee/{$gone->id}", [], actingInCompany($admin, $company))->assertNoContent();
    expect(inCompany($company, fn () => CommitteeMember::query()->pluck('user_id')->all()))->toBe([$mia->id]);
})->with(['quadrant', 'committee']);

test('C2, every way but one: with no open committee vote, or another member counting, the last can go', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $mia = memberOf($company);
    $leo = memberOf($company);
    seat($company, $mia, $leo);
    DB::insert('insert into greenlights (id, company_id, project_id, stage, status, created_at, updated_at) values (?, ?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $company->id, makeProject($company)->id, 'ready', 'open']);
    DB::insert('insert into greenlights (id, company_id, project_id, stage, status, created_at, updated_at) values (?, ?, ?, ?, ?, now(), now())', [(string) Str::uuid7(), $company->id, makeProject($company)->id, 'committee', 'greenlit']);
    $open = (string) Str::uuid7();
    DB::insert('insert into greenlights (id, company_id, project_id, stage, status, created_at, updated_at) values (?, ?, ?, ?, ?, now(), now())', [$open, $company->id, makeProject($company)->id, 'committee', 'open']);

    deleteJson("/api/v1/greenlight/committee/{$mia->id}", [], actingInCompany($admin, $company))->assertNoContent();
    deleteJson("/api/v1/greenlight/committee/{$leo->id}", [], actingInCompany($admin, $company))->assertStatus(409);
    DB::update("update greenlights set stage = 'ready' where id = ?", [$open]);
    deleteJson("/api/v1/greenlight/committee/{$leo->id}", [], actingInCompany($admin, $company))->assertNoContent();
});
