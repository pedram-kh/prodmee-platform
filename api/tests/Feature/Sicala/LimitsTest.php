<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;
use App\Domain\Sicala\Models\CompanyApiKey;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| P1-06 S3 (D9, D11; P4, P6): the monthly cap, the 80% warning, the rate limit, the flag, and "not
| configured".
*/

beforeEach(fn () => Mail::fake());

function spend(Company $company, User $user, int $micros, string $source = 'platform'): void
{
    inCompany($company, fn () => CompanyUsageEvent::query()->create([
        'user_id' => $user->id, 'feature' => 'sicala', 'model' => 'claude-sonnet-5-5', 'key_source' => $source,
        'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => $micros, 'currency' => 'USD',
    ]));
}

test('at the monthly cap a send is refused with sicala_cap_reached; own-key usage does not count toward the platform cap', function () {
    sicalaReady()->queue(['blocks' => [['text' => 'Hi']]]);
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = sicalaConversation($headers, '/api/v1/company/sicala');

    // Own-key spend far over $50 does not count.
    spend($company, $owner, 80_000_000, 'company');
    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Hi'], $headers)->assertOk()->streamedContent();

    // Platform spend of exactly $50: refused before any stream starts.
    spend($company, $owner, 50_000_000);
    // CH-007 F7: by default the company sees no amount, the percent only; then a platform admin shows them.
    expect(getJson('/api/v1/company/sicala', $headers)->assertOk()->json('data'))->not->toHaveKey('capMicros');
    showSicalaCosts($company);
    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Hi again'], $headers)
        ->assertStatus(422)->assertJsonPath('error.code', 'sicala_cap_reached');
    getJson('/api/v1/company/sicala', $headers)->assertOk()
        ->assertJsonPath('data.reached', true)->assertJsonPath('data.percent', 100)->assertJsonPath('data.capMicros', 50_000_000);

    // With the company's own key the platform cap does not apply.
    inCompany($company, fn () => CompanyApiKey::query()->create(['provider' => 'anthropic', 'key_encrypted' => 'sk-ant-own-key-12345678', 'last4' => '5678', 'created_by' => $owner->id]));
    sicalaReady()->queue(['blocks' => [['text' => 'On your own key.']]]);
    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Hi'], $headers)->assertOk();
});

test('a company\'s own cap from settings applies; owners and admins change it and the model', function () {
    sicalaReady();
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $member = memberOf($company, 'member');
    // CH-007 F7: the budget is set only while the company sees Sícala's costs.
    showSicalaCosts($company);

    patchJson('/api/v1/company', ['aiMonthlyCapUsd' => 10, 'aiModel' => 'claude-opus-5-5'], actingInCompany($admin, $company))->assertOk()
        ->assertJsonPath('data.aiMonthlyCapUsd', 10)->assertJsonPath('data.aiModel', 'claude-opus-5-5');
    expect(inCompany($company, fn () => CompanyActivity::query()->where('event', 'company.settings_changed')->latest('created_at')->first()?->properties))
        ->toEqual(['fields' => ['ai_model', 'ai_monthly_cap']]);
    app('auth')->forgetGuards();
    getJson('/api/v1/company/sicala', actingInCompany($member, $company))->assertJsonPath('data.capMicros', 10_000_000)->assertJsonPath('data.model', 'claude-opus-5-5');

    // Members may not change them; an unknown model is refused.
    app('auth')->forgetGuards();
    patchJson('/api/v1/company', ['aiModel' => 'claude-haiku-5-5'], actingInCompany($member, $company))->assertForbidden();
    app('auth')->forgetGuards();
    patchJson('/api/v1/company', ['aiModel' => 'gpt-5'], actingInCompany($admin, $company))->assertUnprocessable();
});

test('at 80% owners and admins get one usage warning per month', function () {
    sicalaReady()->queue(['blocks' => [['text' => 'One']]], ['blocks' => [['text' => 'Two']]]);
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $member = memberOf($company, 'member');
    $headers = actingInCompany($owner, $company);
    $id = sicalaConversation($headers, '/api/v1/company/sicala');

    spend($company, $owner, 40_000_000); // exactly 80% of $50
    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'One'], $headers)->assertOk()->streamedContent();
    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Two'], $headers)->assertOk()->streamedContent();

    $warned = Notification::query()->where('type', 'sicala_usage_warning')->pluck('user_id')->all();
    // Once each, to owners and admins; never to members. (The owner acted, but the warning has no actor.)
    expect($warned)->toEqualCanonicalizing([$owner->id, $admin->id])
        ->and($warned)->not->toContain($member->id);
    getJson('/api/v1/company/sicala', $headers)->assertJsonPath('data.warning', true);
});

test('the rate limit refuses the message after the per-minute limit', function () {
    config(['prodmee.sicala.rate.per_minute' => 3]);
    $fake = sicalaReady();
    foreach (range(1, 4) as $i) {
        $fake->queue(['blocks' => [['text' => "Reply {$i}"]]]);
    }
    $user = User::factory()->create();
    $headers = signedInHeaders($user);
    $id = sicalaConversation($headers);

    foreach (range(1, 3) as $i) {
        postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => "Message {$i}"], $headers)->assertOk()->streamedContent();
    }
    postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => 'Message 4'], $headers)->assertStatus(429);
});

test('with sicala.enabled off the company routes answer sicala_disabled; the switch is recorded', function () {
    sicalaReady();
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = sicalaConversation($headers, '/api/v1/company/sicala');

    patchJson('/api/v1/company', ['sicalaEnabled' => false], $headers)->assertOk()->assertJsonPath('data.sicalaEnabled', false);
    expect(inCompany($company, fn () => CompanyActivity::query()->where('event', 'flag.changed')->first()?->properties))
        ->toEqual(['flag' => 'sicala.enabled', 'from' => true, 'to' => false]);

    getJson('/api/v1/company/sicala/conversations', $headers)->assertForbidden()->assertJsonPath('error.code', 'sicala_disabled');
    postJson('/api/v1/company/sicala/conversations', [], $headers)->assertForbidden();
    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Hi'], $headers)->assertForbidden()->assertJsonPath('error.code', 'sicala_disabled');
    getJson('/api/v1/company/sicala', $headers)->assertOk()->assertJsonPath('data.enabled', false);
    // Personal conversations are not gated by a company's switch.
    postJson('/api/v1/me/sicala/conversations', [], signedInHeaders($owner))->assertCreated();
});

test('with no key for the platform or the company, Sícala answers sicala_not_configured', function () {
    sicalaReady();
    config(['services.anthropic.key' => '']);
    $user = User::factory()->create();
    $headers = signedInHeaders($user);
    $id = sicalaConversation($headers);

    postJson("/api/v1/me/sicala/conversations/{$id}/messages", ['text' => 'Hi'], $headers)->assertStatus(503)->assertJsonPath('error.code', 'sicala_not_configured');
    getJson('/api/v1/me/sicala', $headers)->assertJsonPath('data.configured', false);
});
