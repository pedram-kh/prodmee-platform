<?php

use App\Domain\Sicala\Conversations\Conversations;
use App\Domain\Sicala\Enums\MessageRole;
use App\Domain\Sicala\Models\CompanyConversation;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Sicala\Provider\ProviderRequest;
use App\Domain\Sicala\Support\ApiKey;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\postJson;

/*
| Walk fixes, items 2 and 4. Every kind of request Sícala can send is produced through the real
| routes on the scripted model, then put through the real adapter (wireBody) and checked against
| the Messages API rules that can be checked offline (tests/MessagesApi.php, M1–M14):
| first round; a tool round without and with arguments; after a rejection, a confirm and a
| superseded proposal; after a round that failed; after a proposal that expired; after a turn that
| crashed between the model's answer and the results; a history window that cuts a call off; and
| the title calls. The scripted model accepts anything, so this is where a malformed request fails.
*/

/**
 * Reads a stream (its body runs when read) and returns its event names.
 *
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function ran(TestResponse $response): array
{
    return sseNames($response->assertOk());
}

/**
 * Every rule broken by any request the fake recorded, labelled with the scenario.
 *
 * @return list<string>
 */
function problemsOf(FakeProvider $fake, string $scenario): array
{
    $problems = [];
    foreach ($fake->requests as $n => $request) {
        foreach (messagesApiProblems(wireBody($request)) as $problem) {
            $problems[] = "{$scenario}, request {$n} ({$request->purpose}): {$problem}";
        }
    }

    return $problems;
}

/** @return array{0: array<string, string>, 1: string, 2: Company} */
function companyConversation(): array
{
    $company = makeCompany(['name' => 'Acme Films']);
    $owner = memberOf($company, 'owner');
    memberOf($company, 'member', ['name' => 'Ana García']);
    $headers = actingInCompany($owner, $company);

    return [$headers, sicalaConversation($headers, '/api/v1/company/sicala'), $company];
}

/**
 * @param  array<string, string>  $headers
 * @return TestResponse<Response>
 */
function say(array $headers, string $id, string $text): TestResponse
{
    return postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => $text], $headers);
}

beforeEach(function () {
    Mail::fake();
});

test('first round, and a read tool without and with arguments, then the answer', function () {
    $fake = sicalaReady()->queue(
        ['blocks' => [['text' => 'Hello.']]],
        ['blocks' => [['tool' => 'get_my_profile']]], // no arguments: stored as []
        ['blocks' => [['tool' => 'list_team_members', 'input' => ['query' => 'Ana', 'limit' => 5]]]],
        ['blocks' => [['text' => 'Ana is on your team.']]],
    );
    [$headers, $id] = companyConversation();
    ran(say($headers, $id, 'Hi'));
    $names = ran(say($headers, $id, 'Who am I, and is Ana on my team?'));

    expect($names)->toContain('tool.status')
        ->and(count($fake->requests))->toBeGreaterThanOrEqual(5)
        ->and(problemsOf($fake, 'tools'))->toBe([]);
});

