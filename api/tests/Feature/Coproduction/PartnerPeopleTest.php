<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;
use App\Domain\Slate\Models\PartnerProjectMember;
use App\Domain\Slate\Models\Project;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| The partner's own people on a shared project (P2-02 half 2, D9, P16 = B, P19 = A, C5, C6).
*/

test('the partner\'s owners and admins put a member on the shared project; only its log records it; the member then sees it', function (string $role) {
    $acme = makeCompany();
    $beta = makeCompany();
    $manager = memberOf($beta, $role);
    $mia = memberOf($beta, 'member', ['name' => 'Mia']);
    $project = makeProject($acme, ['title' => 'The Border']);
    $row = makePartnership($project, $beta, 'read');

    postJson("/api/v1/projects/{$project->id}/partner-people", ['membershipId' => membershipOf($beta, $mia)->id], actingInCompany($manager, $beta))
        ->assertOk()->assertJsonPath('data.0.name', 'Mia');
    app('auth')->forgetGuards();

    expect(inCompany($beta, fn () => CompanyActivity::query()->where('event', 'project.partner_person_added')->sole()->properties))->toEqual(['partnership' => $row->id, 'person' => $mia->id])
        ->and(inCompany($acme, fn () => CompanyActivity::query()->count()))->toBe(0)
        ->and(Notification::query()->where('user_id', $mia->id)->where('type', 'added_to_project')->value('about_company_id'))->toBe($beta->id)
        ->and(getJson('/api/v1/projects', actingInCompany($mia, $beta))->collect('data')->pluck('title')->all())->toBe(['The Border']);
})->with(['owner', 'admin']);

test('a partner member cannot manage the partner\'s people; an external of the partner cannot be added (P16 = B); the owner company cannot', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    $on = memberOf($beta);
    $other = memberOf($beta);
    $external = memberOf($beta, 'external');
    $project = makeProject($acme);
    makePartnership($project, $beta, 'edit', 'active', [$on]);
    $ana = memberOf($acme, 'owner');

    postJson("/api/v1/projects/{$project->id}/partner-people", ['membershipId' => membershipOf($beta, $other)->id], actingInCompany($on, $beta))->assertForbidden();
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$project->id}/partner-people", ['membershipId' => membershipOf($beta, $external)->id], actingInCompany($bea, $beta))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$project->id}/partner-people", actingInCompany($ana, $acme))->assertNotFound();

    expect(inCompany($beta, fn () => PartnerProjectMember::query()->count()))->toBe(1);
});

test('removing a partner person ends their access; a partner member who left keeps the row, which gives nothing (C6)', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    $mia = memberOf($beta);
    $lee = memberOf($beta);
    $project = makeProject($acme, ['title' => 'The Border']);
    makePartnership($project, $beta, 'read', 'active', [$mia, $lee]);

    deleteJson("/api/v1/projects/{$project->id}/partner-people/{$mia->id}", [], actingInCompany($bea, $beta))->assertOk()->assertJsonCount(1, 'data');
    app('auth')->forgetGuards();
    expect(getJson('/api/v1/projects', actingInCompany($mia, $beta))->json('data'))->toBe([]);
    app('auth')->forgetGuards();
    postJson('/api/v1/company/leave', [], actingInCompany($lee, $beta))->assertNoContent();
    app('auth')->forgetGuards();

    expect(inCompany($beta, fn () => PartnerProjectMember::query()->where('user_id', $lee->id)->count()))->toBe(1)
        ->and(getJson("/api/v1/projects/{$project->id}/partner-people", actingInCompany($bea, $beta))->json('data'))->toBe([]);
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$project->id}", actingInCompany($lee, $beta))->assertForbidden();
});

test('C5: adding a partner person waits for an archived project to be restored; removing does not', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    $mia = memberOf($beta);
    $lee = memberOf($beta);
    $project = makeProject($acme);
    makePartnership($project, $beta, 'read', 'active', [$lee]);
    inCompany($acme, fn () => Project::query()->find($project->id)?->delete());
    $headers = actingInCompany($bea, $beta);

    postJson("/api/v1/projects/{$project->id}/partner-people", ['membershipId' => membershipOf($beta, $mia)->id], $headers)->assertStatus(409);
    deleteJson("/api/v1/projects/{$project->id}/partner-people/{$lee->id}", [], $headers)->assertOk();
});
