<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\ActivityEntry;
use App\Domain\Platform\Services\ActivityLog;
use App\Domain\Tenancy\Http\Requests\ActivityListRequest;
use App\Domain\Tenancy\Http\Resources\ActivityEntryResource;
use App\Domain\Tenancy\Http\Resources\ActivityEntryView;
use App\Domain\Tenancy\Models\Company;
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
    public function __construct(private readonly CurrentCompany $current, private readonly Accounts $accounts) {}

    public function __invoke(ActivityListRequest $request, ActivityLog $log): AnonymousResourceCollection
    {
        $company = Company::query()->findOrFail($this->current->require());
        Gate::authorize('viewActivity', $company);

        $page = $log->company($request->filter('event'), $request->filter('actor'), $request->filter('cursor'), $request->limit());
        $entries = $page['entries'];

        $ids = fn (string $type) => array_values(array_filter(array_map(fn (ActivityEntry $e) => $e->subjectType === $type ? $e->subjectId : null, $entries)));
        $memberships = Membership::query()->whereIn('id', $ids('membership'))->pluck('user_id', 'id')->all();
        $emails = Invitation::query()->whereIn('id', $ids('invitation'))->pluck('email', 'id')->all();
        $people = $this->accounts->summaries(array_values(array_filter([
            ...array_map(fn (ActivityEntry $e) => $e->actorId, $entries),
            ...array_values($memberships),
            ...$ids('user'),
        ], 'is_string')));

        $views = array_map(function (ActivityEntry $e) use ($memberships, $emails, $people, $company): ActivityEntryView {
            $label = match ($e->subjectType) {
                'membership' => is_string($uid = $memberships[$e->subjectId] ?? null) ? ($people[$uid]->name ?? null) : null,
                'user' => $people[(string) $e->subjectId]->name ?? null,
                'invitation' => is_string($email = $emails[$e->subjectId] ?? null) ? $email : null,
                'company' => $company->name,
                default => null,
            };

            return new ActivityEntryView($e, $e->actorId === null ? null : ($people[$e->actorId]->name ?? null), $label);
        }, $entries);

        return ActivityEntryResource::collection($views)->additional(['meta' => ['nextCursor' => $page['nextCursor']]]);
    }
}
