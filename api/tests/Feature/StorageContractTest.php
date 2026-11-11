<?php

use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| What the platform needs from S3 (architecture §11): presigned upload and download, and a
| bucket CORS rule that lets the web app upload straight from the browser. Runs against the
| local S3 stand-in (SeaweedFS) and the CI service container (P0-02, D2).
|
| The CORS rule is set per bucket on purpose: SeaweedFS answers CORS for every origin by default,
| AWS for none. A bucket rule behaves the same on both, so these tests prove the rule's shape.
| The real bucket's rule is set in Terraform and proven on staging (tech debt, P0-03).
*/

const WEB_ORIGIN = 'http://localhost:5180';

function s3Disk(): AwsS3V3Adapter
{
    $disk = Storage::disk('s3');
    expect($disk)->toBeInstanceOf(AwsS3V3Adapter::class);
    assert($disk instanceof AwsS3V3Adapter);

    return $disk;
}

function s3Client(): S3Client
{
    return s3Disk()->getClient();
}

function bucketName(): string
{
    $bucket = s3Disk()->getConfig()['bucket'] ?? null;
    expect($bucket)->toBeString();
    assert(is_string($bucket));

    return $bucket;
}

function putWebOriginCorsRule(string $origin = WEB_ORIGIN): void
{
    s3Client()->putBucketCors([
        'Bucket' => bucketName(),
        'CORSConfiguration' => [
            'CORSRules' => [[
                'AllowedOrigins' => [$origin],
                'AllowedMethods' => ['PUT', 'GET'],
                'AllowedHeaders' => ['content-type'],
                'MaxAgeSeconds' => 300,
            ]],
        ],
    ]);
}

function s3Endpoint(): string
{
    $endpoint = config('filesystems.disks.s3.endpoint');
    expect($endpoint)->toBeString();
    assert(is_string($endpoint));

    return rtrim($endpoint, '/');
}

function preflight(string $origin, string $key): Response
{
    $endpoint = s3Endpoint();

    return Http::withHeaders([
        'Origin' => $origin,
        'Access-Control-Request-Method' => 'PUT',
        'Access-Control-Request-Headers' => 'content-type',
    ])->send('OPTIONS', $endpoint.'/'.bucketName().'/'.$key);
}

afterEach(function () {
    try {
        s3Client()->deleteBucketCors(['Bucket' => bucketName()]);
    } catch (Throwable) {
        // No rule set by this test.
    }
});

test('a presigned upload URL accepts a PUT and the object reads back through a presigned GET', function () {
    $key = 'contract-tests/'.Str::uuid()->toString().'.txt';
    $body = 'prodmee presign round trip '.Str::random(12);

    $upload = s3Disk()->temporaryUploadUrl($key, now()->addMinutes(5), ['ContentType' => 'text/plain']);
    $putUrl = $upload['url'];
    $headers = $upload['headers'];
    expect($putUrl)->toBeString()->and($headers)->toBeArray();
    assert(is_string($putUrl) && is_array($headers));

    $put = Http::withHeaders(array_merge($headers, ['Content-Type' => 'text/plain']))
        ->withBody($body, 'text/plain')
        ->put($putUrl);

    expect($put->status())->toBe(200);

    try {
        $getUrl = s3Disk()->temporaryUrl($key, now()->addMinutes(5));
        $get = Http::get($getUrl);

        expect($get->status())->toBe(200)
            ->and($get->body())->toBe($body);

        // An unsigned GET of the same object must be refused (the bucket is private).
        expect(Http::get(s3Endpoint().'/'.bucketName().'/'.$key)->status())->toBe(403);
    } finally {
        s3Disk()->delete($key);
    }
});

test('bucket CORS allows the web origin to upload from a browser', function () {
    putWebOriginCorsRule();

    $response = preflight(WEB_ORIGIN, 'contract-tests/preflight.txt');

    expect($response->successful())->toBeTrue()
        ->and($response->header('Access-Control-Allow-Origin'))->toBe(WEB_ORIGIN)
        ->and(strtoupper($response->header('Access-Control-Allow-Methods')))->toContain('PUT');
});

test('bucket CORS refuses an origin that is not listed', function () {
    putWebOriginCorsRule();

    $response = preflight('http://evil.example', 'contract-tests/preflight.txt');

    expect($response->header('Access-Control-Allow-Origin'))->not->toBe('http://evil.example')
        ->and($response->header('Access-Control-Allow-Origin'))->not->toBe('*');
});
