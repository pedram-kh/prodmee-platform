<?php

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;

/**
 * @param  array<string, mixed>  $options
 */
function command(string $name, array $options): PendingCommand
{
    $command = artisan($name, $options);
    assert($command instanceof PendingCommand);

    return $command;
}

/*
| user:create (D5) and user:disable (D7, P6 = A): exactly one row written, or none with --dry-run.
*/

test('user:create creates an invited user', function () {
    command('user:create', ['--email' => ' Ana@Example.TEST ', '--name' => 'Ana Ruiz', '--locale' => 'es'])
        ->expectsOutputToContain('Accounts created: 1')
        ->assertSuccessful();

    $user = User::query()->sole();
    expect($user->email)->toBe('ana@example.test')
        ->and($user->name)->toBe('Ana Ruiz')
        ->and($user->status)->toBe(UserStatus::Invited)
        ->and($user->platform_role)->toBe(PlatformRole::None)
        ->and($user->locale->value)->toBe('es');
});

test('user:create --platform-admin creates a platform admin', function () {
    command('user:create', ['--email' => 'pedram@example.test', '--name' => 'Pedram', '--platform-admin' => true])
        ->assertSuccessful();

    expect(User::query()->sole()->platform_role)->toBe(PlatformRole::Admin);
});

test('user:create --dry-run writes nothing', function () {
    command('user:create', ['--email' => 'ana@example.test', '--name' => 'Ana', '--dry-run' => true])
        ->expectsOutputToContain('Accounts created: 0 (dry run)')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(0);
});

test('user:create refuses a duplicate email', function () {
    User::factory()->create(['email' => 'ana@example.test', 'name' => 'Original']);

    command('user:create', ['--email' => 'ANA@example.test', '--name' => 'Other'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(User::query()->count())->toBe(1)
        ->and(User::query()->sole()->name)->toBe('Original');
});

test('user:create refuses a malformed email', function (string $email) {
    command('user:create', ['--email' => $email, '--name' => 'Ana'])->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with(['not-an-email', '', 'a@', '@example.test']);

test('user:disable disables the user and revokes their tokens', function () {
    $user = User::factory()->create(['email' => 'ana@example.test']);
    $user->createToken('web');
    $user->createToken('web');

    command('user:disable', ['--email' => 'ana@example.test'])
        ->expectsOutputToContain('2 token(s) revoked')
        ->assertSuccessful();

    expect($user->refresh()->status)->toBe(UserStatus::Disabled)
        ->and($user->tokens()->count())->toBe(0);
});

test('user:disable --dry-run writes nothing', function () {
    $user = User::factory()->create(['email' => 'ana@example.test']);
    $user->createToken('web');

    command('user:disable', ['--email' => 'ana@example.test', '--dry-run' => true])
        ->expectsOutputToContain('Accounts disabled: 0 (dry run)')
        ->assertSuccessful();

    expect($user->refresh()->status)->toBe(UserStatus::Active)
        ->and($user->tokens()->count())->toBe(1);
});

test('user:disable refuses an unknown email', function () {
    command('user:disable', ['--email' => 'nobody@example.test'])->assertFailed();
});
