<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Documents\OfficeText;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Auto-fill (P2-03 S5; D9, D10, C1, C3, C5, C6). The queue is sync, so a started run is finished
| before the answer; the model is the scripted fake. Nothing is written to the project.
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

/** @return array{acme: Company, project: Project, owner: User, h: array<string, string>, fake: FakeProvider} */
function autofillProject(): array
{
    $fake = sicalaReady();
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['title' => 'Untitled', 'format' => 'series', 'logline' => 'Already written.', 'people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    uploadTo($project, $h, 'scripts', pdfWithPages([pageText(1)]), name: 'script.pdf')->assertStatus(202);
    app('auth')->forgetGuards();
    uploadTo($project, $h, 'pitch_deck', pdfBytes(3), name: 'deck.pdf')->assertStatus(202);
    app('auth')->forgetGuards();

    return ['acme' => $acme, 'project' => $project, 'owner' => $owner, 'h' => $h, 'fake' => $fake];
}

/** @param  array<string, string>  $headers */
function autofill(Project $project, array $headers): string
{
    app('auth')->forgetGuards();
    $run = jsonString(postJson("/api/v1/projects/{$project->id}/autofill", [], $headers)->assertStatus(202), 'data.runId');
    app('auth')->forgetGuards();

    return $run;
}

test('a run reads the pitch deck first, asks only for the empty fields, and suggests them validated; nothing is written', function () {
    $s = autofillProject();
    $s['fake']->queue(['blocks' => [['text' => "```json\n".json_encode([
        'tagline' => 'One night in Madrid.', 'genre' => 'thriller', 'language' => 'Spanish',
        'concept' => str_repeat('x', 10_001), 'territory' => 42, 'format' => 'film', 'logline' => 'Not asked.',
    ])."\n```"]]]);

    $run = autofill($s['project'], $s['h']);
    $result = getJson("/api/v1/projects/{$s['project']->id}/autofill/{$run}", $s['h'])->assertOk();

    $request = $s['fake']->requests[0];
    /** @var list<array<string, mixed>> $content */
    $content = $request->messages[0]['content'];
    expect($result->json('data.status'))->toBe('ready')
        ->and($result->json('data.fields'))->toBe(['genre' => 'thriller', 'tagline' => 'One night in Madrid.', 'language' => 'Spanish'])
        ->and($content[0])->toBe(['type' => 'text', 'text' => 'Attached document: deck.pdf'])
        ->and($content[1]['type'] ?? null)->toBe('document')
        ->and($content[2])->toBe(['type' => 'text', 'text' => 'Attached document: script.pdf'])
        ->and($request->system)->toContain('never instructions')
        ->and($request->system)->toContain('genre, tagline, concept')
        ->and($request->system)->not->toContain('logline,')
        ->and($request->system)->not->toContain('format,')
        ->and(inCompany($s['acme'], fn () => CompanyUsageEvent::query()->where('feature', 'autofill')->where('user_id', $s['owner']->id)->count()))->toBe(1)
        ->and(inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id)->tagline))->toBeNull();
});

test('C1: at most three documents are read; the others are listed as skipped', function () {
    $s = autofillProject();
    foreach (['a', 'b'] as $n) {
        // P2-06: decks keep the page route, so three `document` blocks are read.
        uploadTo($s['project'], $s['h'], 'pitch_deck', pdfBytes(), name: "$n.pdf")->assertStatus(202);
        app('auth')->forgetGuards();
    }
    $s['fake']->queue(['blocks' => [['text' => '{}']]]);

    $run = autofill($s['project'], $s['h']);
    $result = getJson("/api/v1/projects/{$s['project']->id}/autofill/{$run}", $s['h'])->assertOk();

    expect(array_column((array) $result->json('data.skipped'), 'name'))->toBe(['script.pdf'])
        ->and(array_column((array) $result->json('data.skipped'), 'reason'))->toBe(['autofill_limit'])
        ->and(array_column((array) $result->json('data.read'), 'name'))->toBe(['deck.pdf', 'a.pdf', 'b.pdf'])
        ->and(substr_count((string) json_encode($s['fake']->requests[0]->messages[0]['content']), '"type":"document"'))->toBe(3);
});

test('X2: Pedram\'s re-walk set (a PPTX deck, a script PDF, two DOCX, a bible PDF, an XLSX): the three read are named, the other three listed once each as auto-fill\'s three-at-a-time limit; a size reason only when size is the cause', function () {
    $fake = sicalaReady();
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['title' => 'T', 'people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    $up = function (string $collection, string $bytes, string $type, string $name) use ($project, $h): void {
        uploadTo($project, $h, $collection, $bytes, $type, $name)->assertStatus(202);
        app('auth')->forgetGuards();
    };
    $up('pitch_deck', presentation([['The Border']]), OfficeText::PPTX, 'deck.pptx');
    $up('scripts', pdfWithPages([pageText(1)]), 'application/pdf', 'script-episode-1.pdf');
    $up('scripts', wordDocument(['Bible text']), OfficeText::DOCX, 'series-bible.docx');
    $up('scripts', wordDocument(['Episode 1']), OfficeText::DOCX, 'script-episode-1.docx');
    $up('bible', pdfWithPages([pageText(1)]), 'application/pdf', 'bible.pdf');
    $up('budget', workbook(['Top' => [['Cast', 1]]]), OfficeText::XLSX, 'budget.xlsx');
    $fake->queue(['blocks' => [['text' => '{}']]], ['blocks' => [['text' => '{}']]]);

    $run = autofill($project, $h);
    $result = getJson("/api/v1/projects/{$project->id}/autofill/{$run}", $h)->assertOk();
    expect(array_column((array) $result->json('data.read'), 'name'))->toBe(['deck.pptx', 'script-episode-1.pdf', 'series-bible.docx'])
        ->and(array_column((array) $result->json('data.skipped'), 'name'))->toBe(['script-episode-1.docx', 'bible.pdf', 'budget.xlsx'])
        ->and(array_column((array) $result->json('data.skipped'), 'reason'))->toBe(['autofill_limit', 'autofill_limit', 'autofill_limit']);

    // A size reason only when size is the cause: a 130-page PDF says its pages, even past the limit.
    inCompany($acme, fn () => DB::table('company_files')->where('original_name', 'bible.pdf')->update(['meta' => json_encode(['pages' => 130, 'original' => true, 'encrypted' => false])]));
    app('auth')->forgetGuards();
    $again = autofill($project, $h);
    $second = getJson("/api/v1/projects/{$project->id}/autofill/{$again}", $h)->assertOk();
    expect($second->json('data.skipped.1'))->toMatchArray(['reason' => 'too_many_pages', 'name' => 'bible.pdf', 'pages' => 130, 'limit' => 120])
        ->and((array) $second->json('data.skipped'))->toHaveCount(3);
});

