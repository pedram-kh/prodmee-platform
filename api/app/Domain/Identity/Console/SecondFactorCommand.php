<?php

namespace App\Domain\Identity\Console;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Models\SecondFactor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\SecondFactors;
use Illuminate\Console\Command;

/**
 * An operator's control over a platform admin's second factor (P1-07, D5; P6 = A, P7 = A):
 * - --open: opens enrolment for 24 hours for an admin who has not enrolled;
 * - --reset: removes the secret and the recovery codes, signs the admin out everywhere and opens
 *   enrolment again (a lost device and lost recovery codes). Recorded in account and platform
 *   activity.
 * --dry-run shows what would happen and writes nothing.
 */
final class SecondFactorCommand extends Command
{
    protected $signature = 'user:second-factor
        {--email= : The platform admin\'s email}
        {--open : Open enrolment for 24 hours}
        {--reset : Remove the second factor, sign out everywhere, and open enrolment again}
        {--dry-run : Show what would happen without writing anything}';

    protected $description = 'Open or reset a platform admin\'s second-factor enrolment';

    public function handle(SecondFactors $factors): int
    {
        $email = User::normaliseEmail((string) $this->option('email'));
        $open = (bool) $this->option('open');
        $reset = (bool) $this->option('reset');
        if ($open === $reset) {
            $this->error('Choose exactly one of --open or --reset.');

            return self::FAILURE;
        }
        $user = User::query()->where('email', $email)->first();
        if ($user === null || $user->platform_role !== PlatformRole::Admin) {
            $this->error("No platform admin with the email {$email}. Nothing was changed.");

            return self::FAILURE;
        }
        $factor = SecondFactor::query()->where('user_id', $user->id)->first();
        $enrolled = $factor?->confirmed_at !== null;

        if ($open && $enrolled) {
            $this->error("{$email} has already set up a second factor. Use --reset if the device is lost.");

            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $tokens = $user->tokens()->count();
            $this->info($open
                ? "Dry run: enrolment would open for {$email} for ".SecondFactors::ENROLMENT_HOURS.' hours (nothing written).'
                : "Dry run: {$email}'s second factor would be removed, {$tokens} token(s) revoked and enrolment opened (nothing written).");

            return self::SUCCESS;
        }
        if ($open) {
            $until = $factors->openEnrolment($user);
            $this->info("Enrolment is open for {$email} until {$until->toIso8601String()}. They sign in and open /admin.");

            return self::SUCCESS;
        }
        $revoked = $factors->reset($user);
        $this->info("{$email}'s second factor was removed; {$revoked} token(s) revoked; enrolment is open for ".SecondFactors::ENROLMENT_HOURS.' hours.');

        return self::SUCCESS;
    }
}
