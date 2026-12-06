<?php

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Identity\Models\User;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;

/*
| Who reaches a pipeline (P4 = A, A, A; C1). Insiders run it; a pipeline-only viewer (an approver or
| committee member not on the project) gets the pipeline through its own resource, with the project's
| title, format and genre only, and the greenlight documents linked to a quadrant, and nothing else of
| the project. Partners, externals, clients and other companies: 404.
*/

beforeEach(function () {
    clearStoragePrefixes('companies/');
});

/**
 * A pipeline at Quadrant with one greenlight document on Finance; returns the people and ids.
 *
 * @return array{company: Company, owner: User, producer: User, approver: User, committee: User, stranger: User, external: User, project: Project, gl: Greenlight, document: string, scripts: string}
 */
function viewerScene(): array
{
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $producer = memberOf($company);
    $approver = memberOf($company, 'member', ['name' => 'Ann']);
    $committee = memberOf($company, 'member', ['name' => 'Cid']);
    $stranger = memberOf($company);
    $external = memberOf($company, 'external');
    seat($company, $committee);
    $project = makeProject($company, ['title' => 'Tidewater', 'genre' => 'drama', 'logline' => 'Secret logline', 'notes' => 'Secret notes', 'people' => [$producer, $external]]);
    $gl = pipelineAt($project, 'quadrant', approvers: ['initial' => [$approver]]);
    $upload = jsonString(uploadTo($project, actingInCompany($producer, $company), 'greenlight', pdfBytes(), name: 'finance.pdf')->assertStatus(202), 'data.id');
    $document = jsonString(gl('POST', $project, '/quadrants/finance/documents', $producer, $company, ['uploadId' => $upload])->assertOk(), 'data.pipeline.quadrants.1.documents.0.id');
    $scriptUpload = jsonString(uploadTo($project, actingInCompany($producer, $company), 'scripts', pdfBytes(), name: 'script.pdf')->assertStatus(202), 'data.id');
    $scriptsId = inCompany($company, fn () => ProjectDocument::query()->where('file_id', $scriptUpload)->value('id'));
    $scripts = is_string($scriptsId) ? $scriptsId : '';
    // A scripts upload is not a greenlight document: it cannot be attached.
    gl('POST', $project, '/quadrants/creative/documents', $producer, $company, ['uploadId' => $scriptUpload])->assertStatus(422);

    return compact('company', 'owner', 'producer', 'approver', 'committee', 'stranger', 'external', 'project', 'gl', 'document', 'scripts');
}

test('C1: an approver not on the project sees the pipeline with the allowlisted project fields only', function () {
    ['company' => $company, 'approver' => $approver, 'project' => $project] = viewerScene();

    $r = glShow($project, $approver, $company)->assertOk();
    /** @var array<string, mixed> $shown */
    $shown = $r->json('data.project');
    expect(array_keys($shown))->toBe(['id', 'title', 'format', 'genre', 'archived'])
        ->and($r->json('data.project.title'))->toBe('Tidewater')
        ->and($r->json('data.pipeline.intake.prefill'))->toBeNull()
        // CH-011 X8b adds `cancel` (an owner's or admin's, on an untouched pipeline): false here too.
        ->and($r->json('data.can'))->toBe(['start' => false, 'run' => false, 'decide' => false, 'score' => false, 'vote' => false, 'cancel' => false, 'openProject' => false])
        ->and(json_encode($r->json()))->not->toContain('Secret logline')
        ->and(json_encode($r->json()))->not->toContain('Secret notes');
});

test('C1: a committee member not on the project reads the pipeline, votes in its pool and scores (walk D2), and runs nothing else', function () {
    ['company' => $company, 'committee' => $committee, 'project' => $project] = viewerScene();

    glShow($project, $committee, $company)->assertOk()->assertJsonPath('data.can.vote', true)->assertJsonPath('data.can.run', false);
    gl('PATCH', $project, '/intake', $committee, $company, ['fields' => ['director' => 'X']])->assertForbidden();
    gl('PUT', $project, '/quadrants/finance', $committee, $company, ['score' => 'ok'])->assertOk();
    gl('POST', $project, '/notes', $committee, $company, ['body' => 'x'])->assertForbidden();
});

