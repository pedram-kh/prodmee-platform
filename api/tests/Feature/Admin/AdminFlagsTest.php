<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\PlatformActivity;
use App\Domain\Platform\Services\Flags;

use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

/*
| P1-07 D4: feature flags from the console, globally or per company, read back after each change
| and recorded (the same action as `feature:set`).
*/

test('every registered flag is listed with its global value or its companies\' own values', function () {
    [$admin] = enrolledAdmin();
    $acme = makeCompany(['name' => 'Acme']);
    app(Flags::class)->set('sicala.enabled', false, $acme->id);
    [$headers] = adminHeaders($admin);

    $flags = collect((array) getJson('/api/v1/admin/flags', $headers)->assertOk()->json('data'))->keyBy('flag');
    expect(data_get($flags['mail.outbound'], 'scope'))->toBe('global')
        ->and(data_get($flags['mail.outbound'], 'globalValue'))->toBeBool()
        ->and(data_get($flags['sicala.enabled'], 'overrides'))->toBe([['companyId' => $acme->id, 'value' => false, 'companyName' => 'Acme']]);
});

test('a global flag switch reads back and is recorded on the platform', function () {
    [$admin] = enrolledAdmin();
    [$headers] = adminHeaders($admin);

    putJson('/api/v1/admin/flags/mail.outbound', ['value' => false], $headers)->assertOk()->assertJsonPath('data.to', false);
    app('auth')->forgetGuards();
    putJson('/api/v1/admin/flags/mail.outbound', ['value' => true], $headers)->assertOk()->assertJsonPath('data.from', false)->assertJsonPath('data.to', true);
    expect(PlatformActivity::query()->where('event', 'flag.changed')->where('actor_id', $admin->id)->count())->toBe(2);
});

test('a company flag switch needs the company, reads back, and is recorded in the company and on the platform', function () {
    [$admin] = enrolledAdmin();
    $acme = makeCompany();
    [$headers] = adminHeaders($admin);

    putJson('/api/v1/admin/flags/sicala.enabled', ['value' => false], $headers)->assertUnprocessable();
    app('auth')->forgetGuards();
    putJson('/api/v1/admin/flags/mail.outbound', ['value' => false, 'companyId' => $acme->id], $headers)->assertUnprocessable();
    app('auth')->forgetGuards();
    putJson('/api/v1/admin/flags/sicala.enabled', ['value' => false, 'companyId' => '0192f0c8-0000-7000-8000-0000000000ff'], $headers)->assertNotFound();
    app('auth')->forgetGuards();
    putJson('/api/v1/admin/flags/nope.flag', ['value' => true], $headers)->assertNotFound();

    app('auth')->forgetGuards();
    putJson('/api/v1/admin/flags/sicala.enabled', ['value' => false, 'companyId' => $acme->id], $headers)->assertOk()->assertJsonPath('data.to', false);
    expect(app(Flags::class)->active('sicala.enabled', $acme->id))->toBeFalse()
        ->and(inCompany($acme, fn () => CompanyActivity::query()->where('event', 'flag.changed')->value('actor_id')))->toBe($admin->id)
        ->and(PlatformActivity::query()->where('event', 'flag.changed')->where('subject_id', $acme->id)->count())->toBe(1);
});

test('a console switch of a company\'s Sícala shows in that company\'s status at once (P1-07 walk F2)', function () {
    [$admin] = enrolledAdmin();
    $acme = makeCompany();
    $member = memberOf($acme);
    sicalaReady();
    getJson('/api/v1/company/sicala', actingInCompany($member, $acme))->assertOk()->assertJsonPath('data.enabled', true);
    app('auth')->forgetGuards();
    [$headers] = adminHeaders($admin);
    putJson('/api/v1/admin/flags/sicala.enabled', ['value' => false, 'companyId' => $acme->id], $headers)->assertOk();
    app('auth')->forgetGuards();
    getJson('/api/v1/company/sicala', actingInCompany($member, $acme))->assertOk()->assertJsonPath('data.enabled', false);
});

test('a company flag lists every company with its value, the same value its company page shows (walk F7)', function () {
    [$admin] = enrolledAdmin();
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany(['name' => 'Beta']);
    app(Flags::class)->set('sicala.enabled', false, $acme->id);
    [$headers] = adminHeaders($admin);

    $flags = collect((array) getJson('/api/v1/admin/flags', $headers)->assertOk()->json('data'))->keyBy('flag');
    $listed = collect((array) data_get($flags['sicala.enabled'], 'companies'))->keyBy('companyName');
    expect($listed->keys()->sort()->values()->all())->toBe(['Acme', 'Beta'])
        ->and(data_get($listed['Acme'], 'value'))->toBeFalse()
        ->and(data_get($listed['Beta'], 'value'))->toBeTrue()
        ->and(data_get($flags['mail.outbound'], 'companies'))->toBe([]);

    foreach ([$acme, $beta] as $company) {
        app('auth')->forgetGuards();
        $page = collect((array) getJson("/api/v1/admin/companies/{$company->id}", $headers)->assertOk()->json('data.flags'))->keyBy('flag');
        expect(data_get($page['sicala.enabled'], 'value'))->toBe(data_get($listed[$company->name], 'value'));
    }
});
