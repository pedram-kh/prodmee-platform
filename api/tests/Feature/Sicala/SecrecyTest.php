<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Models\CompanyApiKey;
use App\Domain\Sicala\Provider\ModelProvider;
use App\Domain\Sicala\Provider\ProviderFailed;
use App\Domain\Sicala\Provider\ProviderRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\postJson;

/*
| P1-06 C3: no conversation text, prompt, tool argument value or API key in activity rows or
| application logs — ids, tool names, statuses and token counts only. Proven by capturing every log
| line written during a whole turn, a proposal and its confirmation.
*/

test('no conversation text, prompt, argument value or key reaches the logs or the activity rows (C3)', function () {
    Mail::fake();
    sicalaReady()->queue(
        ['blocks' => [['text' => 'ASSISTANT-SECRET-REPLY'], ['tool' => 'invite_member', 'input' => ['email' => 'argument-secret@example.test', 'name' => 'ARGUMENT-SECRET-NAME', 'role' => 'member']]]],
        ['blocks' => [['text' => 'ASSISTANT-SECRET-AFTER']]],
    );
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    inCompany($company, fn () => CompanyApiKey::query()->create(['provider' => 'anthropic', 'key_encrypted' => 'sk-ant-KEYMARK-0123456789', 'last4' => '6789', 'created_by' => $owner->id]));
    $headers = actingInCompany($owner, $company);

    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$lines): void {
        $lines[] = $e->message.' '.json_encode($e->context);
    });

    $id = sicalaConversation($headers, '/api/v1/company/sicala');
    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'USER-SECRET-TEXT invite them'], $headers)->assertOk();
    $runId = proposalRunId($stream);
    postJson("/api/v1/company/sicala/tool-runs/{$runId}/confirm", [], $headers)->assertOk()->streamedContent();

    $logs = implode("\n", $lines);
    $activity = (string) json_encode(DB::table('company_activity')->get()->all());
    expect($lines)->not->toBe([]);
    foreach (['USER-SECRET-TEXT', 'ASSISTANT-SECRET', 'argument-secret@example.test', 'ARGUMENT-SECRET-NAME', 'sk-ant-KEYMARK', 'Sícala, the assistant'] as $secret) {
        expect(str_contains($logs, $secret))->toBeFalse("logs contain {$secret}")
            ->and(str_contains($activity, $secret))->toBeFalse("activity contains {$secret}");
    }
    // The log lines are there, with ids and names only.
    expect($logs)->toContain('sicala.turn.call')->toContain('sicala.tool_executed');
});

test('a failing turn logs the exception class and ids, never its message (which can carry content) (C3)', function () {
    sicalaReady();
    app()->instance(ModelProvider::class, new class implements ModelProvider
    {
        public function stream(ProviderRequest $request): Generator
        {
            yield '';
            throw new RuntimeException('insert into x values (EXCEPTION-SECRET@example.test)');
        }
    });
    $user = User::factory()->create();
    $headers = signedInHeaders($user);
    $id = sicalaConversation($headers);

    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$lines): void {
        $lines[] = $e->message.' '.json_encode($e->context);
    });
    $stream = postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => 'Hello'], $headers)->assertOk();

    expect(sseEvent($stream, 'error'))->toBe(['code' => 'sicala_error'])
        ->and(str_contains(implode("\n", $lines), 'EXCEPTION-SECRET'))->toBeFalse()
        ->and(implode("\n", $lines))->toContain('sicala.turn.failed')->toContain('RuntimeException');
});

// Walk fixes, item 1: a rejected request leaves a trace. The log line has the reason, the status and
// Anthropic's error type and message (they name the rejected field), and still no conversation text
// or key. Both a turn and a title call.
test('a provider 4xx is logged with the API\'s error type and message, never the text or the key', function () {
    $fake = sicalaReady();
    $fake->failWith = new ProviderFailed('bad_request', 400, 'invalid_request_error', 'messages.2.content.0.tool_use.input: Input should be a valid dictionary (sk-ant-api03-KEYMARK)');
    $user = User::factory()->create();
    $headers = signedInHeaders($user);
    $id = sicalaConversation($headers);

    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$lines): void {
        $lines[] = $e->message.' '.json_encode($e->context);
    });
    $stream = postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => 'USER-SECRET-TEXT'], $headers)->assertOk();
    // A streamed body runs when it is read: read it before the log.
    $error = sseEvent($stream, 'error');
    $log = implode("\n", $lines);

    expect($error)->toBe(['code' => 'sicala_error'])
        ->and($log)->toContain('sicala.provider.failed')
        ->and($log)->toContain('"reason":"bad_request","status":400,"upstream_type":"invalid_request_error"')
        ->and($log)->toContain('messages.2.content.0.tool_use.input: Input should be a valid dictionary')
        ->and(str_contains($log, 'KEYMARK'))->toBeFalse()
        ->and(str_contains($log, 'USER-SECRET-TEXT'))->toBeFalse();
});
