<?php

use App\Domain\Identity\Models\User;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/* P1-07 D4: the platform's activity log, newest first, with people and companies named at read time. */

test('platform activity lists admin actions newest first, naming the actor and the company or user', function () {
    [$admin] = enrolledAdmin(['name' => 'Ops Admin']);
    $company = makeCompany(['name' => 'Acme']);
    memberOf($company, 'owner');
    memberOf($company, 'owner');
    $user = memberOf($company, 'member', ['name' => 'Bruno']);
    [$headers] = adminHeaders($admin);
    postJson("/api/v1/admin/companies/{$company->id}/suspend", [], $headers)->assertOk();
    app('auth')->forgetGuards();
    postJson("/api/v1/admin/users/{$user->id}/disable", [], $headers)->assertOk();

    app('auth')->forgetGuards();
    $log = getJson('/api/v1/admin/activity', $headers)->assertOk();
    expect(array_map(fn (mixed $e): array => [data_get($e, 'event'), data_get($e, 'actorName'), data_get($e, 'subjectLabel')], (array) $log->json('data')))
        ->toBe([['auth.disabled', 'Ops Admin', 'Bruno'], ['company.suspended', 'Ops Admin', 'Acme']])
        ->and(getJson('/api/v1/admin/activity?event=company.suspended', $headers)->json('data.0.event'))->toBe('company.suspended');
    expect(User::query()->count())->toBeGreaterThan(1);
});