test('the Slate tools (P2-01, D8): a search with arguments and a project read, with the current project in the context', function () {
    [$headers, $id, $company] = companyConversation();
    $project = makeProject($company, ['title' => 'The Border', 'stage' => 'packaging']);
    $fake = sicalaReady()->queue(
        ['blocks' => [['tool' => 'search_projects', 'input' => ['query' => 'Border', 'stage' => 'packaging', 'limit' => 5]]]],
        ['blocks' => [['tool' => 'get_project', 'input' => ['projectId' => $project->id]]]],
        ['blocks' => [['text' => 'The Border is in Packaging.']]],
    );
    $names = ran(postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Where is The Border?', 'screen' => 'project', 'projectId' => $project->id], $headers));

    $offered = array_column($fake->requests[0]->tools, 'name');
    expect($names)->toContain('tool.status')
        ->and($offered)->toContain('search_projects')->toContain('get_project')
        ->and(problemsOf($fake, 'slate tools'))->toBe([]);
});

test('after a rejection, a confirm and a superseded proposal', function () {
    $invite = ['blocks' => [['text' => 'I can invite her.'], ['tool' => 'invite_member', 'input' => ['email' => 'lucia@example.test', 'name' => 'Lucía', 'role' => 'member']]]];
    $fake = sicalaReady()->queue(
        $invite, ['blocks' => [['text' => 'Not invited.']]],
        $invite, ['blocks' => [['text' => 'Invited.']]],
        $invite, ['blocks' => [['text' => 'All right, something else then.']]],
    );
    [$headers, $id] = companyConversation();

    $first = say($headers, $id, 'Invite Lucía');
    ran(postJson('/api/v1/company/sicala/tool-runs/'.proposalRunId($first).'/reject', [], $headers));
    $second = say($headers, $id, 'Invite her after all');
    ran(postJson('/api/v1/company/sicala/tool-runs/'.proposalRunId($second).'/confirm', [], $headers));
    proposalRunId(say($headers, $id, 'Invite her again'));
    // A new message while a proposal is open supersedes it: its result goes first in that message.
    ran(say($headers, $id, 'No, never mind'));

    expect(problemsOf($fake, 'proposals'))->toBe([]);
});

test('a round that fails leaves a history the next message can send (item 2)', function () {
    $fake = sicalaReady()->queue(
        ['blocks' => [['tool' => 'list_team_members']]],
        ['fail' => 'bad_request'],                       // round 2 fails after the tool ran
        ['blocks' => [['text' => 'Here is your team.']]], // the next message
    );
    [$headers, $id] = companyConversation();

    expect(ran(say($headers, $id, 'Who is on my team?')))->toContain('error');
    expect(ran(say($headers, $id, 'Try again')))->not->toContain('error')
        ->and(problemsOf($fake, 'failed round'))->toBe([]);
});

test('a turn that crashed between the model\'s answer and the results, and an expired proposal, still send valid histories (item 2)', function () {
    $fake = sicalaReady()->queue(
        ['blocks' => [['text' => 'Answer after the crash.']]],
        ['blocks' => [['tool' => 'invite_member', 'input' => ['email' => 'lucia@example.test', 'name' => 'Lucía', 'role' => 'member']]]],
        ['blocks' => [['text' => 'Answer after the expiry.']]],
    );
    [$headers, $id, $company] = companyConversation();

    // A crash after the assistant's tool call was stored and before its results: what is left.
    inCompany($company, function () use ($id): void {
        $conversation = CompanyConversation::query()->findOrFail($id);
        $conversations = app(Conversations::class);
        $conversations->addMessage($conversation, MessageRole::User, [['type' => 'text', 'text' => 'Who is on my team?']]);
        $conversations->addMessage($conversation, MessageRole::Assistant, [['type' => 'tool_use', 'id' => 'toolu_crashed', 'name' => 'list_team_members', 'input' => []]]);
    });
    ran(say($headers, $id, 'Hello again'));

    // A proposal that expires: confirming it is refused, and no result is stored for it.
    $proposal = say($headers, $id, 'Invite Lucía');
    $runId = proposalRunId($proposal);
    Carbon::setTestNow(now()->addMinutes(31));
    postJson("/api/v1/company/sicala/tool-runs/{$runId}/confirm", [], $headers)->assertStatus(409);
    ran(say($headers, $id, 'What now?'));

    expect(problemsOf($fake, 'crash and expiry'))->toBe([]);
});

test('a history window that cuts a tool call off still sends a valid history', function () {
    config(['prodmee.sicala.history_messages' => 5]);
    $fake = sicalaReady()->queue(
        ['blocks' => [['tool' => 'list_team_members']]], ['blocks' => [['text' => 'One.']]],
        ['blocks' => [['tool' => 'get_my_profile']]], ['blocks' => [['text' => 'Two.']]],
        ['blocks' => [['tool' => 'list_team_members', 'input' => ['query' => 'a']]]], ['blocks' => [['text' => 'Three.']]],
    );
    [$headers, $id] = companyConversation();
    foreach (['One?', 'Two?', 'Three?'] as $text) {
        ran(say($headers, $id, $text));
    }

    expect(problemsOf($fake, 'window'))->toBe([]);
});

/**
 * @param  list<array<string, mixed>>  $messages
 * @param  list<array<string, mixed>>  $tools
 */
function checkerRequest(array $messages, array $tools = []): ProviderRequest
{
    return new ProviderRequest(
        model: 'claude-sonnet-5-5',
        key: new ApiKey('sk-ant-test-0000', 'platform'),
        system: 'You are Sícala.',
        messages: $messages,
        tools: $tools !== [] ? $tools : [['name' => 'list_team_members', 'description' => 'List', 'input_schema' => ['type' => 'object', 'properties' => new stdClass, 'additionalProperties' => false]]],
        maxTokens: 100,
        effort: 'medium',
    );
}

test('the checker itself catches each defect the walk found, and a missing tool result', function () {
    $user = ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Hi']]];
    $call = ['role' => 'assistant', 'content' => [['type' => 'tool_use', 'id' => 't1', 'name' => 'list_team_members', 'input' => ['query' => 'a']]]];
    $result = ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 't1', 'content' => '{}', 'is_error' => false]]];

    $strict = [['name' => 'list_team_members', 'description' => 'List', 'strict' => true, 'input_schema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['query' => ['type' => 'string', 'maxLength' => 5]]]]];
    expect(messagesApiProblems(wireBody(checkerRequest([$user], $strict))))->toBe(['M11 tools.0 is strict but uses properties.query.maxLength'])
        // An empty input as a JSON array is repaired by the adapter; written raw, the checker catches it.
        ->and(messagesApiProblems(str_replace('"input":{"query":"a"}', '"input":[]', wireBody(checkerRequest([$user, $call, $result])))))->toBe(['M7 messages.1.content.0: tool_use input is not a JSON object'])
        ->and(messagesApiProblems(wireBody(checkerRequest([$user, $call, $user]))))->toBe(['M8 tool call t1 has no tool_result in messages.2'])
        ->and(messagesApiProblems(wireBody(checkerRequest([$user, $call]))))->toContain('M4 the last message is the assistant\'s (a prefill)');
});
