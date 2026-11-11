<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withHeaders;

/*
| GET /api/v1/health (P0-01, D5). Runs against the real local stack:
| Postgres prodmee_test, Redis db 15 and the MinIO bucket prodmee-test.
| Each "failing" test breaks exactly one dependency through config.
*/

function breakDatabase(): void
{
    config(['database.connections.pgsql.port' => 1]);
    DB::purge('pgsql');
}

function breakRedis(): void
{
    config([
        'database.redis.default.port' => 1,
        'database.redis.default.max_retries' => 0,
    ]);
    Redis::purge('default');
}

function breakStorage(): void
{
    config(['filesystems.disks.s3.bucket' => 'prodmee-bucket-that-does-not-exist']);
    Storage::forgetDisk('s3');
}

test('health reports ok for every check when all services are up', function () {
    getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                'status' => 'ok',
                'checks' => ['database' => 'ok', 'redis' => 'ok', 'storage' => 'ok'],
            ],
        ]);
});

test('health reports the database as failing when the database is unreachable', function () {
    breakDatabase();

    getJson('/api/v1/health')
        ->assertJsonPath('data.status', 'failing')
        ->assertJsonPath('data.checks.database', 'failing')
        ->assertJsonPath('data.checks.redis', 'ok')
        ->assertJsonPath('data.checks.storage', 'ok');
});

test('health reports redis as failing when redis is unreachable', function () {
    breakRedis();

    getJson('/api/v1/health')
        ->assertJsonPath('data.status', 'failing')
        ->assertJsonPath('data.checks.database', 'ok')
        ->assertJsonPath('data.checks.redis', 'failing')
        ->assertJsonPath('data.checks.storage', 'ok');
});

test('health reports storage as failing when the bucket does not exist', function () {
    breakStorage();

    getJson('/api/v1/health')
        ->assertJsonPath('data.status', 'failing')
        ->assertJsonPath('data.checks.database', 'ok')
        ->assertJsonPath('data.checks.redis', 'ok')
        ->assertJsonPath('data.checks.storage', 'failing');
});

test('health returns 503 when any check is failing', function (string $dependency) {
    match ($dependency) {
        'database' => breakDatabase(),
        'redis' => breakRedis(),
        'storage' => breakStorage(),
        default => throw new InvalidArgumentException("Unknown dependency {$dependency}"),
    };

    getJson('/api/v1/health')->assertStatus(503);
})->with(['database', 'redis', 'storage']);

test('health never leaks exception messages or hosts', function () {
    config(['app.debug' => true]); // even with debug on, nothing leaks
    breakDatabase();
    breakRedis();
    breakStorage();

    $response = getJson('/api/v1/health');

    $response->assertStatus(503)->assertExactJson([
        'data' => [
            'status' => 'failing',
            'checks' => ['database' => 'failing', 'redis' => 'failing', 'storage' => 'failing'],
        ],
    ]);

    $body = $response->getContent();
    expect($body)->toBeString();
    foreach (['127.0.0.1', 'localhost', 'SQLSTATE', 'refused', 'Exception', 'prodmee-bucket', 'pgsql', ':1'] as $needle) {
        expect($body)->not->toContain($needle);
    }
});

test('health is reachable without authentication', function () {
    withHeaders(['Authorization' => ''])
        ->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('data.status', 'ok');
});
