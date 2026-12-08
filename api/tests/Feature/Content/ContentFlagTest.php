<?php

use App\Domain\Content\Services\ContentGate;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Jobs\SendNotificationMail;
use App\Domain\Platform\Models\Notification;
use App\Domain\Platform\Services\Flags;
use App\Domain\Sicala\Conversations\SystemPrompt;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRegistry;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;

/*
| CH-012 — the flag `content.enabled` (H1–H5; P1 = C). Off: the marketplace does not exist for that
| context (404 on the server, no notices, no Sícala tools). A company can be kept out while the flag is
| on. Nothing is deleted: on again, everything is back as it was (H4).
*/

/**
 * @param  array<string, string>  $headers
 * @param  array<string, mixed>  $body
 */
function flagCall(string $method, string $path, array $headers, array $body = []): int
{
    return asCall($method, $path, $headers, $body)->status();
}

/** @return list<string> the content tools offered in a context */
function contentToolsOffered(ToolContext $context, ?Company $company = null, ?User $user = null): array
{
    $names = fn (): array => array_values(array_filter(
        array_map(fn (Tool $t) => $t->name(), app(ToolRegistry::class)->offered($context)),
        fn (string $n): bool => str_starts_with($n, 'content_'),
    ));

    return $company === null || $user === null ? $names() : asMemberOf($company, $user, $names);
}

/**
 * @param  array<string, string>  $headers
 * @return list<string>
 */
function noticeTypes(array $headers): array
{
    return jsonStrings(asCall('GET', '/me/notifications', $headers)->assertOk(), 'data.*.type');
}

/** @param  array<string, string>  $headers */
function unreadNotices(array $headers): int
{
    $count = asCall('GET', '/me/notifications/unread-count', $headers)->json('data.unread');
    assert(is_int($count));

    return $count;
}

/**
 * @param  array<string, string>  $headers
 * @return list<string>
 */
function preferenceTypes(array $headers): array
{
    return jsonStrings(asCall('GET', '/me/notification-preferences', $headers)->assertOk(), 'data.*.type');
}

function keepOut(Company $company): void
{
    app(Flags::class)->set(ContentGate::FLAG, false, $company->id);
}

it('is registered off by default, global with a company override', function () {
    expect(Flags::registered()['content.enabled'])->toBe(['scope' => 'global_company', 'default_on_in' => []]);
    Feature::for(null)->forget('content.enabled');
    Feature::flushCache();
    expect(app(ContentGate::class)->writers())->toBeFalse();
});

it('answers 404 on the writer\'s and the company\'s content routes while off, before any check of the request', function () {
    [$writer, $story, $company, , $producer] = dealWorld();
    $w = writerHeaders($writer);
    // On: the routes exist (the same calls succeed or validate).
    expect(flagCall('GET', '/me/stories', $w))->toBe(200)
        ->and(flagCall('GET', '/me/offers', $w))->toBe(200)
        ->and(flagCall('GET', '/me/writer', $w))->toBe(200)
        ->and(flagCall('POST', '/me/stories', $w))->toBe(422)
        ->and(flagCall('GET', '/me/content/sicala', $w))->toBe(200)
        ->and(flagCall('GET', '/content/stories', $producer))->toBe(200)
        ->and(flagCall('GET', "/content/stories/{$story->id}", $producer))->toBe(200)
        ->and(flagCall('GET', '/content/offers', $producer))->toBe(200)
        ->and(flagCall('POST', "/content/stories/{$story->id}/offers", $producer))->toBe(422);

    contentOff();

    foreach ([
        ['GET', '/me/stories', $w], ['GET', '/me/offers', $w], ['GET', '/me/writer', $w], ['POST', '/me/stories', $w],
        ['GET', "/me/stories/{$story->id}", $w], ['GET', '/me/content/counts', $w], ['GET', '/me/content/sicala', $w],
        ['GET', '/content/stories', $producer], ['GET', "/content/stories/{$story->id}", $producer],
        ['GET', '/content/offers', $producer], ['GET', '/content/counts', $producer],
        ['POST', "/content/stories/{$story->id}/offers", $producer], ['POST', "/content/stories/{$story->id}/requests", $producer],
    ] as [$method, $path, $headers]) {
        expect(flagCall($method, $path, $headers))->toBe(404, "{$method} {$path}");
    }
    // Becoming a writer, and the persona's data, stay as they are.
    $someone = memberOf($company, 'member');
    expect(flagCall('POST', '/me/writer', signedInHeaders($someone), ['penName' => 'Nueva']))->toBe(404);
    expect(DB::table('writer_profiles')->where('user_id', $someone->id)->exists())->toBeFalse()
        ->and(DB::table('stories')->where('id', $story->id)->exists())->toBeTrue();
});

