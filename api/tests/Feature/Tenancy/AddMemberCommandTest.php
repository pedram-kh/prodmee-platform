<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;

/*
| company:add-member (P2-02, plan P15 = A, C7): seeds and tests only; refused in production.
*/

/** @param  array<string, mixed>  $options */
function addMemberCommand(array $options): PendingCommand
{
    $command = artisan('company:add-member', $options);
    assert($command instanceof PendingCommand);

    return $command;
}

test('company:add-member adds an existing account with a role, by slug or id, and records it', function () {
    $company = makeCompany(['slug' => 'acme-films']);
    $user = User::factory()->create(['email' => 'mia@example.test']);

    addMemberCommand(['--company' => 'acme-films', '--email' => 'mia@example.test', '--role' => 'external'])
        ->expectsOutputToContain('Memberships created: 1')->assertSuccessful();

    expect(roleOf($company, $user))->toBe('external')
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'member.added')->sole()->properties))->toEqual(['role' => 'external']);
});

test('company:add-member --dry-run writes nothing', function () {
    $company = makeCompany();
    User::factory()->create(['email' => 'mia@example.test']);

    addMemberCommand(['--company' => $company->id, '--email' => 'mia@example.test', '--dry-run' => true])
        ->expectsOutputToContain('Memberships created: 0 (dry run)')->assertSuccessful();

    expect(inCompany($company, fn () => Membership::query()->count()))->toBe(0);
});

test('company:add-member refuses an unknown account, a disabled one, a second membership and an unknown role', function (array $options, string $says) {
    /** @var array<string, mixed> $options */
    $company = makeCompany(['slug' => 'acme']);
    memberOf($company, 'member', ['email' => 'in@example.test']);
    User::factory()->create(['email' => 'off@example.test', 'status' => 'disabled']);

    addMemberCommand(['--company' => 'acme', ...$options])->expectsOutputToContain($says)->assertFailed();
})->with([
    'unknown' => [['--email' => 'nobody@example.test'], 'No active account'],
    'disabled' => [['--email' => 'off@example.test'], 'No active account'],
    'already in' => [['--email' => 'in@example.test'], 'already in'],
    'bad role' => [['--email' => 'in@example.test', '--role' => 'boss'], 'The role must be one of'],
]);

test('company:add-member refuses to run in production, before reading anything (C7)', function () {
    $company = makeCompany();
    User::factory()->create(['email' => 'mia@example.test']);
    app()->detectEnvironment(fn () => 'production');

    try {
        addMemberCommand(['--company' => $company->id, '--email' => 'mia@example.test'])
            ->expectsOutputToContain('does not run in production')->assertFailed();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect(inCompany($company, fn () => Membership::query()->count()))->toBe(0);
});
