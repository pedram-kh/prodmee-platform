<?php

use App\Domain\Content\Models\StoryDocument;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\UserFile;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| P4 run 1 (P6, P7 = A): a story's materials. Presigned upload, the same checks as every document
| (a refused file never joins), up to 20 per story, Public or Gated, ordered; a video in parts. The
| writer's materials count against a 2 GB quota per writer. The file's own name is kept.
*/

afterEach(function () {
    clearStoragePrefixes('user-files/');
    abortAllMultipart();
});

test('a writer uploads a PDF: it joins the story with its name, kind, visibility and file name, logged; a 60-second link opens it', function () {
    $writer = makeWriter();
    $story = makeStory($writer);
    $h = writerHeaders($writer);

    uploadMaterial($story, $h, pdfBytes(2), 'Pilot script', 'gated', 'script')->assertStatus(202);

    app('auth')->forgetGuards();
    $list = getJson("/api/v1/me/stories/{$story->id}/documents", $h)->assertOk();
    expect($list->json('data.0'))->toMatchArray(['name' => 'Pilot script', 'kind' => 'script', 'visibility' => 'gated', 'position' => 1, 'status' => 'ready', 'type' => 'application/pdf', 'pages' => 2, 'fileName' => 'pilot.pdf'])
        ->and((string) $list->getContent())->not->toContain('user-files/')
        ->and(AccountActivity::query()->where('user_id', $writer->user_id)->where('event', 'story.document_added')->value('properties'))->toMatchArray(['kind' => 'script']);

    // The writer opens their own gated material.
    app('auth')->forgetGuards();
    $url = jsonString(getJson("/api/v1/me/stories/{$story->id}/documents/".jsonString($list, 'data.0.id').'/link', $h)->assertOk(), 'data.url');
    expect($url)->toContain('X-Amz-Expires=60')->and(Http::get($url)->body())->toStartWith('%PDF-');
});

test('a refused file never joins the story', function () {
    $writer = makeWriter();
    $story = makeStory($writer);
    $h = writerHeaders($writer);

    // Declared a PDF, the bytes are not.
    uploadMaterial($story, $h, 'not a pdf at all, only text', 'Broken');
    expect(StoryDocument::query()->count())->toBe(0);
});

test('a type outside the list is refused before any row', function () {
    $writer = makeWriter();
    $story = makeStory($writer);
    postJson("/api/v1/me/stories/{$story->id}/documents/uploads", ['contentType' => 'application/x-msdownload', 'sizeBytes' => 10], writerHeaders($writer))->assertStatus(422);
    expect(UserFile::query()->count())->toBe(0);
});

test('at most 20 materials a story: the 21st is refused at the ticket', function () {
    $writer = makeWriter();
    $story = makeStory($writer);
    foreach (range(1, 20) as $i) {
        $file = new UserFile;
        $file->forceFill(['user_id' => $writer->user_id, 'collection' => 'story_document', 'status' => 'ready', 'declared_type' => 'application/pdf', 'mime_type' => 'application/pdf', 'declared_bytes' => 10, 'size_bytes' => 10, 's3_key' => "user-files/{$writer->user_id}/m{$i}"])->save();
        StoryDocument::query()->create(['story_id' => $story->id, 'file_id' => $file->id, 'kind' => 'other', 'name' => "M{$i}", 'visibility' => 'public', 'position' => $i]);
    }

    postJson("/api/v1/me/stories/{$story->id}/documents/uploads", ['contentType' => 'application/pdf', 'sizeBytes' => 100], writerHeaders($writer))
        ->assertStatus(422)->assertJsonPath('error.code', 'too_many_materials');
});

