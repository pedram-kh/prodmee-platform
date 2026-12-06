<?php

namespace App\Domain\Content\Console;

use App\Domain\Content\Services\WriterExists;
use App\Domain\Content\Services\Writers;
use App\Domain\Identity\Services\Accounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * P4 (P1): give an existing account the writer persona (an operator's command; the walks use the
 * sign-up screens). Writes exactly one `writer_profiles` row and its activity row, or none with
 * --dry-run (STANDARDS §2.3). The account must exist (`user:create`).
 */
final class CreateWriterCommand extends Command
{
    protected $signature = 'writer:create
        {--email= : The account\'s email address}
        {--pen-name= : The writer\'s pen name}
        {--dry-run : Show what would be created without writing anything}';

    protected $description = 'Give an existing account the writer persona';

    public function handle(Accounts $accounts, Writers $writers): int
    {
        $email = trim((string) $this->option('email'));
        $pen = trim((string) $this->option('pen-name'));
        $validator = Validator::make(['email' => $email, 'pen' => $pen], ['email' => ['required', 'email:rfc', 'max:254'], 'pen' => ['required', 'string', 'min:1', 'max:80']]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }
        $account = $accounts->find($email);
        if ($account === null) {
            $this->error('No account has that email. Create it first with user:create. Nothing was changed.');

            return self::FAILURE;
        }
        if ($writers->summary($account->id) !== null) {
            $this->error('That account is already a writer. Nothing was changed.');

            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $this->info("Dry run: would give account {$account->id} the writer persona \"{$pen}\". Nothing was written.");

            return self::SUCCESS;
        }
        try {
            $id = DB::transaction(fn () => $writers->create($account->id, $pen, null, 'command'));
        } catch (WriterExists) {
            $this->error('That account is already a writer. Nothing was changed.');

            return self::FAILURE;
        }
        $this->info("Writer persona {$id} created for account {$account->id}.");

        return self::SUCCESS;
    }
}
