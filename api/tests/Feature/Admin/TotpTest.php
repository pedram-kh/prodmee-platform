<?php

use App\Domain\Identity\Services\Totp;

/*
| P1-07 C1: our own TOTP, proven against RFC 6238 appendix B (SHA-1). The RFC's seed is the ASCII
| string "12345678901234567890"; its codes are 8 digits.
*/

test('the RFC 6238 test vectors (SHA-1) pass', function (int $time, string $code) {
    $secret = Totp::base32Encode('12345678901234567890');

    expect(Totp::codeAt($secret, Totp::step($time), 8))->toBe($code);
})->with([
    [59, '94287082'],
    [1111111109, '07081804'],
    [1111111111, '14050471'],
    [1234567890, '89005924'],
    [2000000000, '69279037'],
    [20000000000, '65353130'],
]);

test('base32 round-trips any bytes, and a new secret is 160 bits', function () {
    $bytes = random_bytes(20);

    expect(Totp::base32Decode(Totp::base32Encode($bytes)))->toBe($bytes)
        ->and(Totp::base32Encode('12345678901234567890'))->toBe('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')
        ->and(strlen(Totp::base32Decode(Totp::newSecret())))->toBe(20);
});

test('one time step of tolerance each side, and no more (C1)', function () {
    $secret = Totp::newSecret();
    $now = 1_800_000_015;
    $step = Totp::step($now);

    expect(Totp::matchingStep($secret, Totp::codeAt($secret, $step), $now))->toBe($step)
        ->and(Totp::matchingStep($secret, Totp::codeAt($secret, $step - 1), $now))->toBe($step - 1)
        ->and(Totp::matchingStep($secret, Totp::codeAt($secret, $step + 1), $now))->toBe($step + 1)
        ->and(Totp::matchingStep($secret, Totp::codeAt($secret, $step - 2), $now))->toBeNull()
        ->and(Totp::matchingStep($secret, Totp::codeAt($secret, $step + 2), $now))->toBeNull();
});

test('anything but six digits is refused before any comparison', function (string $code) {
    expect(Totp::matchingStep(Totp::newSecret(), $code, 1_800_000_015))->toBeNull();
})->with(['', '12345', '1234567', 'abcdef', '12 345', '١٢٣٤٥٦']);

test('the comparison is constant-time: the code is compared with hash_equals, never ==', function () {
    $source = (string) file_get_contents(app_path('Domain/Identity/Services/Totp.php'));

    expect($source)->toContain('hash_equals(self::codeAt($secret, $current + $delta), $code)')
        ->and(preg_match('/codeAt\([^)]*\)\s*===?\s*\$code|\$code\s*===?\s*/', $source))->toBe(0);
});

test('the otpauth URI names Prodmee, SHA1, 6 digits and 30 seconds', function () {
    expect(Totp::uri('ABC', 'ana@example.test'))
        ->toBe('otpauth://totp/Prodmee:ana%40example.test?secret=ABC&issuer=Prodmee&algorithm=SHA1&digits=6&period=30');
});
