<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\ActivityEntry;
use App\Domain\Platform\Services\ActivityLog;
use App\Domain\Slate\Services\EventTitles;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\Projects;
use App\Domain\Slate\Services\Sales;
use App\Domain\Slate\Services\TaskTitles;
use App\Domain\Tenancy\Http\Requests\ActivityListRequest;
use App\Domain\Tenancy\Http\Resources\ActivityEntryResource;
use App\Domain\Tenancy\Http\Resources\ActivityEntryView;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Group;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * The company's activity (P1-05, D4): owners and admins, newest first, filter by event and person.
 * Rows hold ids only; names are resolved here, at read time (members, invitees, the company).
 */
final class CompanyActivityController extends Controller
{
    public function __construct(private readonly CurrentCompany $current, private readonly Accounts $accounts, private readonly Projects $projects, private readonly PartnerAccess $partners, private readonly Sales $sales) {}

    public function __invoke(ActivityListRequest $request, ActivityLog $log): AnonymousResourceCollection
    {
        $company = Company::query()->findOrFail($this->current->require());
        Gate::authorize('viewActivity', $company);

        $page = $log->company($request->filter('event'), $request->filter('actor'), $request->filter('cursor'), $request->limit());
        $entries = $page['entries'];

        $ids = fn (string $type) => array_values(array_filter(array_map(fn (ActivityEntry $e) => $e->subjectType === $type ? $e->subjectId : null, $entries)));
        $memberships = Membership::query()->whereIn('id', $ids('membership'))->pluck('user_id', 'id')->all();
        $emails = Invitation::query()->whereIn('id', $ids('invitation'))->pluck('email', 'id')->all();
        // P2-01: a project by its title, a company format or genre by its name (read now, P1-05 D2).
        $titles = $this->projects->titles($ids('project'));
        $optionNames = $this->projects->optionNames($ids('project_option'));
        // P2-02 half 2 walk G2: a partnership row (the partner's own log) by its project's title,
        // through PartnerAccess (X5f), only while the partnership is pending or active.
        $shared = $this->partners->sharedTitles($ids('partnership'));
        // P2-04: a buyer by its platform, a pitch as "project → buyer", a showcase by its title (read now).
        $sales = $this->sales->labels($ids('buyer'), $ids('pitch'), $ids('showcase'));
        // CH-008: a group by its name (removed ones too, read now).
        $groups = Group::query()->withTrashed()->whereIn('id', $ids('group'))->pluck('name', 'id')->all();
        // CH-010: a task by its title (deleted ones too, read now), through Slate's service.
        $tasks = app(TaskTitles::class)->of($ids('task'));
        $events = app(EventTitles::class)->of($ids('event'));
        // P2-02 walk F3: the person a project row is about (`properties.person`), named by their
        // account, so someone no longer in the company is still named.
        $persons = array_map(fn (ActivityEntry $e) => $e->properties['person'] ?? null, $entries);
        $people = $this->accounts->summaries(array_values(array_unique(array_filter([
            ...array_map(fn (ActivityEntry $e) => $e->actorId, $entries),
            ...array_values($memberships),
            ...$ids('user'),
            ...$persons,
        ], 'is_string'))));

        $views = array_map(function (ActivityEntry $e) use ($memberships, $emails, $people, $company, $titles, $optionNames, $shared, $sales, $groups, $tasks, $events): ActivityEntryView {
            $label = match ($e->subjectType) {
                'membership' => is_string($uid = $memberships[$e->subjectId] ?? null) ? ($people[$uid]->name ?? null) : null,
                'user' => $people[(string) $e->subjectId]->name ?? null,
                'invitation' => is_string($email = $emails[$e->subjectId] ?? null) ? $email : null,
                'company' => $company->name,
                'project' => $titles[(string) $e->subjectId] ?? null,
                'project_option' => $optionNames[(string) $e->subjectId] ?? null,
                'partnership' => $shared[(string) $e->subjectId] ?? null,
                'buyer' => $sales['buyers'][(string) $e->subjectId] ?? null,
                'pitch' => $sales['pitches'][(string) $e->subjectId] ?? null,
                'showcase' => $sales['showcases'][(string) $e->subjectId] ?? null,
                'group' => is_string($groupName = $groups[(string) $e->subjectId] ?? null) ? $groupName : null,
                'task' => $tasks[(string) $e->subjectId] ?? null,
                'event' => $events[(string) $e->subjectId] ?? null,
                default => null,
            };

            $person = $e->properties['person'] ?? null;

            return new ActivityEntryView($e, $e->actorId === null ? null : ($people[$e->actorId]->name ?? null), $label, is_string($person) ? $person : null, is_string($person) ? ($people[$person]->name ?? null) : null);
        }, $entries);

        return ActivityEntryResource::collection($views)->additional(['meta' => ['nextCursor' => $page['nextCursor']]]);
    }
}
