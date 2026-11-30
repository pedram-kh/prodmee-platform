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

test('the auth routes are documented with their errors in the envelope', function () {
    $spec = committedSpec();

    $codesOf = function (string $path, string $method, string $status) use ($spec): array {
        $response = data_get($spec, "paths.{$path}.{$method}.responses.{$status}");
        if (is_array($response) && isset($response['$ref']) && is_string($response['$ref'])) {
            $response = data_get($spec, str_replace(['#/', '/'], ['', '.'], $response['$ref']));
        }
        $codes = data_get($response, 'content.application/json.schema.properties.error.properties.code.enum');

        return is_array($codes) ? $codes : [];
    };

    expect($codesOf('/auth/login-code', 'post', '202'))->toBe([])
        ->and($codesOf('/auth/login-code', 'post', '422'))->toBe(['validation_failed'])
        ->and($codesOf('/auth/login-code', 'post', '429'))->toBe(['rate_limited'])
        ->and($codesOf('/auth/login', 'post', '422'))->toBe(['validation_failed', 'invalid_code'])
        ->and($codesOf('/auth/login', 'post', '429'))->toBe(['rate_limited'])
        ->and($codesOf('/auth/logout', 'post', '401'))->toBe(['unauthenticated'])
        ->and($codesOf('/me', 'get', '401'))->toBe(['unauthenticated'])
        ->and($codesOf('/me', 'patch', '422'))->toBe(['validation_failed']);
});

test('health, live and the sign-in routes are public in the spec; the rest needs a bearer token', function () {
    $spec = committedSpec();

    expect(data_get($spec, 'components.securitySchemes.http.scheme'))->toBe('bearer')
        ->and(data_get($spec, 'security.0'))->toHaveKey('http');

    foreach ([['/health', 'get'], ['/live', 'get'], ['/auth/login-code', 'post'], ['/auth/login', 'post']] as [$path, $method]) {
        expect(data_get($spec, "paths.{$path}.{$method}.security"))->toBe([], "$method $path should be public");
    }
    foreach ([['/auth/logout', 'post'], ['/me', 'get'], ['/me', 'patch']] as [$path, $method]) {
        expect(data_get($spec, "paths.{$path}.{$method}.security"))->toBeNull("$method $path should inherit bearer");
    }
});

/*
| P1-02: company routes need the bearer token and X-Company; their errors are documented.
*/

/** @return list<string> */
function documentedCodes(string $path, string $method, string $status): array
{
    $spec = committedSpec();
    $response = data_get($spec, "paths.{$path}.{$method}.responses.{$status}");
    if (is_array($response) && isset($response['$ref']) && is_string($response['$ref'])) {
        $response = data_get($spec, str_replace(['#/', '/'], ['', '.'], $response['$ref']));
    }
    $codes = data_get($response, 'content.application/json.schema.properties.error.properties.code.enum');
    if (! is_array($codes)) {
        $codes = [data_get($response, 'content.application/json.schema.properties.error.properties.code.const')];
    }

    return array_values(array_filter($codes, 'is_string'));
}

test('company routes require the bearer token and X-Company, and document company_access_denied', function () {
    $spec = committedSpec();

    expect(data_get($spec, 'components.securitySchemes.company'))->toBe([
        'type' => 'apiKey',
        'description' => 'The active company id (UUID). Required on /company routes; sent by web/src/api/http.ts.',
        'in' => 'header',
        'name' => 'X-Company',
    ]);

    $paths = data_get($spec, 'paths');
    assert(is_array($paths));
    $companyOperations = 0;
    foreach ($paths as $path => $operations) {
        assert(is_array($operations));
        foreach ($operations as $method => $operation) {
            $isCompany = str_starts_with((string) $path, '/company');
            expect(data_get($operation, 'security'))->toBe($isCompany ? [['http' => [], 'company' => []]] : data_get($operation, 'security'));
            if ($isCompany) {
                $companyOperations++;
                expect(documentedCodes((string) $path, (string) $method, '403'))->toContain('company_access_denied');
            }
        }
    }
    // P1-02: 10; P1-04: + 4 logo routes and the member profile; P1-05: + activity; P1-06: + 14 Sícala
    // (the paged usage calls added on Pedram's walk); P1-07: + leave the company; P2-02 half 2: + the
    // partner code (2), partner invitations (3) and leaving a partnership; P2-05: the company's storage;
    // P2-06: Sícala's document cost estimate and a conversation's files (4); CH-008: the groups (6).
    expect($companyOperations)->toBe(49);
});

test('routes without X-Company do not declare the company scheme', function () {
    $spec = committedSpec();

    foreach (['/me/companies' => 'get', '/invitations/lookup' => 'post', '/invitations/accept' => 'post', '/me' => 'get'] as $path => $method) {
        expect(data_get($spec, "paths.{$path}.{$method}.security"))->toBeNull();
    }
});

test('invitation and member errors are documented with every code', function () {
    expect(documentedCodes('/company/invitations', 'post', '409'))->toBe(['already_member', 'member_disabled', 'invitation_pending'])
        ->and(documentedCodes('/company/invitations', 'post', '429'))->toBe(['rate_limited'])
        ->and(documentedCodes('/company/invitations/{invitation}/resend', 'post', '409'))->toBe(['invitation_closed'])
        ->and(documentedCodes('/company/members/{member}', 'patch', '409'))->toBe(['last_owner'])
        ->and(documentedCodes('/company/members/{member}', 'patch', '403'))->toBe(['forbidden', 'company_access_denied'])
        ->and(documentedCodes('/invitations/accept', 'post', '404'))->toBe(['invitation_not_found'])
        ->and(documentedCodes('/invitations/accept', 'post', '403'))->toBe(['invitation_email_mismatch'])
        ->and(documentedCodes('/invitations/accept', 'post', '409'))->toBe(['member_disabled'])
        ->and(documentedCodes('/auth/login', 'post', '422'))->toBe(['validation_failed', 'invalid_code']);
});
