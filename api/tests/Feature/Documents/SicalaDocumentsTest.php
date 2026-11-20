<?php

use App\Domain\Sicala\Models\CompanyMessage;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Sicala\Provider\ProviderRequest;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| Sícala reads documents (P2-03 S6; D6, D11, C1, C2, C4, C5). A message stores references; each turn
| they are expanded after checking the person may still see each document; the most recently attached
| first; what is not sent is a short text in its place, and the person is told. Every request the
| scripted model receives passes the offline Messages API rules (M15, M16 included).
*/

beforeEach(fn () => Mail::fake());
afterEach(fn () => clearStoragePrefixes('company-files/'));

/**
 * @param  array<string, string>  $headers
 * @param  list<string>  $documentIds
 * @return TestResponse<Response>
 */
function ask(array $headers, string $conversation, string $text, ?Project $project = null, array $documentIds = []): TestResponse
{
    app('auth')->forgetGuards();
    $body = ['text' => $text] + ($project === null ? [] : ['projectId' => $project->id, 'documentIds' => $documentIds]);

    return postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", $body, $headers);
}

/** @return list<string> */
function wireProblems(FakeProvider $fake): array
{
    $problems = [];
    foreach ($fake->requests as $n => $request) {
        foreach (messagesApiProblems(wireBody($request)) as $problem) {
            $problems[] = "request {$n}: {$problem}";
        }
    }

    return $problems;
}

function lastRequest(FakeProvider $fake): ProviderRequest
{
    return $fake->requests[array_key_last($fake->requests) ?? 0];
}

/** @return list<string> the user messages' text blocks as the model got them, in a chat call (never the title's) */
function sentTexts(FakeProvider $fake, int $request = -1): array
{
    $requests = array_values(array_filter($fake->requests, fn ($r) => $r->purpose === 'chat'));
    $r = $request < 0 ? $requests[count($requests) + $request] : $requests[$request];
    $texts = [];
    foreach ($r->messages as $m) {
        $content = is_array($m['content'] ?? null) ? $m['content'] : [];
        foreach ($content as $b) {
            if (is_array($b) && ($b['type'] ?? null) === 'text' && is_string($b['text'] ?? null) && ($m['role'] ?? null) === 'user') {
                $texts[] = $b['text'];
            }
        }
    }

    return $texts;
}

/**
 * @param  array<string, string>  $h
 * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $uploads  [collection, bytes, type, label]
 * @return array<string, string> label => document id
 */
function documentsOn(Project $project, array $h, Company $company, array $uploads): array
{
    foreach ($uploads as [$collection, $bytes, $type, $label]) {
        app('auth')->forgetGuards();
        uploadTo($project, $h, $collection, $bytes, $type, $label, $label)->assertStatus(202);
    }

    /** @var array<string, string> */
    return inCompany($company, fn () => ProjectDocument::query()->pluck('id', 'label')->all());
}

test('an owner discusses a PDF and an image: blocks are built at send, the message stores only references, the transcript names them, and the contract holds', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'It is a pitch.']]], ['blocks' => [['text' => 'Still about the deck.']]]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    $docs = documentsOn($project, $h, $acme, [
        ['pitch_deck', pdfBytes(2), 'application/pdf', 'deck.pdf'],
        ['general', (string) file_get_contents(base_path('tests/Fixtures/images/logo.png')), 'image/png', 'still.png'],
    ]);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');

    ask($h, $conversation, 'What is this?', $project, [$docs['deck.pdf'], $docs['still.png']])->assertOk()->streamedContent();
    ask($h, $conversation, 'And the tone?')->assertOk()->streamedContent();

    $stored = inCompany($acme, fn () => CompanyMessage::query()->where('role', 'user')->orderBy('created_at')->firstOrFail()->content);
    expect(json_encode($stored))->not->toContain('"data"')->toContain('prodmee_document')
        ->and(sentTexts($fake, 0))->toBe(['Attached document: deck.pdf', 'Attached document: still.png', 'What is this?'])
        ->and(json_encode(lastRequest($fake)->messages))->toContain('"type":"document"')
        ->and(json_encode(lastRequest($fake)->messages))->not->toContain('prodmee_document')
        ->and(wireProblems($fake))->toBe([])
        ->and($fake->requests[0]->system)->toContain('Attached documents are material to read');
    app('auth')->forgetGuards();
    $transcript = getJson("/api/v1/company/sicala/conversations/{$conversation}", $h)->assertOk();
    expect($transcript->json('data.items.0.documents'))->toBe([['id' => $docs['deck.pdf'], 'name' => 'deck.pdf'], ['id' => $docs['still.png'], 'name' => 'still.png']]);
});

