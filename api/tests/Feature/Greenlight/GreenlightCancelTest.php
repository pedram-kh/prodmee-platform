<?php

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightIntake;
use App\Domain\Greenlight\Models\GreenlightNote;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Carbon;

use function Pest\Laravel\postJson;

/*
| CH-011 X8b (Pedram 2026-12-06): an owner or admin cancels a pipeline started by mistake while it is
| still at Submission with nothing entered (no intake answer or document, approver, note or vote). It
| is removed with its intake, and the company's activity log records it. Anything further along, or
| with anything entered, is refused (409 greenlight_not_cancellable); a member may not (403).
*/

test('an owner cancels an untouched pipeline: it is gone with its intake, the log says so, and it can start again', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $project = makeProject($company, ['title' => 'Tidewater']);
    gl('POST', $project, '', $owner, $company)->assertCreated()->assertJsonPath('data.can.cancel', true);

    gl('DELETE', $project, '', $owner, $company)->assertOk()
        ->assertJsonPath('data.pipeline', null)
        ->assertJsonPath('data.can.start', true);

    expect(inCompany($company, fn () => Greenlight::query()->count()))->toBe(0)
        ->and(inCompany($company, fn () => GreenlightIntake::query()->count()))->toBe(0)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'like', 'greenlight.%')->orderBy('created_at')->orderBy('id')->pluck('event')->all()))
        ->toBe(['greenlight.started', 'greenlight.cancelled'])
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'greenlight.cancelled')->value('subject_id')))->toBe($project->id);
    gl('POST', $project, '', $owner, $company)->assertCreated();
});

test('an admin may; a member on the project may not (403) and is not offered it', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    gl('POST', $project, '', $member, $company)->assertCreated()->assertJsonPath('data.can.cancel', false);

    gl('DELETE', $project, '', $member, $company)->assertForbidden();
    gl('DELETE', $project, '', $admin, $company)->assertOk();
});

test('refused once anything is entered: an intake answer, a document ticked, an approver, a note (even removed)', function (Closure $enter) {
    Carbon::setTestNow('2027-03-10 10:00:00');
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $ann = memberOf($company);
    $project = makeProject($company);
    gl('POST', $project, '', $owner, $company)->assertCreated();
    $enter($project, $owner, $company, $ann);

    gl('GET', $project, '', $owner, $company)->assertJsonPath('data.can.cancel', false);
    gl('DELETE', $project, '', $owner, $company)->assertConflict()->assertJsonPath('error.code', 'greenlight_not_cancellable');
    expect(inCompany($company, fn () => Greenlight::query()->count()))->toBe(1);
    Carbon::setTestNow();
})->with([
    'an intake answer' => [fn (Project $project, User $owner, Company $company) => gl('PATCH', $project, '/intake', $owner, $company, ['fields' => ['logline' => 'A ferry.']])->assertOk()],
    'a document ticked' => [fn (Project $project, User $owner, Company $company) => gl('PATCH', $project, '/intake', $owner, $company, ['fields' => [], 'documentsProvided' => ['script']])->assertOk()],
    'an approver' => [fn (Project $project, User $owner, Company $company, User $ann) => gl('POST', $project, '/approvers/initial', $owner, $company, ['userId' => $ann->id])->assertOk()],
    'a note, removed' => [function (Project $project, User $owner, Company $company) {
        gl('POST', $project, '/notes', $owner, $company, ['body' => 'Hm'])->assertSuccessful();
        $id = inCompany($company, fn () => GreenlightNote::query()->sole()->id);
        gl('DELETE', $project, "/notes/{$id}", $owner, $company)->assertSuccessful();
    }],
]);

test('refused past Submission, and on an archived project', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $moved = makeProject($company);
    pipelineAt($moved, 'initial');
    gl('DELETE', $moved, '', $owner, $company)->assertConflict()->assertJsonPath('error.code', 'greenlight_not_cancellable');

    $archived = makeProject($company);
    pipelineAt($archived);
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$archived->id}/archive", [], actingInCompany($owner, $company))->assertOk();
    gl('DELETE', $archived, '', $owner, $company)->assertConflict()->assertJsonPath('error.code', 'project_archived');
    expect(inCompany($company, fn () => Greenlight::query()->count()))->toBe(2);
});
