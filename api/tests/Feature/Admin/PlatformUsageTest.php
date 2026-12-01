<?php

use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;
use function Pest\Laravel\travel;

/*
| P1-07 D4, TD-038 (tenancy.md X7d): Sícala usage across the platform, per company and model for a
| month. Never a person or a conversation.
*/

function usageRow(Company $company, string $model, int $cost, string $source = 'platform'): void
{
    inCompany($company, fn () => CompanyUsageEvent::query()->create([
        'user_id' => null, 'feature' => 'sicala', 'model' => $model, 'conversation_id' => '0192f0c8-0000-7000-8000-00000000c0de',
        'key_source' => $source, 'input_tokens' => 100, 'output_tokens' => 10, 'cache_read_tokens' => 5, 'cache_write_5m_tokens' => 2, 'cache_write_1h_tokens' => 1,
        'cost_micros' => $cost, 'currency' => 'USD',
    ]));
}

test('usage per company and model for a month matches the rows; own-key spend is told apart; no person or conversation', function () {
    [$admin] = enrolledAdmin();
    $acme = makeCompany(['name' => 'Acme']);
    $nj = makeCompany(['name' => 'Nightjar']);
    usageRow($acme, 'claude-sonnet-5-5', 3_000);
    usageRow($acme, 'claude-sonnet-5-5', 2_000, 'company');
    usageRow($acme, 'claude-haiku-5-5', 50);
    usageRow($nj, 'claude-opus-5-5', 9_000);
    // Last month, mid-month (not "40 days ago": from the 1st to the 9th that is two months back;
    // found failing on 2026-12-01, CH-010).
    $back = now()->diffInDays(now()->subMonthNoOverflow()->startOfMonth()->addDays(14));
    travel((int) $back)->days();
    usageRow($nj, 'claude-opus-5-5', 999_999);
    travel((int) -$back)->days();
    [$headers] = adminHeaders($admin);

    $usage = getJson('/api/v1/admin/usage', $headers)->assertOk();
    $rows = array_map(fn (mixed $r): array => [data_get($r, 'companyName'), data_get($r, 'model'), data_get($r, 'calls'), data_get($r, 'costMicros'), data_get($r, 'platformCostMicros')], (array) $usage->json('data.rows'));
    expect($rows)->toBe([
        ['Nightjar', 'claude-opus-5-5', 1, 9_000, 9_000],
        ['Acme', 'claude-sonnet-5-5', 2, 5_000, 3_000],
        ['Acme', 'claude-haiku-5-5', 1, 50, 50],
    ])
        ->and($usage->json('data.totals'))->toBe(['calls' => 4, 'inputTokens' => 400, 'outputTokens' => 40, 'cacheReadTokens' => 20, 'cacheWriteTokens' => 12, 'costMicros' => 14_050, 'platformCostMicros' => 12_050])
        ->and((string) $usage->getContent())->not->toContain('0192f0c8-0000-7000-8000-00000000c0de')
        ->and((string) $usage->getContent())->not->toContain('userId');

    expect(getJson('/api/v1/admin/usage?month='.now()->subMonth()->format('Y-m'), $headers)->json('data.totals.costMicros'))->toBe(999_999);
});
