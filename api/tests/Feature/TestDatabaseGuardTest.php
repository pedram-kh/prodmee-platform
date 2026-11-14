<?php

use App\Providers\AppServiceProvider;
use App\Support\Database\TestDatabases;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;

/*
| F1 (P1-06 review): the test databases are guarded by structure, not habit (TestDatabases).
|
| Most cases start a real `php artisan` process, as a developer would. The database they point at,
| prodmee_guard_probe, does not exist: if a guard were missing, the command would fail to connect
| (a different message, so the test fails) and nothing could be dropped. Every process is pointed
| at the empty environment file, so none can read api/.env.
*/

const GUARD_PROBE_DB = 'prodmee_guard_probe';

/**
 * @param  list<string>  $arguments
 * @param  array<string, string>  $env
 */
function artisanProcess(array $arguments, array $env): ProcessResult
{
    return Process::path(base_path())
        ->env(['PRODMEE_ENVIRONMENT_FILE' => 'tests/environment.empty', 'COLUMNS' => '1000', ...$env])
        ->timeout(60)
        ->run(['php', 'artisan', ...$arguments, '--no-interaction']);
}

/** Both streams as one line: Symfony wraps an exception's message across padded lines. */
function said(ProcessResult $result): string
{
    return (string) preg_replace('/\s+/', ' ', $result->output().' '.$result->errorOutput());
}

// (a) The testing environment refuses to boot against any database that is not a test database.
test('APP_ENV=testing refuses to boot against a database that is not a test database, before any query', function () {
    $result = artisanProcess(['migrate:status'], ['APP_ENV' => 'testing', 'DB_DATABASE' => GUARD_PROBE_DB]);

    expect($result->exitCode())->not->toBe(0)
        ->and(said($result))
        ->toContain('Refusing to boot: APP_ENV is "testing" but the database is "prodmee_guard_probe"')
        // The refusal comes before any connection: Postgres would have said the database does not exist.
        ->and(said($result))->not->toContain('does not exist');
});

test('the incident itself: `artisan migrate --env=testing` against a developer database is refused', function () {
    // As in S1: no APP_ENV, only --env=testing, and a database that is not a test database.
    $result = artisanProcess(['migrate', '--env=testing', '--force'], ['APP_ENV' => '', 'DB_DATABASE' => GUARD_PROBE_DB]);

    expect($result->exitCode())->not->toBe(0)
        ->and(said($result))->toContain('Refusing to boot')
        ->and(said($result))->not->toContain('does not exist');
});

test('a database URL is read as Laravel reads it: DB_URL naming another database is refused', function () {
    $result = artisanProcess(['migrate:status'], [
        'APP_ENV' => 'testing',
        'DB_DATABASE' => 'prodmee_test',
        'DB_URL' => 'pgsql://prodmee:prodmee-local@127.0.0.1:5440/'.GUARD_PROBE_DB,
    ]);

    expect($result->exitCode())->not->toBe(0)
        ->and(said($result))->toContain('the database is "prodmee_guard_probe"');
});

test('APP_ENV=testing boots against each test database', function (string $database) {
    $result = artisanProcess(['env'], ['APP_ENV' => 'testing', 'DB_DATABASE' => $database]);

    expect($result->exitCode())->toBe(0)
        ->and($result->output())->toContain('testing');
})->with(TestDatabases::ALLOWED);

// (b) The destructive commands, in an environment that is not testing.
test('a destructive command is refused against a database that is not a test database, in every environment', function (string $command, string $environment) {
    $result = artisanProcess([$command, '--force'], ['APP_ENV' => $environment, 'APP_DEBUG' => 'false', 'DB_DATABASE' => GUARD_PROBE_DB]);

    expect($result->exitCode())->not->toBe(0)
        ->and(said($result))
        ->toContain("Refusing to run {$command}: the database is \"prodmee_guard_probe\"")
        ->and(said($result))->not->toContain('does not exist');
})->with(TestDatabases::DESTRUCTIVE)->with(['local', 'production']);

test('the --database option is checked, not only the default connection', function () {
    // The default is the (allowed) test database; the option names a connection that is not one.
    $result = artisanProcess(['db:wipe', '--force', '--database=prodmee_probe_connection'], ['APP_ENV' => 'local', 'DB_DATABASE' => 'prodmee_test']);

    expect($result->exitCode())->not->toBe(0)
        ->and(said($result))->toContain('Refusing to run db:wipe: the database is "(none)"');
});

test('the listener lets a destructive command through on a test database and ignores other commands', function () {
    $config = app(Repository::class);
    $definition = new InputDefinition([new InputOption('database', null, InputOption::VALUE_OPTIONAL)]);

    // The default connection is prodmee_test: allowed.
    TestDatabases::guardCommand(new CommandStarting('migrate:fresh', new ArrayInput([], $definition), new NullOutput), $config);
    // Not a destructive command: never checked, whatever the database.
    TestDatabases::guardCommand(new CommandStarting('migrate', new ArrayInput(['--database' => 'nope'], $definition), new NullOutput), $config);

    expect(fn () => TestDatabases::guardCommand(
        new CommandStarting('migrate:reset', new ArrayInput(['--database' => 'nope'], $definition), new NullOutput),
        $config,
    ))->toThrow(RuntimeException::class, 'Refusing to run migrate:reset');
});

/** Boots AppServiceProvider again, against the configuration as it is now. */
function bootAppProvider(): void
{
    $provider = app()->getProvider(AppServiceProvider::class);
    assert($provider instanceof AppServiceProvider);
    $provider->boot();
}

// (b), in-process: Laravel fires no CommandStarting for Artisan::call, so the command's own switch
// holds. A separate connection to the probe database; the test connection is never touched.
test('in-process calls are prohibited when the default connection is not a test database', function () {
    $default = config('database.default');
    config([
        'database.connections.guard_probe' => [...(array) config('database.connections.pgsql'), 'database' => GUARD_PROBE_DB],
        'database.default' => 'guard_probe',
    ]);
    try {
        // The provider's own boot sets the switch (as it does when the application starts).
        bootAppProvider();
        foreach (TestDatabases::DESTRUCTIVE as $command) {
            $code = Artisan::call($command, ['--force' => true]);
            expect($code)->toBe(1)
                ->and(Artisan::output())->toContain('This command is prohibited from running in this environment.');
        }
    } finally {
        config(['database.default' => $default]);
        bootAppProvider();
    }

    // Back on the test database: allowed again (the suite's own migrate:fresh needs this).
    expect(TestDatabases::isAllowed(TestDatabases::databaseOf(app(Repository::class))))->toBeTrue();
});
