<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Models\ProjectOption;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CompanyMismatch;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\PartnerGrant;
use Illuminate\Support\Facades\Gate;

/*
| Setter S7, `CurrentCompany::asPartner` (P2-02 half 2, C1; tenancy.md S7): the owner company with
| role 'partner', bound to the granted project; no internal check accepts it, whatever the person's
| role at the partner. No routes here: the setter and the rules it feeds.
*/

/** @return array{0: Project, 1: Project, 2: PartnerGrant, 3: User, 4: Company} */
function partnerOwnerWithEdit(): array
{
    $owner = makeCompany();
    $partner = makeCompany();
    $shared = makeProject($owner, ['title' => 'Shared']);
    $other = makeProject($owner, ['title' => 'Not shared']);
    $person = memberOf($partner, 'owner');
    $row = makePartnership($shared, $partner, 'edit');
    $grant = new PartnerGrant($row->id, $owner->id, $shared->id, $partner->id, 'edit');

    return [$shared, $other, $grant, $person, $partner];
}

test('asPartner enters the owner company as "partner", keeps the person, and restores everything after', function () {
    [$shared, , $grant, $person, $partner] = partnerOwnerWithEdit();
    $current = app(CurrentCompany::class);

    $seen = asMemberOf($partner, $person, fn () => $current->asPartner($grant, fn () => [
        $current->id(), $current->role(), $current->partnerRole(), $current->userId(), $current->partnerGrant()?->grantId,
    ]));
    $after = asMemberOf($partner, $person, function () use ($current, $grant) {
        try {
            $current->asPartner($grant, fn () => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
        }

        return [$current->id(), $current->role(), $current->partnerGrant(), $current->partnerRole()];
    });

    expect($seen)->toBe([$shared->company_id, 'partner', 'owner', $person->id, $grant->grantId])
        ->and($after)->toBe([$partner->id, 'owner', null, null]);
});

test('asPartner refuses nesting, runAs inside it, and a start outside the grant\'s partner company', function () {
    [, , $grant, $person, $partner] = partnerOwnerWithEdit();
    $current = app(CurrentCompany::class);

    $stranger = makeCompany();
    $strangerPerson = memberOf($stranger);
    $thrown = function (Closure $inside): string {
        try {
            $inside();
        } catch (Throwable $e) {
            return $e::class;
        }

        return 'nothing';
    };

    $nested = asMemberOf($partner, $person, fn () => $thrown(fn () => $current->asPartner($grant, fn () => $current->asPartner($grant, fn () => null))));
    $runAsInside = asMemberOf($partner, $person, fn () => $thrown(fn () => $current->asPartner($grant, fn () => $current->runAs($grant->ownerCompanyId, fn () => null))));
    $elsewhere = asMemberOf($stranger, $strangerPerson, fn () => $thrown(fn () => $current->asPartner($grant, fn () => null)));

    expect([$nested, $runAsInside, $elsewhere])->toBe([LogicException::class, LogicException::class, CompanyMismatch::class]);
});

test('inside S7 only the granted project is visible, its audience comes from the grant, and nothing internal is allowed', function () {
    [$shared, $other, $grant, $person, $partner] = partnerOwnerWithEdit();
    $comment = inCompany($shared->company_id, fn () => ProjectComment::query()->create(['project_id' => $shared->id, 'body' => 'theirs']));
    $current = app(CurrentCompany::class);
    $access = app(ProjectAccess::class);

    $seen = asMemberOf($partner, $person, fn () => $current->asPartner($grant, function () use ($access, $shared, $other, $person, $comment) {
        $sharedRow = Project::query()->findOrFail($shared->id);
        $gate = Gate::forUser($person);

        return [
            'visible' => $access->visible(Project::query())->pluck('id')->all(),
            'find other' => $access->find($other->id),
            'sees other' => $access->sees(Project::query()->findOrFail($other->id)),
            'audience' => $access->audience(),
            'internal' => $access->internal(),
            'manages' => $access->manages(),
            'archive' => $gate->allows('archive', $sharedRow),
            'restore' => $gate->allows('restore', $sharedRow),
            'managePeople' => $gate->allows('managePeople', $sharedRow),
            'manage options' => $gate->allows('manage', ProjectOption::class),
            'delete another\'s comment' => $gate->allows('deleteComment', [$sharedRow, $comment]),
            'list members' => $gate->allows('viewAny', Membership::class),
            'invite' => $gate->allows('viewAny', Invitation::class),
        ];
    }));

    expect($seen)->toBe([
        'visible' => [$shared->id],
        'find other' => null,
        'sees other' => false,
        'audience' => 'partner_edit',
        'internal' => false,
        'manages' => false,
        'archive' => false,
        'restore' => false,
        'managePeople' => false,
        'manage options' => false,
        'delete another\'s comment' => false,
        'list members' => false,
        'invite' => false,
    ]);
});

test('PartnerAccess grants: owners and admins of the partner all, members only theirs, externals and others none', function () {
    $owner = makeCompany();
    $partner = makeCompany();
    $third = makeCompany();
    $mine = makeProject($owner);
    $notMine = makeProject($owner);
    $member = memberOf($partner);
    makePartnership($mine, $partner, 'read', 'active', [$member]);
    makePartnership($notMine, $partner, 'edit');
    $grants = fn (Company $company, User $user) => asMemberOf($company, $user, fn () => array_keys(app(PartnerAccess::class)->grants()));

    expect($grants($partner, memberOf($partner, 'owner')))->toEqualCanonicalizing([$mine->id, $notMine->id])
        ->and($grants($partner, memberOf($partner, 'admin')))->toEqualCanonicalizing([$mine->id, $notMine->id])
        ->and($grants($partner, $member))->toBe([$mine->id])
        ->and($grants($partner, memberOf($partner, 'external')))->toBe([])
        ->and($grants($third, memberOf($third, 'owner')))->toBe([]);
});

test('PartnerAccess grants only active partnerships of an active owner company (C8)', function (string $case) {
    $owner = makeCompany();
    $partner = makeCompany();
    $project = makeProject($owner);
    $row = makePartnership($project, $partner, 'read', $case === 'active owner' ? 'active' : ($case === 'suspended owner' ? 'active' : $case));
    if ($case === 'suspended owner') {
        $owner->forceFill(['status' => 'suspended'])->save();
    }
    $person = memberOf($partner, 'owner');

    $found = asMemberOf($partner, $person, fn () => app(PartnerAccess::class)->find($project->id));

    expect($found?->partnerGrant?->grantId)->toBe($case === 'active owner' ? $row->id : null);
})->with(['active owner', 'suspended owner', 'invited', 'declined', 'removed']);

test('the grant re-read (C2) sees a removal and a narrowed access', function () {
    [$shared, , $grant, $person, $partner] = partnerOwnerWithEdit();
    $partners = app(PartnerAccess::class);

    $before = asMemberOf($partner, $person, fn () => $partners->lockActiveGrant($grant)?->access);
    inCompany($shared->company_id, fn () => ProjectCompany::query()->whereKey($grant->grantId)->update(['access' => 'read']));
    $narrowed = asMemberOf($partner, $person, fn () => $partners->lockActiveGrant($grant)?->access);
    inCompany($shared->company_id, fn () => ProjectCompany::query()->whereKey($grant->grantId)->update(['status' => 'removed']));
    $removed = asMemberOf($partner, $person, fn () => $partners->lockActiveGrant($grant));

    expect([$before, $narrowed, $removed])->toBe(['edit', 'read', null]);
});

test('the Tenancy policies refuse an unknown role instead of failing (C1: CompanyRole::tryFrom)', function () {
    [, , $grant, $person, $partner] = partnerOwnerWithEdit();
    $current = app(CurrentCompany::class);
    $company = Company::query()->findOrFail($grant->ownerCompanyId);

    $answers = asMemberOf($partner, $person, fn () => $current->asPartner($grant, fn () => [
        Gate::forUser($person)->allows('update', $company),
        Gate::forUser($person)->allows('viewAny', Membership::class),
        Gate::forUser($person)->allows('viewAny', Invitation::class),
    ]));

    expect($answers)->toBe([false, false, false]);
});

test('review R6: as_company_id is written only inside S7, and only as the grant\'s partner company', function () {
    [$shared, , $grant, $person, $partner] = partnerOwnerWithEdit();
    $current = app(CurrentCompany::class);
    $activity = app(Activity::class);
    $refused = function (Closure $write): string {
        try {
            $write();
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return 'written';
    };
    $other = makeCompany()->id;

    $outside = asMemberOf($partner, $person, fn () => $refused(fn () => $activity->company(ActivityEvent::ProjectUpdated, $person->id, 'project', $shared->id, ['fields' => ['title'], 'as_company_id' => $partner->id])));
    $wrong = asMemberOf($partner, $person, fn () => $current->asPartner($grant, fn () => $refused(fn () => $activity->company(ActivityEvent::ProjectUpdated, $person->id, 'project', $shared->id, ['fields' => ['title'], 'as_company_id' => $other]))));
    $right = asMemberOf($partner, $person, fn () => $current->asPartner($grant, fn () => $refused(fn () => $activity->company(ActivityEvent::ProjectUpdated, $person->id, 'project', $shared->id, ['fields' => ['title'], 'as_company_id' => $partner->id]))));
    $account = $refused(fn () => $activity->account(ActivityEvent::SignedIn, $person->id, $person->id, ['as_company_id' => $partner->id]));

    expect($outside)->toContain('only inside setter S7')
        ->and($wrong)->toContain('only inside setter S7')
        ->and($right)->toBe('written')
        ->and($account)->toContain("has no property 'as_company_id'")
        ->and(inCompany($partner, fn () => CompanyActivity::query()->count()))->toBe(0)
        ->and(inCompany($shared->company_id, fn () => CompanyActivity::query()->where('properties->as_company_id', $partner->id)->count()))->toBe(1);
});
