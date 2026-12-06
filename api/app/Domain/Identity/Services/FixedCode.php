<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\User;
use Illuminate\Contracts\Config\Repository;

/**
 * The staging fixed sign-in code (CH-005, ruling R4; 05-SECURITY, TD-079): a temporary exception
 * while staging has no outbound mail.
 *
 * - Off unless `prodmee.auth.fixed_code` (AUTH_FIXED_CODE) holds a value (R4a).
 * - The application refuses to boot when it is set while APP_ENV is production, or when the value
 *   is not six digits or is weak: one digit repeated, or a run up or down such as 123456 (R4a, R4c).
 * - It works at the first sign-in step for everyone, platform admins included (R6, replacing R4d).
 *   The admin console's second factor is unchanged: it asks for the authenticator code and refuses
 *   this one (R6a). It counts against the same live code, its attempts and lockout as the emailed code
 *   (R4e; AttemptLogin).
 *
 * - P4 (Pedram's change to P1): it is also accepted at the sign-up verification step, under the
 *   same rules (a code requested first, the same attempts and lockout; `method: fixed_code`).
 *
 * The value is never part of a message, a log line or an exception (R4b).
 */
final class FixedCode
{
    public function __construct(private readonly Repository $config) {}

    /**
     * Refuses to boot on a value that must not run. Called while the application registers. It
     * takes the config, not the value, so the value never appears in a stack trace (R4b).
     *
     * @throws \RuntimeException
     */
    public static function assertBootable(string $environment, Repository $config): void
    {
        $value = $config->get('prodmee.auth.fixed_code');
        if ($value === null || $value === '') {
            return;
        }
        if ($environment === 'production') {
            throw new \RuntimeException('Refusing to boot: AUTH_FIXED_CODE is set while APP_ENV is production. The fixed sign-in code is for staging only (05-SECURITY).');
        }
        if (! is_string($value) || preg_match('/^\d{6}$/', $value) !== 1) {
            throw new \RuntimeException('Refusing to boot: AUTH_FIXED_CODE must be six digits, like an emailed code.');
        }
        if (self::weak($value)) {
            throw new \RuntimeException('Refusing to boot: AUTH_FIXED_CODE is too simple (one digit repeated, or a run such as 123456). Choose another.');
        }
    }

    /** One digit repeated, or each digit one up or one down from the last (wrapping 9 to 0). */
    public static function weak(#[\SensitiveParameter] string $value): bool
    {
        $digits = array_map('intval', str_split($value));
        $steps = [];
        for ($i = 1, $n = count($digits); $i < $n; $i++) {
            $steps[] = ($digits[$i] - $digits[$i - 1] + 10) % 10;
        }
        $distinct = array_values(array_unique($steps));

        return count($distinct) === 1 && in_array($distinct[0], [0, 1, 9], true);
    }

    public function enabled(): bool
    {
        $value = $this->config->get('prodmee.auth.fixed_code');

        return is_string($value) && $value !== '';
    }

    /** Whether this code is the fixed code for an existing account (the first sign-in step only, R6). */
    public function matches(#[\SensitiveParameter] string $code, ?User $user): bool
    {
        $value = $this->config->get('prodmee.auth.fixed_code');
        if (! is_string($value) || $value === '' || $user === null) {
            return false;
        }

        return hash_equals($value, $code);
    }

    /**
     * P4 (Pedram's change to P1, 2026-12-06): whether this code is the fixed code at the sign-up
     * verification step. The caller has already found a live sign-up code for the email (requested
     * first) and creates the account only while the email has none.
     */
    public function matchesForSignup(#[\SensitiveParameter] string $code): bool
    {
        $value = $this->config->get('prodmee.auth.fixed_code');

        return is_string($value) && $value !== '' && hash_equals($value, $code);
    }
}
