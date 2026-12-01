<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Sicala\Models\CompanyApiKey;
use App\Domain\Sicala\Models\CompanyConversation;
use App\Domain\Sicala\Models\CompanyMessage;
use App\Domain\Sicala\Models\CompanyToolRun;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Sicala\Models\UserConversation;
use App\Domain\Tenancy\Models\Company;
use App\Support\Tenancy\NoCurrentCompany;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\travel;

/*
| P1-06 S4 (D10, D12; P9, P11): the company key (owners only, write-only, last four), the usage
| screen's data, and sicala:prune.
*/

test('the company key: owners only, write-only, last four shown, recorded without key material', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $key = 'sk-ant-api03-SECRETKEYMATERIAL-abcd';

    // An admin may see whether a key is set, but not set one.
    putJson('/api/v1/company/sicala/key', ['key' => $key], actingInCompany($admin, $company))->assertForbidden();
    app('auth')->forgetGuards();
    $set = putJson('/api/v1/company/sicala/key', ['key' => $key], actingInCompany($owner, $company))->assertOk();
    expect($set->json('data.last4'))->toBe('abcd')
        ->and((string) $set->getContent())->not->toContain('SECRETKEYMATERIAL');

    app('auth')->forgetGuards();
    $shown = getJson('/api/v1/company/sicala/key', actingInCompany($admin, $company))->assertOk();
    expect($shown->json('data'))->toMatchArray(['set' => true, 'last4' => 'abcd'])
        ->and((string) $shown->getContent())->not->toContain('SECRETKEYMATERIAL');
    // Stored encrypted; the activity row and the company resource hold no key material.
    expect(textOf(DB::table('company_api_keys')->value('key_encrypted')))->not->toContain('SECRETKEYMATERIAL')
        ->and((string) json_encode(DB::table('company_activity')->get()->all()))->not->toContain('SECRETKEYMATERIAL')
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'company.ai_key_set')->count()))->toBe(1);
    app('auth')->forgetGuards();
    getJson('/api/v1/company/sicala', actingInCompany($admin, $company))->assertJsonPath('data.keySource', 'company');

    // A key that is not an Anthropic key is refused.
    app('auth')->forgetGuards();
    putJson('/api/v1/company/sicala/key', ['key' => 'not-a-key-at-all-1234567'], actingInCompany($owner, $company))->assertUnprocessable();

    app('auth')->forgetGuards();
    deleteJson('/api/v1/company/sicala/key', [], actingInCompany($admin, $company))->assertForbidden();
    app('auth')->forgetGuards();
    deleteJson('/api/v1/company/sicala/key', [], actingInCompany($owner, $company))->assertNoContent();
    expect(inCompany($company, fn () => CompanyApiKey::query()->count()))->toBe(0)
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'company.ai_key_removed')->count()))->toBe(1);
});

test('the usage summary by month, person, feature and model matches the usage rows; members cannot see it', function () {
    artisan('sicala:prices');
    $company = makeCompany();
    // CH-007 F7: the amounts, for a company a platform admin shows them to (SicalaCostsHiddenTest: the default).
    showSicalaCosts($company);
    $owner = memberOf($company, 'owner', ['name' => 'Olga Owner']);
    $member = memberOf($company, 'member', ['name' => 'Mario Member']);
    $row = fn (User $u, string $feature, int $cost, string $source = 'platform', string $model = 'claude-sonnet-5-5') => inCompany($company, fn () => CompanyUsageEvent::query()->create([
        'user_id' => $u->id, 'feature' => $feature, 'model' => $model, 'key_source' => $source,
        'input_tokens' => 100, 'output_tokens' => 10, 'cache_read_tokens' => 1000, 'cache_write_5m_tokens' => 50, 'cost_micros' => $cost, 'currency' => 'USD',
    ]));
    $row($owner, 'sicala', 3_000);
    $row($owner, 'sicala_title', 20, 'platform', 'claude-haiku-5-5');
    $row($member, 'sicala', 5_000);
    $row($member, 'sicala', 7_000, 'company');
    // Last month, mid-month: not in this month's report (not "35 days ago": from the 1st to the 4th
    // that is two months back; found failing on 2026-12-01, CH-010).
    $back = now()->diffInDays(now()->subMonthNoOverflow()->startOfMonth()->addDays(14));
    travel((int) $back)->days();
    $row($member, 'sicala', 999_999);
    travel((int) -$back)->days();

    $report = getJson('/api/v1/company/sicala/usage', actingInCompany($owner, $company))->assertOk();
    expect($report->json('data.totals'))->toBe(['calls' => 4, 'inputTokens' => 400, 'outputTokens' => 40, 'cacheReadTokens' => 4000, 'cacheWriteTokens' => 200, 'costMicros' => 15_020])
        // The cap counts platform-key spend only.
        ->and($report->json('data.spentMicros'))->toBe(8_020)
        ->and(array_map(fn (mixed $p): array => [data_get($p, 'name'), data_get($p, 'calls'), data_get($p, 'costMicros')], (array) $report->json('data.byPerson')))
        ->toBe([['Mario Member', 2, 12_000], ['Olga Owner', 2, 3_020]])
        ->and(array_map(fn (mixed $f): array => [data_get($f, 'feature'), data_get($f, 'calls')], (array) $report->json('data.byFeature')))
        ->toBe([['sicala', 3], ['sicala_title', 1]])
        // By model (Pedram's walk, W9): calls, tokens and cost per model, most expensive first.
        ->and($report->json('data.byModel'))->toBe([
            ['model' => 'claude-sonnet-5-5', 'calls' => 3, 'inputTokens' => 300, 'outputTokens' => 30, 'cacheReadTokens' => 3000, 'cacheWriteTokens' => 150, 'costMicros' => 15_000, 'sharePercent' => 100],
            ['model' => 'claude-haiku-5-5', 'calls' => 1, 'inputTokens' => 100, 'outputTokens' => 10, 'cacheReadTokens' => 1000, 'cacheWriteTokens' => 50, 'costMicros' => 20, 'sharePercent' => 0],
        ])
        ->and($report->json('data'))->not->toHaveKey('recent');

    // The calls, paged newest first (Pedram's walk: Recent activity is paged).
    $owners = actingInCompany($owner, $company);
    $first = getJson('/api/v1/company/sicala/usage/calls?limit=3', $owners)->assertOk();
    $cursor = $first->json('meta.nextCursor');
    expect(array_map(fn (mixed $c): array => [data_get($c, 'name'), data_get($c, 'costMicros')], (array) $first->json('data')))
        ->toBe([['Mario Member', 7_000], ['Mario Member', 5_000], ['Olga Owner', 20]])
        ->and($cursor)->toBeString();
    $second = getJson('/api/v1/company/sicala/usage/calls?limit=3&cursor='.(is_string($cursor) ? $cursor : ''), $owners)->assertOk();
    expect(array_map(fn (mixed $c): mixed => data_get($c, 'costMicros'), (array) $second->json('data')))->toBe([3_000])
        ->and($second->json('meta.nextCursor'))->toBeNull()
        ->and(getJson('/api/v1/company/sicala/usage/calls?month='.now()->subMonth()->format('Y-m'), $owners)->json('data.0.costMicros'))->toBe(999_999);

    $last = now()->subMonth()->format('Y-m');
    expect(getJson('/api/v1/company/sicala/usage?month='.$last, actingInCompany($owner, $company))->json('data.totals.costMicros'))->toBe(999_999);

    app('auth')->forgetGuards();
    getJson('/api/v1/company/sicala/usage', actingInCompany($member, $company))->assertForbidden();
    getJson('/api/v1/company/sicala/usage/calls', actingInCompany($member, $company))->assertForbidden();
});

