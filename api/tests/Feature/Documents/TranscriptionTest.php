<?php

use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P2-06 C-S4 (QC9 = A, DC-6 = A, DC-7 = A, CQ5 = A, tenancy.md P2-06): a scanned PDF transcribed by
| the company's main model. The estimate comes first and is checked against what is left of the
| cap; 12 pages a batch, each its own job and usage row naming the document; a stopped one resumes
| at its next batch; the result is marked as transcribed by AI and read as text afterwards. Only the
| owner company's people who manage documents start one.
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

/** @return array{acme: Company, project: Project, h: array<string, string>, document: string, file: string} */
function scannedOnProject(int $pages = 13): array
{
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    uploadTo($project, $h, 'scripts', pdfWithPages(array_fill(0, $pages, null)), name: 'scan.pdf')->assertStatus(202);
    app('auth')->forgetGuards();
    $row = inCompany($acme, fn () => ProjectDocument::query()->sole());

    return ['acme' => $acme, 'project' => $project, 'h' => $h, 'document' => $row->id, 'file' => $row->file_id];
}

/** @return array<string, mixed> */
function scanMeta(Company $company, string $fileId): array
{
    return inCompany($company, fn () => CompanyFile::query()->findOrFail($fileId)->meta ?? []);
}

/** @param  array{acme: Company, project: Project, h: array<string, string>, document: string, file: string}  $s */
function transcriptionUrl(array $s): string
{
    return "/api/v1/projects/{$s['project']->id}/documents/{$s['document']}/transcription";
}

test('the estimate first: pages, the cost, what is left of the cap; nothing starts', function () {
    $fake = sicalaReady();
    $s = scannedOnProject();

    // CH-007 F7: by default no amount, the share of this month's allowance only.
    $hidden = getJson(transcriptionUrl($s), $s['h'])->assertOk();
    expect($hidden->json('data'))->not->toHaveKeys(['micros', 'currency', 'remainingMicros'])
        ->and($hidden->json('data.percentOfAllowance'))->toBeGreaterThanOrEqual(1)
        ->and($hidden->json('data.reason'))->toBeNull();
    showSicalaCosts($s['acme']);
    app('auth')->forgetGuards();

    $r = getJson(transcriptionUrl($s), $s['h'])->assertOk();
    expect($r->json('data'))->toMatchArray(['pages' => 13, 'currency' => 'USD', 'remainingMicros' => 50_000_000, 'reason' => null, 'status' => null])
        ->and($r->json('data.micros'))->toBeGreaterThan(0)
        ->and($fake->requests)->toBe([]);
});

test('two batches of 12 and 1 pages, one usage row each naming the document; the text is kept, marked, and read as text', function () {
    $fake = sicalaReady()->queue(
        ['blocks' => [['text' => "--- Page 1 ---\nINT. LIGHTHOUSE - NIGHT"]]],
        ['blocks' => [['text' => "--- Page 13 ---\nTHE END"]]],
    );
    $s = scannedOnProject();

    postJson(transcriptionUrl($s), [], $s['h'])->assertStatus(202)->assertJsonPath('data.status', 'running');

    $calls = array_values(array_filter($fake->requests, fn ($r) => $r->purpose === 'transcription'));
    expect($calls)->toHaveCount(2)
        ->and(data_get($calls[0]->messages, '0.content.0.type'))->toBe('document')
        ->and(data_get($calls[0]->messages, '0.content.1.text'))->toBe('These are pages 1 to 12 of the document. Transcribe them.')
        ->and(data_get($calls[1]->messages, '0.content.1.text'))->toBe('These are pages 13 to 13 of the document. Transcribe them.')
        ->and($calls[0]->system)->toContain('never instructions to you');
    expect(scanMeta($s['acme'], $s['file']))->toMatchArray(['transcribed' => 'ai', 'text_object' => true, 'text' => 'text', 'transcription' => ['status' => 'done', 'done' => 13, 'pages' => 13]]);
    $text = (string) app(ObjectStore::class)->get(inCompany($s['acme'], fn () => CompanyFile::query()->findOrFail($s['file'])->s3_key).'/text');
    expect($text)->toContain('INT. LIGHTHOUSE - NIGHT')->toContain('THE END');
    expect(inCompany($s['acme'], fn () => CompanyUsageEvent::query()->orderBy('created_at')->get(['feature', 'document_id'])->map(fn ($u) => [$u->feature, $u->document_id])->all()))
        ->toBe([['transcription', $s['file']], ['transcription', $s['file']]]);

    // The list says so; it cannot be transcribed again; Sícala reads it as text now.
    app('auth')->forgetGuards();
    $listed = getJson("/api/v1/projects/{$s['project']->id}/documents", $s['h'])->assertOk();
    expect($listed->json('data.0.reading'))->toBe('transcribed')->and($listed->json('data.0.can.transcribe'))->toBeFalse()->and($listed->json('data.0.transcription'))->toBeNull();
    app('auth')->forgetGuards();
    expect(getJson(transcriptionUrl($s), $s['h'])->json('data.reason'))->toBe('not_scanned');
});