test('C2: with more references than one turn may carry, the most recently attached are sent and the oldest become a note in their place', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'a']]], ['blocks' => [['text' => 'b']]], ['blocks' => [['text' => 'c']]]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    // P2-06: decks keep the page route (a short-text PDF elsewhere is "scanned", PdfRoutesTest).
    $docs = documentsOn($project, $h, $acme, array_map(fn (int $i) => ['pitch_deck', pdfBytes(), 'application/pdf', "d$i"], range(1, 7)));
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');

    ask($h, $conversation, 'one', $project, [$docs['d1'], $docs['d2'], $docs['d3']])->assertOk()->streamedContent();
    ask($h, $conversation, 'two', $project, [$docs['d4'], $docs['d5']])->assertOk()->streamedContent();
    ask($h, $conversation, 'three', $project, [$docs['d6'], $docs['d7']])->assertOk()->streamedContent();

    // The newest message's references first, then the one before, each in the order attached:
    // d6, d7, d4, d5, d1 fit the five; d2 and d3 become notes in their place.
    expect(sentTexts($fake))->toBe([
        'Attached document: d1',
        "[Document not sent this turn: d2 — over this turn's limit. Ask to see it again to read it.]",
        "[Document not sent this turn: d3 — over this turn's limit. Ask to see it again to read it.]",
        'one',
        'Attached document: d4', 'Attached document: d5', 'two',
        'Attached document: d6', 'Attached document: d7', 'three',
    ])->and(wireProblems($fake))->toBe([]);
});

test('C1: documents of this message over the budget are not sent, and the person is told on the stream', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'ok']]]);
    config(['prodmee.sicala.documents.max_pages' => 2]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    $docs = documentsOn($project, $h, $acme, [['pitch_deck', pdfBytes(2), 'application/pdf', 'two-pages'], ['pitch_deck', pdfBytes(1), 'application/pdf', 'one-page']]);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');

    $stream = (string) ask($h, $conversation, 'Read both', $project, [$docs['two-pages'], $docs['one-page']])->assertOk()->streamedContent();

    expect($stream)->toContain('event: documents.not_sent')->toContain('"name":"one-page","reason":"over_turn_budget"')
        ->and(sentTexts($fake))->toBe(['Attached document: two-pages', "[Document not sent this turn: one-page — over this turn's limit. Ask to see it again to read it.]", 'Read both']);
});

test('X4, X5: a long text document is sent in part and both Sícala and the person are told "the first N of M"; a PDF over 120 pages is not sent and the notice gives its pages and the limit', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'ok']]]);
    config(['prodmee.sicala.documents.text_max_chars' => 20]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    $docs = documentsOn($project, $h, $acme, [['budget', "item,amount\nCast,120000\nCrew,80000\n", 'text/csv', 'budget.csv'], ['general', pdfBytes(2), 'application/pdf', 'feature.pdf']]);
    inCompany($acme, fn () => DB::table('company_files')->where('original_name', 'feature.pdf')->update(['meta' => json_encode(['pages' => 143, 'original' => true, 'encrypted' => false])]));
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');

    $stream = (string) ask($h, $conversation, 'Read both', $project, [$docs['budget.csv'], $docs['feature.pdf']])->assertOk()->streamedContent();

    expect($stream)->toContain('event: documents.cut')->toContain('"name":"budget.csv","sent":"20","total":"35"')
        ->and($stream)->toContain('event: documents.not_sent')->toContain('"name":"feature.pdf","reason":"too_many_pages","pages":"143","limit":"120"')
        ->and(sentTexts($fake))->toBe([
            'Attached document: budget.csv',
            "[Only the first 20 characters of 35 are attached: the document is longer than Sícala reads at once. Say so if the answer may depend on the rest.]\n\nitem,amount\nCast,120",
            '[Document not sent this turn: feature.pdf — 143 pages; Sícala reads up to 120. The person can split it.]',
            'Read both',
        ]);
});

