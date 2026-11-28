<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\RecoveryCode;
use App\Domain\Identity\Models\SecondFactor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\SecondFactor\AlreadyEnrolled;
use App\Domain\Identity\Services\SecondFactor\EnrolmentClosed;
use App\Domain\Identity\Services\SecondFactor\SecondFactorInvalid;
use App\Domain\Identity\Services\SecondFactor\SecondFactorLocked;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The platform admin's second factor (P1-07, D5; rulings P1–P7, C1).
 *
 * - **Binding (P1 = A):** a pass is recorded on the sign-in token that entered the code
 *   (`personal_access_tokens.second_factor_at`), so it ends with that token. It lasts 12 hours
 *   (P2); sensitive actions need one from the last 15 minutes (P3).
 * - **Enrolment (P6 = A):** only while an operator has opened it (24 hours). The secret is shown
 *   once, at enrolment, and never returned after it is confirmed (C1).
 * - **Limits, each one SQL statement (C1):**
 *   - an attempt is reserved before a code is checked: one UPDATE counts it and, at the fifth in a
 *     row, locks the factor for 15 minutes; a locked factor reserves nothing;
 *   - a code is accepted only by one UPDATE that requires a later time step than the last accepted
 *     one (no replay), and clears the counter;
 *   - a recovery code is spent by one UPDATE on `used_at IS NULL` (single use).
 *
 *   No transaction wraps these: a failed attempt must stay counted when the request then fails.
 * - Recovery codes (P7 = A): ten, shown once, stored as HMACs (C1).
 */
final class SecondFactors
{
    public const ENROLMENT_HOURS = 24;

    /**
     * Staging S-03 (R8b): enrolment opened with no expiry is stored at this instant (it stays open
     * until the authenticator is set up, which closes it for good). Refused in production.
     */
    public const NO_EXPIRY = '9999-12-31 23:59:59';

    public const MAX_ATTEMPTS = 5;

    public const LOCK_MINUTES = 15;

    public const LIFETIME_HOURS = 12;

    public const STEP_UP_MINUTES = 15;

    public const RECOVERY_CODES = 10;

    public function __construct(private readonly Activity $activity) {}

    // --- For the HTTP layer (the Admin domain names no Identity model) ----------------------

    /** @return array{enrolled: bool, enrolmentOpen: bool, verifiedUntil: string|null, lockedUntil: string|null} */
    public function statusFor(Request $request): array
    {
        [$user, $token] = self::from($request);

        return $this->status($user, $token);
    }

    /** @return array{secret: string, uri: string} */
    public function enrolFor(Request $request): array
    {
        return $this->enrol(self::from($request)[0]);
    }

    /** @return list<string> the recovery codes, this once */
    public function confirmFor(Request $request, string $code): array
    {
        [$user, $token] = self::from($request);

        return $this->confirm($user, $token, $code);
    }

    public function verifyFor(Request $request, ?string $code, ?string $recoveryCode): void
    {
        [$user, $token] = self::from($request);
        $this->verify($user, $token, $code, $recoveryCode);
    }

    /** Whether the request's token passed the second factor within the given minutes. */
    public static function requestPassedWithin(Request $request, int $minutes): bool
    {
        $token = $request->user()?->currentAccessToken();

        return $token instanceof PersonalAccessToken && self::passedWithin($token, $minutes);
    }

    /** @return array{0: User, 1: PersonalAccessToken} */
    private static function from(Request $request): array
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        if (! $user instanceof User || ! $token instanceof PersonalAccessToken) {
            throw new AuthenticationException;
        }

