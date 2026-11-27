<?php

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withServerVariables;

/*
| Staging S-01: the HTTP edge. TD-010, forwarded headers only from the load balancer's ranges, and
| only X-Forwarded-For; TD-004, /health limited per client address (the one TD-010 trusts).
*/

const EDGE_BALANCER_RANGES = ['10.40.10.0/24', '10.40.11.0/24'];

function edgeRoute(): void
{
    Route::get('/api/v1/_edge-test', fn () => response()->json([
        'ip' => request()->ip(),
        'secure' => request()->isSecure(),
        'host' => request()->getHost(),
    ]));
}

/**
 * @param  array<string, string>  $headers
 * @return array{ip: string, secure: bool, host: string}
 */
function edgeSeen(string $remote, array $headers = []): array
{
    $server = ['REMOTE_ADDR' => $remote];
    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }
    /** @var array{ip: string, secure: bool, host: string} $seen */
    $seen = withServerVariables($server)->getJson('/api/v1/_edge-test')->assertOk()->json();

    return $seen;
}

// --- TD-010 ---------------------------------------------------------------------------------------

test('TD-010: behind the load balancer, the client is the address CloudFront put before the hop', function () {
    config()->set('prodmee.http.trusted_proxies', EDGE_BALANCER_RANGES);
    edgeRoute();

    expect(edgeSeen('10.40.10.7', ['X-Forwarded-For' => '203.0.113.9, 10.40.11.20'])['ip'])->toBe('203.0.113.9')
        ->and(edgeSeen('10.40.11.3', ['X-Forwarded-For' => '203.0.113.9'])['ip'])->toBe('203.0.113.9');
});

test('TD-010: an address the client invents in X-Forwarded-For is not believed', function () {
    config()->set('prodmee.http.trusted_proxies', EDGE_BALANCER_RANGES);
    edgeRoute();

    // CloudFront appends the real address after whatever the client sent; only the last untrusted
    // entry counts.
    expect(edgeSeen('10.40.10.7', ['X-Forwarded-For' => '198.51.100.66, 203.0.113.9'])['ip'])->toBe('203.0.113.9');
});

test('TD-010: forwarded headers from outside the load balancer\'s ranges are ignored', function () {
    config()->set('prodmee.http.trusted_proxies', EDGE_BALANCER_RANGES);
    edgeRoute();

    expect(edgeSeen('192.0.2.50', ['X-Forwarded-For' => '203.0.113.9'])['ip'])->toBe('192.0.2.50')
        // A neighbour in the VPC that is not the load balancer's subnet.
        ->and(edgeSeen('10.40.0.12', ['X-Forwarded-For' => '203.0.113.9'])['ip'])->toBe('10.40.0.12');
});

test('TD-010: only X-Forwarded-For is trusted, never Proto, Host or Port', function () {
    config()->set('prodmee.http.trusted_proxies', EDGE_BALANCER_RANGES);
    edgeRoute();

    $seen = edgeSeen('10.40.10.7', [
        'X-Forwarded-For' => '203.0.113.9',
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'attacker.example',
        'X-Forwarded-Port' => '8443',
    ]);
    expect($seen['ip'])->toBe('203.0.113.9')
        ->and($seen['secure'])->toBeFalse()
        ->and($seen['host'])->not->toBe('attacker.example');
});

test('TD-010: with no ranges set (local, CI) no proxy is trusted', function () {
    config()->set('prodmee.http.trusted_proxies', []);
    edgeRoute();

    expect(edgeSeen('10.40.10.7', ['X-Forwarded-For' => '203.0.113.9'])['ip'])->toBe('10.40.10.7');
});

test('TD-010: TRUSTED_PROXIES is read as comma-separated ranges', function () {
    $previous = getenv('TRUSTED_PROXIES');
    putenv('TRUSTED_PROXIES= 10.40.10.0/24 ,10.40.11.0/24,');
    try {
        $config = require base_path('config/prodmee/http.php');
    } finally {
        putenv($previous === false ? 'TRUSTED_PROXIES' : 'TRUSTED_PROXIES='.$previous);
    }
    expect($config)->toBeArray()->toHaveKey('trusted_proxies', EDGE_BALANCER_RANGES);
});

// --- TD-004 ---------------------------------------------------------------------------------------

test('TD-004: /health answers 30 times a minute per client address, then 429', function () {
    config()->set('prodmee.http.trusted_proxies', EDGE_BALANCER_RANGES);

    foreach (range(1, 30) as $i) {
        expect(withServerVariables(['REMOTE_ADDR' => '10.40.10.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9'])->getJson('/api/v1/health')->status())->not->toBe(429);
    }
    withServerVariables(['REMOTE_ADDR' => '10.40.10.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9'])->getJson('/api/v1/health')->assertStatus(429);

    // Another person behind the same load balancer is not limited by the first (TD-010's address).
    expect(withServerVariables(['REMOTE_ADDR' => '10.40.10.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.10'])->getJson('/api/v1/health')->status())->not->toBe(429);
});

test('TD-004: /live, the load balancer\'s check, is not limited', function () {
    foreach (range(1, 40) as $i) {
        withServerVariables(['REMOTE_ADDR' => '10.40.10.7'])->getJson('/api/v1/live')->assertOk();
    }
    getJson('/api/v1/live')->assertOk();
});

test('TD-004: when the limit\'s store is unreachable, /health still reports instead of failing', function () {
    $broken = Mockery::mock(RateLimiter::class);
    $broken->shouldReceive('tooManyAttempts')->andThrow(new RedisException('Connection refused'));
    app()->instance(RateLimiter::class, $broken);

    $response = withServerVariables(['REMOTE_ADDR' => '10.40.10.7'])->getJson('/api/v1/health');

    expect($response->status())->toBeIn([200, 503])
        ->and($response->json('data.checks'))->toBeArray();
});
