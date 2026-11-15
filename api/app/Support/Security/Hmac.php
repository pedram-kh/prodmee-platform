<?php

namespace App\Support\Security;

use RuntimeException;

/**
 * Keyed hashes with the application key (P1-01, C2). Never log or key on a plain hash of an
 * email: a plain SHA-256 of a known address is trivially reversible by guessing.
 */
final class Hmac
{
    /** HMAC of a normalised email, for rate-limiter keys and the `email_hmac` log field. */
    public static function email(string $normalisedEmail): string
    {
        return self::make('email|'.$normalisedEmail);
    }

    /** HMAC of a sign-in code bound to its email (P1-01, T1). */
    public static function loginCode(string $normalisedEmail, string $code): string
    {
        return self::make('login-code|'.$normalisedEmail.'|'.$code);
    }

    /** HMAC of a normalised company partner code (P2-02 half 2, D7): the code is never stored in clear. */
    public static function partnerCode(string $normalisedCode): string
    {
        return self::make('partner-code|'.$normalisedCode);
    }

    private static function make(string $message): string
    {
        return hash_hmac('sha256', $message, self::key());
    }

    private static function key(): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('APP_KEY is not set.');
        }

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        return $key;
    }
}
