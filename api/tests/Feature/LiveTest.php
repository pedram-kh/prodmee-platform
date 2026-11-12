<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\getJson;

/*
| GET /api/v1/live (P0-03, S3): liveness only. It must answer 200 even when every dependency is
| down, otherwise a Redis or storage blip would drain the API behind the load balancer (TD-003).
*/

test('live answers 200 with status ok', function () {
    getJson('/api/v1/live')
        ->assertOk()
        ->assertExactJson(['data' => ['status' => 'ok']]);
});

test('live does not touch the database, redis or storage', function () {
    config([
        'database.connections.pgsql.port' => 1,
        'database.redis.default.port' => 1,
        'database.redis.default.max_retries' => 0,
        'filesystems.disks.s3.bucket' => 'prodmee-bucket-that-does-not-exist',
    ]);
    DB::purge('pgsql');
    Redis::purge('default');
    Storage::forgetDisk('s3');

    getJson('/api/v1/live')
        ->assertOk()
        ->assertExactJson(['data' => ['status' => 'ok']]);

    // The same broken dependencies do fail the readiness route, so the setup above is effective.
    getJson('/api/v1/health')->assertStatus(503);
});
