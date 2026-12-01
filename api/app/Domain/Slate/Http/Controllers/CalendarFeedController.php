<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Exceptions\CalendarFeedsOff;
use App\Domain\Slate\Exceptions\LinkUnavailable;
use App\Domain\Slate\Http\Requests\CalendarFeedRequest;
use App\Domain\Slate\Http\Resources\CalendarFeedResource;
use App\Domain\Slate\Models\CalendarFeed;
use App\Domain\Slate\Services\CalendarFeeds;
use App\Domain\Slate\Services\TaskAccess;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The calendar subscribe link (CH-010 T6). `/me/calendar-feed`: the signed-in person's own link in
 * the current company (owners, admins and members; never an external or a partner, T7). The public
 * feed `/public/calendar/{token}.ics`: no session, no company header; every unavailable case is the
 * same 404 (T6c); headers no-store and noindex (PublicPageHeaders, T6e).
 */
final class CalendarFeedController
{
    public function __construct(private readonly CalendarFeeds $feeds, private readonly TaskAccess $access) {}

    /** The person's link: whether they have one, its address, what it includes; the company's switch. */
    public function show(Companies $companies): CalendarFeedResource
    {
        $this->internalOnly();

        return $this->view($this->feeds->mine(), null, $companies);
    }

    /** Make the link, or replace it (the old address stops at once). */
    #[ApiErrors(CalendarFeedsOff::class)]
    public function store(CalendarFeedRequest $request, Companies $companies): JsonResponse
    {
        $this->internalOnly();
        $current = $this->feeds->mine();
        $issued = $this->feeds->issue($request->has('includeTasks') ? $request->boolean('includeTasks') : ($current->include_tasks ?? false));

        return $this->view($issued['feed'], $issued['token'], $companies)->response()->setStatusCode(201);
    }

    /** Choose what the link includes: events only, or events and my task due dates (T6d). */
    public function update(CalendarFeedRequest $request, Companies $companies): CalendarFeedResource
    {
        $this->internalOnly();
        $feed = $this->feeds->mine() ?? throw new LinkUnavailable;
        $feed->include_tasks = $request->boolean('includeTasks');
        $feed->save();

        return $this->view($feed, null, $companies);
    }

    /** Turn the link off (it stops at once). */
    public function destroy(): Response
    {
        $this->internalOnly();
        $this->feeds->mine()?->delete();

        return response()->noContent();
    }

    /** The feed itself (X12, S9): text/calendar, or the same 404 for every unavailable case. */
    #[ApiErrors(LinkUnavailable::class, RateLimited::class)]
    public function feed(Request $request, string $token): Response
    {
        PublicShareController::refuseAfterMisses($request);
        $ics = $this->feeds->read($token) ?? PublicShareController::miss($request);

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="prodmee.ics"',
        ]);
    }

    private function view(?CalendarFeed $feed, ?string $token, Companies $companies): CalendarFeedResource
    {
        $token ??= $feed === null ? null : CalendarFeeds::reveal($feed);

        return new CalendarFeedResource([
            'enabled' => $feed !== null,
            'url' => $token === null ? null : CalendarFeeds::url($token),
            'includeTasks' => $feed !== null && $feed->include_tasks,
            'lastUsedAt' => $feed?->last_used_at?->toIso8601ZuluString(),
            'allowed' => $companies->calendarFeedsAllowed(),
        ]);
    }

    private function internalOnly(): void
    {
        if (! $this->access->internal()) {
            throw new AuthorizationException;
        }
    }
}