it('closes sign-up while off, even with signup.open on, and the sign-in page offers no link', function () {
    signupOn();
    expect(Pest\Laravel\getJson('/api/v1/auth/options')->json('data.signup'))->toBeTrue();

    contentOff();
    expect(Pest\Laravel\getJson('/api/v1/auth/options')->json('data.signup'))->toBeFalse();
    expect(flagCall('POST', '/auth/signup', [], ['email' => 'new@example.test', 'name' => 'New', 'penName' => 'Pen']))->toBe(404)
        ->and(flagCall('POST', '/auth/signup/verify', [], ['email' => 'new@example.test', 'code' => '123456']))->toBe(404);
});

it('tells the web whether content exists: the person (global) and each company (P1 = C)', function () {
    [$writer, , $company, $owner, $producer] = dealWorld();
    expect(asCall('GET', '/me', writerHeaders($writer))->json('data.contentEnabled'))->toBeTrue()
        ->and(asCall('GET', '/company', $producer)->json('data.contentEnabled'))->toBeTrue();

    contentOff();
    expect(asCall('GET', '/me', writerHeaders($writer))->json('data.contentEnabled'))->toBeFalse()
        ->and(asCall('GET', '/me', $producer)->json('data.writer'))->toBeNull()
        ->and(asCall('GET', '/company', $producer)->json('data.contentEnabled'))->toBeFalse()
        ->and(asCall('GET', '/me/companies', $producer)->json('data.0.contentEnabled'))->toBeFalse();
    // The writer persona stays as data: it is the web that leaves the door out.
    expect(asCall('GET', '/me', writerHeaders($writer))->json('data.writer.penName'))->toBe('La Pluma');
});

it('keeps one company out while the flag is on; the writers and other companies keep it (P1 = C)', function () {
    [$writer, $story, $company, , $producer] = dealWorld();
    $other = makeCompany(['name' => 'Beta']);
    $otherHeaders = actingInCompany(memberOf($other, 'owner'), $other);

    keepOut($company);

    expect(flagCall('GET', '/content/stories', $producer))->toBe(404)
        ->and(flagCall('GET', "/content/stories/{$story->id}", $producer))->toBe(404)
        ->and(asCall('GET', '/company', $producer)->json('data.contentEnabled'))->toBeFalse()
        ->and(asCall('GET', '/me/companies', $producer)->json('data.0.contentEnabled'))->toBeFalse()
        ->and(flagCall('GET', '/content/stories', $otherHeaders))->toBe(200)
        ->and(flagCall('GET', '/me/stories', writerHeaders($writer)))->toBe(200);

    // Following the global value again: back.
    app(Flags::class)->set(ContentGate::FLAG, true, $company->id);
    expect(flagCall('GET', '/content/stories', $producer))->toBe(200);

    // A company cannot be switched on before the global flag: its own "on" only follows the global value.
    contentOff();
    app(Flags::class)->set(ContentGate::FLAG, true, $company->id);
    expect(flagCall('GET', '/content/stories', $producer))->toBe(404)
        ->and(app(ContentGate::class)->forCompany($company->id))->toBeFalse();
});

it('fails closed: a flag that cannot be read is off', function () {
    [$writer, , $company] = dealWorld();
    $headers = writerHeaders($writer);
    // Pennant cannot read the flag (its store is not there): every read throws.
    config(['pennant.stores.unreadable' => ['driver' => 'missing']]);
    Feature::setDefaultDriver('unreadable');
    Feature::flushCache();

    expect(app(ContentGate::class)->writers())->toBeFalse()
        ->and(app(ContentGate::class)->forCompany($company->id))->toBeFalse()
        ->and(flagCall('GET', '/me/stories', $headers))->toBe(404);
});

