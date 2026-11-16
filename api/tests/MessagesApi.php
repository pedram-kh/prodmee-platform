<?php

/*
| The Messages API rules that can be checked offline (walk fixes, item 4). Two walk defects in a row
| (strict tools with length limits; an empty tool input sent as []) passed every gate, because the
| scripted model accepts any request. Every request body Sícala can produce is now checked against
| these rules, as the SDK would put it on the wire (wireBody()).
|
| Sources: Anthropic's Messages API reference and the API reference notes for these models
| (Claude Sonnet 5.5, Opus 5.5, Haiku 5.5; API version 2026-10-21):
| - M1  only known top-level fields; no temperature, top_p or top_k (removed in 2026-10-21);
| - M2  a model Sícala offers; max_tokens a positive integer; stream true;
| - M3  the top-level system is a non-empty list of non-empty text blocks;
| - M4  messages: non-empty, the first is the person's (`user`), roles user / assistant / system,
|       and the last is not `assistant` (no prefill on these models);
| - M5  a mid-conversation `system` message is never first, follows a `user` message, is the last
|       message or is followed by an `assistant` one, and holds text only;
| - M6  every message has content, and every text block is non-empty;
| - M7  a tool_use: unique id, a tool that is offered, an input that is a JSON object;
| - M8  every tool_use is answered in the next message (a `user` one) by a tool_result, and the
|       tool_result blocks come first in that message;
| - M9  every tool_result answers a tool_use of the assistant message just before it, and only
|       `user` messages hold tool_result blocks;
| - M10 thinking blocks only in assistant messages, each with its signature;
| - M11 tools: a valid name, a description, an input_schema of type object whose properties is an
|       object; a strict tool uses no keyword strict mode rejects;
| - M12 tool_choice is auto or none (any and tool are 400s on Sonnet 5.5 and Opus 5.5);
| - M13 output_config.effort is low, medium, high, xhigh or max;
| - M14 at most 4 cache breakpoints (explicit cache_control blocks plus the top-level one).
| - M15 (P2-03) a block type the API knows; never Prodmee's own `prodmee_document` reference;
| - M16 (P2-03) an `image` or `document` block only in a `user` message, with a base64 source of a
|       media type the API reads (images: JPEG, PNG, GIF, WebP; documents: PDF) and non-empty data
|       without line breaks; each one follows a text block naming it as attached (C5).
*/

use App\Domain\Sicala\Provider\AnthropicProvider;
use App\Domain\Sicala\Provider\ProviderRequest;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** The exact HTTP body the adapter sends for a request (the SDK serialises; nothing leaves). */
function wireBody(ProviderRequest $request): string
{
    $transport = new class implements ClientInterface
    {
        public ?RequestInterface $sent = null;

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            $this->sent = $request;

            return new Response(200, ['Content-Type' => 'text/event-stream'], "event: message_stop\ndata: {\"type\":\"message_stop\"}\n\n");
        }
    };
    try {
        $stream = (new AnthropicProvider($transport))->stream($request);
        foreach ($stream as $_) {
            // Only the request matters.
        }
    } catch (Throwable) {
        // The scripted answer is not a whole message.
    }
    if ($transport->sent === null) {
        throw new RuntimeException('The adapter sent nothing.');
    }

    return (string) $transport->sent->getBody();
}

/** A value inside decoded JSON (objects kept as objects), or null when the path is not there. */
function jget(mixed $node, string|int ...$path): mixed
{
    foreach ($path as $key) {
        if ($node instanceof stdClass && is_string($key) && property_exists($node, $key)) {
            $node = $node->{$key};
        } elseif (is_array($node) && array_key_exists($key, $node)) {
            $node = $node[$key];
        } else {
            return null;
        }
    }

    return $node;
}

/** @return list<mixed> a JSON array's items, or [] when it is not an array */
function jlist(mixed $node): array
{
    return is_array($node) ? array_values($node) : [];
}

/** A JSON string, or '' when it is not a string. */
function jstr(mixed $node): string
{
    return is_string($node) ? $node : '';
}

/**
 * Every rule a request body breaks (empty when it follows them all).
 *
 * @return list<string>
 */
