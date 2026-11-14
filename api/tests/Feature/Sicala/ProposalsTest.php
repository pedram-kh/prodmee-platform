<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Sicala\Conversations\Conversations;
use App\Domain\Sicala\Conversations\ToolRuns;
use App\Domain\Sicala\Enums\MessageRole;
use App\Domain\Sicala\Enums\ToolRunStatus;
use App\Domain\Sicala\Exceptions\ProposalClosed;
use App\Domain\Sicala\Models\ToolRun;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Invitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\travel;

/*
| P1-06 S2 (D4, C1): the proposal state machine. Confirm runs the frozen arguments once, checks
| policy and validation again, and every transition is in the activity log with the tool name only.
*/

/** @param  array<string, mixed>  $arguments */
function proposeInvite(Company $company, User $actor, array $arguments = ['email' => 'lucia@example.test', 'name' => 'Lucía Pérez', 'role' => 'member']): ToolRun
{
    $scope = Scope::company($actor->id, $company->id, membershipOf($company, $actor)->role->value);

    return asMemberOf($company, $actor, function () use ($scope, $arguments): ToolRun {
        $conversations = app(Conversations::class);
        $conversation = $conversations->create($scope);
        $message = $conversations->addMessage($conversation, MessageRole::Assistant, [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'invite_member', 'input' => $arguments]]);

        return app(ToolRuns::class)->record($scope, $conversation, $message, 'toolu_1', 'invite_member', 'write', $arguments, ToolRunStatus::Proposed);
    });
}

function scopeOf(Company $company, User $user): Scope
{
    return Scope::company($user->id, $company->id, membershipOf($company, $user)->role->value);
}

/** @return list<array{event: string, properties: array<string, mixed>}> */
function sicalaActivity(Company $company): array
{
    return array_values(inCompany($company, fn (): array => array_map(
        fn (CompanyActivity $a): array => ['event' => $a->event, 'properties' => $a->properties],
        CompanyActivity::query()->where('event', 'like', 'sicala.%')->orderBy('created_at')->orderBy('id')->get()->all(),
    )));
}

beforeEach(fn () => Mail::fake());

test('confirm runs the frozen arguments once; a second confirm answers 409', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $run = proposeInvite($company, $admin);

    $done = asMemberOf($company, $admin, fn () => app(ToolRuns::class)->confirm(scopeOf($company, $admin), toolContext($admin, $company), $run));
    expect($done->status)->toBe(ToolRunStatus::Executed)
        ->and($done->decided_by)->toBe($admin->id)
        ->and(inCompany($company, fn () => Invitation::query()->where('email', 'lucia@example.test')->count()))->toBe(1);

    expect(fn () => asMemberOf($company, $admin, fn () => app(ToolRuns::class)->confirm(scopeOf($company, $admin), toolContext($admin, $company), $run->fresh() ?? $run)))
        ->toThrow(ProposalClosed::class);
    // Still one invitation: it ran once.
    expect(inCompany($company, fn () => Invitation::query()->count()))->toBe(1);
});

test('policy is checked again on confirm: an admin demoted after the proposal cannot confirm the invitation (C1)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $run = proposeInvite($company, $admin);

    // The admin loses the right in between: the owner makes them a member.
    patchJson('/api/v1/company/members/'.membershipOf($company, $admin)->id, ['role' => 'member'], actingInCompany($owner, $company))->assertOk();

    $done = asMemberOf($company, $admin, fn () => app(ToolRuns::class)->confirm(scopeOf($company, $admin), toolContext($admin, $company), $run));
    expect($done->status)->toBe(ToolRunStatus::Failed)
        ->and($done->reason)->toBe('policy')
        ->and(inCompany($company, fn () => Invitation::query()->count()))->toBe(0);
});

