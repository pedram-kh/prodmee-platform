<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

use function Pest\Laravel\getJson;

/*
| A dependency that does not answer at all (a dropped packet, not a refused connection) must not
| hang the health route: it is reported failing within the connect timeout (P0-03, S2 / TD-004).
| 10.255.255.1 is a non-routable address, so the TCP connect never completes.
| C4: if this is flaky or differs on GitHub's runners, stop and report; do not loosen it.
*/

const UNREACHABLE_HOST = '10.255.255.1';
const MAX_SECONDS = 5.0;

test('health reports the database as failing within the connect timeout when the host does not answer', function () {
    config(['database.connections.pgsql.host' => UNREACHABLE_HOST]);
    DB::purge('pgsql');

    $started = microtime(true);
    $response = getJson('/api/v1/health');
    $elapsed = microtime(true) - $started;

    $response->assertStatus(503)->assertJsonPath('data.checks.database', 'failing');
    expect($elapsed)->toBeLessThan(MAX_SECONDS);
});

test('health reports redis as failing within the connect timeout when the host does not answer', function () {
    config(['database.redis.default.host' => UNREACHABLE_HOST]);
    Redis::purge('default');

    $started = microtime(true);
    $response = getJson('/api/v1/health');
    $elapsed = microtime(true) - $started;

    $response->assertStatus(503)->assertJsonPath('data.checks.redis', 'failing');
    expect($elapsed)->toBeLessThan(MAX_SECONDS);
});
