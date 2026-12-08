<?php

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Conversations\SystemPrompt;
use App\Domain\Sicala\Conversations\ToolExecutor;
use App\Domain\Sicala\Services\CardOrder;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRegistry;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P4 run 3 (P12, Q6): Sícala in both doors. The writer's five tools are offered only in the Content
| door (a personal conversation with no company, `door = content`); the producer's four only in the
| company door, to internal people (make_offer to owners and admins). Every change is a proposal the
| person confirms. The writer's Sícala never receives company data (its context has no companies;
| its tools read only the writer's own stories, materials and offers); the producer's tools never
| return a material at all, gated or not.
*/

afterEach(fn () => clearStoragePrefixes('user-files/'));

const WRITER_TOOLS = ['content_my_offers', 'content_my_stories', 'content_open', 'content_propose_story_edit', 'content_propose_visibility'];
const PRODUCER_TOOLS = ['content_make_offer', 'content_open_story', 'content_request_access', 'content_search_stories'];

function contentContext(User $user): ToolContext
{
    return new ToolContext($user, $user->id, null, null, null, true);
}

/** @return list<string> */
function offeredNames(ToolContext $context, ?Company $company = null, ?User $user = null): array
{
    $names = fn (): array => array_map(fn (Tool $t) => $t->name(), app(ToolRegistry::class)->offered($context));

    return $company === null || $user === null ? $names() : asMemberOf($company, $user, $names);
}

/**
 * One tool call with every check, as the executor runs it (ToolsTest's callTool, which lives in that file).
 *
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function contentCall(string $name, array $input, ToolContext $context, ?Company $company = null, ?User $user = null): array
{
    $call = function () use ($name, $input, $context): array {
        $executor = app(ToolExecutor::class);
        $check = $executor->check($name, $input, $context);

        return $check['ok'] ? $executor->run($check['tool'], $check['arguments'], $context) : $check;
    };

    return $company === null || $user === null ? $call() : asMemberOf($company, $user, $call);
}

/**
 * @param  list<string>  $names
 * @return list<string> the content tools among them
 */
function contentOnly(array $names): array
{
    $out = [];
    foreach ($names as $n) {
        if (str_starts_with($n, 'content_')) {
            $out[] = $n;
        }
    }

    return $out;
}

/**
 * A writer who is also a member of another company with a secret project; a published story with
 * a gated material; an offer from Acme. Returns what the tests need.
 *
 * @return array{writer: WriterProfile, user: User, story: Story, acme: Company, owner: User, h: array<string, string>, offer: string, hidden: Company}
 */
function contentWorld(): array
{
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $user = writerUser($writer);
    $hidden = makeCompany(['name' => 'Hidden Studio']);
    addMember($hidden, $user, 'owner');
    makeProject($hidden, ['title' => 'Secret Project Zeta']);
    uploadMaterial($story, writerHeaders($writer), pdfBytes(), 'Gated Bible Omega', 'gated');
    $offer = makeOfferVia($story, $h);

    return ['writer' => $writer, 'user' => $user, 'story' => $story, 'acme' => $acme, 'owner' => $owner, 'h' => $h, 'offer' => $offer, 'hidden' => $hidden];
}

test('doors: the writer\'s tools only in the Content door; the producer\'s only in a company; nothing else in the Content door', function () {
    $w = contentWorld();
    $member = memberOf($w['acme'], 'member');
    $external = memberOf($w['acme'], 'external');

    expect(offeredNames(contentContext($w['user'])))->toBe(WRITER_TOOLS)
        // The same writer, personal door and in a company: no writer tool.
        ->and(contentOnly(offeredNames(toolContext($w['user']))))->toBe([])
        ->and(contentOnly(offeredNames(toolContext($w['user'], $w['hidden']), $w['hidden'], $w['user'])))->toBe(PRODUCER_TOOLS)
        ->and(contentOnly(offeredNames(toolContext($w['owner'], $w['acme']), $w['acme'], $w['owner'])))->toBe(PRODUCER_TOOLS)
        ->and(contentOnly(offeredNames(toolContext($member, $w['acme']), $w['acme'], $member)))->toBe(['content_open_story', 'content_request_access', 'content_search_stories'])
        ->and(contentOnly(offeredNames(toolContext($external, $w['acme']), $w['acme'], $external)))->toBe([]);

    // Called where not offered: refused (C1), never run.
    expect(contentCall('content_my_stories', [], toolContext($w['owner'], $w['acme']), $w['acme'], $w['owner']))->toMatchArray(['ok' => false, 'error' => 'tool_not_allowed'])
        ->and(contentCall('content_search_stories', [], contentContext($w['user'])))->toMatchArray(['ok' => false, 'error' => 'tool_not_allowed'])
        ->and(contentCall('content_make_offer', ['storyId' => $w['story']->id, 'dealType' => 'option', 'exclusive' => true, 'termMonths' => 12, 'terms' => [['label' => 'Fee', 'value' => '10']]], toolContext($member, $w['acme']), $w['acme'], $member))
        ->toMatchArray(['ok' => false, 'error' => 'tool_not_allowed']);
});