test('the 2 GB quota per writer: an upload that would pass it is refused', function () {
    config()->set('prodmee.files.user_quota_bytes', 1000);
    $writer = makeWriter();
    $story = makeStory($writer);
    $h = writerHeaders($writer);

    postJson("/api/v1/me/stories/{$story->id}/documents/uploads", ['contentType' => 'application/pdf', 'sizeBytes' => 1001], $h)
        ->assertStatus(422)->assertJsonPath('error.code', 'storage_full');
    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$story->id}/documents/uploads", ['contentType' => 'application/pdf', 'sizeBytes' => 600], $h)->assertCreated();
    // The pending upload counts.
    app('auth')->forgetGuards();
    postJson("/api/v1/me/stories/{$story->id}/documents/uploads", ['contentType' => 'application/pdf', 'sizeBytes' => 600], $h)->assertStatus(422);
});

test('rename, switch to Public, move up and down, remove: each logged; a removed one leaves the list', function () {
    $writer = makeWriter();
    $story = makeStory($writer);
    $h = writerHeaders($writer);
    uploadMaterial($story, $h, pdfBytes(), 'One');
    uploadMaterial($story, $h, pdfBytes(), 'Two', 'gated');

    [$one, $two] = StoryDocument::query()->orderBy('position')->get()->all();
    app('auth')->forgetGuards();
    patchJson("/api/v1/me/stories/{$story->id}/documents/{$two->id}", ['move' => 'up', 'name' => 'Second', 'visibility' => 'public'], $h)->assertNoContent();
    app('auth')->forgetGuards();
    expect(array_column((array) getJson("/api/v1/me/stories/{$story->id}/documents", $h)->json('data'), 'name'))->toBe(['Second', 'One'])
        ->and($two->refresh()->visibility->value)->toBe('public');

    app('auth')->forgetGuards();
    deleteJson("/api/v1/me/stories/{$story->id}/documents/{$one->id}", [], $h)->assertNoContent();
    app('auth')->forgetGuards();
    expect(array_column((array) getJson("/api/v1/me/stories/{$story->id}/documents", $h)->json('data'), 'name'))->toBe(['Second'])
        ->and(AccountActivity::query()->where('user_id', $writer->user_id)->whereIn('event', ['story.document_changed', 'story.document_removed'])->count())->toBe(2);
});

test('a story Prodmee withdrew takes no new material', function () {
    [$admin] = enrolledAdmin();
    $writer = makeWriter();
    $story = makeStory($writer, [], 'available');
    $story->forceFill(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by' => $admin->id, 'withdraw_reason' => 'Claim'])->save();

    postJson("/api/v1/me/stories/{$story->id}/documents/uploads", ['contentType' => 'application/pdf', 'sizeBytes' => 100], writerHeaders($writer))->assertStatus(409);
});

test('a video in parts joins the story as a material and plays through a link', function () {
    $writer = makeWriter();
    $story = makeStory($writer);
    $h = writerHeaders($writer);
    $bytes = mp4Bytes(4096);

    $base = "/api/v1/me/stories/{$story->id}/videos/uploads";
    $start = postJson($base, ['contentType' => 'video/mp4', 'sizeBytes' => strlen($bytes), 'name' => 'teaser.mp4'], $h)->assertCreated();
    $id = jsonString($start, 'data.id');
    app('auth')->forgetGuards();
    $urls = postJson("{$base}/{$id}/parts", ['from' => 1, 'to' => 1], $h)->assertOk()->json('data.urls');
    assert(is_array($urls) && is_array($urls[0]) && is_string($urls[0]['url']));
    $etag = putPart($urls[0]['url'], $bytes);
    app('auth')->forgetGuards();
    postJson("{$base}/{$id}/complete", ['name' => 'Teaser', 'kind' => 'video', 'visibility' => 'public', 'parts' => [['partNumber' => 1, 'etag' => $etag]]], $h)->assertOk();

    $doc = StoryDocument::query()->sole();
    expect($doc->name)->toBe('Teaser')->and($doc->kind->value)->toBe('video');
    app('auth')->forgetGuards();
    expect(getJson("/api/v1/me/stories/{$story->id}/documents/{$doc->id}/link", $h)->assertOk()->json('data.video'))->toBeTrue();
});