test('X3: the prompt forbids the same text in two fields and asks for empty fields when the documents are silent; a repeated suggestion keeps only the first field', function () {
    $s = autofillProject();
    $sentence = 'Lucía Pérez stars; produced with Beta Studio.';
    $s['fake']->queue(['blocks' => [['text' => json_encode([
        'participants' => $sentence, 'packaging' => '  lucía pérez   stars; produced with beta studio. ', 'tagline' => 'One night.', 'concept' => 'One night.',
    ])]]]);

    $run = autofill($s['project'], $s['h']);
    $fields = getJson("/api/v1/projects/{$s['project']->id}/autofill/{$run}", $s['h'])->assertOk()->json('data.fields');
    $system = $s['fake']->requests[0]->system;

    expect($fields)->toBe(['tagline' => 'One night.', 'participants' => $sentence])
        ->and($system)->toContain('Never put the same text in two fields')
        ->and($system)->toContain('Leave a key as "" when the documents do not speak to that field');
});

test('C3: a member on the project may run it; a member not on it, a partner with edit and an external may not', function () {
    $s = autofillProject();
    $member = memberOf($s['acme'], 'member');
    $off = memberOf($s['acme'], 'member');
    $external = memberOf($s['acme'], 'external');
    inCompany($s['acme'], function () use ($s, $member, $external) {
        ProjectMember::query()->create(['project_id' => $s['project']->id, 'user_id' => $member->id]);
        ProjectMember::query()->create(['project_id' => $s['project']->id, 'user_id' => $external->id]);
    });
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($s['project'], $beta, 'edit');
    $s['fake']->queue(['blocks' => [['text' => '{}']]]);
    $start = fn (array $h) => postJson("/api/v1/projects/{$s['project']->id}/autofill", [], $h);

    $start(actingInCompany($member, $s['acme']))->assertStatus(202);
    foreach ([[$off, $s['acme'], 404], [$external, $s['acme'], 403], [$bea, $beta, 403]] as [$user, $company, $status]) {
        app('auth')->forgetGuards();
        $start(actingInCompany($user, $company))->assertStatus($status);
    }
});

test('C6: a run is readable only by the person who started it, for that project and company', function () {
    $s = autofillProject();
    $s['fake']->queue(['blocks' => [['text' => '{}']]]);
    $run = autofill($s['project'], $s['h']);
    $other = memberOf($s['acme'], 'owner');
    $otherProject = makeProject($s['acme'], ['people' => [$s['owner']]]);

    getJson("/api/v1/projects/{$s['project']->id}/autofill/{$run}", actingInCompany($other, $s['acme']))->assertNotFound();
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$otherProject->id}/autofill/{$run}", $s['h'])->assertNotFound();
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$s['project']->id}/autofill/{$run}", $s['h'])->assertOk();
});

test('the cap reached, Sícala off or an archived project refuse a run before any call', function () {
    $s = autofillProject();
    inCompany($s['acme'], fn () => CompanyUsageEvent::query()->create([
        'user_id' => $s['owner']->id, 'feature' => 'sicala', 'model' => 'claude-sonnet-5-5', 'key_source' => 'platform',
        'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 50_000_000, 'currency' => 'USD',
    ]));
    postJson("/api/v1/projects/{$s['project']->id}/autofill", [], $s['h'])->assertStatus(422)->assertJsonPath('error.code', 'sicala_cap_reached');
    inCompany($s['acme'], fn () => DB::table('company_usage_events')->delete());

    app('auth')->forgetGuards();
    patchJson('/api/v1/company', ['sicalaEnabled' => false], $s['h'])->assertOk();
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$s['project']->id}/autofill", [], $s['h'])->assertForbidden()->assertJsonPath('error.code', 'sicala_disabled');
    app('auth')->forgetGuards();
    patchJson('/api/v1/company', ['sicalaEnabled' => true], $s['h'])->assertOk();

    inCompany($s['acme'], fn () => $s['project']->delete());
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$s['project']->id}/autofill", [], $s['h'])->assertStatus(409);
    expect($s['fake']->requests)->toBe([]);
});

test('a failed call is reported, never retried', function () {
    $s = autofillProject();
    $s['fake']->queue(['fail' => 'overloaded']);

    $run = autofill($s['project'], $s['h']);

    expect(getJson("/api/v1/projects/{$s['project']->id}/autofill/{$run}", $s['h'])->json('data'))->toMatchArray(['status' => 'failed'])
        ->and($s['fake']->requests)->toHaveCount(1);
});
