<?php

use App\Domain\Sicala\Provider\ProviderFailed;
use App\Domain\Slate\Models\ProjectDocument;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\postJson;

afterEach(fn () => clearStoragePrefixes('company-files/'));

/*
| F2 (P1-06 review): the streamed events are a contract outside the OpenAPI spec. The one shared
| fixture, contracts/sicala-stream-events.json, lists every event and its exact fields. This test
| drives the real routes through every event the server can send and checks each against the
| fixture: no event the fixture does not list, no field missing or added, every value of the
| listed type, and every listed event seen at least once. The web side is
| web/src/api/sicalaStream.spec.ts, against the same file.
*/

/** @return array<string, array{fields: array<string, string>, example: array<string, mixed>}> */
function streamContract(): array
{
    $json = file_get_contents(base_path('../contracts/sicala-stream-events.json'));
    $data = is_string($json) ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : null;
    assert(is_array($data) && is_array($data['events'] ?? null));

    /** @var array<string, array{fields: array<string, string>, example: array<string, mixed>}> */
    return $data['events'];
}

/**
 * The events of a stream as sent, with JSON objects kept as objects (so `{}` and `[]` differ).
 *
 * @param  TestResponse<Response>  $response
 * @return list<array{event: string, data: mixed}>
 */
function rawStreamEvents(TestResponse $response): array
{
    $events = [];
    foreach (preg_split('/\n\n/', $response->streamedContent()) ?: [] as $chunk) {
        $event = null;
        $data = null;
        foreach (explode("\n", trim($chunk)) as $line) {
            if (str_starts_with($line, 'event: ')) {
                $event = substr($line, 7);
            } elseif (str_starts_with($line, 'data: ')) {
                $data = json_decode(substr($line, 6), false, flags: JSON_THROW_ON_ERROR);
            }
        }
        if ($event !== null) {
            $events[] = ['event' => $event, 'data' => $data];
        }
    }

    return $events;
}

/** Whether a decoded JSON value is of a contract type. */
function ofContractType(mixed $value, string $type): bool
{
    return match ($type) {
        'string' => is_string($value),
        'string|null' => is_string($value) || $value === null,
        'object<string>' => $value instanceof stdClass
            && array_filter((array) $value, fn (mixed $v) => ! is_string($v)) === [],
        'list<object<string>>' => is_array($value) && array_is_list($value)
            && array_filter($value, fn (mixed $v) => ! ofContractType($v, 'object<string>')) === [],
        // P2-06 (DC-9): null, or exactly {route, params, label}.
        'link|null' => $value === null || ($value instanceof stdClass
            && array_keys(get_object_vars($value)) === ['route', 'params', 'label']
            && is_string($value->route) && is_string($value->label) && ofContractType($value->params, 'object<string>')),
        default => throw new RuntimeException("Unknown contract type {$type}"),
    };
}

/**
 * Every problem with one event, against the contract (empty when it matches).
 *
 * @param  array<string, array{fields: array<string, string>, example: array<string, mixed>}>  $contract
 * @return list<string>
 */
function contractProblems(array $contract, string $event, mixed $data): array
{
    if (! isset($contract[$event])) {
        return ["{$event}: not in contracts/sicala-stream-events.json"];
    }
    if (! $data instanceof stdClass) {
        return ["{$event}: data is not a JSON object"];
    }
    $fields = $contract[$event]['fields'];
    $sent = get_object_vars($data);
    $problems = [];
    foreach (array_diff(array_keys($sent), array_keys($fields)) as $extra) {
        $problems[] = "{$event}: field {$extra} is not in the contract";
    }
    foreach ($fields as $field => $type) {
        if (! array_key_exists($field, $sent)) {
            $problems[] = "{$event}: field {$field} is missing";
        } elseif (! ofContractType($sent[$field], $type)) {
            $problems[] = "{$event}: field {$field} is not {$type}";
        }
    }

    return $problems;
}

test('the contract file is well formed: every example matches its own fields', function () {
    $contract = streamContract();
    expect(array_keys($contract))->toBe(['message.start', 'text.delta', 'tool.status', 'tool.proposal', 'tool.result', 'conversation.title', 'documents.not_sent', 'documents.cut', 'error', 'message.end']);
    foreach ($contract as $event => $spec) {
        $example = json_decode((string) json_encode($spec['example']), false);
        expect(contractProblems($contract, $event, $example))->toBe([]);
    }
});

