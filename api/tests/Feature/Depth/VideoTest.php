<?php

use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Storage\ObjectStore;
use Aws\S3\Exception\S3Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| Video in post-production and delivery (P2-05 B-S6; D-B6, QB7 = B, QB8 = B, C5, TD-059, TD-027):
| uploaded in parts on the local S3 store, checked by its first bytes, played for the company and its
| partners only (15-minute URLs, access checked again on each), the storage quota, the prune.
*/

beforeEach(function () {
    config(['prodmee.files.video.part_bytes' => 5 * 1024 * 1024]);
    abortAllMultipart();
});

test('D-B6: a video goes up in parts, is checked, and plays for the company and its partners; never for an external', function () {
    $w = depthWorld();
    $bytes = mp4Bytes(6 * 1024 * 1024);
    ['id' => $id, 'complete' => $complete] = uploadVideo($w['project'], ($w['as'])('member'), $bytes);
    $complete->assertOk()->assertJsonPath('data.status', 'ready');

    $file = inCompany($w['acme'], fn () => CompanyFile::query()->findOrFail($id));
    expect($file->size_bytes)->toBe(6 * 1024 * 1024)->and($file->mime_type)->toBe('video/mp4')
        ->and(app(ObjectStore::class)->head($file->originalKey())['size'] ?? 0)->toBe(6 * 1024 * 1024);

    $list = getJson("/api/v1/projects/{$w['project']->id}/documents?section=post", ($w['as'])('reader'))->assertOk();
    expect($list->json('data.0.kind'))->toBe('video')->and($list->json('data.0.aiReadable'))->toBeFalse();
    $doc = jsonString($list, 'data.0.id');

    $play = getJson("/api/v1/projects/{$w['project']->id}/documents/{$doc}/playback", ($w['as'])('reader'))->assertOk();
    expect(jsonString($play, 'data.url'))->toContain('X-Amz-Expires=900')->toContain('response-content-type=video%2Fmp4');
    getJson("/api/v1/projects/{$w['project']->id}/documents/{$doc}/playback", ($w['as'])('editor'))->assertOk();
    getJson("/api/v1/projects/{$w['project']->id}/documents/{$doc}/playback", ($w['as'])('external'))->assertNotFound();
    getJson("/api/v1/projects/{$w['project']->id}/documents?section=post", ($w['as'])('external'))->assertOk()->assertJsonPath('meta.collections', []);

    // Renewal checks access again: the read partner removed, its next URL is refused.
    DB::table('project_companies')->where('partner_company_id', $w['readCo']->id)->update(['status' => 'removed']);
    getJson("/api/v1/projects/{$w['project']->id}/documents/{$doc}/playback", ($w['as'])('reader'))->assertNotFound();
});

test('resume: the parts received are listed; a complete with a part missing is refused and the upload stays open', function () {
    $w = depthWorld();
    $h = fn () => ($w['as'])('owner');
    $bytes = mp4Bytes(6 * 1024 * 1024);
    $base = "/api/v1/projects/{$w['project']->id}/videos/uploads";
    $start = postJson($base, ['collection' => 'delivery', 'contentType' => 'video/mp4', 'sizeBytes' => strlen($bytes)], $h())->assertCreated();
    expect($start->json('data'))->toMatchArray(['partBytes' => 5 * 1024 * 1024, 'partCount' => 2]);
    $id = jsonString($start, 'data.id');
    $etag = putPart(jsonString(postJson("{$base}/{$id}/parts", ['from' => 1, 'to' => 1], $h()), 'data.urls.0.url'), substr($bytes, 0, 5 * 1024 * 1024));

    $received = getJson("{$base}/{$id}/parts", $h())->assertOk()->json('data.received');
    expect(array_column((array) $received, 'partNumber'))->toBe([1]);
    postJson("{$base}/{$id}/complete", ['collection' => 'delivery', 'parts' => [['partNumber' => 1, 'etag' => $etag], ['partNumber' => 2, 'etag' => '"nope"']]], $h())
        ->assertStatus(422)->assertJsonPath('error.code', 'upload_missing');

    // Resume: the second part, then complete.
    $second = postJson("{$base}/{$id}/parts", ['from' => 2, 'to' => 9], $h());
    expect($second->json('data.urls.*.partNumber'))->toBe([2]);
    $etag2 = putPart(jsonString($second, 'data.urls.0.url'), substr($bytes, 5 * 1024 * 1024));
    postJson("{$base}/{$id}/complete", ['collection' => 'delivery', 'parts' => [['partNumber' => 1, 'etag' => $etag], ['partNumber' => 2, 'etag' => $etag2]]], $h())->assertOk();
});

test('the first bytes decide: a renamed file that is not MP4 or MOV is refused, its object deleted, nothing listed', function () {
    $w = depthWorld();
    ['id' => $id, 'complete' => $complete] = uploadVideo($w['project'], ($w['as'])('owner'), str_repeat('not a video ', 200));
    $complete->assertStatus(422)->assertJsonPath('error.code', 'upload_not_video');

    $file = inCompany($w['acme'], fn () => CompanyFile::query()->findOrFail($id));
    expect($file->status->value)->toBe('rejected')
        ->and(app(ObjectStore::class)->head($file->originalKey()))->toBeNull()
        ->and(getJson("/api/v1/projects/{$w['project']->id}/documents?section=post", ($w['as'])('owner'))->json('data'))->toBe([]);
    expect(uploadVideo($w['project'], ($w['as'])('owner'), mp4Bytes(4096, 'qt  '), 'post', 'video/quicktime')['complete']->status())->toBe(200);
});

