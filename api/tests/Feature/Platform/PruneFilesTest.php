<?php

use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\LegacyIds;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;

/*
| files:prune (P1-04 C2 addendum): removes the stored objects of pending uploads never confirmed
| and rejected uploads after 24 hours, and of soft-deleted files after 30 days; keeps the rows
| (purged_at); never touches a file still referenced by a profile or a company.
*/

afterEach(fn () => clearStoragePrefixes('user-files/', 'company-files/'));

/** @param  array<string, mixed>  $options */
function prune(array $options = []): PendingCommand
{
    $command = artisan('files:prune', $options);
    assert($command instanceof PendingCommand);

    return $command;
}

/**
 * A user file in a given state, with its objects written to storage.
 *
 * @param  array<string, mixed>  $attributes
 */
function storedUserFile(User $user, array $attributes, Carbon $at): UserFile
{
    $id = (string) Str::uuid7();
    $file = new UserFile(['user_id' => $user->id, 'collection' => 'profile_photo', 'declared_type' => 'image/webp', 'declared_bytes' => 10,
        's3_key' => UserFile::baseKey('user', $user->id, $id), 'uploaded_by' => $user->id]);
    $file->id = $id;
    $file->forceFill($attributes + ['created_at' => $at, 'updated_at' => $at])->save();
    $store = app(ObjectStore::class);
    $store->put($file->incomingKey(), 'x', 'image/webp', 'no-store');
    foreach ($file->variants() as $variant) {
        $store->put($file->variantKey($variant), 'x', 'image/webp', 'no-store');
    }

    return $file;
}

/** @param  array<string, mixed>  $attributes */
function storedCompanyFile(Company $company, User $user, array $attributes, Carbon $at): CompanyFile
{
    return inCompany($company, function () use ($company, $user, $attributes, $at) {
        $id = (string) Str::uuid7();
        $file = new CompanyFile(['collection' => 'company_logo', 'declared_type' => 'image/png', 'declared_bytes' => 10,
            's3_key' => CompanyFile::baseKey('company', $company->id, $id), 'uploaded_by' => $user->id]);
        $file->id = $id;
        $file->forceFill($attributes + ['created_at' => $at, 'updated_at' => $at])->save();
        $store = app(ObjectStore::class);
        foreach ([$file->incomingKey(), ...array_map(fn ($v) => $file->variantKey($v), $file->variants())] as $key) {
            $store->put($key, 'x', 'image/png', 'no-store');
        }

        return $file;
    });
}

function objectExists(string $key): bool
{
    return app(ObjectStore::class)->head($key) !== null;
}

/** @return array<string, UserFile> one file per case, for one user */
function pruneCases(User $user): array
{
    $ready = ['status' => 'ready', 'meta' => ['variants' => ['lg', 'sm']]];

    return [
        'old pending' => storedUserFile($user, ['status' => 'pending'], now()->subHours(25)),
        'new pending' => storedUserFile($user, ['status' => 'pending'], now()->subHours(23)),
        'old rejected' => storedUserFile($user, ['status' => 'rejected', 'rejection_reason' => 'undecodable'], now()->subHours(25)),
        'old deleted' => storedUserFile($user, $ready + ['deleted_at' => now()->subDays(31)], now()->subDays(40)),
        'recently deleted' => storedUserFile($user, $ready + ['deleted_at' => now()->subDays(29)], now()->subDays(40)),
        'ready' => storedUserFile($user, $ready, now()->subDays(40)),
    ];
}

test('files:prune --dry-run changes nothing', function () {
    $files = pruneCases(User::factory()->create());

    prune(['--dry-run' => true])
        ->expectsOutputToContain('Dry run: nothing changed.')
        ->expectsOutputToContain('user_files: candidates=3 referenced_skipped=0 would_remove=3 failed=0')
        ->assertSuccessful();

    foreach ($files as $file) {
        $fresh = UserFile::query()->withTrashed()->findOrFail($file->id);
        expect($fresh->purged_at)->toBeNull()
            ->and(objectExists($file->incomingKey()))->toBeTrue();
    }
});

