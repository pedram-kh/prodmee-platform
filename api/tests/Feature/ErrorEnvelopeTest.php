<?php

use App\Support\Api\ApiError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| Every api/* error uses the envelope from 04-API-DESIGN.md (P1-01, P4 = A):
|   {"error": {"code", "message", "fields"?}}
| Throwaway routes are registered inside this test only.
*/

beforeEach(function () {
    Route::middleware('api')->prefix('api/v1/__test')->group(function () {
        Route::get('/protected', fn () => 'never')->middleware('auth:sanctum');
        Route::get('/forbidden', fn () => abort(403));
        Route::post('/validated', fn (Request $r) => $r->validate(['email' => ['required', 'email']]));
        Route::get('/throttled', fn () => 'ok')->middleware('throttle:1,1');
        Route::get('/api-error', fn () => throw new ApiError('invalid_code', 422, 'errors.validation_failed'));
        Route::get('/boom', fn () => throw new RuntimeException('secret detail /var/www password=hunter2'));
    });
});

test('API errors use the error envelope', function (string $method, string $uri, int $status, string $code) {
    if ($uri === '/api/v1/__test/throttled') {
        getJson($uri)->assertOk();
    }

    $response = $method === 'POST' ? postJson($uri, []) : getJson($uri);

    $response->assertStatus($status)
        ->assertJsonPath('error.code', $code)
        ->assertJsonStructure(['error' => ['code', 'message']]);
    expect(array_keys((array) $response->json()))->toBe(['error']);
})->with([
    '401 unauthenticated' => ['GET', '/api/v1/__test/protected', 401, 'unauthenticated'],
    '403 forbidden' => ['GET', '/api/v1/__test/forbidden', 403, 'forbidden'],
    '404 not_found' => ['GET', '/api/v1/does-not-exist', 404, 'not_found'],
    '405 method_not_allowed' => ['POST', '/api/v1/health', 405, 'method_not_allowed'],
    '422 validation_failed' => ['POST', '/api/v1/__test/validated', 422, 'validation_failed'],
    '422 domain error' => ['GET', '/api/v1/__test/api-error', 422, 'invalid_code'],
    '429 rate_limited' => ['GET', '/api/v1/__test/throttled', 429, 'rate_limited'],
    '500 server_error' => ['GET', '/api/v1/__test/boom', 500, 'server_error'],
]);

test('validation errors list the invalid fields', function () {
    postJson('/api/v1/__test/validated', ['email' => 'not-an-email'])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['code', 'message', 'fields' => ['email']]]);
});

test('a rate-limited answer carries Retry-After', function () {
    getJson('/api/v1/__test/throttled')->assertOk();
    getJson('/api/v1/__test/throttled')->assertStatus(429)->assertHeader('Retry-After');
});

test('a server error never exposes its details', function () {
    config(['app.debug' => true]);

    $body = (string) getJson('/api/v1/__test/boom')->assertStatus(500)->getContent();

    expect($body)->not->toContain('secret detail')
        ->and($body)->not->toContain('hunter2')
        ->and($body)->not->toContain('RuntimeException');
});

test('error messages follow Accept-Language', function () {
    getJson('/api/v1/__test/protected', ['Accept-Language' => 'es-ES,es;q=0.9'])
        ->assertStatus(401)
        ->assertJsonPath('error.message', 'Inicia sesión para continuar.');

    getJson('/api/v1/__test/protected', ['Accept-Language' => 'fr-FR'])
        ->assertStatus(401)
        ->assertJsonPath('error.message', 'Sign in to continue.');
});
