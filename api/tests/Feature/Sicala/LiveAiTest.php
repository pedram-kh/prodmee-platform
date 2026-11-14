<?php

use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Sicala\Provider\AnthropicProvider;
use App\Domain\Sicala\Provider\ModelProvider;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| P1-06 D13: the one test that calls Anthropic for real. Opt-in only:
|   ANTHROPIC_API_KEY_LIVE=sk-ant-… php vendor/bin/pest --group=live-ai
| phpunit.xml excludes the group, so `composer test` and CI never run it. The key is read from the
| shell running the test, never from a file. One short call on Haiku 5.5 (well under US$0.01).
*/

test('one real call on Haiku 5.5 answers "which companies am I in?" from the context, with no tool call, and records its usage', function () {
    $key = (string) getenv('ANTHROPIC_API_KEY_LIVE');
    Artisan::call('sicala:prices');
    config(['services.anthropic.key' => $key]);
    app()->instance(ModelProvider::class, new AnthropicProvider);

    $company = makeCompany(['name' => 'Acme Films']);
    $owner = memberOf($company, 'owner', ['name' => 'Ana García']);
    $headers = actingInCompany($owner, $company);
    patchJson('/api/v1/company', ['aiModel' => 'claude-haiku-5-5'], $headers)->assertOk();
    $id = sicalaConversation($headers, '/api/v1/company/sicala');

    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Which companies am I in? Answer in one short sentence.'], $headers)->assertOk();
    $names = sseNames($stream);
    $text = '';
    foreach (sseEvents($stream) as $e) {
        $text .= $e['event'] === 'text.delta' && is_string($e['data']['text'] ?? null) ? $e['data']['text'] : '';
    }

    expect($names)->not->toContain('error')
        ->and($names)->not->toContain('tool.status')
        ->and($text)->toContain('Acme')
        ->and(inCompany($company, fn () => CompanyUsageEvent::query()->where('feature', 'sicala')->where('model', 'claude-haiku-5-5')->sum('cost_micros')))->toBeGreaterThan(0);
})->group('live-ai')->skip(fn (): bool => (string) getenv('ANTHROPIC_API_KEY_LIVE') === '', 'Set ANTHROPIC_API_KEY_LIVE to run the live test.');
