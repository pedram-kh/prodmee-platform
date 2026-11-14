<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Conversations\Conversations;
use App\Domain\Sicala\Conversations\TurnRunner;
use App\Domain\Sicala\Enums\ConversationStatus;
use App\Domain\Sicala\Models\UserMessage;
use App\Domain\Sicala\Models\UserUsageEvent;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Stream\MemoryEmitter;
use App\Domain\Sicala\Stream\SicalaStream;
use App\Domain\Sicala\Stream\SseEmitter;
use App\Domain\Sicala\Support\Scope;

use function Pest\Laravel\postJson;

/*
| P1-06 S3 (D8): the stream. A dropped connection still stores the whole turn and its usage; the
| response keeps running after the client goes (ignore_user_abort); keep-alives are sent.
*/

test('a dropped connection mid-stream still stores the whole assistant turn and its usage', function () {
    sicalaReady()->queue(['blocks' => [['text' => 'A long answer the person never sees in full.']]]);
    $user = User::factory()->create();
    $scope = Scope::personal($user->id);
    $conversation = app(Conversations::class)->create($scope);
    $turns = app(TurnRunner::class);
    $key = $turns->prepare($scope, $conversation, [ConversationStatus::Idle]);

    // The "connection" drops after the first event: nothing more is delivered.
    $out = new MemoryEmitter(dropAfter: 1);
    $turns->send($scope, new ToolContext($user, $user->id, null, null), $conversation, 'Tell me everything', null, $key, $out);

    expect(array_column($out->events, 'event'))->toBe(['message.start'])
        // Stored whole all the same.
        ->and(UserMessage::query()->where('conversation_id', $conversation->id)->where('role', 'assistant')->first()?->content)
        ->toEqual([['type' => 'text', 'text' => 'A long answer the person never sees in full.']])
        ->and(UserUsageEvent::query()->where('conversation_id', $conversation->id)->where('feature', 'sicala')->count())->toBe(1)
        ->and($conversation->fresh()?->status)->toBe(ConversationStatus::Idle);
});

test('the stream response keeps running when the client goes (ignore_user_abort), and sends keep-alives', function () {
    $before = ignore_user_abort(false);
    $response = SicalaStream::response(function ($out): void {
        expect($out)->toBeInstanceOf(SseEmitter::class);
    });
    ob_start();
    $response->sendContent();
    ob_end_clean();
    expect(ignore_user_abort())->toBe(1)
        ->and($response->headers->get('Content-Type'))->toBe('text/event-stream')
        ->and($response->headers->get('X-Accel-Buffering'))->toBe('no');
    ignore_user_abort((bool) $before);

    // A keep-alive is a comment line, sent when one is due.
    $emitter = new SseEmitter(heartbeatSeconds: 0.0);
    $written = '';
    // The emitter flushes as it writes, so capture through the buffer's callback.
    ob_start(function (string $chunk) use (&$written): string {
        $written .= $chunk;

        return '';
    });
    $emitter->tick();
    $emitter->event('text.delta', ['text' => 'Hi']);
    ob_end_clean();
    expect($written)->toBe(": ping\n\nid: 1\nevent: text.delta\ndata: {\"text\":\"Hi\"}\n\n");
});

test('the stream emits its events in order with a delta per piece of text', function () {
    sicalaReady()->queue(['blocks' => [['text' => 'Hello there']]]);
    $user = User::factory()->create();
    $headers = signedInHeaders($user);
    $id = sicalaConversation($headers);

    $events = sseEvents(postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => 'Hi'], $headers)->assertOk());
    expect(array_column($events, 'event'))->toBe(['message.start', 'text.delta', 'text.delta', 'conversation.title', 'message.end'])
        ->and($events[4]['data'])->toBe(['status' => 'idle']);
});