function messagesApiProblems(string $raw): array
{
    $body = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
    if (! $body instanceof stdClass) {
        return ['the body is not a JSON object'];
    }
    $p = [];

    // M1
    foreach (array_keys(get_object_vars($body)) as $key) {
        if (! in_array($key, ['model', 'max_tokens', 'messages', 'stream', 'system', 'tools', 'tool_choice', 'output_config', 'cache_control', 'metadata'], true)) {
            $p[] = "M1 unknown or removed top-level field {$key}";
        }
    }
    // M2
    $models = config('prodmee.sicala.models');
    if (! is_array($models) || ! array_key_exists(jstr(jget($body, 'model')), $models)) {
        $p[] = 'M2 model is not one Sícala offers';
    }
    $maxTokens = jget($body, 'max_tokens');
    if (! is_int($maxTokens) || $maxTokens < 1) {
        $p[] = 'M2 max_tokens is not a positive integer';
    }
    if (jget($body, 'stream') !== true) {
        $p[] = 'M2 stream is not true';
    }
    // M3
    if (jget($body, 'system') !== null) {
        $system = jlist(jget($body, 'system'));
        if ($system === []) {
            $p[] = 'M3 system is not a non-empty list';
        }
        foreach ($system as $i => $b) {
            if (jget($b, 'type') !== 'text' || jstr(jget($b, 'text')) === '') {
                $p[] = "M3 system.{$i} is not a non-empty text block";
            }
        }
    }

    // M11 first: M7 needs the tool names.
    $toolNames = [];
    foreach (jlist(jget($body, 'tools')) as $i => $t) {
        $name = jstr(jget($t, 'name'));
        if (preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $name) !== 1) {
            $p[] = "M11 tools.{$i} has an invalid name";
        }
        $toolNames[] = $name;
        if (jstr(jget($t, 'description')) === '') {
            $p[] = "M11 tools.{$i} has no description";
        }
        $schema = jget($t, 'input_schema');
        if (! $schema instanceof stdClass || jget($schema, 'type') !== 'object') {
            $p[] = "M11 tools.{$i}.input_schema is not of type object";
        } elseif (jget($schema, 'properties') !== null && ! jget($schema, 'properties') instanceof stdClass) {
            $p[] = "M11 tools.{$i}.input_schema.properties is not an object";
        }
        if (jget($t, 'strict') === true) {
            foreach (strictSchemaRejects($schema) as $keyword) {
                $p[] = "M11 tools.{$i} is strict but uses {$keyword}";
            }
        }
    }

    // M4 to M10
    $messages = jlist(jget($body, 'messages'));
    if ($messages === []) {
        $p[] = 'M4 messages is not a non-empty list';
    } else {
        if (jget($messages[0], 'role') !== 'user') {
            $p[] = 'M4 the first message is not the person\'s';
        }
        if (jget($messages[count($messages) - 1], 'role') === 'assistant') {
            $p[] = 'M4 the last message is the assistant\'s (a prefill)';
        }
    }
    $ids = [];
    /** @var list<string> $pending tool_use ids waiting for their results */
    $pending = [];
    /** @var list<string> $previousCalls tool_use ids of the message just before */
    $previousCalls = [];
    foreach ($messages as $i => $m) {
        $role = jget($m, 'role');
        if (! in_array($role, ['user', 'assistant', 'system'], true)) {
            $p[] = "M4 messages.{$i} has role ".json_encode($role);
            $pending = [];
            $previousCalls = [];

            continue;
        }
        $content = jget($m, 'content');
        $blocks = is_string($content) ? [(object) ['type' => 'text', 'text' => $content]] : jlist($content);
        if ($blocks === []) {
            $p[] = "M6 messages.{$i} has no content";
        }
        $types = [];
        foreach ($blocks as $j => $b) {
            $type = jstr(jget($b, 'type'));
            $types[] = $type;
            if ($type === 'text' && jstr(jget($b, 'text')) === '') {
                $p[] = "M6 messages.{$i}.content.{$j} is an empty text block";
            }
            // M15
            if (! in_array($type, ['text', 'image', 'document', 'tool_use', 'tool_result', 'thinking', 'redacted_thinking'], true)) {
                $p[] = "M15 messages.{$i}.content.{$j} has an unknown block type ".json_encode($type);
            }
            // M16
            if ($type === 'image' || $type === 'document') {
                $media = jstr(jget($b, 'source', 'media_type'));
                $data = jstr(jget($b, 'source', 'data'));
                $allowed = $type === 'image' ? ['image/jpeg', 'image/png', 'image/gif', 'image/webp'] : ['application/pdf'];
                if ($role !== 'user') {
                    $p[] = "M16 messages.{$i}.content.{$j} ({$type}) is not in a user message";
                }
                if (jget($b, 'source', 'type') !== 'base64' || ! in_array($media, $allowed, true) || $data === '' || str_contains($data, "\n")) {
                    $p[] = "M16 messages.{$i}.content.{$j} ({$type}) has no valid base64 source";
                }
                $before = $blocks[$j - 1] ?? null;
                if ($before === null || jget($before, 'type') !== 'text' || ! str_starts_with(jstr(jget($before, 'text')), 'Attached document: ')) {
                    $p[] = "M16 messages.{$i}.content.{$j} ({$type}) does not follow its \"Attached document:\" text";
                }
            }
        }

        // M5
        if ($role === 'system') {
            if ($i === 0) {
                $p[] = 'M5 a system message is first';
            } elseif (jget($messages[$i - 1], 'role') !== 'user') {
                $p[] = "M5 messages.{$i} (system) does not follow a user message";
            }
            if (isset($messages[$i + 1]) && jget($messages[$i + 1], 'role') !== 'assistant') {
                $p[] = "M5 messages.{$i} (system) is followed by a ".json_encode(jget($messages[$i + 1], 'role')).' message';
            }
            if (array_diff($types, ['text']) !== []) {
                $p[] = "M5 messages.{$i} (system) holds more than text";
            }
        }

        // M8: the calls of the assistant message before are answered here, results first.
        if ($pending !== []) {
            if ($role !== 'user') {
                $p[] = "M8 messages.{$i} should answer tool calls but is {$role}";
            } else {
                $answered = [];
                $seenOther = false;
                foreach ($blocks as $j => $b) {
                    if (jget($b, 'type') === 'tool_result') {
                        if ($seenOther) {
                            $p[] = "M8 messages.{$i}.content.{$j}: a tool_result after other content";
                        }
                        $answered[] = jget($b, 'tool_use_id');
                    } else {
                        $seenOther = true;
                    }
                }
                foreach ($pending as $id) {
                    if (! in_array($id, $answered, true)) {
                        $p[] = "M8 tool call {$id} has no tool_result in messages.{$i}";
                    }
                }
            }
        }

        // M9
        foreach ($blocks as $j => $b) {
            if (jget($b, 'type') === 'tool_result') {
                if ($role !== 'user') {
                    $p[] = "M9 messages.{$i}.content.{$j}: a tool_result outside a user message";
                } elseif (! in_array(jget($b, 'tool_use_id'), $previousCalls, true)) {
                    $p[] = "M9 messages.{$i}.content.{$j}: a tool_result for a call not in the message before";
                }
            }
        }

        $pending = [];
        $previousCalls = [];
        foreach ($blocks as $j => $b) {
            $type = jget($b, 'type');
            // M7
            if ($type === 'tool_use') {
                if ($role !== 'assistant') {
                    $p[] = "M7 messages.{$i}.content.{$j}: a tool_use outside an assistant message";
                }
                $id = jstr(jget($b, 'id'));
                if ($id === '' || in_array($id, $ids, true)) {
                    $p[] = "M7 messages.{$i}.content.{$j}: a missing or repeated tool_use id";
                } else {
                    $ids[] = $id;
                    $pending[] = $id;
                    $previousCalls[] = $id;
                }
                if (! in_array(jget($b, 'name'), $toolNames, true)) {
                    $p[] = "M7 messages.{$i}.content.{$j}: tool ".json_encode(jget($b, 'name')).' is not offered';
                }
                if (! jget($b, 'input') instanceof stdClass) {
                    $p[] = "M7 messages.{$i}.content.{$j}: tool_use input is not a JSON object";
                }
            }
            // M10
            if ($type === 'thinking' || $type === 'redacted_thinking') {
                if ($role !== 'assistant') {
                    $p[] = "M10 messages.{$i}.content.{$j}: thinking outside an assistant message";
                }
                if ($type === 'thinking' && jstr(jget($b, 'signature')) === '') {
                    $p[] = "M10 messages.{$i}.content.{$j}: thinking without its signature";
                }
            }
        }
    }
    if ($pending !== []) {
        $p[] = 'M8 the last message has tool calls with no results';
    }

    // M12
    if (jget($body, 'tool_choice') !== null && ! in_array(jget($body, 'tool_choice', 'type'), ['auto', 'none'], true)) {
        $p[] = 'M12 tool_choice is not auto or none';
    }
    // M13
    $effort = jget($body, 'output_config', 'effort');
    if ($effort !== null && ! in_array($effort, ['low', 'medium', 'high', 'xhigh', 'max'], true)) {
        $p[] = 'M13 effort is not a known level';
    }
    // M14
    $breakpoints = substr_count($raw, '"cache_control":');
    if ($breakpoints > 4) {
        $p[] = "M14 {$breakpoints} cache breakpoints (at most 4)";
    }

    return $p;
}

/**
 * The JSON Schema keywords strict tool use rejects, anywhere in a decoded schema.
 *
 * @return list<string>
 */
function strictSchemaRejects(mixed $schema, string $path = ''): array
{
    if (! is_object($schema) && ! is_array($schema)) {
        return [];
    }
    $found = [];
    foreach ((array) $schema as $key => $value) {
        if (in_array($key, ['minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'minLength', 'maxLength', 'minItems', 'maxItems', 'uniqueItems'], true)) {
            $found[] = $path.$key;
        }
        $found = [...$found, ...strictSchemaRejects($value, $path.$key.'.')];
    }

    return $found;
}