        return [$user, $token];
    }

    /** @return array{enrolled: bool, enrolmentOpen: bool, verifiedUntil: string|null, lockedUntil: string|null} */
    public function status(User $user, PersonalAccessToken $token): array
    {
        $factor = $this->factor($user);
        $passed = self::passedAt($token);
        $locked = $factor?->locked_until;

        return [
            'enrolled' => $factor?->confirmed_at !== null,
            'enrolmentOpen' => $factor !== null && $factor->confirmed_at === null && $factor->enrolment_open_until?->isFuture() === true,
            'verifiedUntil' => $passed === null || $passed->copy()->addHours(self::LIFETIME_HOURS)->isPast() ? null : $passed->copy()->addHours(self::LIFETIME_HOURS)->toIso8601String(),
            'lockedUntil' => $locked !== null && $locked->isFuture() ? $locked->toIso8601String() : null,
        ];
    }

    /** When this token last passed the second factor. */
    public static function passedAt(PersonalAccessToken $token): ?Carbon
    {
        $value = $token->getAttribute('second_factor_at');
        if ($value === null) {
            return null;
        }

        return $value instanceof Carbon ? $value : Carbon::parse(is_string($value) ? $value : '');
    }

    /** Whether this token passed within the given minutes. */
    public static function passedWithin(PersonalAccessToken $token, int $minutes): bool
    {
        $passed = self::passedAt($token);

        return $passed !== null && $passed->greaterThan(now()->subMinutes($minutes));
    }

    /**
     * An operator opens enrolment for 24 hours (P6). For an admin already enrolled, only a reset
     * opens it again.
     *
     * @throws AlreadyEnrolled
     */
    public function openEnrolment(User $user, bool $noExpiry = false, ?string $actorId = null): Carbon
    {
        if ($noExpiry && app()->environment('production')) {
            throw new \RuntimeException('Enrolment without an expiry is refused in production: production keeps the '.self::ENROLMENT_HOURS.'-hour window.');
        }
        $factor = $this->factor($user);
        if ($factor?->confirmed_at !== null) {
            throw new AlreadyEnrolled;
        }
        $until = $noExpiry ? Carbon::parse(self::NO_EXPIRY, 'UTC') : now()->addHours(self::ENROLMENT_HOURS);
        DB::transaction(function () use ($user, $until, $noExpiry, $actorId): void {
            SecondFactor::query()->updateOrCreate(['user_id' => $user->id], ['enrolment_open_until' => $until]);
            $properties = ['expiry' => $noExpiry ? 'none' : 'hours'];
            $this->activity->account(ActivityEvent::SecondFactorEnrolmentOpened, $user->id, $actorId, $properties);
            $this->activity->platform(ActivityEvent::SecondFactorEnrolmentOpened, $actorId, 'user', $user->id, $properties);
        });

        return $until;
    }

    /** Whether an enrolment window is the open-ended one (R8b). */
    public static function isNoExpiry(?Carbon $until): bool
    {
        return $until !== null && $until->year === 9999;
    }

    /**
     * A new secret, shown this once (an earlier unconfirmed one is replaced).
     *
     * @return array{secret: string, uri: string}
     *
     * @throws EnrolmentClosed|AlreadyEnrolled
     */
    public function enrol(User $user): array
    {
        $factor = $this->openFactor($user);
        $secret = Totp::newSecret();
        $factor->secret_encrypted = $secret;
        $factor->save();

        return ['secret' => $secret, 'uri' => Totp::uri($secret, $user->email)];
    }

    /**
     * Confirms enrolment with a first code; this token passes, and the recovery codes are returned
     * once.
     *
     * @return list<string>
     *
     * @throws EnrolmentClosed|AlreadyEnrolled|SecondFactorInvalid|SecondFactorLocked
     */
    public function confirm(User $user, PersonalAccessToken $token, string $code): array
    {
        $factor = $this->openFactor($user);
        $secret = $factor->secret_encrypted;
        if ($secret === null) {
            throw new EnrolmentClosed;
        }
        $this->checkCode($user, $secret, $code);

        SecondFactor::query()->whereKey($factor->id)->update(['confirmed_at' => now(), 'enrolment_open_until' => null]);
        RecoveryCode::query()->where('user_id', $user->id)->delete();
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $plain = strtolower(Str::random(5).'-'.Str::random(5));
            $codes[] = $plain;
            RecoveryCode::query()->create(['user_id' => $user->id, 'code_hmac' => self::hmac($plain)]);
        }
        $this->pass($token);
        $this->activity->account(ActivityEvent::SecondFactorEnrolled, $user->id, $user->id);

        return $codes;
    }

    /**
     * This token passes, with a code from the app or a recovery code.
     *
     * @throws SecondFactorInvalid|SecondFactorLocked
     */
    public function verify(User $user, PersonalAccessToken $token, ?string $code, ?string $recoveryCode): void
    {
        $factor = $this->factor($user);
        $secret = $factor?->secret_encrypted;
        if ($factor === null || $factor->confirmed_at === null || $secret === null) {
            throw new SecondFactorInvalid;
        }
        if ($recoveryCode !== null && $recoveryCode !== '') {
            $this->reserveAttempt($user);
            $normalised = strtolower(trim($recoveryCode));
            $spent = DB::selectOne(
                'update user_recovery_codes set used_at = ?::timestamp where user_id = ? and code_hmac = ? and used_at is null returning id',
                [now()->format('Y-m-d H:i:s.u'), $user->id, self::hmac($normalised)],
            );
            if ($spent === null) {
                $this->failed($user, 'recovery');
            }
            DB::update('update user_second_factors set failed_attempts = 0, locked_until = null where user_id = ?', [$user->id]);
        } else {
            $this->checkCode($user, $secret, (string) $code);
        }
        $this->pass($token);
    }

    /**
     * An operator's reset (P7): secret and recovery codes removed, every token revoked, enrolment
     * opened again for 24 hours. Returns the number of tokens revoked.
     */
    public function reset(User $user, ?string $actorId = null): int
    {
        $revoked = $user->tokens()->count();
        $user->tokens()->delete();
        RecoveryCode::query()->where('user_id', $user->id)->delete();
        SecondFactor::query()->updateOrCreate(['user_id' => $user->id], [
            'secret_encrypted' => null,
            'confirmed_at' => null,
            'enrolment_open_until' => now()->addHours(self::ENROLMENT_HOURS),
        ]);
        DB::update('update user_second_factors set last_step = null, failed_attempts = 0, locked_until = null where user_id = ?', [$user->id]);
        $this->activity->account(ActivityEvent::SecondFactorReset, $user->id, $actorId);
        $this->activity->platform(ActivityEvent::SecondFactorReset, $actorId, 'user', $user->id);

        return $revoked;
    }

    /**
     * Reserve an attempt, accept the code for a later step than the last, or count the failure.
     *
     * @throws SecondFactorInvalid|SecondFactorLocked
     */
    private function checkCode(User $user, string $secret, string $code): void
    {
        $this->reserveAttempt($user);
        $step = Totp::matchingStep($secret, trim($code), now()->getTimestamp());
        if ($step === null) {
            $this->failed($user, 'code');
        }
        // No replay (C1): a step is accepted once, and only after the last accepted one.
        $accepted = DB::selectOne(
            'update user_second_factors set last_step = ?, failed_attempts = 0, locked_until = null, updated_at = ?::timestamp where user_id = ? and (last_step is null or last_step < ?) returning id',
            [$step, now()->format('Y-m-d H:i:s.u'), $user->id, $step],
        );
        if ($accepted === null) {
            $this->failed($user, 'code');
        }
    }

    /**
     * The attempt limit and the lockout, one statement (C1): counts this attempt (from 1 again once
     * an old lock has passed) and locks for 15 minutes at the fifth. A locked factor matches no row.
     *
     * @throws SecondFactorLocked
     */
    private function reserveAttempt(User $user): void
    {
        // The application's clock, bound in, so the lock and the code check use one clock.
        $now = now()->format('Y-m-d H:i:s.u');
        $row = DB::selectOne(
            'update user_second_factors set
                failed_attempts = case when locked_until is not null and locked_until <= ?::timestamp then 1 else failed_attempts + 1 end,
                locked_until = case when (case when locked_until is not null and locked_until <= ?::timestamp then 1 else failed_attempts + 1 end) >= ?
                    then ?::timestamp + make_interval(mins => ?) else null end,
                updated_at = ?::timestamp
            where user_id = ? and (locked_until is null or locked_until <= ?::timestamp)
            returning failed_attempts, locked_until',
            [$now, $now, self::MAX_ATTEMPTS, $now, self::LOCK_MINUTES, $now, $user->id, $now],
        );
        if ($row === null) {
            $until = $this->factor($user)?->locked_until;
            throw new SecondFactorLocked($until === null ? self::LOCK_MINUTES * 60 : max(1, (int) now()->diffInSeconds($until)));
        }
    }

    /** @throws SecondFactorInvalid */
    private function failed(User $user, string $method): never
    {
        $this->activity->account(ActivityEvent::SecondFactorFailed, $user->id, $user->id, ['method' => $method]);
        $locked = $this->factor($user)?->locked_until;
        if ($locked !== null && $locked->isFuture()) {
            $this->activity->account(ActivityEvent::SecondFactorLocked, $user->id, $user->id);
        }

        throw new SecondFactorInvalid;
    }

    private function pass(PersonalAccessToken $token): void
    {
        $now = now();
        PersonalAccessToken::query()->whereKey($token->getKey())->update(['second_factor_at' => $now]);
        $token->setAttribute('second_factor_at', $now);
    }

    /** @throws EnrolmentClosed|AlreadyEnrolled */
    private function openFactor(User $user): SecondFactor
    {
        $factor = $this->factor($user);
        if ($factor?->confirmed_at !== null) {
            throw new AlreadyEnrolled;
        }
        if ($factor === null || $factor->enrolment_open_until === null || ! $factor->enrolment_open_until->isFuture()) {
            throw new EnrolmentClosed;
        }

        return $factor;
    }

    private function factor(User $user): ?SecondFactor
    {
        return SecondFactor::query()->where('user_id', $user->id)->first();
    }

    private static function hmac(string $code): string
    {
        $key = config('app.key');

        return hash_hmac('sha256', $code, is_string($key) ? $key : '');
    }
}
