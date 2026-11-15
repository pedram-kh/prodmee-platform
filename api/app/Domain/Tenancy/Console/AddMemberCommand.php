<?php

namespace App\Domain\Tenancy\Console;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds an existing account to a company with a role (P2-02, plan P15 = A): **for seeds and tests
 * only**; people join a company through an invitation in the product. Refuses to run in production
 * (C7). One membership row and its activity row in one transaction, or nothing with --dry-run
 * (STANDARDS §2.3). Setter S3 in tenancy.md: the row is written inside runAs(the company).
 */
final class AddMemberCommand extends Command
{
    protected $signature = 'company:add-member
        {--company= : The company\'s id or slug}
        {--email= : Email of the existing account}
        {--role=member : owner, admin, member or external}
        {--dry-run : Show what would be added without writing anything}';

    protected $description = 'Add an existing account to a company (seeds and tests only; refused in production)';

    public function handle(Accounts $accounts, CurrentCompany $current, Activity $activity): int
    {
        if ($this->laravel->environment('production')) {
            $this->error('company:add-member is for seeds and tests and does not run in production. People join a company through an invitation. Nothing was changed.');

            return self::FAILURE;
        }

        $given = trim((string) $this->option('company'));
        $company = Company::query()->where('slug', $given)->first()
            ?? (preg_match('/^[0-9a-f-]{36}$/i', $given) === 1 ? Company::query()->find($given) : null);
        if (! $company instanceof Company) {
            $this->error("No company has the id or slug {$given}. Nothing was changed.");

            return self::FAILURE;
        }
        $role = CompanyRole::tryFrom(trim((string) $this->option('role')));
        if ($role === null) {
            $this->error('The role must be one of: '.implode(', ', CompanyRole::values()).'. Nothing was changed.');

            return self::FAILURE;
        }
        $email = mb_strtolower(trim((string) $this->option('email')));
        $account = $accounts->find($email);
        if ($account === null || $account->disabled) {
            $this->error("No active account has the email {$email}. Create it first with user:create. Nothing was changed.");

            return self::FAILURE;
        }

        return $current->runAs($company->id, function () use ($company, $account, $role, $activity): int {
            if (Membership::query()->where('user_id', $account->id)->exists()) {
                $this->error("{$account->email} is already in {$company->name}. Nothing was changed.");

                return self::FAILURE;
            }
            if ($this->option('dry-run')) {
                $this->info("Dry run: {$account->email} would join {$company->name} as {$role->value} (nothing written).");
                $this->line('Memberships created: 0 (dry run)');

                return self::SUCCESS;
            }
            DB::transaction(function () use ($account, $role, $activity): void {
                $membership = Membership::query()->create(['user_id' => $account->id, 'role' => $role, 'status' => 'active']);
                $activity->company(ActivityEvent::MemberAdded, null, 'membership', $membership->id, ['role' => $role->value]);
            });
            $this->info("{$account->email} joined {$company->name} as {$role->value}.");
            $this->line('Memberships created: 1');

            return self::SUCCESS;
        });
    }
}
