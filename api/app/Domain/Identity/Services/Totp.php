<?php

namespace App\Domain\Identity\Services;

/**
 * Time-based one-time passwords, RFC 6238 over RFC 4226 (P1-07, D5; P4 = A: our own code, C1).
 *
 * - HMAC-SHA1, 30-second steps, 6 digits: what every authenticator app uses by default (Google
 *   Authenticator, Microsoft Authenticator, Authy, 1Password, Bitwarden, Apple Passwords).
 * - At most one step of tolerance each side (C1): a code from the step before or after is accepted.
 * - Codes are compared in constant time (hash_equals), every candidate step checked, so the time
 *   taken does not reveal which step matched.
 * - Secrets are 160 random bits, written in base32 (RFC 4648, no padding) for the apps.
 *
 * Proven against the RFC 6238 appendix B vectors (SHA-1) in TotpTest.
 */
final class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    public const TOLERANCE = 1;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A new random secret: 20 bytes (160 bits), base32. */
    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** The time step of a Unix time. */
    public static function step(int $time): int
    {
        return intdiv($time, self::PERIOD);
    }

    /** The code for one time step (RFC 4226 HOTP with the step as the counter). */
    public static function codeAt(string $secret, int $step, int $digits = self::DIGITS): string
    {
        $key = self::base32Decode($secret);
        $counter = pack('J', $step); // 8 bytes, big-endian
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * The step a code belongs to, within the tolerance around $time, or null. Every candidate is
     * compared, in constant time, whatever matched first.
     */
    public static function matchingStep(string $secret, string $code, int $time): ?int
    {
        if (preg_match('/^\d{'.self::DIGITS.'}$/', $code) !== 1) {
            return null;
        }
        $current = self::step($time);
        $found = null;
        for ($delta = -self::TOLERANCE; $delta <= self::TOLERANCE; $delta++) {
            if (hash_equals(self::codeAt($secret, $current + $delta), $code) && $found === null) {
                $found = $current + $delta;
            }
        }

        return $found;
    }

    /** The otpauth:// URI the apps read from the QR code. */
    public static function uri(string $secret, string $account, string $issuer = 'Prodmee'): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account)
            .'?secret='.$secret.'&issuer='.rawurlencode($issuer)
            .'&algorithm=SHA1&digits='.self::DIGITS.'&period='.self::PERIOD;
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[(int) bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper((string) preg_replace('/[\s=]/', '', $text));
        $bits = '';
        foreach (str_split($text) as $char) {
            $value = strpos(self::ALPHABET, $char);
            if ($value === false) {
                continue;
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }
}
