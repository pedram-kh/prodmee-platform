<?php

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;
use App\Domain\Platform\Models\PlatformActivity;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P1-07 D3, D4, P9, P11: the console's companies. About a company (name, status, owners, member
| count, usage, flags), never into it. Suspension cuts its members off at their next request and
| tells its owners; reactivation gives access back.
*/

beforeEach(function () {
    Mail::fake();
});

test('companies are listed newest first with their active member count and owners, and searched by name or slug', function () {
    [$admin] = enrolledAdmin();
    $acme = makeCompany(['name' => 'Acme Films', 'slug' => 'acme-films']);
    $ana = memberOf($acme, 'owner', ['name' => 'Ana García', 'email' => 'ana@acme.test']);
    memberOf($acme, 'member');
    memberOf($acme, 'member', [], 'disabled');
    makeCompany(['name' => 'Nightjar Pictures', 'slug' => 'nightjar']);
    [$headers] = adminHeaders($admin);

    $list = getJson('/api/v1/admin/companies', $headers)->assertOk();
    expect(array_column((array) $list->json('data'), 'name'))->toBe(['Nightjar Pictures', 'Acme Films']);
    $row = collect((array) $list->json('data'))->firstWhere('name', 'Acme Films');
    expect($row)->toMatchArray(['slug' => 'acme-films', 'status' => 'active', 'members' => 2])
        ->and(data_get($row, 'owners'))->toBe([['id' => $ana->id, 'name' => 'Ana García', 'displayName' => 'Ana García', 'email' => 'ana@acme.test']]);

    expect(array_column((array) getJson('/api/v1/admin/companies?query=night', $headers)->json('data'), 'name'))->toBe(['Nightjar Pictures'])
        ->and(array_column((array) getJson('/api/v1/admin/companies?query=ACME-f', $headers)->json('data'), 'name'))->toBe(['Acme Films'])
        // A search is text, not a pattern.
        ->and(getJson('/api/v1/admin/companies?query=%25', $headers)->json('data'))->toBe([]);
});

test('a company is created with an existing owner, recorded on the platform and in the company, and the owner told', function () {
    [$admin] = enrolledAdmin();
    $owner = User::factory()->create(['email' => 'lucia@example.test']);
    [$headers] = adminHeaders($admin);

    $created = postJson('/api/v1/admin/companies', ['name' => 'Lucía Films', 'ownerEmail' => 'Lucia@Example.test'], $headers)->assertCreated();
    $id = jsonString($created, 'data.id');
    expect($created->json('data.owners.0.id'))->toBe($owner->id)
        ->and(PlatformActivity::query()->where('event', 'company.created')->where('subject_id', $id)->value('actor_id'))->toBe($admin->id)
        ->and(inCompany($id, fn () => CompanyActivity::query()->where('event', 'company.created')->value('actor_id')))->toBe($admin->id)
        ->and(Notification::query()->where('user_id', $owner->id)->where('type', 'added_to_company')->count())->toBe(1);
});

test('an owner with no account gets an invited account and can sign in by code (P11 = A)', function () {
    [$admin] = enrolledAdmin();
    [$headers] = adminHeaders($admin);

    postJson('/api/v1/admin/companies', ['name' => 'Nueva', 'ownerEmail' => 'new.owner@example.test', 'locale' => 'es'], $headers)->assertCreated();
    $owner = User::query()->where('email', 'new.owner@example.test')->firstOrFail();
    expect($owner->status)->toBe(UserStatus::Invited)
        ->and($owner->name)->toBe('new.owner')
        ->and($owner->locale->value)->toBe('es')
        ->and(Notification::query()->where('user_id', $owner->id)->where('type', 'added_to_company')->count())->toBe(1);
});