test('the Content door: its own conversations, the writer\'s prompt and tools, and no company data reaches the model', function () {
    $w = contentWorld();
    $wh = writerHeaders($w['writer']);
    $fake = sicalaReady()->queue(
        ['blocks' => [['tool' => 'content_my_offers', 'input' => []]]],
        ['blocks' => [['tool' => 'content_my_stories', 'input' => ['storyId' => $w['story']->id]]]],
        ['blocks' => [['text' => 'Acme offers an option.']]],
    );
    $id = sicalaConversation($wh, '/api/v1/me/content/sicala');
    $stream = postJson("/api/v1/me/content/sicala/conversations/{$id}/messages", ['text' => 'What offers do I have?'], $wh)->assertOk();
    expect(sseNames($stream))->toContain('message.end');

    $chat = array_values(array_filter($fake->requests, fn ($r) => $r->purpose === 'chat'));
    expect($chat[0]->system)->toBe(SystemPrompt::WRITER)
        ->and(array_column($chat[0]->tools, 'name'))->toBe(WRITER_TOOLS);
    $sent = (string) json_encode(array_map(fn ($r) => $r->messages, $fake->requests), JSON_UNESCAPED_UNICODE);
    // The writer's own offer (with the offering company's name, as on the offers page) and own
    // material names are there; nothing of the writer's other company or its project, no company list.
    expect($sent)->toContain('Acme')->toContain('The Border')->toContain('Gated Bible Omega');
    foreach (['Hidden Studio', 'Secret Project Zeta', '"companies"', 'currentCompany'] as $never) {
        expect(str_contains($sent, $never))->toBeFalse($never);
    }

    // Listed only in its own door; the personal door does not find it, nor the reverse.
    $personal = sicalaConversation($wh);
    expect(array_column((array) getJson('/api/v1/me/content/sicala/conversations', $wh)->json('data'), 'id'))->toBe([$id])
        ->and(array_column((array) getJson('/api/v1/me/sicala/conversations', $wh)->json('data'), 'id'))->toBe([$personal]);
    getJson("/api/v1/me/sicala/conversations/{$id}", $wh)->assertNotFound();
    getJson("/api/v1/me/content/sicala/conversations/{$personal}", $wh)->assertNotFound();

    // Someone without the writer persona has no Content door.
    $someone = signedInHeaders(User::factory()->create());
    getJson('/api/v1/me/content/sicala/conversations', $someone)->assertForbidden();
});

test('writer changes are proposals: nothing changes until the writer confirms, through the Content door', function () {
    $w = contentWorld();
    $wh = writerHeaders($w['writer']);
    $story = makeStory($w['writer'], ['title' => 'Draft one', 'logline' => 'Old logline']);
    sicalaReady()->queue(
        ['blocks' => [['tool' => 'content_propose_story_edit', 'input' => ['storyId' => $story->id, 'logline' => 'A sharper logline', 'tagline' => 'New tag']]]],
        ['blocks' => [['text' => 'Saved.']]],
    );
    $id = sicalaConversation($wh, '/api/v1/me/content/sicala');
    $stream = postJson("/api/v1/me/content/sicala/conversations/{$id}/messages", ['text' => 'Sharpen my logline'], $wh)->assertOk();
    expect(sseEvent($stream, 'tool.proposal')['summary'] ?? null)->toEqual(['story' => 'Draft one', 'logline' => 'Old logline → A sharper logline', 'tagline' => '— → New tag'])
        ->and(Story::query()->find($story->id)?->logline)->toBe('Old logline');

    $run = proposalRunId($stream);
    // Not from the personal door.
    postJson("/api/v1/me/sicala/tool-runs/{$run}/confirm", [], $wh)->assertNotFound();
    postJson("/api/v1/me/content/sicala/tool-runs/{$run}/confirm", [], $wh)->assertOk()->streamedContent();
    expect(Story::query()->find($story->id)?->only(['logline', 'tagline']))->toBe(['logline' => 'A sharper logline', 'tagline' => 'New tag']);

    // Public / Gated, and the story editor's own refusals.
    $doc = StoryDocument::query()->where('story_id', $w['story']->id)->sole();
    $ctx = contentContext($w['user']);
    expect(contentCall('content_propose_visibility', ['storyId' => $w['story']->id, 'documentId' => $doc->id, 'visibility' => 'public'], $ctx))->toMatchArray(['ok' => true]);
    expect(StoryDocument::query()->find($doc->id)?->visibility->value)->toBe('public');
    $w['story']->forceFill(['status' => 'optioned'])->save();
    expect(app(ToolRegistry::class)->find('content_propose_story_edit')?->authorize(['storyId' => $w['story']->id, 'logline' => 'x'], $ctx))->toBe('story_not_editable')
        // Another writer's story is never found.
        ->and(app(ToolRegistry::class)->find('content_propose_story_edit')?->authorize(['storyId' => makeStory(makeWriter('Otra'))->id, 'logline' => 'x'], $ctx))->toBe('not_found');
});