test('the server streams exactly the events and fields of the shared contract, and every one of them', function () {
    $contract = streamContract();
    $fake = sicalaReady()->queue(
        // 1. A read tool, then text: message.start, tool.status, text.delta, conversation.title, message.end.
        ['blocks' => [['tool' => 'list_team_members', 'input' => []]]],
        ['blocks' => [['text' => 'Here is your team.']]],
        // 2. A write tool: tool.proposal.
        ['blocks' => [['text' => 'I can invite her.'], ['tool' => 'invite_member', 'input' => ['email' => 'lucia@example.test', 'name' => 'Lucía Pérez', 'role' => 'member']]]],
        // 3. After the confirm: tool.result, message.start (no message id), text.
        ['blocks' => [['text' => 'Done: Lucía is invited.']]],
    );
    $company = makeCompany(['name' => 'Acme']);
    $admin = memberOf($company, 'admin');
    $headers = actingInCompany($admin, $company);
    $id = sicalaConversation($headers, '/api/v1/company/sicala');
    // A streamed body runs when it is read, so each stream is read before the next request.
    $events = [];
    $read = function (TestResponse $response) use (&$events): TestResponse {
        $events = [...$events, ...rawStreamEvents($response->assertOk())];

        return $response;
    };
    $send = fn (string $text) => $read(postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => $text], $headers));

    $send('Who is on my team?');
    $proposal = $send('Invite Lucía as a member');
    $read(postJson('/api/v1/company/sicala/tool-runs/'.proposalRunId($proposal).'/confirm', [], $headers));
    // P2-03: a document over the turn's page budget: documents.not_sent.
    config(['prodmee.sicala.documents.max_pages' => 0]);
    $project = makeProject($company, ['people' => [$admin]]);
    app('auth')->forgetGuards();
    uploadTo($project, $headers, 'pitch_deck', pdfBytes(), name: 'deck.pdf')->assertStatus(202);
    $document = inCompany($company, fn () => ProjectDocument::query()->valueOrFail('id'));
    $fake->queue(['blocks' => [['text' => 'I could not read it.']]]);
    app('auth')->forgetGuards();
    $read(postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Read this', 'projectId' => $project->id, 'documentIds' => [$document]], $headers));
    // Re-walk fix X4: a text document longer than the cap is sent in part: documents.cut.
    config(['prodmee.sicala.documents.text_max_chars' => 10]);
    app('auth')->forgetGuards();
    uploadTo($project, $headers, 'budget', "item,amount\nCast,100\n", 'text/csv', 'budget.csv')->assertStatus(202);
    $csv = inCompany($company, fn () => ProjectDocument::query()->where('collection', 'budget')->valueOrFail('id'));
    $fake->queue(['blocks' => [['text' => 'I read the start.']]]);
    app('auth')->forgetGuards();
    $read(postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'And this', 'projectId' => $project->id, 'documentIds' => [$csv]], $headers));
    // 4. A provider failure: error.
    $fake->failWith = new ProviderFailed('unavailable');
    $send('Again?');

    $seen = [];
    $problems = [];
    foreach ($events as $e) {
        $seen[$e['event']] = true;
        $problems = [...$problems, ...contractProblems($contract, $e['event'], $e['data'])];
    }

    expect($problems)->toBe([])
        // Every event in the contract is really sent: a removed event fails here too.
        ->and(array_values(array_diff(array_keys($contract), array_keys($seen))))->toBe([]);
});

test('the checker itself catches an added, a missing and a mistyped field, and an unknown event', function () {
    $contract = streamContract();
    $decode = fn (string $json): mixed => json_decode($json, false);

    expect(contractProblems($contract, 'message.end', $decode('{"status":"idle","extra":1}')))->toBe(['message.end: field extra is not in the contract'])
        ->and(contractProblems($contract, 'message.end', $decode('{}')))->toBe(['message.end: field status is missing'])
        ->and(contractProblems($contract, 'tool.proposal', $decode('{"runId":"r","tool":"t","summary":[]}')))->toBe(['tool.proposal: field summary is not object<string>'])
        ->and(contractProblems($contract, 'tool.started', $decode('{}')))->toBe(['tool.started: not in contracts/sicala-stream-events.json']);
});