test('suspending cuts the members off at their next request, tells each owner, and is recorded; reactivating gives access back', function () {
    [$admin] = enrolledAdmin();
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner');
    $member = memberOf($company, 'member');
    $memberHeaders = actingInCompany($member, $company);
    getJson('/api/v1/company', $memberHeaders)->assertOk();
    [$headers] = adminHeaders($admin);

    postJson("/api/v1/admin/companies/{$company->id}/suspend", [], $headers)->assertOk()->assertJsonPath('data.status', 'suspended');
    app('auth')->forgetGuards();
    getJson('/api/v1/company', $memberHeaders)->assertStatus(403)->assertJsonPath('error.code', 'company_access_denied');
    expect(Company::query()->findOrFail($company->id)->status)->toBe(CompanyStatus::Suspended)
        ->and(Notification::query()->where('user_id', $owner->id)->where('type', 'company_suspended')->count())->toBe(1)
        ->and(Notification::query()->where('user_id', $member->id)->count())->toBe(0)
        ->and(PlatformActivity::query()->where('event', 'company.suspended')->where('subject_id', $company->id)->value('actor_id'))->toBe($admin->id)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'company.suspended')->count()))->toBe(1);

    // Suspending again changes nothing and records nothing.
    app('auth')->forgetGuards();
    postJson("/api/v1/admin/companies/{$company->id}/suspend", [], $headers)->assertOk();
    expect(PlatformActivity::query()->where('event', 'company.suspended')->count())->toBe(1);

    app('auth')->forgetGuards();
    postJson("/api/v1/admin/companies/{$company->id}/reactivate", [], $headers)->assertOk()->assertJsonPath('data.status', 'active');
    app('auth')->forgetGuards();
    getJson('/api/v1/company', $memberHeaders)->assertOk();
    expect(Notification::query()->where('user_id', $owner->id)->where('type', 'company_reactivated')->count())->toBe(1);
});

test('a company detail shows this month\'s usage by model and its flags, and nothing inside the company', function () {
    [$admin] = enrolledAdmin();
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner');
    inCompany($company, fn () => CompanyUsageEvent::query()->create([
        'user_id' => $owner->id, 'feature' => 'sicala', 'model' => 'claude-sonnet-5-5', 'conversation_id' => '0192f0c8-0000-7000-8000-00000000c0de', 'key_source' => 'platform',
        'input_tokens' => 100, 'output_tokens' => 10, 'cost_micros' => 2_500, 'currency' => 'USD',
    ]));
    [$headers] = adminHeaders($admin);

    $detail = getJson("/api/v1/admin/companies/{$company->id}", $headers)->assertOk();
    expect($detail->json('data.usage.byModel'))->toBe([['model' => 'claude-sonnet-5-5', 'calls' => 1, 'costMicros' => 2_500]])
        // CH-007 F7: the console lists the company's cost switch too, off by default. CH-012 (ruling H1):
        // each flag with its scope, and `content.enabled` with the company's own setting (true: it
        // follows the global value; the suites run with that value on).
        ->and($detail->json('data.flags'))->toBe([
            ['flag' => 'sicala.enabled', 'scope' => 'company', 'value' => true],
            ['flag' => 'sicala.show_costs', 'scope' => 'company', 'value' => false],
            ['flag' => 'content.enabled', 'scope' => 'global_company', 'value' => true],
        ])
        ->and((string) $detail->getContent())->not->toContain('0192f0c8-0000-7000-8000-00000000c0de')
        ->and((string) $detail->getContent())->not->toContain($owner->id.'","feature');

    getJson('/api/v1/admin/companies/0192f0c8-0000-7000-8000-0000000000ff', $headers)->assertNotFound();
});

test('a membership row of another status never counts as a member or an owner', function () {
    [$admin] = enrolledAdmin();
    $company = makeCompany();
    memberOf($company, 'owner', [], 'disabled');
    $active = memberOf($company, 'owner');
    [$headers] = adminHeaders($admin);

    $row = collect((array) getJson('/api/v1/admin/companies', $headers)->json('data'))->firstWhere('id', $company->id);
    expect(data_get($row, 'members'))->toBe(1)->and(data_get($row, 'owners.*.id'))->toBe([$active->id])
        ->and(inCompany($company, fn () => Membership::query()->count()))->toBe(2);
});
