<?php

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\call;

/*
| CORS allow-list instead of "*" (P1-01, D11; closes TD-005). Bearer tokens, so no credentials.
*/

/**
 * @return TestResponse<Response>
 */
function preflightApi(string $origin): TestResponse
{
    return call('OPTIONS', '/api/v1/health', [], [], [], [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization',
    ]);
}

test('CORS allows the configured web origin', function () {
    preflightApi('http://localhost:5180')
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5180')
        ->assertHeaderMissing('Access-Control-Allow-Credentials');
});

test('CORS refuses an origin that is not configured', function () {
    $response = preflightApi('http://evil.example');

    expect($response->headers->get('Access-Control-Allow-Origin'))->not->toBe('http://evil.example')
        ->and($response->headers->get('Access-Control-Allow-Origin'))->not->toBe('*');
});
