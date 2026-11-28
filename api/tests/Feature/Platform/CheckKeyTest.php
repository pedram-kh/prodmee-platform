<?php

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;

/*
| Staging S-02: `app:check-key`. A working APP_KEY passes; a key the encrypter refuses, or none, fails;
| the key itself is never printed.
*/

function useKey(string $key): void
{
    config()->set('app.key', $key);
    app()->forgetInstance('encrypter');
}

test('a working key passes', function () {
    useKey('base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC')));

    expect(Artisan::call('app:check-key'))->toBe(0)
        ->and(Artisan::output())->toContain('PASS APP_KEY');
});

test('a key the encrypter refuses fails, and the key is never printed', function (string $key) {
    useKey($key);

    expect(Artisan::call('app:check-key'))->toBe(1);
    $output = Artisan::output();
    expect($output)->toContain('FAIL APP_KEY');
    if ($key !== '') {
        expect($output)->not->toContain($key);
    }
})->with([
    'without base64: prefix' => [base64_encode(random_bytes(32))],
    'too short' => ['base64:'.base64_encode(random_bytes(16))],
    'plain text' => ['not-a-real-key-value'],
    'empty' => [''],
]);