it('hides content notices while their side is off and shows them again, unread, when it is on (H2a, H2b, H4)', function () {
    [$writer, $story, $company, $owner, $producer] = dealWorld();
    $writerUser = writerUser($writer);
    $other = memberOf(makeCompany(['name' => 'Beta']), 'owner');
    /** @param array<string, string> $data */
    $note = fn (User $to, string $type, ?string $companyId, array $data) => Notification::query()->create(['user_id' => $to->id, 'about_company_id' => $companyId, 'actor_id' => $other->id, 'type' => $type, 'data' => $data]);
    $note($writerUser, 'content_access_requested', null, ['story' => $story->id]);
    $note($owner, 'content_access_granted', $company->id, ['story' => $story->id]);
    $note($owner, 'role_changed', $company->id, ['role' => 'admin']);

    expect(noticeTypes(writerHeaders($writer)))->toBe(['content_access_requested'])
        ->and(noticeTypes($producer))->toContain('content_access_granted')
        ->and(unreadNotices($producer))->toBe(2);

    contentOff();
    expect(noticeTypes(writerHeaders($writer)))->toBe([])
        ->and(unreadNotices(writerHeaders($writer)))->toBe(0)
        ->and(noticeTypes($producer))->toBe(['role_changed'])
        ->and(unreadNotices($producer))->toBe(1);
    // Read-all reads only what is shown: the hidden notices stay unread.
    asCall('POST', '/me/notifications/read-all', $producer)->assertNoContent();

    contentOn();
    expect(noticeTypes(writerHeaders($writer)))->toBe(['content_access_requested'])
        ->and(noticeTypes($producer))->toContain('content_access_granted')
        ->and(unreadNotices($producer))->toBe(1);
});

it('leaves the content types out of the notification settings when content exists nowhere for the person', function () {
    [$writer, , , , $producer] = dealWorld();
    expect(preferenceTypes($producer))->toContain('content_offer_accepted');

    contentOff();
    expect(preg_grep('/^content_/', preferenceTypes($producer)))->toBe([])
        ->and(preg_grep('/^content_/', preferenceTypes(writerHeaders($writer))))->toBe([])
        ->and(preferenceTypes($producer))->toContain('role_changed');
});

it('does not mail a content notice while its side is off (H2d)', function () {
    [$writer, $story] = dealWorld();
    $writerUser = writerUser($writer);
    Mail::fake();

    contentOff();
    app()->call([new SendNotificationMail('content_access_requested', $writerUser->id, null, null, ['story' => $story->id], null), 'handle']);
    Mail::assertNothingSent();

    contentOn();
    app()->call([new SendNotificationMail('content_access_requested', $writerUser->id, null, null, ['story' => $story->id], null), 'handle']);
    Mail::assertSentCount(1);
});

it('offers no content tool in either door while off, and refuses one proposed before (H2c)', function () {
    [$writer, , $company, $owner] = dealWorld();
    $writerContext = new ToolContext(writerUser($writer), $writer->user_id, null, null, null, true);
    $companyContext = toolContext($owner, $company);
    expect(contentToolsOffered($writerContext))->not->toBe([])
        ->and(contentToolsOffered($companyContext, $company, $owner))->not->toBe([]);

    contentOff();
    expect(contentToolsOffered($writerContext))->toBe([])
        ->and(contentToolsOffered($companyContext, $company, $owner))->toBe([]);
    // A card shown before the flag went off is refused at confirm: the executor checks usable() again.
    $tool = app(ToolRegistry::class)->find('content_search_stories');
    assert($tool instanceof Tool);
    expect(asMemberOf($company, $owner, fn () => app(ToolRegistry::class)->usable($tool, $companyContext)))->toBeFalse();
});

it('leaves the Content section out of the company prompt while off', function () {
    expect(SystemPrompt::TEXT)->toBe(SystemPrompt::BASE."\n\n".SystemPrompt::CONTENT)
        ->and(SystemPrompt::BASE)->not->toContain('content_')
        ->and(SystemPrompt::BASE)->not->toContain('Content (stories')
        ->and(SystemPrompt::BASE)->not->toContain('writer')
        ->and(SystemPrompt::CONTENT)->toContain('content_search_stories');

    [, , $company, $owner, $producer] = dealWorld();
    Mail::fake();
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'Hola.']]], ['blocks' => [['text' => 'Hola.']]]);
    $conversation = sicalaConversation($producer, '/api/v1/company/sicala');
    Pest\Laravel\postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => 'Hi'], $producer)->assertOk()->streamedContent();
    contentOff();
    Pest\Laravel\postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => 'Hi again'], $producer)->assertOk()->streamedContent();

    // requests[1] is the conversation's title (its own fixed prompt); the second turn is the last.
    $second = $fake->requests[count($fake->requests) - 1];
    expect($fake->requests[0]->system)->toBe(SystemPrompt::TEXT)
        ->and(str_contains((string) json_encode($fake->requests[0]->tools), '"content_'))->toBeTrue()
        ->and($second->system)->toBe(SystemPrompt::BASE)
        ->and(str_contains((string) json_encode($second->tools), '"content_'))->toBeFalse();
});

