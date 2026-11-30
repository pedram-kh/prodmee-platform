<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

/*
| CH-007 F7 (Pedram 2026-11-30): Sícala's costs are hidden from companies. The company flag
| sicala.show_costs is off by default and set only by a platform admin. While it is off the API
| returns no money amount to the company's people: omitted on the server (CostDisplay), not hidden
| in the page. Counts and percentages stay. The platform admin console keeps every real cost.
*/

/**
 * Every key anywhere in a JSON payload.
 *
 * @return list<string>
 */
function payloadKeys(mixed $data): array
{
    if (! is_array($data)) {
        return [];
    }
    $keys = [];
    foreach ($data as $key => $value) {
        if (is_string($key)) {
            $keys[] = $key;
        }
        array_push($keys, ...payloadKeys($value));
    }

    return array_values(array_unique($keys));
}

const MONEY_KEYS = ['capMicros', 'spentMicros', 'costMicros', 'firstMicros', 'cachedMicros', 'micros', 'remainingMicros', 'currency', 'aiMonthlyCapUsd', 'platformCostMicros'];

/** @return array{0: Company, 1: User, 2: User} */
function costsCompany(): array
{
    sicalaReady();
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olga']);
    $member = memberOf($company, 'member', ['name' => 'Mario']);
    $row = fn (User $u, int $cost) => inCompany($company, fn () => CompanyUsageEvent::query()->create([
        'user_id' => $u->id, 'feature' => 'sicala', 'model' => 'claude-sonnet-5-5', 'key_source' => 'platform',
        'input_tokens' => 100, 'output_tokens' => 10, 'cache_read_tokens' => 0, 'cache_write_5m_tokens' => 0, 'cost_micros' => $cost, 'currency' => 'USD',
    ]));
    $row($owner, 30_000_000);
    $row($member, 10_000_000);

    return [$company, $owner, $member];
}

test('while the flag is off (the default), no money amount reaches an owner or a member; counts and percentages do', function () {
    [$company, $owner, $member] = costsCompany();

    foreach ([$owner, $member] as $who) {
        $status = getJson('/api/v1/company/sicala', actingInCompany($who, $company))->assertOk();
        expect(array_intersect(payloadKeys($status->json()), MONEY_KEYS))->toBe([])
            ->and($status->json('data.percent'))->toBe(80)
            ->and($status->json('data.warning'))->toBeTrue();
        $companyRead = getJson('/api/v1/company', actingInCompany($who, $company))->assertOk();
        expect(array_intersect(payloadKeys($companyRead->json()), MONEY_KEYS))->toBe([]);
    }

    $usage = getJson('/api/v1/company/sicala/usage', actingInCompany($owner, $company))->assertOk();
    expect(array_intersect(payloadKeys($usage->json()), MONEY_KEYS))->toBe([])
        ->and($usage->json('data.percent'))->toBe(80)
        ->and($usage->json('data.totals.calls'))->toBe(2)
        ->and(array_map(fn (mixed $p): array => [data_get($p, 'name'), data_get($p, 'calls'), data_get($p, 'sharePercent')], (array) $usage->json('data.byPerson')))
        ->toBe([['Olga', 1, 75], ['Mario', 1, 25]]);
    $calls = getJson('/api/v1/company/sicala/usage/calls', actingInCompany($owner, $company))->assertOk();
    expect(array_intersect(payloadKeys($calls->json()), MONEY_KEYS))->toBe([])
        ->and(count((array) $calls->json('data')))->toBe(2);

    // The budget setting: not shown, and an owner cannot set it.
    patchJson('/api/v1/company', ['aiMonthlyCapUsd' => 500], actingInCompany($owner, $company))->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['aiMonthlyCapUsd']]]);
    patchJson('/api/v1/company', ['name' => 'Acme Renamed'], actingInCompany($owner, $company))->assertOk();
});

test('with the flag on (a platform admin set it), the amounts are back as before', function () {
    [$company, $owner] = costsCompany();
    showSicalaCosts($company);

    expect(getJson('/api/v1/company/sicala', actingInCompany($owner, $company))->json('data.capMicros'))->toBe(50_000_000)
        ->and(getJson('/api/v1/company/sicala/usage', actingInCompany($owner, $company))->json('data.totals.costMicros'))->toBe(40_000_000)
        ->and(getJson('/api/v1/company/sicala/usage/calls', actingInCompany($owner, $company))->json('data.0.costMicros'))->toBe(10_000_000)
        ->and(array_key_exists('aiMonthlyCapUsd', (array) getJson('/api/v1/company', actingInCompany($owner, $company))->json('data')))->toBeTrue();
    patchJson('/api/v1/company', ['aiMonthlyCapUsd' => 500], actingInCompany($owner, $company))->assertOk()->assertJsonPath('data.aiMonthlyCapUsd', 500);
});

test('the flag is per company: another company\'s switch changes nothing here', function () {
    [$company, $owner] = costsCompany();
    showSicalaCosts(makeCompany());

    expect(array_intersect(payloadKeys(getJson('/api/v1/company/sicala', actingInCompany($owner, $company))->json()), MONEY_KEYS))->toBe([]);
});

test('owners cannot switch the flag; the platform admin console keeps every real cost', function () {
    [$company, $owner] = costsCompany();
    patchJson('/api/v1/company', ['sicalaShowCosts' => true], actingInCompany($owner, $company))->assertOk();
    expect(array_intersect(payloadKeys(getJson('/api/v1/company/sicala', actingInCompany($owner, $company))->json()), MONEY_KEYS))->toBe([]);

    [$admin] = enrolledAdmin();
    [$headers] = adminHeaders($admin);
    $usage = getJson('/api/v1/admin/usage', $headers)->assertOk();
    expect(json_encode($usage->json()))->toContain('costMicros')
        ->and(json_encode(getJson("/api/v1/admin/companies/{$company->id}", $headers)->assertOk()->json()))->toContain('costMicros');
});

test('personal Sícala keeps its own amounts (plan P1 = A)', function () {
    sicalaReady();
    $user = memberOf(makeCompany());

    expect(getJson('/api/v1/me/sicala', signedInHeaders($user))->assertOk()->json('data.capMicros'))->toBe(5_000_000);
});