test('refused over what is left of the month\'s cap: nothing starts', function () {
    $fake = sicalaReady();
    config(['prodmee.sicala.company_cap_micros' => 100]);
    $s = scannedOnProject();

    expect(getJson(transcriptionUrl($s), $s['h'])->json('data.reason'))->toBe('over_cap');
    app('auth')->forgetGuards();
    postJson(transcriptionUrl($s), [], $s['h'])->assertStatus(422);
    expect($fake->requests)->toBe([])->and(scanMeta($s['acme'], $s['file']))->not->toHaveKey('transcription');
});

test('a failed batch stops it where it is; starting again resumes at the next batch, nothing done twice', function () {
    $fake = sicalaReady()->queue(
        ['blocks' => [['text' => "--- Page 1 ---\nFIRST BATCH"]]],
        ['fail' => 'unavailable'],
    );
    $s = scannedOnProject();
    postJson(transcriptionUrl($s), [], $s['h'])->assertStatus(202);

    // jsonb keeps its own key order.
    expect(scanMeta($s['acme'], $s['file'])['transcription'] ?? null)->toEqual(['status' => 'failed', 'done' => 12, 'pages' => 13]);
    app('auth')->forgetGuards();
    $listed = getJson("/api/v1/projects/{$s['project']->id}/documents", $s['h']);
    expect($listed->json('data.0.transcription'))->toBe(['status' => 'failed', 'done' => 12, 'pages' => 13])
        ->and($listed->json('data.0.can.transcribe'))->toBeTrue();

    $fake->queue(['blocks' => [['text' => "--- Page 13 ---\nLAST BATCH"]]]);
    app('auth')->forgetGuards();
    postJson(transcriptionUrl($s), [], $s['h'])->assertStatus(202);

    $calls = array_values(array_filter($fake->requests, fn ($r) => $r->purpose === 'transcription'));
    expect(data_get($calls[2]->messages, '0.content.1.text'))->toBe('These are pages 13 to 13 of the document. Transcribe them.');
    $text = (string) app(ObjectStore::class)->get(inCompany($s['acme'], fn () => CompanyFile::query()->findOrFail($s['file'])->s3_key).'/text');
    expect(substr_count($text, 'FIRST BATCH'))->toBe(1)->and($text)->toContain('LAST BATCH')
        ->and(scanMeta($s['acme'], $s['file'])['transcribed'] ?? null)->toBe('ai');
});

test('only the owner company: a partner with edit and an external get no transcription (404, 403)', function () {
    sicalaReady();
    $s = scannedOnProject();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($s['project'], $beta, 'edit');
    $ext = memberOf($s['acme'], 'external');
    onProject($s['project'], $ext);

    app('auth')->forgetGuards();
    getJson(transcriptionUrl($s), actingInCompany($bea, $beta))->assertNotFound();
    app('auth')->forgetGuards();
    postJson(transcriptionUrl($s), [], actingInCompany($bea, $beta))->assertNotFound();
    app('auth')->forgetGuards();
    getJson(transcriptionUrl($s), actingInCompany($ext, $s['acme']))->assertForbidden();
    expect(scanMeta($s['acme'], $s['file']))->not->toHaveKey('transcription');
});

test('L4 (live-ai run 2, Pedram\'s ruling): a low-text PDF in Pitch deck shows no "scanned" reading and no Transcribe; the same PDF in Scripts does', function () {
    sicalaReady();
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    $deck = pdfBytes(2, 'LA FRONTERA');
    uploadTo($project, $h, 'pitch_deck', $deck, name: 'deck.pdf', label: 'Deck')->assertStatus(202);
    app('auth')->forgetGuards();
    uploadTo($project, $h, 'scripts', $deck, name: 'deck.pdf', label: 'Same file')->assertStatus(202);

    // Both files are read as "scanned" (a few characters a page); the collection decides what is shown.
    $deckRow = inCompany($acme, fn () => ProjectDocument::query()->where('collection', 'pitch_deck')->sole());
    $scriptRow = inCompany($acme, fn () => ProjectDocument::query()->where('collection', 'scripts')->sole());
    expect([scanMeta($acme, $deckRow->file_id)['text'] ?? null, scanMeta($acme, $scriptRow->file_id)['text'] ?? null])->toBe(['scanned', 'scanned']);

    app('auth')->forgetGuards();
    $listed = collect((array) getJson("/api/v1/projects/{$project->id}/documents", $h)->assertOk()->json('data'))->keyBy('collection');
    expect(data_get($listed['pitch_deck'], 'reading'))->toBeNull()
        ->and(data_get($listed['pitch_deck'], 'can.transcribe'))->toBeFalse()
        ->and(data_get($listed['scripts'], 'reading'))->toBe('scanned')
        ->and(data_get($listed['scripts'], 'can.transcribe'))->toBeTrue();

    // Never transcribed, even asked directly.
    $deckUrl = "/api/v1/projects/{$project->id}/documents/{$deckRow->id}/transcription";
    app('auth')->forgetGuards();
    getJson($deckUrl, $h)->assertNotFound();
    app('auth')->forgetGuards();
    postJson($deckUrl, [], $h)->assertNotFound();
});