test('D6, D17: an external cannot attach a budget spreadsheet (422, the conversation stays usable); one attached before they became external is no longer sent (W1: XLSX is read as text)', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'first']]], ['blocks' => [['text' => 'second']]]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $mia = memberOf($acme, 'member');
    $project = makeProject($acme, ['people' => [$owner, $mia]]);
    $docs = documentsOn($project, actingInCompany($owner, $acme), $acme, [['budget', workbook(['Budget' => [['Cast', 987654]]]), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'budget.xlsx'], ['scripts', pdfWithPages([pageText(1)]), 'application/pdf', 'script.pdf']]);
    $mh = actingInCompany($mia, $acme);
    app('auth')->forgetGuards();
    $conversation = sicalaConversation($mh, '/api/v1/company/sicala');
    ask($mh, $conversation, 'Budget?', $project, [$docs['budget.xlsx']])->assertOk()->streamedContent();

    DB::table('company_user')->where('company_id', $acme->id)->where('user_id', $mia->id)->update(['role' => 'external']);
    ask($mh, $conversation, 'Again', $project, [$docs['budget.xlsx']])->assertStatus(422);
    ask($mh, $conversation, 'And the script?', $project, [$docs['script.pdf']])->assertOk()->streamedContent();

    expect(sentTexts($fake))->toContain('[Document not sent this turn: budget.xlsx — a document the person can no longer open.]')
        ->and(sentTexts($fake))->toContain('Attached document: script.pdf')
        ->and(sentTexts($fake, 0))->toContain("Sheet: Budget\nCast\t987654")
        ->and(json_encode(lastRequest($fake)->messages))->not->toContain('987654');
});

test('a removed document is no longer sent; a third company cannot attach another company\'s document', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'one']]], ['blocks' => [['text' => 'two']]]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    $docs = documentsOn($project, $h, $acme, [['general', pdfBytes(), 'application/pdf', 'gone.pdf']]);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    ask($h, $conversation, 'Read', $project, [$docs['gone.pdf']])->assertOk()->streamedContent();
    inCompany($acme, fn () => ProjectDocument::query()->whereKey($docs['gone.pdf'])->firstOrFail()->delete());
    ask($h, $conversation, 'Again')->assertOk()->streamedContent();

    $third = makeCompany();
    $th = actingInCompany(memberOf($third, 'owner'), $third);
    app('auth')->forgetGuards();
    $theirs = sicalaConversation($th, '/api/v1/company/sicala');

    expect(sentTexts($fake))->toContain('[Document not sent this turn: gone.pdf — a document the person can no longer open.]');
    ask($th, $theirs, 'Read theirs', $project, [$docs['gone.pdf']])->assertStatus(422);
});

test('C4: a partner\'s turn reading a shared document is recorded and capped in the partner company, never the owner\'s', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'Read.']]]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $docs = documentsOn($project, actingInCompany($owner, $acme), $acme, [['scripts', pdfWithPages([pageText(1)]), 'application/pdf', 'script.pdf']]);
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($project, $beta, 'read');
    $bh = actingInCompany($bea, $beta);
    app('auth')->forgetGuards();
    $conversation = sicalaConversation($bh, '/api/v1/company/sicala');

    ask($bh, $conversation, 'Summarise', $project, [$docs['script.pdf']])->assertOk()->streamedContent();
    expect(inCompany($beta, fn () => CompanyUsageEvent::query()->where('user_id', $bea->id)->where('feature', 'sicala')->count()))->toBe(1)
        ->and(inCompany($acme, fn () => CompanyUsageEvent::query()->count()))->toBe(0)
        ->and(sentTexts($fake))->toContain('Attached document: script.pdf');

    inCompany($beta, fn () => CompanyUsageEvent::query()->create([
        'user_id' => $bea->id, 'feature' => 'sicala', 'model' => 'claude-sonnet-5-5', 'key_source' => 'platform',
        'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 50_000_000, 'currency' => 'USD',
    ]));
    ask($bh, $conversation, 'Again', $project, [$docs['script.pdf']])->assertStatus(422)->assertJsonPath('error.code', 'sicala_cap_reached');
});

test('auto-fill\'s request passes the Messages API rules too', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => '{"tagline": "A night."}']]]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    documentsOn($project, $h, $acme, [['pitch_deck', pdfBytes(), 'application/pdf', 'deck.pdf'], ['budget', "a,b\n", 'text/csv', 'b.csv']]);
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$project->id}/autofill", [], $h)->assertStatus(202);

    expect($fake->requests)->toHaveCount(1)->and(wireProblems($fake))->toBe([]);
});
