<?php

namespace App\Support\Database;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;

/**
 * The structural guard for the test databases (P1-06 review fix F1). It was written after the
 * second time an artisan command run with `--env=testing` reached the developer's database:
 * `--env` picks the environment name, but without PRODMEE_ENVIRONMENT_FILE Laravel still loads
 * api/.env, and that file's database.
 *
 * (a) With APP_ENV=testing the application refuses to boot unless the default connection's
 *     database is one of these (assertTestingDatabase, called first in AppServiceProvider::register,
 *     before any query can run).
 * (b) migrate:fresh, migrate:refresh, migrate:reset and db:wipe run only against one of these, in
 *     every environment. Two layers:
 *     - every artisan process: a CommandStarting listener reads the connection the command will use
 *       (its --database option, or the default) and throws (guardCommand);
 *     - in-process calls (Artisan::call, where Laravel fires no CommandStarting): each command's own
 *       prohibit() switch, set at boot from the default connection (prohibitDestructiveCommands).
 *
 * The list is a constant, not configuration: nothing in an environment can widen it.
 */
final class TestDatabases
{
    /**
     * The only databases that may be wiped, and the only ones the testing environment may use.
     * LEGACY-01: `prodmee_rehearsal`, the local import rehearsal's own database (never the dev one),
     * so a rehearsal can be reset with migrate:fresh.
     */
    public const ALLOWED = ['prodmee_test', 'prodmee_smoke', 'prodmee_e2e', 'prodmee_rehearsal'];

    /** The commands that drop or empty every table. */
    public const DESTRUCTIVE = ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe'];

    public static function isAllowed(?string $database): bool
    {
        return in_array($database, self::ALLOWED, true);
    }

    /**
     * The database a connection points at, with DB_URL taken into account as Laravel will at
     * connect time. Null when the connection does not exist or names no database.
     */
    public static function databaseOf(Repository $config, ?string $connection = null): ?string
    {
        $default = $config->get('database.default');
        $name = $connection ?? (is_string($default) ? $default : null);
        if ($name === null) {
            return null;
        }
        $settings = $config->get("database.connections.{$name}");
        if (! is_array($settings)) {
            return null;
        }
        $named = array_filter($settings, is_string(...), ARRAY_FILTER_USE_KEY);
        $parsed = (new ConfigurationUrlParser)->parseConfiguration($named);
        $database = $parsed['database'] ?? null;

        return is_string($database) && $database !== '' ? $database : null;
    }

    /** (a) In the testing environment, refuse to boot against any other database. */
    public static function assertTestingDatabase(string $environment, Repository $config): void
    {
        if ($environment !== 'testing') {
            return;
        }
        $database = self::databaseOf($config);
        if (! self::isAllowed($database)) {
            throw new RuntimeException(sprintf(
                'Refusing to boot: APP_ENV is "testing" but the database is "%s", which is not a test database (%s). '
                .'Run test commands with PRODMEE_ENVIRONMENT_FILE=tests/environment.empty and the test database settings.',
                $database ?? '(none)',
                implode(', ', self::ALLOWED),
            ));
        }
    }

    /** (b) Every artisan process: a destructive command only against a test database. */
    public static function guardCommand(CommandStarting $event, Repository $config): void
    {
        if (! in_array($event->command, self::DESTRUCTIVE, true)) {
            return;
        }
        $option = $event->input->hasOption('database') ? $event->input->getOption('database') : null;
        $connection = is_string($option) && $option !== '' ? $option : null;
        $database = self::databaseOf($config, $connection);
        if (! self::isAllowed($database)) {
            throw new RuntimeException(sprintf(
                'Refusing to run %s: the database is "%s", which is not a test database (%s). '
                .'These commands drop every table and are prohibited everywhere else.',
                $event->command,
                $database ?? '(none)',
                implode(', ', self::ALLOWED),
            ));
        }
    }

    /** (b) In-process calls: Laravel's own switch on each command, from the default connection. */
    public static function prohibitDestructiveCommands(Repository $config): void
    {
        $prohibit = ! self::isAllowed(self::databaseOf($config));
        FreshCommand::prohibit($prohibit);
        RefreshCommand::prohibit($prohibit);
        ResetCommand::prohibit($prohibit);
        WipeCommand::prohibit($prohibit);
    }
}
