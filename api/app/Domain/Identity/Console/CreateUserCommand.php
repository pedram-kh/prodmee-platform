<?php

namespace App\Domain\Identity\Console;

use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\SecondFactors;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Creates an account (P1-01, D5). There is no self sign-up; invitations arrive in P1-02.
 * Writes exactly one row, or none with --dry-run (STANDARDS §2.3). With --platform-admin it also
 * opens second-factor enrolment for 24 hours (P1-07, P6 = A): a second row, user_second_factors.
 */
final class CreateUserCommand extends Command
{
    protected $signature = 'user:create
        {--email= : The person\'s email address}
        {--name= : Their name}
        {--locale=en : Language of their emails and interface (en or es)}
        {--platform-admin : Give them the platform-admin role}
        {--no-expiry : With --platform-admin: enrolment open with no expiry (until set up). Refused in production}
        {--dry-run : Show what would be created without writing anything}';

    protected $description = 'Create an account that can sign in with an email code';

    public function handle(): int
    {
        $email = User::normaliseEmail((string) $this->option('email'));
        $name = trim((string) $this->option('name'));
        $locale = (string) $this->option('locale');

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'locale' => $locale],
            [
                'email' => ['required', 'email:rfc', 'max:254'],
                'name' => ['required', 'string', 'min:1', 'max:120'],
                'locale' => ['required', 'in:'.implode(',', Locale::active())],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error("An account with the email {$email} already exists. Nothing was changed.");

            return self::FAILURE;
        }

        $role = $this->option('platform-admin') ? PlatformRole::Admin : PlatformRole::None;
        $noExpiry = (bool) $this->option('no-expiry');
        if ($noExpiry && $role !== PlatformRole::Admin) {
            $this->error('--no-expiry goes with --platform-admin only. Nothing was changed.');

            return self::FAILURE;
        }
        if ($noExpiry && $this->laravel->environment('production')) {
            $this->error('--no-expiry is refused in production: production keeps the '.SecondFactors::ENROLMENT_HOURS.'-hour window. Nothing was changed.');

            return self::FAILURE;
        }
        $summary = [
            ['email', $email],
            ['name', $name],
            ['locale', $locale],
            ['platform role', $role->value],
            ['status', UserStatus::Invited->value.' (becomes active at the first sign-in)'],
            ...($role === PlatformRole::Admin ? [['second factor', $noExpiry ? 'enrolment opens with no expiry (until the authenticator is set up)' : 'enrolment opens for '.SecondFactors::ENROLMENT_HOURS.' hours']] : []),
        ];

        if ($this->option('dry-run')) {
            $this->info('Dry run: this account would be created (nothing written).');
            $this->table(['field', 'value'], $summary);
            $this->line('Accounts created: 0 (dry run)');

            return self::SUCCESS;
        }

        $user = new User;
        $user->fill(['email' => $email, 'name' => $name, 'locale' => $locale]);
        $user->forceFill(['platform_role' => $role, 'status' => UserStatus::Invited])->save();

        $this->info('Account created. They can now sign in with an email code.');
        if ($role === PlatformRole::Admin) {
            $until = app(SecondFactors::class)->openEnrolment($user, $noExpiry);
            $this->info($noExpiry
                ? 'Second-factor enrolment is open with no expiry, until the authenticator is set up: they sign in and open /admin.'
                : "Second-factor enrolment is open until {$until->toIso8601String()}: they sign in and open /admin to set up their authenticator app.");
        }
        $this->table(['field', 'value'], [['id', $user->id], ...$summary]);
        $this->line('Accounts created: 1');

        return self::SUCCESS;
    }
}
