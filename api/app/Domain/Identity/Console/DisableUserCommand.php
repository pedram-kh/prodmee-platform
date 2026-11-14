<?php

namespace App\Domain\Identity\Console;

use App\Domain\Identity\Actions\DisableUser;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Services\AdminCompanies;
use Illuminate\Console\Command;

/**
 * Disables an account and revokes all its tokens (P1-01, D7, P6 = A).
 */
final class DisableUserCommand extends Command
{
    protected $signature = 'user:disable
        {--email= : The account\'s email address}
        {--dry-run : Show what would change without writing anything}';

    protected $description = 'Disable an account and revoke all its sign-in tokens';

    public function handle(DisableUser $disable, AdminCompanies $companies): int
    {
        $email = User::normaliseEmail((string) $this->option('email'));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No account with the email {$email}. Nothing was changed.");

            return self::FAILURE;
        }

        $tokens = $user->tokens()->count();

        // The last-owner rule (TD-021): a company must keep an owner.
        $lastOwnerOf = $companies->lastOwnerOf($user->id);
        if ($lastOwnerOf !== []) {
            $this->error("{$email} is the last active owner of: ".implode(', ', array_column($lastOwnerOf, 'name')).'. Make someone else an owner first. Nothing was changed.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$email} would be disabled and {$tokens} token(s) revoked (nothing written).");
            $this->line('Accounts disabled: 0 (dry run)');

            return self::SUCCESS;
        }

        if ($user->status === UserStatus::Disabled && $tokens === 0) {
            $this->info("{$email} is already disabled with no tokens. Nothing to do.");
            $this->line('Accounts disabled: 0');

            return self::SUCCESS;
        }

        $revoked = $disable($user);
        $this->info("{$email} is disabled; {$revoked} token(s) revoked.");
        $this->line('Accounts disabled: 1');

        return self::SUCCESS;
    }
}
