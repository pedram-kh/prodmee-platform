<?php

use App\Domain\Identity\Sicala\Tools\GetMyProfile;
use App\Domain\Sicala\Models\CompanyToolRun;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Sicala\Tools\InviteMember;
use Tests\Fixtures\Sicala\GuardedWrite;
use Tests\Fixtures\Sicala\PageLink;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P2-06 C-S1 (D-C1, DC-2 = A, C6, DC-9): a tool's authorize() runs before a card is shown and again at
| confirm; the card is rendered once by the server and kept with the run; a read tool may offer a
| page to open as the stream's `link`. Test-only tools stand in for the Slate tools (C-S2 on).
*/

beforeEach(function () {
    GuardedWrite::$refuse = null;
    GuardedWrite::$current = 'Old title';
    GuardedWrite::$runs = 0;
    // Stand-ins for two real tools (the activity log names only real tools).
    app()->bind(InviteMember::class, GuardedWrite::class);
    app()->bind(GetMyProfile::class, PageLink::class);
});

/** @return array{0: array<string, string>, 1: string, 2: Company} */
function coreConversation(): array
{
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);

    return [$headers, sicalaConversation($headers, '/api/v1/company/sicala'), $company];
}

test('a refused call never becomes a card: the model reads the refusal, the run is failed with reason policy', function () {
    $fake = sicalaReady()->queue(
        ['blocks' => [['tool' => 'invite_member', 'input' => ['title' => 'New title']]]],
        ['blocks' => [['text' => 'I cannot change that.']]],
    );
    GuardedWrite::$refuse = 'forbidden';
    [$headers, $id, $company] = coreConversation();

    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Rename it'], $headers)->assertOk();
    expect(sseNames($stream))->not->toContain('tool.proposal')
        ->and(sseEvent($stream, 'tool.status'))->toMatchArray(['tool' => 'invite_member', 'status' => 'failed', 'link' => null]);
    $run = inCompany($company, fn () => CompanyToolRun::query()->sole());
    expect($run->status->value)->toBe('failed')->and($run->reason)->toBe('policy')->and($run->error_code)->toBe('forbidden')
        ->and($run->summary)->toBeNull()->and(GuardedWrite::$runs)->toBe(0);
    // The model is told why, as the tool's result.
    expect((string) json_encode($fake->requests[1]->messages))->toContain('forbidden');
});

test('authorize() runs again at confirm: access ended between card and confirm runs nothing', function () {
    sicalaReady()->queue(
        ['blocks' => [['tool' => 'invite_member', 'input' => ['title' => 'New title']]]],
        ['blocks' => [['text' => 'It was not changed.']]],
    );
    [$headers, $id, $company] = coreConversation();
    $runId = proposalRunId(postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Rename it'], $headers)->assertOk());

    GuardedWrite::$refuse = 'forbidden';
    postJson("/api/v1/company/sicala/tool-runs/{$runId}/confirm", [], $headers)->assertOk()->streamedContent();

    $run = inCompany($company, fn () => CompanyToolRun::query()->findOrFail($runId));
    expect($run->status->value)->toBe('failed')->and($run->reason)->toBe('policy')->and($run->error_code)->toBe('forbidden')
        ->and(GuardedWrite::$runs)->toBe(0)->and(GuardedWrite::$current)->toBe('Old title');
});

test('C6: the card is rendered once by the server and kept; a decided card still shows old → new', function () {
    sicalaReady()->queue(
        ['blocks' => [['text' => 'Here it is.'], ['tool' => 'invite_member', 'input' => ['title' => 'New title']]]],
        ['blocks' => [['text' => 'Done.']]],
    );
    [$headers, $id, $company] = coreConversation();
    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Rename it'], $headers)->assertOk();
    expect(sseEvent($stream, 'tool.proposal')['summary'])->toBe(['title' => 'Old title → New title']);
    $runId = proposalRunId($stream);
    expect(inCompany($company, fn () => CompanyToolRun::query()->findOrFail($runId))->summary)->toBe(['title' => 'Old title → New title']);

    postJson("/api/v1/company/sicala/tool-runs/{$runId}/confirm", [], $headers)->assertOk()->streamedContent();
    expect(GuardedWrite::$runs)->toBe(1)->and(GuardedWrite::$current)->toBe('New title');

    // Rendering again now would say "New title → New title"; the stored card is shown instead.
    $shown = null;
    foreach ((array) getJson("/api/v1/company/sicala/conversations/{$id}", $headers)->assertOk()->json('data.items') as $item) {
        foreach ((array) data_get($item, 'toolRuns', []) as $one) {
            if (data_get($one, 'id') === $runId) {
                $shown = $one;
            }
        }
    }
    expect(data_get($shown, 'summary'))->toBe(['title' => 'Old title → New title'])
        ->and(data_get($shown, 'status'))->toBe('executed');
});

test('a read tool that opens a page sends it as the stream\'s link; other tools send null', function () {
    sicalaReady()->queue(
        ['blocks' => [['tool' => 'get_my_profile', 'input' => []]]],
        ['blocks' => [['text' => 'Here is the board.']]],
    );
    [$headers, $id] = coreConversation();
    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Open the board'], $headers)->assertOk();
    expect(sseEvent($stream, 'tool.status'))->toBe(['runId' => sseEvent($stream, 'tool.status')['runId'], 'tool' => 'get_my_profile', 'status' => 'executed', 'link' => ['route' => 'board', 'params' => [], 'label' => 'Board']]);
});