test('content_open: a story, the offers, or an offer with the counter form filled (only while it awaits the writer)', function () {
    $w = contentWorld();
    $ctx = contentContext($w['user']);
    expect(contentCall('content_open', ['page' => 'offer', 'offerId' => $w['offer'], 'counterNote' => 'Twelve months is long', 'counterTermLabel' => 'Fee', 'counterTermValue' => '15000'], $ctx)['result'] ?? null)
        ->toBe(['route' => 'write-offer', 'params' => ['offerId' => $w['offer'], 'note' => 'Twelve months is long', 'termLabel' => 'Fee', 'termValue' => '15000', 'counter' => '1'], 'label' => 'The Border · counter'])
        ->and(contentCall('content_open', ['page' => 'story', 'storyId' => makeStory(makeWriter('Otra'))->id], $ctx))->toMatchArray(['ok' => false, 'error' => 'not_found']);

    asCall('POST', "/me/offers/{$w['offer']}/counter", writerHeaders($w['writer']), ['note' => 'More'])->assertOk();
    expect(contentCall('content_open', ['page' => 'offer', 'offerId' => $w['offer'], 'counterNote' => 'Again'], $ctx))->toMatchArray(['ok' => false, 'error' => 'offer_not_open']);
});

test('producer search: public fields and the company\'s own offer and request; never a material, its name or the concept', function () {
    $w = contentWorld();
    $north = makeCompany(['name' => 'Northlight']);
    $nora = memberOf($north, 'member');
    // Acme asked for access and was granted: still no material through Sícala.
    $req = textOf(asCall('POST', "/content/stories/{$w['story']->id}/requests", $w['h'], ['acknowledged' => true])->json('data.id'));
    asCall('POST', "/me/requests/{$req}/grant", writerHeaders($w['writer']))->assertOk();

    $acme = contentCall('content_search_stories', ['query' => 'border'], toolContext($w['owner'], $w['acme']), $w['acme'], $w['owner']);
    $other = contentCall('content_search_stories', [], toolContext($nora, $north), $north, $nora);
    expect((array) data_get($acme, 'result.stories.0'))->toMatchArray(['title' => 'The Border', 'penName' => 'La Pluma', 'format' => 'Series', 'genre' => 'Drama', 'myAccessRequest' => 'granted'])
        ->and(data_get($acme, 'result.stories.0.myOffer.id'))->toBe($w['offer'])
        // Northlight sees the story, never Acme's offer or request.
        ->and((array) data_get($other, 'result.stories.0'))->toMatchArray(['title' => 'The Border', 'myOffer' => null, 'myAccessRequest' => null]);
    $all = (string) json_encode([$acme, $other], JSON_UNESCAPED_UNICODE);
    foreach (['Gated Bible Omega', 'A concept.', 'file'] as $never) {
        expect(str_contains($all, $never))->toBeFalse($never);
    }
});

