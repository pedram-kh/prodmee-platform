<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Models\UserConversation;
use App\Domain\Sicala\Stream\Emitter;
use App\Domain\Sicala\Stream\SicalaStream;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| CH-006 (TD-037): a Sícala stream may run past PHP's 30 s web limit (its own request only, up to
| stream_seconds + 30); the turn ends itself at stream_seconds with sicala_too_long and the conversation
| stays usable; keep-alive comments flow between rounds and tools.
*/

afterEach(fn () => set_time_limit(0));

test('the stream\'s request gets stream_seconds + 30; any other request keeps the 30 s web limit', function () {
    ini_set('max_execution_time', '30');
    $seen = null;
    SicalaStream::response(function (Emitter $out) use (&$seen): void {
        $seen = ini_get('max_execution_time');
    })->sendContent();
    expect($seen)->toBe('270')
        ->and(SicalaStream::timeLimit())->toBe(config()->integer('prodmee.sicala.stream_seconds') + 30)
        ->and(config()->integer('prodmee.sicala.stream_seconds'))->toBeGreaterThan(30);

    ini_set('max_execution_time', '30');
    getJson('/api/v1/live')->assertOk();
    expect(ini_get('max_execution_time'))->toBe('30');
});

test('without a web limit (the CLI) the stream leaves it unlimited', function () {
    ini_set('max_execution_time', '0');
    $seen = null;
    SicalaStream::response(function (Emitter $out) use (&$seen): void {
        $seen = ini_get('max_execution_time');
    })->sendContent();

    expect($seen)->toBe('0');
});

test('past stream_seconds the turn ends with sicala_too_long, cleanly, and the conversation stays usable', function () {
    config()->set('prodmee.sicala.stream_seconds', 1);
    $fake = sicalaReady()->queue(
        ['pause' => 1.5, 'blocks' => [['text' => 'A very long answer.']]],
        ['blocks' => [['text' => 'A short answer.']]],
    );
    $headers = signedInHeaders(User::factory()->create());
    $id = sicalaConversation($headers);

    $stream = postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => 'Tell me everything.'], $headers)->assertOk();

    $names = sseNames($stream);
    expect(sseEvent($stream, 'error'))->toBe(['code' => 'sicala_too_long'])
        ->and(end($names))->toBe('message.end')
        ->and(sseEvent($stream, 'message.end'))->toBe(['status' => 'idle'])
        ->and(UserConversation::query()->findOrFail($id)->status->value)->toBe('idle');

    // Usable: the next message is answered.
    config()->set('prodmee.sicala.stream_seconds', 240);
    $next = postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => 'Shorter, please.'], $headers)->assertOk();
    $text = implode('', array_map(fn (array $e) => is_string($e['data']['text'] ?? null) ? $e['data']['text'] : '', array_filter(sseEvents($next), fn (array $e) => $e['event'] === 'text.delta')));
    expect(sseNames($next))->not->toContain('error')
        ->and($text)->toBe('A short answer.');
});

test('a reply that takes longer than the heartbeat keeps the stream alive with ping comments, and a turn with a tool round beats between rounds', function () {
    config()->set('prodmee.sicala.heartbeat_seconds', 0);
    sicalaReady()->queue(
        ['blocks' => [['tool' => 'get_my_profile', 'input' => []]]],
        ['blocks' => [['text' => 'Here is your profile.']]],
    );
    $headers = signedInHeaders(User::factory()->create());
    $id = sicalaConversation($headers);

    $body = postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => 'My profile?'], $headers)->assertOk()->streamedContent();

    // The scripted model yields no beats of its own here: every ping is one of the turn's own
    // keep-alives (each round's start, after the tool, before each call).
    expect(substr_count($body, ": ping\n\n"))->toBeGreaterThanOrEqual(5)
        ->and($body)->toContain('event: message.end');
});