test('sicala:prune removes conversations deleted over 30 days ago with their messages; --dry-run changes nothing', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $old = inCompany($company, function () use ($owner): CompanyConversation {
        $c = new CompanyConversation(['user_id' => $owner->id, 'door' => 'slate']);
        $c->save();
        CompanyMessage::query()->create(['conversation_id' => $c->id, 'role' => 'user', 'content' => [['type' => 'text', 'text' => 'hi']]]);
        $c->delete();

        return $c;
    });
    $recent = new UserConversation(['user_id' => $owner->id, 'door' => 'slate']);
    $recent->save();
    $recent->delete();
    $kept = inCompany($company, function () use ($owner): CompanyConversation {
        $c = new CompanyConversation(['user_id' => $owner->id, 'door' => 'slate']);
        $c->save();

        return $c;
    });
    travel(31)->days();
    $recentAgain = new UserConversation(['user_id' => $owner->id, 'door' => 'slate']);
    $recentAgain->save();
    $recentAgain->delete();

    // Artisan::call runs at once (a PendingCommand would only run when destroyed, after the next one).
    expect(Artisan::call('sicala:prune', ['--dry-run' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('[dry-run] would remove 2 conversation(s) and 0 chat file(s).');
    expect(inCompany($company, fn () => CompanyConversation::withTrashed()->count()))->toBe(2);

    expect(Artisan::call('sicala:prune'))->toBe(0)
        ->and(Artisan::output())->toContain('removed 2 conversation(s) and 0 chat file(s).');
    expect(inCompany($company, fn () => CompanyConversation::withTrashed()->pluck('id')->all()))->toBe([$kept->id])
        ->and(inCompany($company, fn () => CompanyMessage::query()->where('conversation_id', $old->id)->count()))->toBe(0)
        ->and(UserConversation::withTrashed()->pluck('id')->all())->toBe([$recentAgain->id]);
});

test('company Sícala tables are invisible across companies, through the API and the models', function () {
    sicalaReady()->queue(['blocks' => [['text' => 'Hello']]]);
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $beta = makeCompany();
    addMember($beta, $owner, 'owner');
    $id = sicalaConversation(actingInCompany($owner, $acme), '/api/v1/company/sicala');
    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Hi'], actingInCompany($owner, $acme))->assertOk()->streamedContent();

    app('auth')->forgetGuards();
    expect(getJson('/api/v1/company/sicala/conversations', actingInCompany($owner, $beta))->json('data'))->toBe([]);
    $models = [CompanyConversation::class, CompanyMessage::class, CompanyUsageEvent::class, CompanyToolRun::class, CompanyApiKey::class];
    foreach ($models as $model) {
        expect(inCompany($beta, fn () => $model::query()->count()))->toBe(0);
    }
    expect(inCompany($acme, fn () => CompanyMessage::query()->count()))->toBeGreaterThan(0);
    // No company: fails closed.
    expect(fn () => CompanyConversation::query()->count())->toThrow(NoCurrentCompany::class);
});
