<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\NewAccessToken;

/**
 * Exchanges an email and a code for a bearer token (P1-01, D3/D7). Every failure throws the same
 * InvalidLoginCode; the real reason is logged. The code itself is checked by ConsumeCode (shared
 * with sign-up since P4).
 *
 * CH-005 (R4, R6): on staging the fixed code (FixedCode) is accepted in place of the emailed one, for
 * everyone at this first step (a platform admin's console still asks for the authenticator), against
 * the same live code: it needs a code requested first, counts
 * the same attempt and hits the same lockout. A sign-in with it is recorded as `method: fixed_code`.
 */
final class AttemptLogin
{
    public function __construct(private readonly Activity $activity, private readonly ConsumeCode $consume) {}

    public const MAX_ATTEMPTS = ConsumeCode::MAX_ATTEMPTS;

    public const TOKEN_DAYS = 30;

    /**
     * @param  string|null  $deviceLabel  browser and system family (P1-07, D6; never the raw User-Agent)
     * @param  string|null  $countryCode  from a trusted edge header only (P8 = A)
     * @return array{0: User, 1: NewAccessToken}
     */
    public function __invoke(string $email, #[\SensitiveParameter] string $code, ?string $deviceLabel = null, ?string $countryCode = null): array
    {
        $fixed = ($this->consume)($email, $code, 'login');

        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->isDisabled()) {
            $this->consume->fail($user === null ? 'no_account' : 'disabled', $email);
        }

        if ($user->status === UserStatus::Invited) {
            $user->status = UserStatus::Active;
        }
        $user->email_verified_at ??= now();
        $user->last_login_at = now();
        $user->save();

        [$token, $tokenId] = self::issueToken($user, $deviceLabel, $countryCode);

        Log::info('auth.login.succeeded', ['user_id' => $user->id, 'token_id' => $tokenId, 'method' => $fixed ? 'fixed_code' : 'code']);
        $properties = is_string($tokenId) ? ['token_id' => $tokenId] : [];
        if ($fixed) {
            $properties['method'] = 'fixed_code';
        }
        $this->activity->account(ActivityEvent::SignedIn, $user->id, $user->id, $properties);

        return [$user, $token];
    }

    /**
     * A new 30-day token with its device facts (P1-07, D6). Also used by sign-up (P4).
     *
     * @return array{0: NewAccessToken, 1: mixed}
     */
    public static function issueToken(User $user, ?string $deviceLabel, ?string $countryCode): array
    {
        $token = $user->createToken('web', ['*'], now()->addDays(self::TOKEN_DAYS));
        $token->accessToken->forceFill(['device_label' => $deviceLabel, 'country_code' => $countryCode])->save();

        return [$token, $token->accessToken->getKey()];
    }
}
