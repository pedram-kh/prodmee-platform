<?php

use App\Domain\Sicala\Provider\AnthropicProvider;
use App\Domain\Sicala\Provider\ProviderFailed;
use App\Domain\Sicala\Provider\ProviderRequest;
use App\Domain\Sicala\Provider\ProviderResult;
use App\Domain\Sicala\Support\ApiKey;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/*
| P1-06 S1 (P1 = A): the adapter over the official SDK, driven by a scripted PSR-18 client instead of
| the network. Proves the wire format sent (snake_case, cache breakpoints, the key header) and the
| mapping back: text, a thinking block with its signature, a tool call, and usage with the 5m/1h
| cache-write split from message_start and output from the final message_delta.
*/

final class ScriptedTransport implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $sent = [];

    public function __construct(private ResponseInterface $response) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->sent[] = $request;

        return $this->response;
    }
}

/** @param  list<array<string, mixed>>  $events */
function sse(array $events): string
{
    return implode('', array_map(fn (array $e): string => 'event: '.(is_string($e['type'] ?? null) ? $e['type'] : '')."\ndata: ".json_encode($e)."\n\n", $events));
}

/**
 * @param  Generator<int, string, mixed, ProviderResult>  $stream
 * @return array{0: list<string>, 1: ProviderResult}
 */
function drain(Generator $stream): array
{
    $text = [];
    foreach ($stream as $piece) {
        if ($piece !== '') {
            $text[] = $piece;
        }
    }

    return [$text, $stream->getReturn()];
}

function providerRequest(): ProviderRequest
{
    return new ProviderRequest(
        model: 'claude-sonnet-5-5',
        key: new ApiKey('sk-ant-test-0000-KEYMARK', 'platform'),
        system: 'You are Sícala.',
        messages: [
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Who is on my team?']]],
            ['role' => 'assistant', 'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'list_team_members', 'input' => ['query' => 'a']]]],
            ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => '{"members":[]}', 'is_error' => false]]],
        ],
        tools: [['name' => 'list_team_members', 'description' => 'List the team', 'input_schema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string']], 'additionalProperties' => false]]],
        maxTokens: 4096,
        effort: 'medium',
    );
}

test('the adapter sends the wire format with the key header and both cache breakpoints, and maps text, thinking, tool use and usage back', function () {
    $body = sse([
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5', 'content' => [], 'stop_reason' => null, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 50, 'output_tokens' => 1, 'cache_read_input_tokens' => 2000, 'cache_creation_input_tokens' => 700, 'cache_creation' => ['ephemeral_5m_input_tokens' => 600, 'ephemeral_1h_input_tokens' => 100]]]],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking', 'thinking' => '', 'signature' => '']],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'thinking_delta', 'thinking' => '']],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'signature_delta', 'signature' => 'sig-abc']],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'text', 'text' => '']],
        ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'Let me ']],
        ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'check.']],
        ['type' => 'content_block_stop', 'index' => 1],
        ['type' => 'content_block_start', 'index' => 2, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'get_my_profile', 'input' => []]],
        ['type' => 'content_block_delta', 'index' => 2, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"a":']],
        ['type' => 'content_block_delta', 'index' => 2, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '1}']],
        ['type' => 'content_block_stop', 'index' => 2],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use', 'stop_sequence' => null], 'usage' => ['output_tokens' => 42]],
        ['type' => 'message_stop'],
    ]);
    $transport = new ScriptedTransport(new Response(200, ['Content-Type' => 'text/event-stream'], $body));

    [$text, $result] = drain((new AnthropicProvider($transport))->stream(providerRequest()));

    expect($text)->toBe(['Let me ', 'check.']);
    expect($result->content)->toBe([
        ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-abc'],
        ['type' => 'text', 'text' => 'Let me check.'],
        ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'get_my_profile', 'input' => ['a' => 1]],
    ])->and($result->stopReason)->toBe('tool_use')
        ->and($result->usage->inputTokens)->toBe(50)
        ->and($result->usage->outputTokens)->toBe(42)
        ->and($result->usage->cacheReadTokens)->toBe(2000)
        ->and($result->usage->cacheWrite5mTokens)->toBe(600)
        ->and($result->usage->cacheWrite1hTokens)->toBe(100);

    $request = $transport->sent[0];
    $sent = json_decode((string) $request->getBody(), true);
    $at = fn (string $path): mixed => data_get($sent, $path);
    expect($request->getHeaderLine('Authorization'))->toBe('Bearer sk-ant-test-0000-KEYMARK')
        ->and((string) $request->getUri())->toEndWith('/v1/messages')
        ->and($at('model'))->toBe('claude-sonnet-5-5')
        ->and($at('stream'))->toBeTrue()
        ->and($at('cache_control'))->toBe(['type' => 'ephemeral'])
        ->and($at('system.0.cache_control'))->toBe(['type' => 'ephemeral'])
        ->and($at('tool_choice'))->toBe(['type' => 'auto'])
        ->and($at('output_config'))->toBe(['effort' => 'medium'])
        ->and($at('tools.0.input_schema.properties'))->toBe(['query' => ['type' => 'string']])
        ->and($at('tools.0.name'))->toBe('list_team_members')
        ->and($at('messages.2.content.0'))->toMatchArray(['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'is_error' => false]);
});

