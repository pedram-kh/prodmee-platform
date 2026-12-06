<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Content\Services\Writers;
use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\NewAccessToken;

/**
 * P4 (Clearance Q3): the second sign-up step. The code is checked and used up first, exactly as at
 * sign-in (ConsumeCode, outside any transaction so a failed attempt stays counted). **Only then**
 * is the account created: active, its email verified, never a platform admin, a member of no
 * company; with its writer persona and its first token, in one transaction. An email that has an
 * account by then gets the same invalid-code answer. On staging the fixed code is accepted here
 * too (Pedram's change to P1), recorded `method: fixed_code`.
 */
final class CompleteSignup
{
    public function __construct(
        private readonly ConsumeCode $consume,
        private readonly Writers $writers,
        private readonly Activity $activity,
    ) {}

    /** @return array{0: User, 1: NewAccessToken} */
    public function __invoke(string $email, #[\SensitiveParameter] string $code, string $name, string $penName, string $locale, ?string $deviceLabel, ?string $countryCode): array
    {
        $fixed = ($this->consume)($email, $code, 'signup');

        if (User::query()->where('email', $email)->exists()) {
            $this->consume->fail('account_exists', $email, 'signup');
        }
        $locale = in_array($locale, Locale::active(), true) ? $locale : Locale::En->value;

        [$user, $token, $tokenId] = DB::transaction(function () use ($email, $name, $penName, $locale, $deviceLabel, $countryCode, $fixed): array {
            // createOrFirst: two verifies of one code cannot both get here (the code is single use),
            // but an invitation for the same email could race; then this one is refused.
            $user = User::query()->createOrFirst(['email' => $email], [
                'name' => $name,
                'locale' => $locale,
                'status' => UserStatus::Active,
                'platform_role' => PlatformRole::None,
            ]);
            if (! $user->wasRecentlyCreated) {
                $this->consume->fail('account_exists', $email, 'signup');
            }
            $user->email_verified_at = now();
            $user->last_login_at = now();
            $user->save();

            $this->writers->create($user->id, $penName, null, 'signup');
            [$token, $tokenId] = AttemptLogin::issueToken($user, $deviceLabel, $countryCode);
            $properties = is_string($tokenId) ? ['token_id' => $tokenId] : [];
            if ($fixed) {
                $properties['method'] = 'fixed_code';
            }
            $this->activity->account(ActivityEvent::SignedUp, $user->id, $user->id, $properties);

            return [$user, $token, $tokenId];
        });

        Log::info('auth.signup.succeeded', ['user_id' => $user->id, 'token_id' => $tokenId, 'method' => $fixed ? 'fixed_code' : 'code']);

        return [$user, $token];
    }
}
