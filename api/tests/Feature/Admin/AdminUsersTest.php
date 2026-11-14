<?php

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountGuard\LastPlatformAdmin;
use App\Domain\Identity\Services\AdminUsers;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\PlatformActivity;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P1-07 D4, P10, TD-021: the console's accounts. Disabling signs out everywhere; it is refused for
| your own account, the last platform admin, and the last active owner of any company (the same rule
| for `user:disable`). A user's companies are listed owned-first.
*/

test('accounts are listed newest first with their number of companies, and searched by name or email', function () {
    [$admin] = enrolledAdmin(['name' => 'Ops Admin']);
    $company = makeCompany();
    memberOf($company, 'member', ['name' => 'Bruno Díaz', 'email' => 'bruno@example.test']);
    [$headers] = adminHeaders($admin);

    $list = getJson('/api/v1/admin/users', $headers)->assertOk();
    $bruno = collect((array) $list->json('data'))->firstWhere('email', 'bruno@example.test');
    expect(data_get($bruno, 'companies'))->toBe(1)->and(data_get($bruno, 'platformAdmin'))->toBeFalse()
        ->and(array_column((array) getJson('/api/v1/admin/users?query=BRUNO', $headers)->json('data'), 'name'))->toBe(['Bruno Díaz']);
});

test('a user\'s companies are listed with owned companies first', function () {
    [$admin] = enrolledAdmin();
    $user = User::factory()->create();
    addMember(makeCompany(['name' => 'A Member Co']), $user, 'member');
    addMember(makeCompany(['name' => 'Z Owned Co']), $user, 'owner');
    [$headers] = adminHeaders($admin);

    expect(array_column((array) getJson("/api/v1/admin/users/{$user->id}", $headers)->json('data.memberships'), 'name'))->toBe(['Z Owned Co', 'A Member Co']);
});

test('a user\'s companies say which ones block disabling the account: those where it is the last active owner (walk F4)', function () {
    [$admin] = enrolledAdmin();
    $user = User::factory()->create();
    addMember(makeCompany(['name' => 'Alone Co']), $user, 'owner');
    $shared = makeCompany(['name' => 'Shared Co']);
    addMember($shared, $user, 'owner');
    memberOf($shared, 'owner');
    $formerOwner = makeCompany(['name' => 'Other Owner Co']);
    memberOf($formerOwner, 'owner', [], 'disabled');
    addMember($formerOwner, $user, 'owner');
    addMember(makeCompany(['name' => 'Member Co']), $user, 'member');
    [$headers] = adminHeaders($admin);

    $memberships = collect((array) getJson("/api/v1/admin/users/{$user->id}", $headers)->assertOk()->json('data.memberships'));
    expect($memberships->pluck('lastOwner', 'name')->all())->toBe([
        'Alone Co' => true,
        'Other Owner Co' => true, // the other owner's membership is disabled
        'Shared Co' => false,
        'Member Co' => false,
    ]);
});

test('disabling signs the account out everywhere and is recorded on the account and the platform; enabling restores it', function () {
    [$admin] = enrolledAdmin();
    $company = makeCompany();
    $user = memberOf($company, 'member');
    $userHeaders = signedInHeaders($user);
    getJson('/api/v1/me', $userHeaders)->assertOk();
    [$headers] = adminHeaders($admin);

    postJson("/api/v1/admin/users/{$user->id}/disable", [], $headers)->assertOk()->assertJsonPath('data.status', 'disabled')
        // The memberships are kept as they were (the user page's note, walk F5).
        ->assertJsonPath('data.memberships.0.status', 'active');
    expect($user->tokens()->count())->toBe(0)
        ->and(statusOf($company, $user))->toBe('active')
        ->and(AccountActivity::query()->where('user_id', $user->id)->where('event', 'auth.disabled')->value('actor_id'))->toBe($admin->id)
        ->and(PlatformActivity::query()->where('event', 'auth.disabled')->where('subject_id', $user->id)->count())->toBe(1);
    app('auth')->forgetGuards();
    getJson('/api/v1/me', $userHeaders)->assertUnauthorized();

    app('auth')->forgetGuards();
    postJson("/api/v1/admin/users/{$user->id}/enable", [], $headers)->assertOk()->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.memberships.0.status', 'active');
    expect(PlatformActivity::query()->where('event', 'auth.enabled')->where('subject_id', $user->id)->count())->toBe(1);
});

test('disabling your own account is refused', function () {
    [$admin] = enrolledAdmin();
    [$headers] = adminHeaders($admin);
    postJson("/api/v1/admin/users/{$admin->id}/disable", [], $headers)->assertStatus(409)->assertJsonPath('error.code', 'cannot_disable_self');

});

test('the last active platform admin cannot be disabled (defence in depth: through the console the actor is always another active admin)', function () {
    $only = User::factory()->platformAdmin()->create(['status' => UserStatus::Active]);

    expect(fn () => app(AdminUsers::class)->disable($only->id, 'an-operator'))
        ->toThrow(LastPlatformAdmin::class);

    // A second active admin makes it allowed.
    [$second] = enrolledAdmin();
    [$headers] = adminHeaders($second);
    postJson("/api/v1/admin/users/{$only->id}/disable", [], $headers)->assertOk()->assertJsonPath('data.status', 'disabled');
});

test('the last active owner of a company cannot be disabled; the console and user:disable refuse alike (TD-021)', function () {
    [$admin] = enrolledAdmin();
    $company = makeCompany(['name' => 'Solo Films']);
    $owner = memberOf($company, 'owner');
    [$headers] = adminHeaders($admin);

    postJson("/api/v1/admin/users/{$owner->id}/disable", [], $headers)->assertStatus(409)->assertJsonPath('error.code', 'last_owner');
    expect(runArtisan('user:disable', ['--email' => $owner->email]))->toBe(1)
        ->and(Artisan::output())->toContain('Solo Films')
        ->and($owner->fresh()?->status)->not->toBe(UserStatus::Disabled);

    // With a second active owner, it is allowed.
    memberOf($company, 'owner');
    app('auth')->forgetGuards();
    postJson("/api/v1/admin/users/{$owner->id}/disable", [], $headers)->assertOk();
});
