<?php

namespace App\Domain\Sicala\Provider;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Messages\InputJSONDelta;
use Anthropic\Messages\RawContentBlockDeltaEvent;
use Anthropic\Messages\RawContentBlockStartEvent;
use Anthropic\Messages\RawMessageDeltaEvent;
use Anthropic\Messages\RawMessageStartEvent;
use Anthropic\Messages\RedactedThinkingBlock;
use Anthropic\Messages\SignatureDelta;
use Anthropic\Messages\TextBlock;
use Anthropic\Messages\TextDelta;
use Anthropic\Messages\ThinkingBlock;
use Anthropic\Messages\ThinkingDelta;
use Anthropic\Messages\ToolUseBlock;
use Generator;
use Psr\Http\Client\ClientInterface;
use stdClass;

/**
 * Anthropic through its official PHP SDK (P1-06, D2; P1 = A). The only class that talks to a
 * provider (SicalaArchTest).
 *
 * - The key is passed explicitly on every call, so the SDK never reads one from the environment or
 *   a profile on disk; tracing is off, so no content goes to a tracer.
 * - Messages and tools are sent in the stored wire format, unchanged.
 * - Blocks are rebuilt in wire format as they stream, including thinking blocks with their
 *   signatures, which must be sent back unchanged.
 * - Input and cache tokens come from message_start (the only place with the 5-minute / 1-hour
 *   cache-write split); output tokens from the final message_delta (cumulative).
 * - Failures become ProviderFailed codes; the upstream message is dropped (I6 T7).
 */
final class AnthropicProvider implements ModelProvider
{
    /** Only tests pass a transporter: a scripted PSR-18 client instead of the network. */
    public function __construct(private readonly ?ClientInterface $transporter = null) {}

    public function stream(ProviderRequest $request): Generator
    {
        $client = new Client(
            apiKey: $request->key->reveal(),
            requestOptions: $this->transporter === null ? null : ['transporter' => $this->transporter, 'maxRetries' => 0],
            openTelemetry: false,
        );

        $body = self::body($request);

        /** @var array<int, array<string, mixed>> $blocks */
        $blocks = [];
        /** @var array<int, string> $partialJson */
        $partialJson = [];
        $usage = new TokenUsage;
        $output = 0;
        $stopReason = 'end_turn';
        $model = $request->model;

        try {
            $stream = $client->messages->createStream(
                maxTokens: $request->maxTokens,
                messages: [],
                model: $request->model,
                requestOptions: ['extraBodyParams' => $body],
            );

            foreach ($stream as $event) {
                // Every event gives the caller control: an empty string is a tick (a keep-alive
                // can be sent while the model thinks), text is text.
                $piece = '';
                if ($event instanceof RawMessageStartEvent) {
                    $model = $event->message->model;
                    $u = $event->message->usage;
                    $usage = new TokenUsage(
                        inputTokens: $u->inputTokens,
                        cacheReadTokens: $u->cacheReadInputTokens ?? 0,
                        cacheWrite5mTokens: $u->cacheCreation === null ? ($u->cacheCreationInputTokens ?? 0) : $u->cacheCreation->ephemeral5mInputTokens,
                        cacheWrite1hTokens: $u->cacheCreation === null ? 0 : $u->cacheCreation->ephemeral1hInputTokens,
                    );
                } elseif ($event instanceof RawContentBlockStartEvent) {
                    $block = $event->contentBlock;
                    $blocks[$event->index] = match (true) {
                        $block instanceof TextBlock => ['type' => 'text', 'text' => ''],
                        $block instanceof ThinkingBlock => ['type' => 'thinking', 'thinking' => '', 'signature' => ''],
                        $block instanceof RedactedThinkingBlock => ['type' => 'redacted_thinking', 'data' => $block->data],
                        $block instanceof ToolUseBlock => ['type' => 'tool_use', 'id' => $block->id, 'name' => $block->name, 'input' => []],
                        default => ['type' => 'unsupported'],
                    };
                } elseif ($event instanceof RawContentBlockDeltaEvent) {
                    $delta = $event->delta;
                    $i = $event->index;
                    if ($delta instanceof TextDelta) {
                        $blocks[$i]['text'] = (is_string($blocks[$i]['text'] ?? null) ? $blocks[$i]['text'] : '').$delta->text;
                        $piece = $delta->text;
                    } elseif ($delta instanceof ThinkingDelta) {
                        $blocks[$i]['thinking'] = (is_string($blocks[$i]['thinking'] ?? null) ? $blocks[$i]['thinking'] : '').$delta->thinking;
                    } elseif ($delta instanceof SignatureDelta) {
                        $blocks[$i]['signature'] = $delta->signature;
                    } elseif ($delta instanceof InputJSONDelta) {
                        $partialJson[$i] = ($partialJson[$i] ?? '').$delta->partialJSON;
                    }
                } elseif ($event instanceof RawMessageDeltaEvent) {
                    $stopReason = $event->delta->stopReason ?? $stopReason;
                    $output = $event->usage->outputTokens;
                }
                yield $piece;
            }
        } catch (AuthenticationException|PermissionDeniedException $e) {
            throw self::failed('key_invalid', $e);
        } catch (RateLimitException $e) {
            throw self::failed('rate_limited', $e);
        } catch (BadRequestException $e) {
            throw self::failed('bad_request', $e);
        } catch (APIStatusException $e) {
            throw self::failed('unavailable', $e);
        } catch (APIConnectionException) {
            throw new ProviderFailed('unavailable');
        }

        foreach ($partialJson as $i => $json) {
            $input = json_decode($json === '' ? '{}' : $json, true);
            // A tool input cut short (max_tokens) is not run: it fails validation as an empty input.
            $blocks[$i]['input'] = is_array($input) ? $input : [];
        }
        ksort($blocks);
        $content = array_values(array_filter($blocks, fn (array $b) => $b['type'] !== 'unsupported'));

        if ($stopReason === 'refusal') {
            throw new ProviderFailed('refused');
        }

        return new ProviderResult($content, $stopReason, new TokenUsage(
            inputTokens: $usage->inputTokens,
            outputTokens: $output,
            cacheReadTokens: $usage->cacheReadTokens,
            cacheWrite5mTokens: $usage->cacheWrite5mTokens,
            cacheWrite1hTokens: $usage->cacheWrite1hTokens,
        ), $model);
    }

