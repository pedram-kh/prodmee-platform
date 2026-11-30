<?php

use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Sicala\Services\DocumentBlocks;
use App\Domain\Sicala\Services\DocumentCost;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Tenancy\Models\Company;

/*
| P2-06 C-S4 (D-C4, DC-5, DC-8, DC-11, C7, QC10 = A): how a PDF read by the worker reaches the model.
| With text it goes as text, whole, past 120 pages; a mixed one names its pages without text; a
| transcribed one says so; the Pitch deck keeps the page route; a scanned PDF is "scanned" and a
| password-protected one "protected", neither sent. The cost note is "large" over 30 pages or
| 50,000 characters, with the model's own (long-prompt) prices.
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

/**
 * @param  list<array{0: DocumentFacts, 1: string}>  $docs  [facts, collection]
 * @return array{sent: list<string>, skipped: array<string, string>, blocks: list<array<string, mixed>>}
 */
function routed(array $docs): array
{
    $list = array_map(fn (array $d) => ['id' => $d[0]->id, 'title' => (string) $d[0]->originalName, 'file' => $d[0], 'collection' => $d[1]], $docs);
    $s = app(DocumentBlocks::class)->build($list, 5);
    $names = array_column($list, 'title', 'id');
    $skipped = [];
    foreach ($s->skipped as $k) {
        $skipped[$k['name']] = $k['reason'];
    }

    return ['sent' => array_map(fn (string $id) => $names[$id], $s->sent), 'skipped' => $skipped, 'blocks' => $s->blocks];
}

/**
 * @param  array<string, string>  $h
 * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $uploads  [collection, bytes, type, label]
 * @return array<string, string> label => document id
 */
function pdfDocumentsOn(Project $project, array $h, Company $company, array $uploads): array
{
    foreach ($uploads as [$collection, $bytes, $type, $label]) {
        app('auth')->forgetGuards();
        uploadTo($project, $h, $collection, $bytes, $type, $label, $label)->assertStatus(202);
    }

    /** @var array<string, string> */
    return inCompany($company, fn () => ProjectDocument::query()->pluck('id', 'label')->all());
}

/** @return list<string> the user messages' text blocks of the last chat call */
function chatTexts(FakeProvider $fake): array
{
    $requests = array_values(array_filter($fake->requests, fn ($r) => $r->purpose === 'chat'));
    $texts = [];
    foreach ($requests[count($requests) - 1]->messages as $m) {
        foreach (is_array($m['content'] ?? null) ? $m['content'] : [] as $b) {
            if (is_array($b) && ($b['type'] ?? null) === 'text' && is_string($b['text'] ?? null) && ($m['role'] ?? null) === 'user') {
                $texts[] = $b['text'];
            }
        }
    }

    return $texts;
}

/** @param  list<array<string, mixed>>  $blocks */
function blockText(array $blocks, int $i): string
{
    $text = $blocks[$i]['text'] ?? null;

    return is_string($text) ? $text : '';
}

function storedPdf(Company $company, string $bytes, string $name): DocumentFacts
{
    return storedDocument($company, $bytes, 'application/pdf', $name);
}

test('a PDF with text is read whole as text, past 120 pages; the Pitch deck keeps the page route', function () {
    $acme = makeCompany();
    $long = storedPdf($acme, pdfWithPages(array_map(fn (int $n) => pageText($n), range(1, 130))), 'feature.pdf');

    $asScript = routed([[$long, 'scripts']]);
    $asDeck = routed([[$long, 'pitch_deck']]);

    expect($asScript['sent'])->toBe(['feature.pdf'])
        ->and($asScript['blocks'][1]['type'])->toBe('text')
        ->and(blockText($asScript['blocks'], 1))->toContain('Page 1 The keeper')->toContain('Page 130 The keeper')
        // A deck is read as pages with pictures, so 130 pages are over its 120.
        ->and($asDeck['skipped'])->toBe(['feature.pdf' => 'too_many_pages']);
});

test('mixed names its pages without text; scanned and protected are not sent (C7); a transcribed one says so', function () {
    $acme = makeCompany();
    $mixed = storedPdf($acme, pdfWithPages([pageText(1), null, pageText(3), null]), 'mixed.pdf');
    $scanned = storedPdf($acme, pdfWithPages([null, null, null]), 'scan.pdf');
    $locked = storedPdf($acme, (string) file_get_contents(base_path('tests/Fixtures/documents/protected.pdf')), 'locked.pdf');
    $transcribed = factsWith($mixed, ['transcribed' => true, 'reading' => 'text', 'pagesWithoutText' => [], 'originalName' => 'done.pdf']);

    $s = routed([[$mixed, 'scripts'], [$scanned, 'scripts'], [$locked, 'general'], [$transcribed, 'scripts']]);

    expect($s['sent'])->toBe(['mixed.pdf', 'done.pdf'])
        ->and($s['skipped'])->toBe(['scan.pdf' => 'scanned', 'locked.pdf' => 'protected'])
        ->and(blockText($s['blocks'], 1))->toStartWith('[Pages 2, 4 have no text layer (scanned) and were not read.')
        ->and(blockText($s['blocks'], 3))->toStartWith('[This text was transcribed by AI from a scanned PDF. It may contain mistakes.]');
});

