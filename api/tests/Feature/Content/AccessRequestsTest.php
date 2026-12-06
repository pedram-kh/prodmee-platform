<?php

use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Content\Models\StoryInterest;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Tenancy\Models\Company;

/*
| P4 run 2 (P4 = A, Clearance Q4, Q5): a company asks for a story's gated materials; the writer
| grants, declines or revokes. Any internal person asks (the confidentiality note ticked); never an
| external, never on one's own story; one live request per company and story. A grant opens the
| gated materials to that company at once; a revoke closes them at once (link refused on the next
| request). The writer reads the requests through X2 (WriterRequestsIsolationTest).
*/

afterEach(fn () => clearStoragePrefixes('user-files/'));

/** @return array{0: WriterProfile, 1: Story, 2: Company, 3: User, 4: array<string, string>, 5: string, 6: User, 7: array<string, string>} */
function gatedStory(): array
{
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $member = memberOf($acme, 'member');
    $mh = actingInCompany($member, $acme);
    uploadMaterial($story, writerHeaders($writer), pdfBytes(), 'Pilot script', 'gated');
    $doc = StoryDocument::query()->sole()->id;

    return [$writer, $story, $acme, $member, $mh, $doc, $owner, $h];
}

test('a member asks with the note ticked; the writer is told; the company is interested; no second live request', function () {
    [$writer, $story, $acme, $member, $mh] = gatedStory();

    asCall('POST', "/content/stories/{$story->id}/requests", $mh, [])->assertStatus(422);
    asCall('POST', "/content/stories/{$story->id}/requests", $mh, ['acknowledged' => true])->assertCreated()->assertJsonPath('data.status', 'pending');
    asCall('POST', "/content/stories/{$story->id}/requests", $mh, ['acknowledged' => true])->assertStatus(409)->assertJsonPath('error.code', 'access_exists');

    $req = inCompany($acme, fn () => StoryAccessRequest::query()->sole());
    expect($req->requested_by)->toBe($member->id)
        ->and($req->acknowledged_at)->not->toBeNull()
        ->and(noticesOf($writer->user_id))->toBe(['content_access_requested'])
        ->and(inCompany($acme, fn () => StoryInterest::query()->count()))->toBe(1)
        ->and(inCompany($acme, fn () => CompanyActivity::query()->where('event', 'content.access_requested')->count()))->toBe(1);

    asCall('GET', "/content/stories/{$story->id}", $mh)->assertJsonPath('data.access', 'pending')->assertJsonPath('data.canRequest', false);
});

test('grant opens the gated material to that company only, at once; revoke closes it at once', function () {
    [$writer, $story, $acme, $member, $mh, $doc] = gatedStory();
    $other = makeCompany(['name' => 'Other']);
    $oh = actingInCompany(memberOf($other), $other);
    asCall('POST', "/content/stories/{$story->id}/requests", $mh, ['acknowledged' => true])->assertCreated();
    $reqId = inCompany($acme, fn () => StoryAccessRequest::query()->sole()->id);
    $link = "/content/stories/{$story->id}/documents/{$doc}/link";

    asCall('GET', $link, $mh)->assertStatus(403);
    asCall('POST', "/me/requests/{$reqId}/grant", writerHeaders($writer))->assertOk()->assertJsonPath('data.status', 'granted')->assertJsonPath('data.companyName', 'Acme');
    asCall('GET', $link, $mh)->assertOk();
    asCall('GET', $link, $oh)->assertStatus(403);
    asCall('GET', "/content/stories/{$story->id}", $mh)->assertJsonPath('data.materials.0.unlocked', true);

    asCall('POST', "/me/requests/{$reqId}/revoke", writerHeaders($writer))->assertOk()->assertJsonPath('data.status', 'revoked');
    asCall('GET', $link, $mh)->assertStatus(403);
    asCall('GET', "/content/stories/{$story->id}", $mh)->assertJsonPath('data.materials.0.unlocked', false)->assertJsonPath('data.canRequest', true);

    expect(noticesOf($member->id))->toBe(['content_access_granted'])
        ->and(AccountActivity::query()->where('user_id', $writer->user_id)->whereIn('event', ['content.access_granted', 'content.access_revoked'])->count())->toBe(2)
        ->and(inCompany($acme, fn () => CompanyActivity::query()->whereIn('event', ['content.access_granted', 'content.access_revoked'])->count()))->toBe(2);
});

test('decline: the requester is told; a declined company may ask again; answers only from the right state', function () {
    [$writer, $story, $acme, $member, $mh] = gatedStory();
    asCall('POST', "/content/stories/{$story->id}/requests", $mh, ['acknowledged' => true])->assertCreated();
    $reqId = inCompany($acme, fn () => StoryAccessRequest::query()->sole()->id);

    asCall('POST', "/me/requests/{$reqId}/revoke", writerHeaders($writer))->assertStatus(409)->assertJsonPath('error.code', 'request_not_open');
    asCall('POST', "/me/requests/{$reqId}/decline", writerHeaders($writer))->assertOk()->assertJsonPath('data.status', 'declined');
    asCall('POST', "/me/requests/{$reqId}/grant", writerHeaders($writer))->assertStatus(409);

    expect(noticesOf($member->id))->toBe(['content_access_declined']);
    asCall('POST', "/content/stories/{$story->id}/requests", $mh, ['acknowledged' => true])->assertCreated();
});

test('never an external, a partner company or on a story you wrote; a draft is not found', function () {
    [$writer, $story, $acme] = gatedStory();
    $external = actingInCompany(memberOf($acme, 'external'), $acme);
    asCall('POST', "/content/stories/{$story->id}/requests", $external, ['acknowledged' => true])->assertForbidden();

    // The writer, as a member of a company: never on their own story (P2).
    $studio = makeCompany(['name' => 'Studio']);
    addMember($studio, writerUser($writer), 'member');
    asCall('POST', "/content/stories/{$story->id}/requests", actingInCompany(writerUser($writer), $studio), ['acknowledged' => true])
        ->assertForbidden()->assertJsonPath('error.code', 'own_story');

    $draft = makeStory($writer, ['title' => 'Draft']);
    asCall('POST', "/content/stories/{$draft->id}/requests", actingInCompany(memberOf($acme), $acme), ['acknowledged' => true])->assertNotFound();
});

test('the writer lists a story\'s requests, pending first, with the company and the requester; the interest count', function () {
    [$writer, $story, $acme, $member, $mh] = gatedStory();
    $other = makeCompany(['name' => 'Northlight']);
    asCall('POST', "/content/stories/{$story->id}/requests", $mh, ['acknowledged' => true])->assertCreated();
    asCall('POST', "/content/stories/{$story->id}/requests", actingInCompany(memberOf($other, 'admin', ['name' => 'Nora']), $other), ['acknowledged' => true])->assertCreated();
    $first = inCompany($acme, fn () => StoryAccessRequest::query()->sole()->id);
    asCall('POST', "/me/requests/{$first}/grant", writerHeaders($writer))->assertOk();

    $rows = jsonRows(asCall('GET', "/me/stories/{$story->id}/requests", writerHeaders($writer))->assertOk(), 'data');
    expect(array_column($rows, 'companyName'))->toBe(['Northlight', 'Acme'])
        ->and(array_column($rows, 'status'))->toBe(['pending', 'granted'])
        ->and($rows[0]['requesterName'])->toBe('Nora');
    asCall('GET', "/me/stories/{$story->id}", writerHeaders($writer))->assertJsonPath('data.interest', 2);
    asCall('GET', '/me/content/counts', writerHeaders($writer))->assertJsonPath('data.requests', 1);
});
