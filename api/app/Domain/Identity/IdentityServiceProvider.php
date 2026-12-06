<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Console\CreateUserCommand;
use App\Domain\Identity\Console\DisableUserCommand;
use App\Domain\Identity\Console\PruneAuthCommand;
use App\Domain\Identity\Console\SecondFactorCommand;
use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Policies\ProfilePolicy;
use App\Domain\Identity\Services\FixedCode;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Identity\Sicala\Tools\GetMyProfile;
use App\Domain\Identity\Sicala\Tools\UpdateMyProfile;
use App\Domain\Platform\Services\Files;
use App\Support\Security\Hmac;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

/**
 * Identity domain wiring (P1-01): the UUID token model, rate limiters, commands.
 */
class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // CH-005 (R4a, R4c): the staging fixed code never boots in production, nor when weak.
        FixedCode::assertBootable((string) $this->app->environment(), $this->app->make(Repository::class));

        // Sícala tools this domain owns (P1-06, D3, C6).
        $this->app->tag([GetMyProfile::class, UpdateMyProfile::class], 'sicala.tools');
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // A token only works while its user is not disabled (disabling also deletes the tokens).
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $isValid): bool => $isValid
                && $token->tokenable instanceof User
                && ! $token->tokenable->isDisabled(),
        );

        $this->registerRateLimiters();

        // Profiles (P1-04): the policy, and what happens when a photo is ready or pruned (C2).
        Gate::policy(Profile::class, ProfilePolicy::class);
        $files = $this->app->make(Files::class);
        $files->onReady(Profiles::PHOTO, fn (string $fileId, string $userId) => $this->app->make(Profiles::class)->photoReady($fileId, $userId));
        $files->referencedBy(Profiles::PHOTO, fn (array $fileIds) => $this->app->make(Profiles::class)->photosInUse($fileIds));

        if ($this->app->runningInConsole()) {
            $this->commands([CreateUserCommand::class, DisableUserCommand::class, PruneAuthCommand::class, SecondFactorCommand::class]);
        }
    }

    /**
     * D6: requesting a code 6/min per IP and 3 per 10 minutes per email; verifying 10/min per IP.
     * The email part of a key is an HMAC (C2), so no address sits in Redis keys.
     */
    private function registerRateLimiters(): void
    {
        RateLimiter::for('login-code', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? User::normaliseEmail($email) : '';

            return [
                Limit::perMinute(6)->by('login-code:ip:'.$request->ip()),
                Limit::perMinutes(10, 3)->by('login-code:email:'.Hmac::email($email)),
            ];
        });

        // P4 (Clearance Q3): sign-up, per IP address and per email, at both steps.
        RateLimiter::for('signup-code', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? User::normaliseEmail($email) : '';

            return [
                Limit::perMinute(6)->by('signup-code:ip:'.$request->ip()),
                Limit::perMinutes(10, 3)->by('signup-code:email:'.Hmac::email($email)),
            ];
        });
        RateLimiter::for('signup', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? User::normaliseEmail($email) : '';

            return [
                Limit::perMinute(10)->by('signup:ip:'.$request->ip()),
                Limit::perMinutes(10, 10)->by('signup:email:'.Hmac::email($email)),
            ];
        });

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(10)->by('login:ip:'.$request->ip()));
        // The sign-in page's options (CH-005): read on every visit to the page.
        RateLimiter::for('auth-options', fn (Request $request): Limit => Limit::perMinute(60)->by('auth-options:ip:'.$request->ip()));
        // Second-factor codes (P1-07, D5): six a minute per person, beside the 5-wrong lockout in SQL.
        RateLimiter::for('second-factor', fn (Request $request): Limit => Limit::perMinute(6)->by('second-factor:'.(is_string($id = $request->user()?->getAuthIdentifier()) ? $id : '')));
    }
}