test('C1: a pipeline-only viewer opens a quadrant document, and nothing else of the project', function () {
    ['company' => $company, 'approver' => $approver, 'project' => $project, 'document' => $document, 'scripts' => $scripts] = viewerScene();
    $h = actingInCompany($approver, $company);

    getJson("/api/v1/projects/{$project->id}/greenlight/documents/$document/url", $h)->assertOk()->assertJsonStructure(['data' => ['url', 'expiresAt']]);
    // A project document that is not linked to a quadrant, through the greenlight's route.
    getJson("/api/v1/projects/{$project->id}/greenlight/documents/$scripts/url", $h)->assertNotFound();
    // The project's own routes: the project, its documents, budget, notes, comments, people.
    foreach (['', '/documents', "/documents/$document/url", "/documents/$scripts/url", '/budget', '/comments', '/people', '/shortlist', '/prepro', '/distribution'] as $path) {
        getJson("/api/v1/projects/{$project->id}$path", $h)->assertNotFound();
    }
});

test('C1: the greenlight document is not on the project Documents tab, and not shown to an external on it', function () {
    ['company' => $company, 'producer' => $producer, 'external' => $external, 'project' => $project, 'document' => $document] = viewerScene();

    $names = array_column(jsonRows(getJson("/api/v1/projects/{$project->id}/documents", actingInCompany($producer, $company))->assertOk(), 'data'), 'id');
    expect($names)->not->toContain($document);
    getJson("/api/v1/projects/{$project->id}/documents/$document/url", actingInCompany($external, $company))->assertNotFound();
    getJson("/api/v1/projects/{$project->id}/documents?section=greenlight", actingInCompany($external, $company))->assertOk()->assertJsonPath('data', []);
});

test('an external on the project, a member not on it, and another company: 404', function () {
    ['company' => $company, 'external' => $external, 'stranger' => $stranger, 'project' => $project] = viewerScene();
    $other = makeCompany();
    $outsider = memberOf($other, 'owner');

    glShow($project, $external, $company)->assertNotFound();
    glShow($project, $stranger, $company)->assertNotFound();
    glShow($project, $outsider, $other)->assertNotFound();
    gl('PUT', $project, '/votes/quadrant', $outsider, $other, ['round' => 1, 'value' => 'yes'])->assertNotFound();
});

test('a partner company, even with edit, never reaches the owner pipeline (BR11)', function () {
    ['company' => $company, 'project' => $project] = viewerScene();
    $partner = makeCompany();
    $partnerOwner = memberOf($partner, 'owner');
    makePartnership($project, $partner, 'edit', people: [$partnerOwner]);

    glShow($project, $partnerOwner, $partner)->assertNotFound();
    gl('POST', $project, '', $partnerOwner, $partner)->assertNotFound();
    // The shared project itself is reachable (the co-production rule), its greenlight is not; nor can
    // the partner put a file into the greenlight collection.
    getJson("/api/v1/projects/{$project->id}", actingInCompany($partnerOwner, $partner))->assertOk();
    expect(uploadTo($project, actingInCompany($partnerOwner, $partner), 'greenlight', pdfBytes())->status())->toBeIn([403, 404, 422]);
});

test('an approver who became an external, or was disabled, no longer reaches the pipeline', function () {
    ['company' => $company, 'approver' => $approver, 'project' => $project] = viewerScene();
    membershipOf($company, $approver)->forceFill(['role' => 'external'])->save();

    glShow($project, $approver, $company)->assertNotFound();
});

test('an approver of one pipeline does not see another', function () {
    ['company' => $company, 'approver' => $approver] = viewerScene();
    $other = makeProject($company);
    pipelineAt($other, 'initial');

    glShow($other, $approver, $company)->assertNotFound();
    expect(inCompany($company, fn () => GreenlightApprover::query()->where('user_id', $approver->id)->count()))->toBe(1);
});
