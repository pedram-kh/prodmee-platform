<?php

/*
| Tenancy test helpers (07-TESTING "actingInCompany", P1-02 T12). Company-owned rows are created
| inside their company, through the same creating hook as production code.
*/

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Tenancy\Mail\InvitationMail;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Mail;

/**
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function inCompany(Company|string $company, Closure $callback): mixed
{
    return app(CurrentCompany::class)->runAs($company instanceof Company ? $company->id : $company, $callback);
}

/** @param  array<string, mixed>  $attributes */
function makeCompany(array $attributes = []): Company
{
    $company = Company::factory()->create($attributes);
    inCompany($company, fn () => CompanySettings::query()->create([]));

    return $company;
}

function addMember(Company $company, User $user, string $role = 'member', string $status = 'active'): Membership
{
    return inCompany($company, fn () => Membership::query()->create([
        'user_id' => $user->id,
        'role' => $role,
        'status' => $status,
    ]));
}

/**
 * A new active user who is a member of the company with the given role.
 *
 * @param  array<string, mixed>  $userAttributes
 */
function memberOf(Company $company, string $role = 'member', array $userAttributes = [], string $status = 'active'): User
{
    $user = User::factory()->create($userAttributes);
    addMember($company, $user, $role, $status);

    return $user;
}

/**
 * Bearer headers for this user. Also forgets the resolved auth guards: within one test the guard
 * would otherwise keep the user of the first request for every later request.
 *
 * @return array<string, string>
 */
function signedInHeaders(User $user): array
{
    app('auth')->forgetGuards();

    return ['Authorization' => 'Bearer '.$user->createToken('web', ['*'], now()->addDays(30))->plainTextToken];
}

/**
 * Headers for a request as this user, in this company (07-TESTING actingInCompany).
 *
 * @return array<string, string>
 */
function actingInCompany(User $user, Company|string $company): array
{
    return signedInHeaders($user) + ['X-Company' => $company instanceof Company ? $company->id : $company];
}

/** The token from the link in the last invitation email sent (Mail::fake()). */
function lastInvitationToken(): string
{
    $mail = Mail::sent(InvitationMail::class)->last();
    assert($mail instanceof InvitationMail);
    parse_str((string) parse_url($mail->url, PHP_URL_QUERY), $query);
    $token = $query['token'] ?? null;
    assert(is_string($token));

    return $token;
}

/* Reading a user's membership in a company (inside that company). */

function membershipOf(Company $company, User $user): Membership
{
    return inCompany($company, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
}

function roleOf(Company $company, User $user): string
{
    return membershipOf($company, $user)->role->value;
}

function statusOf(Company $company, User $user): string
{
    return membershipOf($company, $user)->status->value;
}

/* Files (P1-04). */

/** A generated fixture image (tests/Fixtures/images/generate.php). */
function fixtureImage(string $name): string
{
    $bytes = file_get_contents(__DIR__.'/Fixtures/images/'.$name);
    assert(is_string($bytes));

    return $bytes;
}

/**
 * Posts a signed upload form to storage as a browser does: the form fields first, the file last.
 *
 * @param  array<string, string>  $fields
 */
function postUploadForm(string $url, array $fields, string $bytes, string $type = 'application/octet-stream'): int
{
    $data = $fields;
    $data['file'] = new CURLStringFile($bytes, 'upload', $type);
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $data, CURLOPT_RETURNTRANSFER => true]);
    curl_exec($curl);

    return (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
}

/** Deletes every object under these prefixes in the test bucket. */
function clearStoragePrefixes(string ...$prefixes): void
{
    $store = app(ObjectStore::class);
    foreach ($prefixes as $prefix) {
        $listed = $store->client()->listObjectsV2(['Bucket' => $store->bucket(), 'Prefix' => $prefix]);
        $contents = $listed['Contents'] ?? [];
        foreach (is_array($contents) ? $contents : [] as $object) {
            if (is_array($object) && is_string($object['Key'] ?? null)) {
                $store->delete($object['Key']);
            }
        }
    }
}

/** @return array<string, string> path relative to api/ => source */
function appSources(): array
{
    $root = dirname(__DIR__);
    $sources = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $sources[str_replace($root.'/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
        }
    }
    ksort($sources);

    return $sources;
}

/**
 * Run as a member of a company, as SetCurrentCompany would for a request (P1-06: Sícala's tools
 * check the same policies as the routes, which read the member's role).
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function asMemberOf(Company $company, User $user, Closure $callback): mixed
{
    $membership = membershipOf($company, $user);
    $current = app(CurrentCompany::class);
    $current->enterAsMember($company->id, $membership->id, $membership->role->value);
    try {
        return $callback();
    } finally {
        $current->clear();
    }
}

/** A Sícala tool context for a person, in a company (with their role) or personal. */
function toolContext(User $user, ?Company $company = null): ToolContext
{
    $role = $company === null ? null : membershipOf($company, $user)->role->value;

    return new ToolContext($user, $user->id, $company?->id, $role);
}
