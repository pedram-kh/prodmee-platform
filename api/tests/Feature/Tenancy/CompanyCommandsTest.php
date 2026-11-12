<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;

/*
| company:create (P1-02, D6; setter S3).
*/

/** @param  array<string, mixed>  $options */
function createCompany(array $options): PendingCommand
{
    $command = artisan('company:create', $options);
    assert($command instanceof PendingCommand);

    return $command;
}

test('company:create creates the company, the active owner membership and the settings', function () {
    $owner = User::factory()->create(['email' => 'ana@example.test']);

    createCompany(['--name' => 'Acme Films', '--owner-email' => 'Ana@Example.test'])
        ->expectsOutputToContain('Companies created: 1, memberships created: 1, settings created: 1')
        ->assertSuccessful();

    $company = Company::query()->sole();
    expect($company->name)->toBe('Acme Films')
        ->and($company->slug)->toBe('acme-films')
        ->and($company->created_by)->toBe($owner->id);

    inCompany($company, function () use ($owner) {
        $membership = Membership::query()->sole();
        expect($membership->user_id)->toBe($owner->id)
            ->and($membership->role->value)->toBe('owner')
            ->and($membership->status->value)->toBe('active');
        $settings = CompanySettings::query()->sole();
        expect($settings->default_locale)->toBe('en')
            ->and($settings->default_currency)->toBe('EUR');
    });
});

test('company:create --dry-run writes nothing', function () {
    User::factory()->create(['email' => 'ana@example.test']);

    createCompany(['--name' => 'Acme', '--owner-email' => 'ana@example.test', '--dry-run' => true])
        ->expectsOutputToContain('Companies created: 0')
        ->assertSuccessful();

    expect(DB::table('companies')->count())->toBe(0);
});

test('company:create refuses an unknown owner email and writes nothing', function () {
    createCompany(['--name' => 'Acme', '--owner-email' => 'nobody@example.test'])
        ->expectsOutputToContain('Create it first with user:create')
        ->assertFailed();

    expect(DB::table('companies')->count())->toBe(0);
});

test('company:create refuses a disabled owner account and writes nothing', function () {
    User::factory()->disabled()->create(['email' => 'ana@example.test']);

    createCompany(['--name' => 'Acme', '--owner-email' => 'ana@example.test'])->assertFailed();

    expect(DB::table('companies')->count())->toBe(0);
});

test('company:create gives a unique slug when the name is taken', function () {
    User::factory()->create(['email' => 'ana@example.test']);

    createCompany(['--name' => 'Acme', '--owner-email' => 'ana@example.test'])->assertSuccessful();
    createCompany(['--name' => 'Acme', '--owner-email' => 'ana@example.test'])->assertSuccessful();

    expect(Company::query()->orderBy('slug')->pluck('slug')->all())->toBe(['acme', 'acme-2']);
});
