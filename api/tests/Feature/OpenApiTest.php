<?php

use Illuminate\Support\Facades\Artisan;

/*
| The committed OpenAPI spec (api/openapi/openapi.json) is generated from the code by Scramble
| (`composer openapi`) and is the source of the generated web client (P0-02, D4). These tests make
| a stale spec, or a route Scramble cannot describe, fail in the api job, not only in contract.
*/

function committedSpecPath(): string
{
    return dirname(__DIR__, 2).'/openapi/openapi.json';
}

/**
 * @return array<string, mixed>
 */
function committedSpec(): array
{
    $spec = json_decode((string) file_get_contents(committedSpecPath()), true, flags: JSON_THROW_ON_ERROR);
    expect($spec)->toBeArray();
    assert(is_array($spec));

    /** @var array<string, mixed> $spec */
    return $spec;
}

test('the committed OpenAPI spec matches the code', function () {
    expect(Artisan::call('scramble:export', ['--stdout' => true]))->toBe(0);

    $generated = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    // Run `composer openapi` (then `npm run api:generate` in web/) when this fails.
    expect($generated)->toBe(committedSpec());
});

test('health documents 200 and 503 with the report schema', function () {
    $spec = committedSpec();

    expect(data_get($spec, 'servers.0.url'))->toBe('/api/v1');

    $responses = data_get($spec, 'paths./health.get.responses');
    expect($responses)->toBeArray();
    assert(is_array($responses));
    expect(array_keys($responses))->toEqualCanonicalizing(['200', '503']);

    foreach (['200', '503'] as $status) {
        $data = data_get($responses, "{$status}.content.application/json.schema.properties.data");

        expect(data_get($data, 'required'))->toBe(['status', 'checks'])
            ->and(data_get($data, 'properties.status.enum'))->toEqualCanonicalizing(['ok', 'failing'])
            ->and(data_get($data, 'properties.checks.required'))->toBe(['database', 'redis', 'storage']);

        foreach (['database', 'redis', 'storage'] as $check) {
            expect(data_get($data, "properties.checks.properties.{$check}.enum"))
                ->toEqualCanonicalizing(['ok', 'failing']);
        }
    }
});

test('live documents 200 with status ok', function () {
    $spec = committedSpec();

    $responses = data_get($spec, 'paths./live.get.responses');
    expect($responses)->toBeArray();
    assert(is_array($responses));
    // JSON object keys like "200" decode to integers in PHP.
    expect(array_keys($responses))->toEqual([200]);

    $data = data_get($responses, '200.content.application/json.schema.properties.data');
    expect(data_get($data, 'required'))->toBe(['status'])
        ->and(data_get($data, 'properties.status.const'))->toBe('ok');
});
