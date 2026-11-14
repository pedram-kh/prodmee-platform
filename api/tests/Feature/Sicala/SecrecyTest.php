<?php

use App\Domain\Sicala\Models\CompanyApiKey;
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