test('Sícala and the person are told why a scanned or protected PDF was not read', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'ok']]]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    $docs = pdfDocumentsOn($project, $h, $acme, [
        ['scripts', pdfWithPages([null, null]), 'application/pdf', 'scan.pdf'],
        ['general', (string) file_get_contents(base_path('tests/Fixtures/documents/protected.pdf')), 'application/pdf', 'locked.pdf'],
    ]);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');

    app('auth')->forgetGuards();
    $stream = (string) Pest\Laravel\postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => 'Read both', 'projectId' => $project->id, 'documentIds' => [$docs['scan.pdf'], $docs['locked.pdf']]], $h)->assertOk()->streamedContent();

    expect($stream)->toContain('"name":"scan.pdf","reason":"scanned"')->toContain('"name":"locked.pdf","reason":"protected"')
        ->and(chatTexts($fake))->toContain('[Document not sent this turn: scan.pdf — a scanned PDF with no text layer; not read yet. It can be transcribed by AI on the project\'s documents (the person sees an estimate first).]')
        ->and(chatTexts($fake))->toContain('[Document not sent this turn: locked.pdf — a password-protected PDF; not read.]');
});

test('QC10: the cost note is "large" over 30 pages or 50,000 characters, not under; first and cached costs', function () {
    $acme = makeCompany();
    $thirty = storedPdf($acme, pdfWithPages(array_map(fn (int $n) => pageText($n), range(1, 30))), 'thirty.pdf');
    $more = storedPdf($acme, pdfWithPages(array_map(fn (int $n) => pageText($n), range(1, 31))), 'more.pdf');
    sicalaReady();
    $docs = fn (DocumentFacts $f) => [['id' => $f->id, 'title' => 'x', 'file' => $f, 'collection' => 'scripts']];

    $under = app(DocumentCost::class)->estimate($docs($thirty), 'claude-sonnet-5-5');
    $over = app(DocumentCost::class)->estimate($docs($more), 'claude-sonnet-5-5');
    $chars = app(DocumentCost::class)->estimate($docs(factsWith($thirty, ['textChars' => 50_001])), 'claude-sonnet-5-5');

    expect($under['large'])->toBeFalse()->and($under['pages'])->toBe(30)
        ->and($over['large'])->toBeTrue()->and($over['pages'])->toBe(31)
        ->and($chars['large'])->toBeTrue()
        ->and($over['firstMicros'])->toBeGreaterThan($over['cachedMicros'])->and($over['cachedMicros'])->toBeGreaterThan(0);
});

test('QC10: Haiku\'s long-prompt prices are used over 100,000 tokens', function () {
    sicalaReady();
    $pdf = storedPdf(makeCompany(), pdfWithPages([pageText(1)]), 'big.pdf');
    $doc = fn (int $chars) => [['id' => $pdf->id, 'title' => 'x', 'file' => factsWith($pdf, ['textChars' => $chars]), 'collection' => 'scripts']];

    // 400,000 characters are about 100,000 tokens; 400,004 are one token over the threshold.
    $at = app(DocumentCost::class)->estimate($doc(400_000), 'claude-haiku-5-5')['firstMicros'];
    config(['prodmee.sicala.documents.text_max_chars' => 500_000]);
    $over = app(DocumentCost::class)->estimate($doc(400_004), 'claude-haiku-5-5')['firstMicros'];

    expect($at)->toBe(10_000)   // 100,000 tokens at $0.10 a million
        ->and($over)->toBe(50_001); // 100,001 tokens at the long price, $0.50 a million (rounded up)
});

