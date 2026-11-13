<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Jobs\SendNotificationMail;
use App\Domain\Platform\Mail\NotificationMail;
use App\Domain\Platform\Models\Notification;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use Laravel\Pennant\Feature;

use function Pest\Laravel\artisan;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\travel;

/*
| Notifications (P1-05 S4, D5, D6): after commit, never to the actor, filtered by preferences;
| mail in the recipient's language on the default queue; only your own.
*/

/** @return list<string> notification types of a user, oldest first */
function typesOf(User $user): array
{
    /** @var list<string> */
    return Notification::query()->where('user_id', $user->id)->orderBy('created_at')->orderBy('id')->pluck('type')->all();
}

/** @param  array<string, mixed>  $options */
function notificationsArtisan(string $command, array $options = []): PendingCommand
{
    $pending = artisan($command, $options);
    assert($pending instanceof PendingCommand);

    return $pending;
}

test('accepting an invitation notifies the inviter, not the invitee', function () {
    Mail::fake();
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner');
    postJson('/api/v1/company/invitations', ['email' => 'lucia@example.test', 'name' => 'Lucía', 'role' => 'member'], actingInCompany($owner, $company))->assertCreated();
    $lucia = User::query()->where('email', 'lucia@example.test')->firstOrFail();

    postJson('/api/v1/invitations/accept', ['token' => lastInvitationToken()], signedInHeaders($lucia))->assertOk();

    expect(typesOf($owner))->toBe(['invitation_accepted'])
        ->and(typesOf($lucia))->toBe([]);
    $n = Notification::query()->where('user_id', $owner->id)->sole();
    expect($n->actor_id)->toBe($lucia->id)->and($n->about_company_id)->toBe($company->id)->and($n->data)->toBe(['role' => 'member']);
});

test('a role change, disable and enable notify the member, never the actor', function () {
    Mail::fake();
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $member = memberOf($company, 'member');
    $id = membershipOf($company, $member)->id;

    patchJson("/api/v1/company/members/{$id}", ['role' => 'admin'], actingInCompany($owner, $company))->assertOk();
    postJson("/api/v1/company/members/{$id}/disable", [], actingInCompany($admin, $company))->assertOk();
    postJson("/api/v1/company/members/{$id}/enable", [], actingInCompany($owner, $company))->assertOk();

    expect(typesOf($member))->toBe(['role_changed', 'membership_disabled', 'membership_enabled'])
        ->and(typesOf($owner))->toBe([])
        ->and(typesOf($admin))->toBe([]);
});

test('the notifier itself never notifies the person who acted, even when they are the recipient', function () {
    Queue::fake();
    $company = makeCompany();
    $owner = memberOf($company, 'owner');

    DB::transaction(fn () => app(Notifications::class)->notify(NotificationType::RoleChanged, $owner->id, $owner->id, $company->id, ['role' => 'admin']));

    expect(Notification::query()->count())->toBe(0);
    Queue::assertNotPushed(SendNotificationMail::class);
});

test('company:create notifies the new owner', function () {
    Mail::fake();
    $owner = User::factory()->create(['email' => 'owner@example.test']);

    notificationsArtisan('company:create', ['--name' => 'Acme', '--owner-email' => 'owner@example.test'])->assertSuccessful();

    expect(typesOf($owner))->toBe(['added_to_company']);
});

test('preferences turn in-app and email off per type; defaults apply without a row', function () {
    Queue::fake();
    $user = User::factory()->create();
    getJson('/api/v1/me/notification-preferences', signedInHeaders($user))->assertOk()
        ->assertJsonPath('data.0', ['type' => 'invitation_accepted', 'inApp' => true, 'email' => false])
        ->assertJsonPath('data.1', ['type' => 'role_changed', 'inApp' => true, 'email' => true]);

    putJson('/api/v1/me/notification-preferences', ['preferences' => [['type' => 'role_changed', 'inApp' => false, 'email' => false]]], signedInHeaders($user))
        ->assertOk()->assertJsonPath('data.1', ['type' => 'role_changed', 'inApp' => false, 'email' => false]);
    putJson('/api/v1/me/notification-preferences', ['preferences' => [['type' => 'nonsense', 'inApp' => true, 'email' => true]]], signedInHeaders($user))
        ->assertStatus(422);

    app(Notifications::class)->notify(NotificationType::RoleChanged, $user->id, null, null, ['role' => 'admin']);
    app(Notifications::class)->notify(NotificationType::MembershipDisabled, $user->id, null, null);

    expect(typesOf($user))->toBe(['membership_disabled']);
    Queue::assertPushed(SendNotificationMail::class, 1);
    Queue::assertPushed(SendNotificationMail::class, fn (SendNotificationMail $job) => $job->type === 'membership_disabled');
});

