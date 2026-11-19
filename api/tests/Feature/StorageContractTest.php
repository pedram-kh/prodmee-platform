<?php

use App\Domain\Platform\Console\StorageCorsCommand;
use App\Domain\Platform\Storage\ObjectStore;
use Aws\S3\Exception\S3Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;

/*
| What the platform needs from S3 (architecture §11, P1-04 P2 = A): a presigned POST policy that
| enforces the exact key, the exact declared type and a size range at upload time; presigned GETs
| that force the response type and disposition; and a bucket CORS rule for the web origins only.
| Runs against the local S3 stand-in (SeaweedFS) and the CI service container.
|
| P1-04 inventory I4: a presigned PUT signs only the host, so it enforces neither size nor type;
| uploads therefore use a POST policy. The CORS rule is set per bucket: SeaweedFS answers CORS for
| every origin by default, AWS for none. The real bucket's rule is proven on staging (TD-007).
*/

const WEB_ORIGIN = 'http://localhost:5180';

function store(): ObjectStore
{
    return app(ObjectStore::class);
}

function contractKey(): string
{
    return 'contract-tests/'.Str::uuid()->toString();
}

function s3Endpoint(): string
{
    $endpoint = config('filesystems.disks.s3.endpoint');
    assert(is_string($endpoint));

    return rtrim($endpoint, '/');
}

/** @param  array<string, mixed>  $options */
function storageCors(array $options = []): PendingCommand
{
    $command = artisan('storage:cors', $options);
    assert($command instanceof PendingCommand);

    return $command;
}

function preflight(string $origin, string $key, string $method = 'POST'): Response
{
    return Http::withHeaders([
        'Origin' => $origin,
        'Access-Control-Request-Method' => $method,
        'Access-Control-Request-Headers' => 'content-type',
    ])->send('OPTIONS', s3Endpoint().'/'.store()->bucket().'/'.$key);
}

afterEach(function () {
    clearStoragePrefixes('contract-tests/');
    try {
        store()->client()->deleteBucketCors(['Bucket' => store()->bucket()]);
    } catch (Throwable) {
        // No rule set by this test.
    }
});

test('a POST policy upload succeeds for the exact key, type and size range', function () {
    $key = contractKey();
    $form = store()->uploadForm($key, 'image/png', 100, 300);

    expect(postUploadForm($form['url'], $form['fields'], str_repeat('x', 100), 'image/png'))->toBe(204)
        ->and(store()->head($key))->toBe(['size' => 100]);
});

test('a POST policy refuses a body larger than the range', function () {
    $key = contractKey();
    $form = store()->uploadForm($key, 'image/png', 100, 300);

    expect(postUploadForm($form['url'], $form['fields'], str_repeat('x', 101), 'image/png'))->toBe(400)
        ->and(store()->head($key))->toBeNull();
});

test('a POST policy refuses a different content type', function () {
    $key = contractKey();
    $form = store()->uploadForm($key, 'image/png', 100, 300);
    $fields = $form['fields'];
    $fields['Content-Type'] = 'text/html';

    expect(postUploadForm($form['url'], $fields, str_repeat('x', 50), 'text/html'))->toBe(403)
        ->and(store()->head($key))->toBeNull();
});

test('a POST policy refuses a different key', function () {
    $key = contractKey();
    $other = contractKey();
    $form = store()->uploadForm($key, 'image/png', 100, 300);
    $fields = $form['fields'];
    $fields['key'] = $other;

    expect(postUploadForm($form['url'], $fields, str_repeat('x', 50), 'image/png'))->toBe(403)
        ->and(store()->head($other))->toBeNull()
        ->and(store()->head($key))->toBeNull();
});

test('a presigned GET forces the response content type and disposition, and an unsigned GET is refused', function () {
    $key = contractKey();
    store()->put($key, '<html>not an image</html>', 'text/html', 'private, max-age=60');

    $url = store()->signedGet($key, 'image/webp', 'inline', now()->getTimestamp(), 300);
    $get = Http::get($url);

    expect($get->status())->toBe(200)
        ->and($get->header('Content-Type'))->toBe('image/webp')
        ->and($get->header('Content-Disposition'))->toBe('inline')
        ->and(Http::get(s3Endpoint().'/'.store()->bucket().'/'.$key)->status())->toBe(403);
});

test('storage:cors sets the web origins only, never *, and --dry-run writes nothing', function () {
    config(['app.web_url' => WEB_ORIGIN, 'cors.allowed_origins' => ['*', 'http://127.0.0.1:5189', 'not a url']]);

    expect(StorageCorsCommand::origins())->toBe([WEB_ORIGIN, 'http://127.0.0.1:5189']);

    storageCors(['--dry-run' => true])->assertSuccessful();
    expect(fn () => store()->client()->getBucketCors(['Bucket' => store()->bucket()]))->toThrow(S3Exception::class);

    storageCors()->assertSuccessful();
    /** @var list<array{AllowedOrigins: list<string>, AllowedMethods: list<string>, ExposeHeaders?: list<string>}> $rules */
    $rules = store()->client()->getBucketCors(['Bucket' => store()->bucket()])['CORSRules'];
    // P2-05 (D-B6): PUT for a video's parts, and each part's ETag exposed to the browser.
    expect($rules)->toHaveCount(1)
        ->and($rules[0]['AllowedOrigins'])->toBe([WEB_ORIGIN, 'http://127.0.0.1:5189'])
        ->and($rules[0]['AllowedMethods'])->toEqualCanonicalizing(['POST', 'GET', 'PUT'])
        ->and($rules[0]['ExposeHeaders'] ?? [])->toBe(['ETag']);

    $allowed = preflight(WEB_ORIGIN, 'contract-tests/preflight');
    expect($allowed->successful())->toBeTrue()
        ->and($allowed->header('Access-Control-Allow-Origin'))->toBe(WEB_ORIGIN);

    $refused = preflight('http://evil.example', 'contract-tests/preflight');
    expect($refused->header('Access-Control-Allow-Origin'))->not->toBe('http://evil.example')
        ->and($refused->header('Access-Control-Allow-Origin'))->not->toBe('*');
});
