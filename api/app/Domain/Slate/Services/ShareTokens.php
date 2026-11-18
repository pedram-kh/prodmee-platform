<?php

namespace App\Domain\Slate\Services;

use Illuminate\Support\Facades\Crypt;

/**
 * Share-link and showcase tokens (P2-04, D-A2, DA-T1, DA-T2): `shr_` or `sc_` and 32 random bytes as
 * unpadded base64url (43 characters). Stored only as the SHA-256 of the whole token (lookup) and an
 * encrypted copy (to show the link again); never plain, never logged. The old platform's shapes
 * (`shr_`/`sc_` and 24 letters or digits) are valid too, for the phase 8 import.
 */
final class ShareTokens
{
    public const SHARE = 'shr_';

    public const SHOWCASE = 'sc_';

    /** @return array{token: string, hash: string, encrypted: string} */
    public static function make(string $prefix): array
    {
        $token = $prefix.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return ['token' => $token, 'hash' => self::hash($token), 'encrypted' => Crypt::encryptString($token)];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function reveal(string $encrypted): string
    {
        return Crypt::decryptString($encrypted);
    }

    /** A well-formed token of this kind, new or legacy; anything else never reaches the database. */
    public static function valid(string $prefix, string $token): bool
    {
        $p = preg_quote($prefix, '/');

        return preg_match('/^'.$p.'([A-Za-z0-9_-]{43}|[A-Za-z0-9]{24})$/', $token) === 1;
    }
}