test('reject changes nothing; a new message supersedes a pending proposal; an expired proposal cannot be confirmed', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $runs = app(ToolRuns::class);

    $rejected = proposeInvite($company, $admin);
    $after = asMemberOf($company, $admin, fn () => $runs->reject(scopeOf($company, $admin), $rejected));
    expect($after->status)->toBe(ToolRunStatus::Rejected)->and($after->reason)->toBe('person')
        ->and(fn () => asMemberOf($company, $admin, fn () => $runs->confirm(scopeOf($company, $admin), toolContext($admin, $company), $after)))->toThrow(ProposalClosed::class);

    $pending = proposeInvite($company, $admin, ['email' => 'b@example.test', 'name' => 'B', 'role' => 'member']);
    $closed = asMemberOf($company, $admin, fn () => $runs->supersede(scopeOf($company, $admin), app(Conversations::class)->find(scopeOf($company, $admin), $pending->conversation_id)));
    expect(array_map(fn (ToolRun $r) => [$r->id, $r->reason], $closed))->toBe([[$pending->id, 'superseded']]);

    $old = proposeInvite($company, $admin, ['email' => 'c@example.test', 'name' => 'C', 'role' => 'member']);
    travel(31)->minutes();
    expect(fn () => asMemberOf($company, $admin, fn () => $runs->confirm(scopeOf($company, $admin), toolContext($admin, $company), $old)))->toThrow(ProposalClosed::class);
    expect($old->fresh()?->reason)->toBe('expired')
        ->and(inCompany($company, fn () => Invitation::query()->count()))->toBe(0);
});

test('every proposed, confirmed, executed, rejected and failed run is stored and in the activity log, with the tool name only (C3)', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $runs = app(ToolRuns::class);

    $one = proposeInvite($company, $admin);
    asMemberOf($company, $admin, fn () => $runs->confirm(scopeOf($company, $admin), toolContext($admin, $company), $one));
    $two = proposeInvite($company, $admin, ['email' => 'two@example.test', 'name' => 'Two', 'role' => 'member']);
    asMemberOf($company, $admin, fn () => $runs->reject(scopeOf($company, $admin), $two));
    // A failure: the same email again (invitation_pending).
    $three = proposeInvite($company, $admin);
    asMemberOf($company, $admin, fn () => $runs->confirm(scopeOf($company, $admin), toolContext($admin, $company), $three));

    expect(sicalaActivity($company))->toEqual([
        ['event' => 'sicala.tool_proposed', 'properties' => ['tool' => 'invite_member']],
        ['event' => 'sicala.tool_confirmed', 'properties' => ['tool' => 'invite_member']],
        ['event' => 'sicala.tool_executed', 'properties' => ['tool' => 'invite_member']],
        ['event' => 'sicala.tool_proposed', 'properties' => ['tool' => 'invite_member']],
        ['event' => 'sicala.tool_rejected', 'properties' => ['tool' => 'invite_member', 'reason' => 'person']],
        ['event' => 'sicala.tool_proposed', 'properties' => ['tool' => 'invite_member']],
        ['event' => 'sicala.tool_confirmed', 'properties' => ['tool' => 'invite_member']],
        ['event' => 'sicala.tool_failed', 'properties' => ['tool' => 'invite_member', 'reason' => 'error']],
    ]);
    // No argument value anywhere in the activity rows (C3).
    $raw = (string) json_encode(DB::table('company_activity')->get()->all());
    foreach (['lucia@example.test', 'two@example.test', 'Lucía'] as $value) {
        expect(str_contains($raw, $value))->toBeFalse();
    }
});

test('a run of another person, or another company, is a 404', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $otherAdmin = memberOf($company, 'admin');
    $run = proposeInvite($company, $admin);
    $elsewhere = makeCompany();
    addMember($elsewhere, $admin, 'admin');

    expect(fn () => asMemberOf($company, $otherAdmin, fn () => app(ToolRuns::class)->find(scopeOf($company, $otherAdmin), $run->id)))
        ->toThrow(NotFoundHttpException::class)
        ->and(fn () => asMemberOf($elsewhere, $admin, fn () => app(ToolRuns::class)->find(scopeOf($elsewhere, $admin), $run->id)))
        ->toThrow(NotFoundHttpException::class);
});
