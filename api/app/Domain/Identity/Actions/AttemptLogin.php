<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Exceptions\InvalidLoginCode;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\FixedCode;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Support\Security\Hmac;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\NewAccessToken;

/**
 * Exchanges an email and a code for a bearer token (P1-01, D3/D7). Every failure throws the same
 * InvalidLoginCode; the real reason is logged.
 *
 * CH-005 (R4, R6): on staging the fixed code (FixedCode) is accepted in place of the emailed one, for
 * everyone at this first step (a platform admin's console still asks for the authenticator), against
 * the same live code: it needs a code requested first, counts
 * the same attempt and hits the same lockout. A sign-in with it is recorded as `method: fixed_code`.
 */
final class AttemptLogin
{
    public function __construct(private readonly Activity $activity, private readonly FixedCode $fixedCode) {}

    public const MAX_ATTEMPTS = 5;

    public const TOKEN_DAYS = 30;

    /**
     * @param  string|null  $deviceLabel  browser and system family (P1-07, D6; never the raw User-Agent)
     * @param  string|null  $countryCode  from a trusted edge header only (P8 = A)
     * @return array{0: User, 1: NewAccessToken}
     */
    public function __invoke(string $email, #[\SensitiveParameter] string $code, ?string $deviceLabel = null, ?string $countryCode = null): array
    {
        $expected = Hmac::loginCode($email, $code);

        $record = LoginCode::query()
            ->where('email', $email)
            ->whereNull('consumed_at')
            ->latest('created_at')
            ->first();

        if ($record === null) {
            // No live code. If the account had a code issued within its lifetime (used, or
            // consumed by a sign-in that then failed), the person sees a refused code: record it
            // (walk W6, ruling of 2026-11-13). With no recent code nothing is recorded, so nobody
            // can write to someone's history without first sending them a code (inventory I1).
            $this->fail($this->hadRecentCode($email) ? 'code_not_valid' : 'no_code', $email);
        }

        // Count the attempt and check the limit in ONE statement, before comparing the code.
        // A value read earlier would let concurrent verifies all see the same count and all
        // compare the code (found in Claude's review of P1-01, F1). No row back = limit reached.
        $attempts = $this->countAttempt($record->id);

        if ($attempts === null) {
            $this->fail('locked', $email);
        }

        if ($record->expires_at->isPast()) {
            $this->fail('expired', $email);
        }

        $fixed = ! hash_equals($record->code_hash, $expected)
            && $this->fixedCode->matches($code, User::query()->where('email', $email)->first());

        if (! $fixed && ! hash_equals($record->code_hash, $expected)) {
            if ($attempts === self::MAX_ATTEMPTS) {
                Log::warning('auth.login.locked', ['email_hmac' => Hmac::email($email)]);
                $this->recordForAccount($email, ActivityEvent::Locked, []);
            }
            $this->fail('wrong_code', $email);
        }

        // Single use even under concurrent verifies: only the request that flips consumed_at wins.
        $consumed = LoginCode::query()
            ->whereKey($record->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        if ($consumed !== 1) {
            $this->fail('already_used', $email);
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->isDisabled()) {
            $this->fail($user === null ? 'no_account' : 'disabled', $email);
        }

        if ($user->status === UserStatus::Invited) {
            $user->status = UserStatus::Active;
        }
        $user->email_verified_at ??= now();
        $user->last_login_at = now();
        $user->save();

        $token = $user->createToken('web', ['*'], now()->addDays(self::TOKEN_DAYS));
        $token->accessToken->forceFill(['device_label' => $deviceLabel, 'country_code' => $countryCode])->save();
        $tokenId = $token->accessToken->getKey();

        Log::info('auth.login.succeeded', ['user_id' => $user->id, 'token_id' => $tokenId, 'method' => $fixed ? 'fixed_code' : 'code']);
        $properties = is_string($tokenId) ? ['token_id' => $tokenId] : [];
        if ($fixed) {
            $properties['method'] = 'fixed_code';
        }
        $this->activity->account(ActivityEvent::SignedIn, $user->id, $user->id, $properties);

        return [$user, $token];
    }

    /**
     * Atomically increments the attempt counter if it is still below the limit and returns the
     * new count, or null when the code has no attempts left.
     */
    private function countAttempt(string $loginCodeId): ?int
    {
        $row = DB::selectOne(
            'update login_codes set attempts = attempts + 1 where id = ? and attempts < ? returning attempts',
            [$loginCodeId, self::MAX_ATTEMPTS],
        );

        if (! is_object($row) || ! property_exists($row, 'attempts') || ! is_numeric($row->attempts)) {
            return null;
        }

        return (int) $row->attempts;
    }

    /** @param  array<string, mixed>  $properties */
    private function recordForAccount(string $email, ActivityEvent $event, array $properties): void
    {
        $userId = User::query()->where('email', $email)->value('id');
        if (is_string($userId)) {
            $this->activity->account($event, $userId, null, $properties);
        }
    }

    private function hadRecentCode(string $email): bool
    {
        return LoginCode::query()
            ->where('email', $email)
            ->where('created_at', '>=', now()->subMinutes(IssueLoginCode::TTL_MINUTES))
            ->exists();
    }

    private function fail(string $reason, string $email): never
    {
        Log::info('auth.login.failed', ['reason' => $reason, 'email_hmac' => Hmac::email($email)]);
        // Recorded only when a code was issued to an account (inventory I1, W6 ruling): an unknown
        // email, a request with no recent code, or an already locked code leaves no activity row.
        if (in_array($reason, ['wrong_code', 'expired', 'already_used', 'code_not_valid'], true)) {
            $this->recordForAccount($email, ActivityEvent::SignInFailed, ['reason' => $reason]);
        }

        throw new InvalidLoginCode($reason);
    }
}