it('restores exactly what a producer and a writer see after off and on again (H4)', function () {
    [$writer, $story, $company, $owner, $producer] = dealWorld();
    makeOfferVia($story, $producer);
    asCall('POST', "/content/stories/{$story->id}/requests", $producer, ['confirm' => true]);
    $w = writerHeaders($writer);
    $views = fn (): array => [
        'producer' => [
            '/content/stories' => asCall('GET', '/content/stories', $producer)->json(),
            '/content/offers' => asCall('GET', '/content/offers', $producer)->json(),
            '/content/counts' => asCall('GET', '/content/counts', $producer)->json(),
            'story' => asCall('GET', "/content/stories/{$story->id}", $producer)->json(),
            '/company' => asCall('GET', '/company', $producer)->json(),
            'notifications' => asCall('GET', '/me/notifications', $producer)->json(),
        ],
        'writer' => [
            '/me' => asCall('GET', '/me', $w)->json(),
            '/me/stories' => asCall('GET', '/me/stories', $w)->json(),
            '/me/offers' => asCall('GET', '/me/offers', $w)->json(),
            '/me/content/counts' => asCall('GET', '/me/content/counts', $w)->json(),
            'notifications' => asCall('GET', '/me/notifications', $w)->json(),
        ],
    ];
    expect(asCall('GET', '/me/offers', $w)->json('data'))->not->toBe([]);
    $before = $views();

    contentOff();
    expect(flagCall('GET', '/content/offers', $producer))->toBe(404)
        ->and(flagCall('GET', '/me/offers', $w))->toBe(404);
    contentOn();

    expect($views())->toBe($before);
});

it('is switched by a platform admin: globally, and a company kept out or following (console and feature:set)', function () {
    [$admin] = enrolledAdmin();
    [$h] = adminHeaders($admin);
    $company = makeCompany(['name' => 'Acme']);
    contentOff();

    asCall('PUT', '/admin/flags/content.enabled', $h, ['value' => true])->assertOk()->assertJsonPath('data.to', true);
    expect(app(ContentGate::class)->writers())->toBeTrue();

    asCall('PUT', '/admin/flags/content.enabled', $h, ['value' => false, 'companyId' => $company->id])->assertOk()
        ->assertJsonPath('data.from', true)->assertJsonPath('data.to', false);
    expect(app(ContentGate::class)->forCompany($company->id))->toBeFalse();
    $flags = asCall('GET', '/admin/flags', $h)->assertOk();
    $index = array_search('content.enabled', jsonStrings($flags, 'data.*.flag'), true);
    expect($flags->json("data.{$index}.scope"))->toBe('global_company')
        ->and($flags->json("data.{$index}.globalValue"))->toBeTrue();
    $companies = jsonStrings($flags, "data.{$index}.companies.*.companyId");
    expect($flags->json("data.{$index}.companies.".array_search($company->id, $companies, true).'.value'))->toBeFalse();
    $page = asCall('GET', "/admin/companies/{$company->id}", $h)->assertOk();
    $at = array_search('content.enabled', jsonStrings($page, 'data.flags.*.flag'), true);
    expect($page->json("data.flags.{$at}"))->toBe(['flag' => 'content.enabled', 'scope' => 'global_company', 'value' => false]);

    expect(runArtisan('feature:set', ['flag' => 'content.enabled', 'state' => 'on', '--company' => $company->id]))->toBe(0);
    expect(app(ContentGate::class)->forCompany($company->id))->toBeTrue();
    expect(runArtisan('feature:set', ['flag' => 'content.enabled', 'state' => 'off']))->toBe(0);
    expect(app(ContentGate::class)->writers())->toBeFalse()->and(app(ContentGate::class)->forCompany($company->id))->toBeFalse();
    expect(DB::table('platform_activity')->where('event', 'flag.changed')->count())->toBeGreaterThanOrEqual(2);
});