test('who uploads: internal people and a partner with edit; a read partner 403, an external 404; never through the form; 5 GB at most', function () {
    $w = depthWorld();
    $base = "/api/v1/projects/{$w['project']->id}/videos/uploads";
    $body = ['collection' => 'post', 'contentType' => 'video/mp4', 'sizeBytes' => 1000];

    postJson($base, $body, ($w['as'])('editor'))->assertCreated();
    postJson($base, $body, ($w['as'])('reader'))->assertForbidden();
    postJson($base, $body, ($w['as'])('external'))->assertNotFound();
    postJson($base, ['sizeBytes' => 5 * 1024 * 1024 * 1024 + 1] + $body, ($w['as'])('owner'))->assertStatus(422);
    postJson($base, ['collection' => 'dailies'] + $body, ($w['as'])('owner'))->assertStatus(422);
    postJson("/api/v1/projects/{$w['project']->id}/documents/uploads", ['collection' => 'post', 'contentType' => 'video/mp4', 'sizeBytes' => 1000, 'name' => 'x.mp4'], ($w['as'])('owner'))->assertStatus(422);
    // The partner's upload is the owner's file.
    expect(DB::table('company_files')->where('declared_type', 'video/mp4')->value('company_id'))->toBe($w['acme']->id);
});

test('C5, TD-059: the quota counts pending, ready and deleted-not-pruned files; an upload past it is refused before anything is signed; a partner\'s upload counts against the owner', function () {
    config(['prodmee.files.company_quota_bytes' => 10_000]);
    $w = depthWorld();
    $base = "/api/v1/projects/{$w['project']->id}/videos/uploads";
    $start = fn (int $bytes, string $who) => postJson($base, ['collection' => 'post', 'contentType' => 'video/mp4', 'sizeBytes' => $bytes], ($w['as'])($who));

    $start(6000, 'editor')->assertCreated();
    $start(5000, 'owner')->assertStatus(422)->assertJsonPath('error.code', 'storage_full');
    expect(DB::table('company_files')->count())->toBe(1);
    $start(4000, 'owner')->assertCreated();
    // Documents and covers count too, and are refused at the same point.
    postJson("/api/v1/projects/{$w['project']->id}/documents/uploads", ['collection' => 'general', 'contentType' => 'application/pdf', 'sizeBytes' => 1, 'name' => 'x.pdf'], ($w['as'])('owner'))->assertStatus(422)->assertJsonPath('error.code', 'storage_full');

    $storage = getJson('/api/v1/company/storage', ($w['as'])('owner'))->assertOk();
    expect($storage->json('data'))->toBe(['usedBytes' => 10_000, 'quotaBytes' => 10_000, 'freeing' => []]);
    getJson('/api/v1/company/storage', ($w['as'])('member'))->assertForbidden();

    // A deleted file still counts until pruned; the settings say when it frees.
    inCompany($w['acme'], fn () => CompanyFile::query()->where('declared_bytes', 4000)->firstOrFail()->delete());
    $storage = getJson('/api/v1/company/storage', ($w['as'])('owner'))->assertOk();
    expect($storage->json('data.usedBytes'))->toBe(10_000)
        ->and($storage->json('data.freeing'))->toBe([['on' => now()->addDays(30)->toDateString(), 'bytes' => 4000]]);
});

test('D-B6: a platform admin sets a company\'s quota (gigabytes, or null for the default); recorded in both logs', function () {
    $w = depthWorld();
    [$admin] = enrolledAdmin();
    [$headers] = adminHeaders($admin);
    $url = "/api/v1/admin/companies/{$w['acme']->id}/storage-quota";

    getJson("/api/v1/admin/companies/{$w['acme']->id}", $headers)->assertOk()->assertJsonPath('data.storage', ['quotaBytes' => null, 'defaultBytes' => 50 * 1024 * 1024 * 1024]);
    putJson($url, ['gigabytes' => 200], $headers)->assertOk()->assertJsonPath('data.quotaBytes', 200 * 1024 * 1024 * 1024);
    putJson($url, ['gigabytes' => 0], $headers)->assertStatus(422);
    putJson($url, ['gigabytes' => null], $headers)->assertOk()->assertJsonPath('data.quotaBytes', null);
    putJson($url, ['gigabytes' => 5], ($w['as'])('owner'))->assertNotFound();

    expect(DB::table('company_activity')->where('company_id', $w['acme']->id)->where('event', 'company.storage_quota_changed')->count())->toBe(2)
        ->and(DB::table('platform_activity')->where('event', 'company.storage_quota_changed')->count())->toBe(2);
});