test('producer proposals: request access and make an offer run only after confirm, in the current company', function () {
    $writer = makeWriter('Nueva');
    $story = makeStory($writer, ['title' => 'Second Story'], 'available');
    $acme = makeCompany(['name' => 'Acme']);
    $owner = memberOf($acme, 'owner');
    $h = actingInCompany($owner, $acme);
    sicalaReady()->queue(
        ['blocks' => [['tool' => 'content_make_offer', 'input' => ['storyId' => $story->id, 'dealType' => 'option', 'exclusive' => true, 'termMonths' => 18, 'terms' => [['label' => 'Fee', 'value' => '20,000 EUR']], 'note' => 'We love it']]]],
        ['blocks' => [['text' => 'Offer sent.']]],
        ['blocks' => [['tool' => 'content_request_access', 'input' => ['storyId' => $story->id]]]],
        ['blocks' => [['text' => 'Asked.']]],
    );
    $id = sicalaConversation($h, '/api/v1/company/sicala');
    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Offer 20,000 EUR for 18 months, exclusive option'], $h)->assertOk();
    expect(sseEvent($stream, 'tool.proposal')['summary'] ?? null)->toEqual([
        'story' => 'Second Story', 'writer' => 'Nueva', 'dealType' => 'Option', 'exclusive' => 'Yes', 'termMonths' => '18', 'terms.Fee' => '20,000 EUR', 'note' => 'We love it',
    ])->and(inCompany($acme, fn () => Offer::query()->count()))->toBe(0);
    postJson('/api/v1/company/sicala/tool-runs/'.proposalRunId($stream).'/confirm', [], $h)->assertOk()->streamedContent();
    expect(inCompany($acme, fn () => Offer::query()->sole()->only(['story_id', 'term_months', 'created_by'])))->toBe(['story_id' => $story->id, 'term_months' => 18, 'created_by' => $owner->id]);

    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Ask for the materials'], $h)->assertOk();
    expect(textOf(data_get(sseEvent($stream, 'tool.proposal'), 'summary.confidentiality')))->toContain('confidential')
        ->and(inCompany($acme, fn () => StoryAccessRequest::query()->count()))->toBe(0);
    postJson('/api/v1/company/sicala/tool-runs/'.proposalRunId($stream).'/confirm', [], $h)->assertOk()->streamedContent();
    expect(inCompany($acme, fn () => StoryAccessRequest::query()->sole()->requested_by))->toBe($owner->id);

    // An owner's own story: the action's refusal becomes the tool's result.
    $mine = makeStory(WriterProfile::query()->create(['user_id' => $owner->id, 'pen_name' => 'Owner Pen']), ['title' => 'Mine'], 'available');
    expect(contentCall('content_request_access', ['storyId' => $mine->id], toolContext($owner, $acme), $acme, $owner))->toMatchArray(['ok' => false, 'error' => 'own_story']);
});

test('an offer card keeps its order when stored: terms in their place, the note last', function () {
    // Postgres keeps no key order in jsonb (CardOrder): `terms.<label>` takes the place of `terms`.
    $stored = ['note' => 'n', 'terms.Fee' => '10k', 'story' => 'S', 'termMonths' => '18', 'terms.Credit' => 'Writer', 'writer' => 'W', 'dealType' => 'Option', 'exclusive' => 'Yes'];
    expect(array_keys(CardOrder::sort($stored)))
        ->toBe(['story', 'writer', 'dealType', 'exclusive', 'termMonths', 'terms.Fee', 'terms.Credit', 'note']);
});

// Pedram's walk Z4 (2026-12-08): the offer tool checks the action's rules before a card (and again at
// confirm): no card for an optioned story, for the company's second offer (open or accepted) or for
// the person's own story; the refusal is a reason the model says plainly, never a card.
test('the offer tool refuses an optioned story, a second offer from the same company and an own story, before a card', function () {
    $w = contentWorld();
    $args = fn (Story $s): array => ['storyId' => $s->id, 'dealType' => 'option', 'exclusive' => false, 'termMonths' => 12, 'terms' => [['label' => 'Fee', 'value' => '10']]];
    $check = fn (Story $s, User $u, Company $c): array => asMemberOf($c, $u, fn () => app(ToolExecutor::class)->check('content_make_offer', $args($s), toolContext($u, $c)));

    $north = makeCompany(['name' => 'Northlight']);
    $northOwner = memberOf($north, 'owner');

    // (b) The same company, its offer still open: refused; another company may (a card is offered).
    expect($check($w['story'], $w['owner'], $w['acme']))->toMatchArray(['ok' => false, 'reason' => 'policy', 'error' => 'offer_exists'])
        ->and($check($w['story'], $northOwner, $north)['ok'])->toBeTrue();

    // (b) A deal accepted, not exclusive: the same company is refused; another company still may.
    $open = makeStory($w['writer'], ['title' => 'Open Deal'], 'available');
    $deal = makeOfferVia($open, $w['h'], ['exclusive' => false, 'dealType' => 'shopping']);
    asCall('POST', "/me/offers/{$deal}/accept", writerHeaders($w['writer']))->assertOk();
    expect($check($open, $w['owner'], $w['acme']))->toMatchArray(['ok' => false, 'error' => 'offer_exists'])
        ->and($check($open, $northOwner, $north)['ok'])->toBeTrue();

    // (a) An exclusive deal accepted: the story is optioned and takes no offer from anyone.
    asCall('POST', "/me/offers/{$w['offer']}/accept", writerHeaders($w['writer']))->assertOk();
    expect($check($w['story'], $northOwner, $north))->toMatchArray(['ok' => false, 'error' => 'story_not_available'])
        ->and($check($w['story'], $w['owner'], $w['acme']))->toMatchArray(['ok' => false, 'error' => 'story_not_available']);

    // The writer's own story, from a company the writer owns.
    expect($check($open, $w['user'], $w['hidden']))->toMatchArray(['ok' => false, 'error' => 'own_story']);
});
