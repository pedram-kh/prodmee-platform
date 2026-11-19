<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/*
| Test builders for P2-05: one project seen by every audience, so each depth section is tested for
| each audience, eligible in every way but one.
*/

/**
 * @param  array<string, mixed>  $projectAttributes
 * @return array{acme: Company, project: Project, owner: User, member: User, outsider: User, external: User, reader: User, editor: User, readCo: Company, editCo: Company, as: Closure(string): array<string, string>}
 */
function depthWorld(array $projectAttributes = []): array
{
    $acme = makeCompany(['name' => 'Acme Films']);
    $owner = memberOf($acme, 'owner');
    $member = memberOf($acme, 'member');
    $outsider = memberOf($acme, 'member');
    $external = memberOf($acme, 'external');
    /** @var array<string, mixed> $attributes */
    $attributes = $projectAttributes + ['title' => 'Costa Norte', 'people' => [$member, $external]];
    $project = makeProject($acme, $attributes);
    $readCo = makeCompany(['name' => 'Read Pictures']);
    $editCo = makeCompany(['name' => 'Edit Studio']);
    $reader = memberOf($readCo, 'owner');
    $editor = memberOf($editCo, 'owner');
    makePartnership($project, $readCo, 'read');
    makePartnership($project, $editCo, 'edit');
    $people = ['owner' => [$owner, $acme], 'member' => [$member, $acme], 'outsider' => [$outsider, $acme], 'external' => [$external, $acme], 'reader' => [$reader, $readCo], 'editor' => [$editor, $editCo]];

    return [
        'acme' => $acme, 'project' => $project, 'owner' => $owner, 'member' => $member, 'outsider' => $outsider,
        'external' => $external, 'reader' => $reader, 'editor' => $editor, 'readCo' => $readCo, 'editCo' => $editCo,
        'as' => fn (string $who) => actingInCompany($people[$who][0], $people[$who][1]),
    ];
}

/** The first bytes of an MP4 (an `ftyp` box, brand isom), then $size bytes in all. */
function mp4Bytes(int $size = 2048, string $brand = 'isom'): string
{
    $head = pack('N', 24).'ftyp'.$brand.pack('N', 512).'isomiso2';

    return $head.str_repeat("\0", max(0, $size - strlen($head)));
}

/**
 * PUT one part to its presigned URL, as the browser does; the ETag storage answered.
 */
function putPart(string $url, string $bytes): string
{
    $curl = curl_init($url);
    $etag = '';
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_POSTFIELDS => $bytes, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADERFUNCTION => function ($c, string $line) use (&$etag): int {
            if (stripos($line, 'etag:') === 0) {
                $etag = trim(substr($line, 5));
            }

            return strlen($line);
        },
    ]);
    curl_exec($curl);
    expect(curl_getinfo($curl, CURLINFO_HTTP_CODE))->toBe(200);

    return $etag;
}

/**
 * Upload $bytes as a video into a project's collection through the routes, in parts.
 *
 * @param  array<string, string>  $headers
 * @return array{id: string, complete: TestResponse<Response>}
 */
function uploadVideo(Project $project, array $headers, string $bytes, string $collection = 'post', string $type = 'video/mp4'): array
{
    $base = "/api/v1/projects/{$project->id}/videos/uploads";
    $start = Pest\Laravel\postJson($base, ['collection' => $collection, 'contentType' => $type, 'sizeBytes' => strlen($bytes), 'name' => 'Screener.mp4'], $headers)->assertCreated();
    $id = jsonString($start, 'data.id');
    $partBytes = $start->json('data.partBytes');
    $count = $start->json('data.partCount');
    assert(is_int($partBytes) && is_int($count));
    $urls = Pest\Laravel\postJson("{$base}/{$id}/parts", ['from' => 1, 'to' => $count], $headers)->assertOk()->json('data.urls');
    $parts = [];
    foreach ((array) $urls as $i => $part) {
        assert(is_array($part) && is_string($part['url']) && is_int($part['partNumber']));
        $parts[] = ['partNumber' => $part['partNumber'], 'etag' => putPart($part['url'], substr($bytes, $i * $partBytes, $partBytes))];
    }
    app('auth')->forgetGuards();

    return ['id' => $id, 'complete' => Pest\Laravel\postJson("{$base}/{$id}/complete", ['collection' => $collection, 'parts' => $parts], $headers)];
}

/** Abort every open multipart upload in the test bucket (they outlive a test's database rollback). */
function abortAllMultipart(): void
{
    $store = app(ObjectStore::class);
    foreach (['company-files/', 'user-files/'] as $prefix) {
        foreach ($store->multipartUploads($prefix, PHP_INT_MAX) as $upload) {
            $store->abortMultipart($upload['key'], $upload['uploadId']);
        }
    }
}
