<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Exceptions\InvalidLoginCode;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\User;
use App\Support\Security\Hmac;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\NewAccessToken;

/**
 * Exchanges an email and a code for a bearer token (P1-01, D3/D7). Every failure throws the same
 * InvalidLoginCode; the real reason is logged.
 */
final class AttemptLogin
{
    public const MAX_ATTEMPTS = 5;

    public const TOKEN_DAYS = 30;

    /** @return array{0: User, 1: NewAccessToken} */
    public function __invoke(string $email, string $code): array
    {
        $expected = Hmac::loginCode($email, $code);

        $record = LoginCode::query()
            ->where('email', $email)
            ->whereNull('consumed_at')
            ->latest('created_at')
            ->first();

        if ($record === null) {
            $this->fail('no_code', $email);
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

        if (! hash_equals($record->code_hash, $expected)) {
            if ($attempts === self::MAX_ATTEMPTS) {
                Log::warning('auth.login.locked', ['email_hmac' => Hmac::email($email)]);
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

        Log::info('auth.login.succeeded', ['user_id' => $user->id, 'token_id' => $token->accessToken->getKey()]);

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

    private function fail(string $reason, string $email): never
    {
        Log::info('auth.login.failed', ['reason' => $reason, 'email_hmac' => Hmac::email($email)]);

        throw new InvalidLoginCode($reason);
    }
}