test('files:prune removes objects past retention and sets purged_at, and never touches a referenced file', function () {
    $user = User::factory()->create();
    $files = pruneCases($user);
    // A soft-deleted file still referenced by a profile (a race or a bug): kept.
    $referenced = storedUserFile($user, ['status' => 'ready', 'meta' => ['variants' => ['lg', 'sm']], 'deleted_at' => now()->subDays(60)], now()->subDays(61));
    $profile = new Profile(['user_id' => $user->id, 'display_name' => 'X']);
    $profile->photo_file_id = $referenced->id;
    $profile->save();

    prune()->expectsOutputToContain('user_files: candidates=4 referenced_skipped=1 removed=3 failed=0')->assertSuccessful();

    $purged = fn (UserFile $f) => UserFile::query()->withTrashed()->findOrFail($f->id)->purged_at !== null;
    foreach (['old pending', 'old rejected', 'old deleted'] as $case) {
        expect($purged($files[$case]))->toBeTrue("$case purged")
            ->and(objectExists($files[$case]->incomingKey()))->toBeFalse("$case objects removed");
    }
    expect(objectExists($files['old deleted']->variantKey('lg')))->toBeFalse();
    foreach (['new pending', 'recently deleted', 'ready'] as $case) {
        expect($purged($files[$case]))->toBeFalse("$case kept")
            ->and(objectExists($files[$case]->incomingKey()))->toBeTrue("$case objects kept");
    }
    expect($purged($referenced))->toBeFalse()
        ->and(objectExists($referenced->variantKey('lg')))->toBeTrue()
        ->and(UserFile::query()->withTrashed()->count())->toBe(7);

    // A second run finds nothing more to do.
    prune()->expectsOutputToContain('user_files: candidates=1 referenced_skipped=1 removed=0 failed=0')->assertSuccessful();
});

test('files:prune respects --limit and leaves files inside their retention period alone', function () {
    $user = User::factory()->create();
    foreach (range(1, 3) as $i) {
        storedUserFile($user, ['status' => 'pending'], now()->subDays(2)->addMinutes($i));
    }
    storedUserFile($user, ['status' => 'pending'], now()->subHours(1));

    prune(['--limit' => 2])->expectsOutputToContain('user_files: candidates=2 referenced_skipped=0 removed=2 failed=0')->assertSuccessful();
    expect(UserFile::query()->whereNotNull('purged_at')->count())->toBe(2);

    prune()->expectsOutputToContain('user_files: candidates=1 referenced_skipped=0 removed=1 failed=0')->assertSuccessful();
    expect(UserFile::query()->whereNotNull('purged_at')->count())->toBe(3)
        ->and(UserFile::query()->whereNull('purged_at')->count())->toBe(1);
});

test('files:prune runs company files inside each company only, and keeps a company\'s logo', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $owner = memberOf($acme, 'owner');
    $acmeOld = storedCompanyFile($acme, $owner, ['status' => 'pending'], now()->subDays(2));
    $betaOld = storedCompanyFile($beta, $owner, ['status' => 'rejected', 'rejection_reason' => 'wrong_type'], now()->subDays(2));
    $logo = storedCompanyFile($beta, $owner, ['status' => 'ready', 'meta' => ['variants' => ['lg', 'sm']], 'deleted_at' => now()->subDays(40)], now()->subDays(41));
    Company::query()->whereKey($beta->id)->update(['logo_file_id' => $logo->id]);

    prune()->expectsOutputToContain('company_files: candidates=3 referenced_skipped=1 removed=2 failed=0')->assertSuccessful();

    expect(inCompany($acme, fn () => CompanyFile::query()->withTrashed()->findOrFail($acmeOld->id)->purged_at))->not->toBeNull()
        ->and(inCompany($beta, fn () => CompanyFile::query()->withTrashed()->findOrFail($betaOld->id)->purged_at))->not->toBeNull()
        ->and(inCompany($beta, fn () => CompanyFile::query()->withTrashed()->findOrFail($logo->id)->purged_at))->toBeNull()
        ->and(objectExists($logo->variantKey('lg')))->toBeTrue()
        ->and(objectExists($acmeOld->incomingKey()))->toBeFalse();
});

test('R3 (LEGACY-02): a pending file the import wrote is never removed, whatever its age; every way but one is', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $imported = storedCompanyFile($company, $owner, ['status' => 'pending'], now()->subDays(60));
    $importedRejected = storedCompanyFile($company, $owner, ['status' => 'rejected', 'rejection_reason' => 'wrong_type'], now()->subDays(60));
    $notImported = storedCompanyFile($company, $owner, ['status' => 'pending'], now()->subDays(60));
    inCompany($company, function () use ($imported, $importedRejected) {
        app(LegacyIds::class)->record('project_files', '100', 'company_files', $imported->id, '202612081957');
        app(LegacyIds::class)->record('project_files', '101', 'company_files', $importedRejected->id, '202612081957');
    });

    prune()->expectsOutputToContain('company_files: candidates=3 referenced_skipped=1 removed=2 failed=0')->assertSuccessful();

    $purged = fn (CompanyFile $f) => inCompany($company, fn () => CompanyFile::query()->withTrashed()->findOrFail($f->id)->purged_at);
    expect($purged($imported))->toBeNull()->and(objectExists($imported->incomingKey()))->toBeTrue()
        // A rejected imported file is pruned as any other (R3 keeps pending ones only).
        ->and($purged($importedRejected))->not->toBeNull()
        ->and($purged($notImported))->not->toBeNull()->and(objectExists($notImported->incomingKey()))->toBeFalse();
});
