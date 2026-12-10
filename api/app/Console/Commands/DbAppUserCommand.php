<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * TD-100 (LEGACY-02 B3): the application's own database user. Run as the master user (the migrate
 * task) after every migration: creates the user, or sets its password again (a rotation), and grants
 * it the rights the application needs and no more: connect, use the schema, read and write rows of
 * every table, use the sequences. It cannot create, alter or drop anything. Default privileges give it
 * the same on every table the master user creates later (STANDARDS §2.9: new tables get grants).
 * Writes no row. The password comes from the environment (`DB_APP_PASSWORD`, a secret a person
 * entered), never from an option, and is never printed.
 */
final class DbAppUserCommand extends Command
{
    protected $signature = 'db:app-user {--username=prodmee_app : The application user\'s name}';

    protected $description = 'Create or update the application\'s own database user and its grants (TD-100)';

    public function handle(): int
    {
        $user = (string) $this->option('username');
        if (preg_match('/^[a-z_][a-z0-9_]{2,40}$/', $user) !== 1) {
            $this->error('Refused: --username must be 3 to 41 lowercase letters, digits or underscores.');

            return self::FAILURE;
        }
        $password = config('database.connections.pgsql.app_user_password');
        if (! is_string($password) || strlen($password) < 32) {
            $this->error('Refused: DB_APP_PASSWORD is not set, or shorter than 32 characters.');

            return self::FAILURE;
        }
        $connection = DB::connection();
        $row = $connection->selectOne('select current_user as u');
        $owner = is_object($row) && is_string($row->u ?? null) ? $row->u : '';
        if ($owner === $user) {
            $this->error('Refused: this connection is the application user; run it as the master user (the migrate task).');

            return self::FAILURE;
        }
        $database = $connection->getDatabaseName();
        $quoted = '"'.$user.'"';
        $literal = $connection->getPdo()->quote($password);

        $connection->transaction(function () use ($connection, $user, $quoted, $literal, $database, $owner): void {
            $exists = $connection->selectOne('select 1 as e from pg_roles where rolname = ?', [$user]) !== null;
            $connection->statement(($exists ? 'alter role ' : 'create role ').$quoted.' with login nosuperuser nocreatedb nocreaterole noinherit password '.$literal);
            $connection->statement('grant connect on database "'.$database.'" to '.$quoted);
            $connection->statement('grant usage on schema public to '.$quoted);
            $connection->statement('grant select, insert, update, delete on all tables in schema public to '.$quoted);
            $connection->statement('grant usage, select on all sequences in schema public to '.$quoted);
            $connection->statement('alter default privileges for role "'.$owner.'" in schema public grant select, insert, update, delete on tables to '.$quoted);
            $connection->statement('alter default privileges for role "'.$owner.'" in schema public grant usage, select on sequences to '.$quoted);
        });

        $count = $connection->selectOne("select count(*) as n from information_schema.role_table_grants where grantee = ? and privilege_type = 'SELECT' and table_schema = 'public'", [$user]);
        $tables = is_object($count) && is_numeric($count->n ?? null) ? (int) $count->n : 0;
        $this->line("Application user {$user}: ready; grants on {$tables} tables; no create, alter or drop.");

        return self::SUCCESS;
    }
}