test('TD-027: files:prune aborts a multipart upload never completed after a day (dry-run first)', function () {
    $w = depthWorld();
    $base = "/api/v1/projects/{$w['project']->id}/videos/uploads";
    $id = jsonString(postJson($base, ['collection' => 'post', 'contentType' => 'video/mp4', 'sizeBytes' => 1000], ($w['as'])('owner')), 'data.id');
    $file = inCompany($w['acme'], fn () => CompanyFile::query()->findOrFail($id));
    $multipart = $file->meta['multipart'] ?? null;
    assert(is_array($multipart) && is_string($multipart['upload_id'] ?? null));
    $uploadId = $multipart['upload_id'];
    config(['prodmee.files.retention.multipart_hours' => 0]);
    sleep(1);

    expect(app(ObjectStore::class)->listParts($file->originalKey(), $uploadId))->toBe([]);
    $dry = artisan('files:prune', ['--dry-run' => true]);
    assert($dry instanceof PendingCommand);
    $dry->expectsOutputToContain('multipart: candidates=1 would_abort=1 failed=0')->assertSuccessful()->run();
    $real = artisan('files:prune');
    assert($real instanceof PendingCommand);
    $real->expectsOutputToContain('multipart: candidates=1 aborted=1 failed=0')->assertSuccessful()->run();
    expect(fn () => app(ObjectStore::class)->listParts($file->originalKey(), $uploadId))->toThrow(S3Exception::class);
});

test('DB-6: viewing links in post and delivery, for the company and its partners; the project\'s own links stay apart', function () {
    $w = depthWorld();
    $url = "/api/v1/projects/{$w['project']->id}/media-links";

    postJson($url, ['collection' => 'post', 'label' => 'Cut v3', 'url' => 'frame.io/abc'], ($w['as'])('member'))->assertOk()->assertJsonPath('data.0.url', 'https://frame.io/abc');
    postJson($url, ['collection' => 'delivery', 'url' => 'https://vimeo.com/1'], ($w['as'])('editor'))->assertOk();
    postJson($url, ['collection' => 'post', 'url' => 'https://x.test'], ($w['as'])('reader'))->assertForbidden();
    postJson($url, ['collection' => 'post', 'url' => 'https://x.test'], ($w['as'])('external'))->assertNotFound();
    postJson($url, ['collection' => 'post', 'url' => 'javascript:alert(1)'], ($w['as'])('owner'))->assertStatus(422);

    expect(getJson($url.'?collection=post', ($w['as'])('reader'))->assertOk()->json('data.*.label'))->toBe(['Cut v3']);
    getJson($url.'?collection=post', ($w['as'])('external'))->assertNotFound();
    expect(getJson("/api/v1/projects/{$w['project']->id}", ($w['as'])('owner'))->json('data.links'))->toBe([]);

    $id = jsonString(getJson($url.'?collection=post', ($w['as'])('owner')), 'data.0.id');
    // The project's own link removal never removes a viewing link.
    deleteJson("/api/v1/projects/{$w['project']->id}/links/{$id}", [], ($w['as'])('owner'))->assertNotFound();
    deleteJson($url."/{$id}", [], ($w['as'])('owner'))->assertOk()->assertJsonCount(0, 'data');
    expect(DB::table('company_activity')->where('company_id', $w['acme']->id)->where('event', 'project.media_link_added')->count())->toBe(2);
});

test('LEGACY-01 Q5: Files (general) takes DOCX, XLSX, MP4 and MOV; a video there plays for whoever sees Files', function () {
    $w = depthWorld();
    uploadTo($w['project'], ($w['as'])('member'), 'general', docxBytes(), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Notes.docx')->assertSuccessful();
    uploadTo($w['project'], ($w['as'])('member'), 'general', xlsxBytes(), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Budget.xlsx')->assertSuccessful();
    ['complete' => $mp4] = uploadVideo($w['project'], ($w['as'])('member'), mp4Bytes(6 * 1024 * 1024), 'general');
    $mp4->assertOk()->assertJsonPath('data.status', 'ready');
    ['complete' => $mov] = uploadVideo($w['project'], ($w['as'])('member'), mp4Bytes(2048, 'qt  '), 'general', 'video/quicktime');
    $mov->assertOk()->assertJsonPath('data.status', 'ready');

    $list = getJson("/api/v1/projects/{$w['project']->id}/documents", ($w['as'])('member'))->assertOk();
    $video = null;
    $kinds = [];
    foreach ((array) $list->json('data') as $d) {
        if (is_array($d) && ($d['collection'] ?? null) === 'general') {
            $kinds[] = $d['kind'] ?? null;
            $video ??= ($d['kind'] ?? null) === 'video' && is_string($d['id'] ?? null) ? $d['id'] : null;
        }
    }
    expect($kinds)->toContain('video')->and($video)->toBeString();

    foreach (['member', 'owner', 'reader', 'editor'] as $who) {
        getJson("/api/v1/projects/{$w['project']->id}/documents/{$video}/playback", ($w['as'])($who))->assertOk();
    }
    getJson("/api/v1/projects/{$w['project']->id}/documents/{$video}/playback", ($w['as'])('outsider'))->assertNotFound();
});
