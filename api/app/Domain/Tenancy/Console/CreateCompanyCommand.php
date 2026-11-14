<?php

namespace App\Domain\Tenancy\Console;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Tenancy\Actions\CreateCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Creates a company with its first owner (P1-02, D6). The owner's account must exist (`user:create`
 * first, plan T6). Writes three rows (company, owner membership, settings) in one transaction, or
 * none with --dry-run (STANDARDS §2.3). Setter S3 in tenancy.md: the company-owned rows are written
 * inside runAs(new company).
 */
final class CreateCompanyCommand extends Command
{
    protected $signature = 'company:create
        {--name= : The company\'s name}
        {--owner-email= : Email of the existing account that becomes its owner}
        {--dry-run : Show what would be created without writing anything}';

    protected $description = 'Create a company with its first owner';

    public function handle(Accounts $accounts, CreateCompany $create): int
    {
        $name = trim((string) $this->option('name'));
        $email = trim((string) $this->option('owner-email'));

        $validator = Validator::make(
            ['name' => $name, 'owner-email' => $email],
            ['name' => ['required', 'string', 'max:120'], 'owner-email' => ['required', 'email:rfc', 'max:254']],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $owner = $accounts->find($email);
        if ($owner === null) {
            $this->error("No account has the email {$email}. Create it first with user:create. Nothing was changed.");

            return self::FAILURE;
        }
        if ($owner->disabled) {
            $this->error("The account {$owner->email} is disabled. Nothing was changed.");

            return self::FAILURE;
        }

        $slug = CreateCompany::uniqueSlug($name);
        $summary = [['name', $name], ['slug', $slug], ['owner', $owner->email.' ('.$owner->id.')'], ['settings', 'locale en, currency EUR']];

        if ($this->option('dry-run')) {
            $this->info('Dry run: this company would be created (nothing written).');
            $this->table(['field', 'value'], $summary);
            $this->line('Companies created: 0, memberships created: 0, settings created: 0 (dry run)');

            return self::SUCCESS;
        }

        $company = $create($name, $owner);

        $this->info('Company created. The owner can sign in and invite people from the Members page.');
        $this->table(['field', 'value'], [['id', $company->id], ...$summary]);
        $this->line('Companies created: 1, memberships created: 1, settings created: 1');

        return self::SUCCESS;
    }
}