// Pedram's walk (P1-06): a tool called with no arguments was stored with input [] and sent back as
// JSON [], which the API rejects with a 400. It must go out as {}.
test('a tool call with no arguments goes back to the API with an empty object as its input, never an array', function () {
    $transport = new ScriptedTransport(new Response(200, ['Content-Type' => 'text/event-stream'], sse([['type' => 'message_stop']])));
    $base = providerRequest();
    $request = new ProviderRequest(
        model: $base->model,
        key: $base->key,
        system: $base->system,
        messages: [
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Who is on my team?']]],
            ['role' => 'assistant', 'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'list_team_members', 'input' => []]]],
            ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => '{"members":[]}', 'is_error' => false]]],
        ],
        tools: $base->tools,
        maxTokens: $base->maxTokens,
        effort: $base->effort,
    );

    try {
        drain((new AnthropicProvider($transport))->stream($request));
    } catch (Throwable) {
        // The scripted reply is not a whole message; only the request matters here.
    }

    $raw = (string) $transport->sent[0]->getBody();
    expect($raw)->toContain('"name":"list_team_members","input":{}')
        ->and($raw)->not->toContain('"input":[]');
});

test('provider errors become codes; a 4xx keeps the API\'s error type and message with any key redacted, a 5xx only its status', function (int $status, string $code) {
    $transport = new ScriptedTransport(new Response($status, ['Content-Type' => 'application/json'], (string) json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'messages.1.content.0.tool_use.input: Input should be an object (key sk-ant-test-0000-KEYMARK)']])));
    $caught = null;
    try {
        drain((new AnthropicProvider($transport))->stream(providerRequest()));
    } catch (ProviderFailed $e) {
        $caught = $e;
    }
    expect($caught)->toBeInstanceOf(ProviderFailed::class)
        ->and($caught?->reason)->toBe($code)
        ->and($caught?->status)->toBe($status)
        // The exception's own message stays the code: nothing upstream reaches report() or a renderer.
        ->and($caught?->getMessage())->toBe('sicala.provider.'.$code)
        ->and($caught?->getPrevious())->toBeNull()
        ->and(json_encode($caught?->upstreamDetail()))->not->toContain('KEYMARK');
    if ($status < 500) {
        expect($caught?->upstreamType)->toBe('invalid_request_error')
            ->and($caught?->upstreamMessage)->toBe('messages.1.content.0.tool_use.input: Input should be an object (key [redacted key])');
    } else {
        expect($caught?->upstreamType)->toBeNull()
            ->and($caught?->upstreamMessage)->toBeNull();
    }
})->with([
    'bad key' => [401, 'key_invalid'],
    'forbidden' => [403, 'key_invalid'],
    'rate limited' => [429, 'rate_limited'],
    'bad request' => [400, 'bad_request'],
    'overloaded' => [529, 'unavailable'],
]);

test('a refusal stop reason becomes the refused code', function () {
    $body = sse([
        ['type' => 'message_start', 'message' => ['id' => 'm', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5', 'content' => [], 'stop_reason' => null, 'stop_sequence' => null, 'usage' => ['input_tokens' => 5, 'output_tokens' => 0]]],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'refusal', 'stop_sequence' => null], 'usage' => ['output_tokens' => 0]],
        ['type' => 'message_stop'],
    ]);
    expect(fn () => drain((new AnthropicProvider(new ScriptedTransport(new Response(200, ['Content-Type' => 'text/event-stream'], $body))))->stream(providerRequest())))
        ->toThrow(ProviderFailed::class, 'sicala.provider.refused');
});