test('the panel\'s estimate route: the person\'s documents only, the not-read ones listed', function () {
    sicalaReady();
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    $docs = pdfDocumentsOn($project, $h, $acme, [
        ['scripts', pdfWithPages(array_map(fn (int $n) => pageText($n), range(1, 40))), 'application/pdf', 'long.pdf'],
        ['scripts', pdfWithPages([null]), 'application/pdf', 'scan.pdf'],
    ]);
    app('auth')->forgetGuards();

    $r = Pest\Laravel\postJson('/api/v1/company/sicala/documents/estimate', ['projectId' => $project->id, 'documentIds' => [$docs['long.pdf'], $docs['scan.pdf']]], $h)->assertOk();
    expect($r->json('data.large'))->toBeTrue()->and($r->json('data.pages'))->toBe(40)
        ->and($r->json('data.notRead'))->toBe([['id' => $docs['scan.pdf'], 'name' => 'scan.pdf', 'reason' => 'scanned']]);
    // CH-007 F7: by default no amount, the share of this month's allowance instead; shown on the flag.
    expect($r->json('data'))->not->toHaveKeys(['firstMicros', 'cachedMicros', 'currency'])
        ->and($r->json('data.percentOfAllowance'))->toBeGreaterThanOrEqual(1);
    showSicalaCosts($acme);
    app('auth')->forgetGuards();
    $shown = Pest\Laravel\postJson('/api/v1/company/sicala/documents/estimate', ['projectId' => $project->id, 'documentIds' => [$docs['long.pdf']]], $h)->assertOk();
    expect($shown->json('data.firstMicros'))->toBeGreaterThan(0)->and($shown->json('data.currency'))->toBe('USD');
    // The auto-fill estimate of the same project: the same rule (it carries the amounts now).
    app('auth')->forgetGuards();
    expect(Pest\Laravel\getJson("/api/v1/projects/{$project->id}/autofill/estimate", $h)->assertOk()->json('data'))->toHaveKeys(['firstMicros', 'percentOfAllowance']);

    // Another company's document: refused as the attach is (422).
    $other = makeCompany();
    $stranger = memberOf($other, 'owner');
    app('auth')->forgetGuards();
    Pest\Laravel\postJson('/api/v1/company/sicala/documents/estimate', ['projectId' => $project->id, 'documentIds' => [$docs['long.pdf']]], actingInCompany($stranger, $other))->assertStatus(422);
});

test('live-ai 12/2 (2026-11-24): what is sent for the two short live fixtures: the deck as a PDF (its few characters make it "scanned"), the script as its text', function () {
    $fake = sicalaReady();
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $h = actingInCompany($owner, $acme);

    $deckProject = makeProject($acme, ['people' => [$owner]]);
    uploadTo($deckProject, $h, 'pitch_deck', pdfBytes(1, 'LA FRONTERA, a thriller series. Logline: a prosecutor in Tijuana follows one thread too far.'), 'application/pdf', 'deck.pdf', 'deck.pdf')->assertStatus(202);
    $fake->queue(['blocks' => [['text' => '{}']]]);
    app('auth')->forgetGuards();
    Pest\Laravel\postJson("/api/v1/projects/{$deckProject->id}/autofill", [], $h)->assertStatus(202);
    $deck = $fake->requests[0]->messages[0]['content'] ?? null;
    assert(is_array($deck));
    $meta = inCompany($acme, fn () => CompanyFile::query()->where('collection', 'project_document')->sole()->meta);
    // Run 2 (L1): every word of the fixture is on the page (its one line used to run off at "Tijuana fo").
    expect($meta['text_chars'] ?? 0)->toBeGreaterThanOrEqual(mb_strlen('LA FRONTERA, a thriller series. Logline: a prosecutor in Tijuana follows one thread too far.'));
    expect($meta['text'] ?? null)->toBe('scanned')
        ->and(array_column($deck, 'type'))->toBe(['text', 'document', 'text'])
        ->and(data_get($deck, '1.source.type'))->toBe('base64')
        ->and(data_get($deck, '1.source.media_type'))->toBe('application/pdf');

    $scriptProject = makeProject($acme, ['people' => [$owner]]);
    app('auth')->forgetGuards();
    uploadTo($scriptProject, $h, 'scripts', pdfWithPages(['FARO - a thriller film. Logline: a lighthouse keeper refuses to leave the island when the storm comes. Tagline: The light stays on. Language: Spanish. '.str_repeat('The keeper climbs the stairs. ', 4)]), 'application/pdf', 'script.pdf', 'script.pdf')->assertStatus(202);
    $doc = inCompany($acme, fn () => ProjectDocument::query()->where('project_id', $scriptProject->id)->sole()->id);
    $fake->queue(['blocks' => [['text' => 'ok']]]);
    app('auth')->forgetGuards();
    $id = sicalaConversation($h, '/api/v1/company/sicala');
    app('auth')->forgetGuards();
    Pest\Laravel\postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Fill it in', 'projectId' => $scriptProject->id, 'documentIds' => [$doc]], $h)->assertOk()->streamedContent();
    // The turn's request (the first after auto-fill's); the title writer's comes after it.
    $sent = (string) json_encode($fake->requests[1]->messages, JSON_UNESCAPED_UNICODE);
    expect($sent)->toContain('Logline: a lighthouse keeper refuses to leave the island')
        ->toContain('Tagline: The light stays on. Language: Spanish.')
        ->and(str_contains($sent, '"type":"document"'))->toBeFalse();
});
