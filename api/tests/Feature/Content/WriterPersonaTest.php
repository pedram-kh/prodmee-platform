<?php

use App\Domain\Content\Models\WriterProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\AccountActivity;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| P4 run 1 (P2 = A): the writer persona. Any account may become a writer ("Become a writer"); it
| creates nothing in any company; `me.writer` opens the Content door; the writer's routes need it.
*/

test('an account without a persona gets 403 not_a_writer on the writer routes, and me.writer is null', function () {
    $user = User::factory()->create();
    $h = signedInHeaders($user);

    expect(getJson('/api/v1/me', $h)->assertOk()->json('data.writer'))->toBeNull();
    app('auth')->forgetGuards();
    getJson('/api/v1/me/stories', $h)->assertForbidden()->assertJsonPath('error.code', 'not_a_writer');
    app('auth')->forgetGuards();
    getJson('/api/v1/me/writer', $h)->assertForbidden();
});

test('Become a writer: a persona once, logged, me.writer set; a second time 409', function () {
    $acme = makeCompany(['name' => 'Acme']);
    $member = memberOf($acme, 'member');
    $h = actingInCompany($member, $acme);

    postJson('/api/v1/me/writer', ['penName' => '  M. Pen  ', 'representation' => 'Agency X'], $h)->assertCreated()
        ->assertJsonPath('data.penName', 'M. Pen')->assertJsonPath('data.status', 'active');
    app('auth')->forgetGuards();
    expect(getJson('/api/v1/me', $h)->json('data.writer'))->toMatchArray(['penName' => 'M. Pen', 'status' => 'active'])
        ->and(AccountActivity::query()->where('user_id', $member->id)->where('event', 'writer.created')->value('properties'))->toMatchArray(['via' => 'profile']);

    app('auth')->forgetGuards();
    postJson('/api/v1/me/writer', ['penName' => 'Again'], $h)->assertStatus(409);
    expect(WriterProfile::query()->count())->toBe(1);
});

test('the persona takes no status at creation; a writer pauses and resumes; changes are logged by field', function () {
    $user = User::factory()->create();
    $h = signedInHeaders($user);
    postJson('/api/v1/me/writer', ['penName' => 'P', 'status' => 'paused'], $h)->assertStatus(422);

    app('auth')->forgetGuards();
    postJson('/api/v1/me/writer', ['penName' => 'P'], $h)->assertCreated();
    app('auth')->forgetGuards();
    patchJson('/api/v1/me/writer', ['status' => 'paused', 'penName' => 'Q'], $h)->assertOk()->assertJsonPath('data.status', 'paused');

    $props = AccountActivity::query()->where('user_id', $user->id)->where('event', 'writer.updated')->value('properties');
    expect($props)->toBeArray();
    assert(is_array($props));
    expect($props['fields'])->toEqualCanonicalizing(['pen_name', 'status']);
});

test('the writer:create command: dry run writes nothing; an account must exist; a second persona refused', function () {
    $user = User::factory()->create(['email' => 'w@example.com']);

    expect(runArtisan('writer:create', ['--email' => 'w@example.com', '--pen-name' => 'W', '--dry-run' => true]))->toBe(0)
        ->and(WriterProfile::query()->count())->toBe(0);
    expect(runArtisan('writer:create', ['--email' => 'none@example.com', '--pen-name' => 'W']))->not->toBe(0);
    expect(runArtisan('writer:create', ['--email' => 'w@example.com', '--pen-name' => 'W']))->toBe(0)
        ->and(WriterProfile::query()->where('user_id', $user->id)->value('pen_name'))->toBe('W')
        ->and(AccountActivity::query()->where('user_id', $user->id)->where('event', 'writer.created')->value('properties'))->toMatchArray(['via' => 'command']);
    expect(runArtisan('writer:create', ['--email' => 'w@example.com', '--pen-name' => 'W2']))->not->toBe(0);
});