test('notification mail is in the recipient\'s language and queued on default', function () {
    Queue::fake();
    $company = makeCompany(['name' => 'Acme']);
    $user = User::factory()->create(['locale' => 'es']);
    app(Notifications::class)->notify(NotificationType::RoleChanged, $user->id, null, $company->id, ['role' => 'admin']);

    Queue::assertPushedOn('default', SendNotificationMail::class);
    $job = null;
    Queue::assertPushed(SendNotificationMail::class, function (SendNotificationMail $j) use (&$job) {
        $job = $j;

        return true;
    });
    assert($job instanceof SendNotificationMail);

    Mail::fake();
    app()->call([$job, 'handle']);
    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($user) {
        $mail->locale('es');

        return $mail->hasTo($user->email) && $mail->locale === 'es'
            && str_contains($mail->render(), 'Tu rol en Acme ahora es Administrador');
    });
});

test('emailed_at is set only when the mail is really sent (mail.outbound)', function () {
    $user = User::factory()->create();
    Feature::for(null)->deactivate('mail.outbound');
    app(Notifications::class)->notify(NotificationType::MembershipEnabled, $user->id, null, null);
    expect(Notification::query()->where('user_id', $user->id)->sole()->emailed_at)->toBeNull();

    Feature::for(null)->activate('mail.outbound');
    Feature::flushCache();
    app(Notifications::class)->notify(NotificationType::MembershipDisabled, $user->id, null, null);
    expect(Notification::query()->where('type', 'membership_disabled')->sole()->emailed_at)->not->toBeNull();
});

test('unread count, list (newest first, cursor), mark read, mark all read; another user\'s notification is 404', function () {
    Queue::fake();
    $company = makeCompany(['name' => 'Acme']);
    $actor = User::factory()->create(['name' => 'Olga Ruiz']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    foreach (['membership_disabled', 'membership_enabled', 'role_changed'] as $i => $type) {
        travel(1)->minutes();
        app(Notifications::class)->notify(NotificationType::from($type), $user->id, $actor->id, $company->id, $type === 'role_changed' ? ['role' => 'admin'] : []);
    }
    app(Notifications::class)->notify(NotificationType::MembershipDisabled, $other->id, null, null);

    getJson('/api/v1/me/notifications/unread-count', signedInHeaders($user))->assertExactJson(['data' => ['unread' => 3]]);
    $page = getJson('/api/v1/me/notifications?limit=2', signedInHeaders($user))->assertOk();
    expect($page->json('data.*.type'))->toBe(['role_changed', 'membership_enabled'])
        ->and($page->json('data.0.actor'))->toBe(['id' => $actor->id, 'name' => 'Olga Ruiz'])
        ->and($page->json('data.0.company.name'))->toBe('Acme')
        ->and($page->json('meta.nextCursor'))->toBeString();

    $first = $page->json('data.0.id');
    assert(is_string($first));
    postJson("/api/v1/me/notifications/{$first}/read", [], signedInHeaders($user))->assertNoContent();
    getJson('/api/v1/me/notifications/unread-count', signedInHeaders($user))->assertJsonPath('data.unread', 2);

    $theirs = Notification::query()->where('user_id', $other->id)->value('id');
    assert(is_string($theirs));
    postJson("/api/v1/me/notifications/{$theirs}/read", [], signedInHeaders($user))->assertNotFound();
    postJson('/api/v1/me/notifications/read-all', [], signedInHeaders($user))->assertNoContent();
    getJson('/api/v1/me/notifications/unread-count', signedInHeaders($user))->assertJsonPath('data.unread', 0);
    getJson('/api/v1/me/notifications/unread-count', signedInHeaders($other))->assertJsonPath('data.unread', 1);
});

test('notifications are created after commit only', function () {
    Queue::fake();
    $user = User::factory()->create();

    try {
        DB::transaction(function () use ($user) {
            app(Notifications::class)->notify(NotificationType::MembershipDisabled, $user->id, null, null);
            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect(typesOf($user))->toBe([]);
    Queue::assertNothingPushed();
});

test('notifications:prune removes only read ones after 90 days and unread after 365; --dry-run changes nothing', function () {
    Queue::fake();
    $user = User::factory()->create();
    $make = function (string $createdAgo, ?string $readAgo) use ($user): string {
        $n = Notification::query()->create(['user_id' => $user->id, 'type' => 'membership_enabled', 'data' => []]);
        $n->forceFill(['created_at' => now()->sub($createdAgo), 'read_at' => $readAgo === null ? null : now()->sub($readAgo)])->save();

        return $n->id;
    };
    $keep = [$make('100 days', '89 days'), $make('364 days', null), $make('1 day', '1 day')];
    $gone = [$make('200 days', '91 days'), $make('366 days', null)];

    notificationsArtisan('notifications:prune', ['--dry-run' => true])->expectsOutputToContain('would_delete=2')->assertSuccessful();
    expect(Notification::query()->count())->toBe(5);

    notificationsArtisan('notifications:prune')->expectsOutputToContain('deleted=2')->assertSuccessful();
    /** @var list<string> $left */
    $left = Notification::query()->pluck('id')->all();
    expect($left)->toEqualCanonicalizing($keep)
        ->and(array_intersect($gone, $left))->toBe([]);
});