    /**
     * The request body beyond model and max_tokens, as sent (through the SDK's extraBodyParams).
     *
     * @return array<string, mixed>
     */
    public static function body(ProviderRequest $request): array
    {
        // The stored messages and tools are already Anthropic's wire format, so they go into the body
        // as they are (the SDK merges extraBodyParams into its serialized body with array_replace).
        // The fixed system prompt and the tools are one cached prefix; the top-level cache_control
        // adds a second breakpoint on the last message, so the history is cached too.
        $body = [
            'system' => [['type' => 'text', 'text' => $request->system, 'cache_control' => ['type' => 'ephemeral']]],
            'messages' => array_map(self::wireMessage(...), $request->messages),
            'cache_control' => ['type' => 'ephemeral'],
        ];
        if ($request->tools !== []) {
            $body['tools'] = $request->tools;
            $body['tool_choice'] = ['type' => 'auto'];
        }
        if ($request->effort !== null) {
            $body['output_config'] = ['effort' => $request->effort];
        }

        return $body;
    }

    /**
     * The failure as a code. A 4xx answer keeps Anthropic's error type and message, which name what
     * was rejected (logged; see ProviderFailed); a 5xx keeps the status only.
     */
    private static function failed(string $reason, APIStatusException $e): ProviderFailed
    {
        $status = $e->status;
        $client = $status !== null && $status >= 400 && $status < 500;

        return new ProviderFailed($reason, $status, $client ? $e->getType() : null, $client ? $e->getAPIMessage() : null);
    }

    /**
     * A stored message as the API needs it. A tool call with no arguments is stored with an empty
     * array as its input, which PHP encodes as JSON `[]`; the API requires an object and answers 400
     * (found on Pedram's walk, P1-06: every turn after a no-argument tool call failed).
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private static function wireMessage(array $message): array
    {
        if (is_array($message['content'] ?? null)) {
            $message['content'] = array_map(
                fn (mixed $block): mixed => is_array($block) && ($block['type'] ?? null) === 'tool_use' && ($block['input'] ?? null) === []
                    ? [...$block, 'input' => new stdClass]
                    : $block,
                $message['content'],
            );
        }

        return $message;
    }
}
