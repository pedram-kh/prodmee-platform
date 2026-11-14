<?php

use App\Domain\Sicala\Models\CompanyApiKey;
use App\Domain\Sicala\Support\ApiKey;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Sicala\Usage\KeyResolver;
use Illuminate\Support\Facades\DB;

/*
| P1-06 S1 (D10; Q4): the company's own key when set, otherwise the platform key; neither means
| Sícala is not configured. The key is encrypted at rest and never prints.
*/

test('the company key is used when set, otherwise the platform key; with neither, nothing', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $keys = app(KeyResolver::class);
    $scope = Scope::company($owner->id, $company->id, 'owner');

    config(['services.anthropic.key' => '']);
    expect(inCompany($company, fn () => $keys->for($scope)))->toBeNull()
        ->and($keys->for(Scope::personal($owner->id)))->toBeNull();

    config(['services.anthropic.key' => 'sk-ant-platform-1111']);
    $platform = inCompany($company, fn () => $keys->for($scope));
    expect($platform?->source)->toBe('platform')->and($platform?->reveal())->toBe('sk-ant-platform-1111');

    inCompany($company, fn () => CompanyApiKey::query()->create(['provider' => 'anthropic', 'key_encrypted' => 'sk-ant-own-2222', 'last4' => '2222', 'created_by' => $owner->id]));
    $own = inCompany($company, fn () => $keys->for($scope));
    expect($own?->source)->toBe('company')->and($own?->reveal())->toBe('sk-ant-own-2222')
        // A personal conversation never uses a company's key.
        ->and($keys->for(Scope::personal($owner->id))?->source)->toBe('platform');

    // Encrypted at rest: the stored value is not the key.
    $stored = DB::table('company_api_keys')->value('key_encrypted');
    expect($stored)->not->toContain('sk-ant-own-2222');
});

test('an api key never prints: string, json, var_dump and serialize', function () {
    $key = new ApiKey('sk-ant-secret-9999', 'platform');
    ob_start();
    var_dump($key);
    $dump = (string) ob_get_clean();
    expect((string) $key)->toBe('[redacted]')
        ->and(json_encode(['k' => $key]))->toBe('{"k":"[redacted]"}')
        ->and($dump)->not->toContain('sk-ant-secret')
        ->and(print_r($key, true))->not->toContain('sk-ant-secret')
        ->and(fn () => serialize($key))->toThrow(LogicException::class)
        ->and($key->last4())->toBe('9999');
});
