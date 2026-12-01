<?php

namespace App\Domain\Slate\Services;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Slate\Exceptions\CalendarFeedsOff;
use App\Domain\Slate\Models\CalendarFeed;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Models\Task;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Api\RateLimited;
use App\Support\Tenancy\CompanyScope;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Time\PersonTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The calendar subscribe link (CH-010 T6; tenancy.md X12 and S9; plan P8, P13, P14; K3, K4).
 *
 * - One link per person per company (T6a). Its token is `cal_` and 32 random bytes; stored as its
 *   SHA-256 and an encrypted copy, never plain, never logged (T6b). Replacing it stops the old one at
 *   once (T6c). Off until the person makes it; events only, or with their own task due dates (T6d).
 * - **X12**: the one cross-company read: the link by its hash, then the person's account (not
 *   disabled), their active membership in that company as owner, admin or member, and the company
 *   (active). Any miss is the same "not available" (T6c).
 * - **S9**: the read runs as that person (`asFeedReader`), so the app's own rules decide what is in
 *   it, on every fetch (T6a): EventAccess (K1) and TaskAccess. Every write is refused while it is set.
 *   The company's switch (P8) is read there. The window: 30 days back to 365 ahead (P14).
 * - **K3**: `last_used_at` is written after S9 has ended; no address, no user agent.
 * - **P13**: a known link is read at most 60 times an hour (then 429); misses are counted by the
 *   controller as public share links are.
 */
final class CalendarFeeds
{
    public const PREFIX = 'cal_';

    public const PER_HOUR = 60;

    public const DAYS_BACK = 30;

    public const DAYS_AHEAD = 365;

    public function __construct(
        private readonly CurrentCompany $current,
        private readonly Accounts $accounts,
        private readonly Companies $companies,
        private readonly EventAccess $events,
        private readonly TaskAccess $tasks,
    ) {}

    /** The signed-in person's link in the current company, or null (T6d: off until made). */
    public function mine(): ?CalendarFeed
    {
        $me = $this->current->userId();

        return $me === null ? null : CalendarFeed::query()->where('user_id', $me)->first();
    }

    /**
     * Make the person's link, or replace it (a new token; the old stops at once, T6c). Refused while
     * the company has subscribe links off (P8).
     *
     * @return array{feed: CalendarFeed, token: string}
     */
    public function issue(bool $includeTasks): array
    {
        if (! $this->companies->calendarFeedsAllowed()) {
            throw new CalendarFeedsOff;
        }
        $t = ShareTokens::make(self::PREFIX);
        $feed = $this->mine() ?? new CalendarFeed;
        $feed->forceFill([
            'user_id' => $this->current->userId(),
            'token_hash' => $t['hash'],
            'token_encrypted' => $t['encrypted'],
            'include_tasks' => $includeTasks,
            'last_used_at' => null,
        ])->save();

        return ['feed' => $feed, 'token' => $t['token']];
    }

    /** The link's address (the web origin proxies /api; T6i: on staging it changes when a domain arrives). */
    public static function url(string $token): string
    {
        $base = config('app.web_url');

        return (is_string($base) ? $base : '').'/api/v1/public/calendar/'.$token.'.ics';
    }

    public static function reveal(CalendarFeed $feed): string
    {
        return ShareTokens::reveal($feed->token_encrypted);
    }

    /**
     * X12 then S9: the iCalendar file for this token, or null ("not available"). A known link read
     * over 60 times in the hour: RateLimited (P13).
     */
    public function read(string $token): ?string
    {
        $found = $this->lookup($token);
        if ($found === null) {
            return null;
        }
        [$feed, $role, $locale] = $found;
        $key = 'calendar-feed:'.$feed->id;
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            throw new RateLimited(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);

        $ics = $this->current->asFeedReader($feed->company_id, $feed->user_id, $role,
            fn (): ?string => $this->companies->calendarFeedsAllowed() ? $this->build($feed, $locale) : null);

        if ($ics !== null) {
            // K3: after S9 has ended; the time only.
            CalendarFeed::query()->withoutGlobalScope(CompanyScope::class)->whereKey($feed->id)
                ->update(['last_used_at' => now()]);
        }

        return $ics;
    }

    /**
     * X12: the link, its person (not disabled) with an active internal membership, its company (active).
     *
     * @return array{0: CalendarFeed, 1: string, 2: string}|null the link, the person's role, their locale
     */
    private function lookup(string $token): ?array
    {
        if (! ShareTokens::valid(self::PREFIX, $token)) {
            return null;
        }
        $feed = CalendarFeed::query()->withoutGlobalScope(CompanyScope::class)
            ->where('token_hash', ShareTokens::hash($token))->first();
        if ($feed === null) {
            return null;
        }
        $account = $this->accounts->findById($feed->user_id);
        if ($account === null || $account->disabled) {
            return null;
        }
        $role = $this->companies->activeRolesIn($feed->company_id, [$feed->user_id])[$feed->user_id] ?? null;
        if (! in_array($role, ['owner', 'admin', 'member'], true) || ! $this->companies->isActive($feed->company_id)) {
            return null;
        }

        return [$feed, $role, $account->locale];
    }

    /** Inside S9: the person's events (and, if chosen, their open task due dates) in the window (P14). */
    private function build(CalendarFeed $feed, string $locale): string
    {
        $zone = $this->accounts->timeZones([$feed->user_id])[$feed->user_id] ?? 'UTC';
        $today = PersonTime::today($zone);
        $from = Carbon::parse($today)->subDays(self::DAYS_BACK)->toDateString();
        $to = Carbon::parse($today)->addDays(self::DAYS_AHEAD)->toDateString();

        $items = [];
        $events = EventAccess::inDays($this->events->visible(Event::query()->with('project')), $from, $to, $zone)
            ->orderBy('events.id')->limit(2000)->get();
        foreach ($events as $e) {
            $items[] = [
                'uid' => $e->id.'@events.prodmee',
                'stamp' => $e->updated_at,
                'summary' => $e->project === null ? $e->title : $e->title.' · '.$e->project->title,
                'allDay' => $e->all_day,
                'startsOn' => $e->starts_on?->toDateString(),
                'endsOn' => $e->ends_on?->toDateString(),
                'startsAt' => $e->starts_at,
                'endsAt' => $e->ends_at,
            ];
        }
        if ($feed->include_tasks) {
            $tasks = $this->tasks->visible(Task::query()->with('project'))
                ->where('tasks.assignee_id', $feed->user_id)->where('tasks.status', '!=', 'done')
                ->whereBetween('tasks.due_on', [$from, $to])->orderBy('tasks.id')->limit(1000)->get();
            foreach ($tasks as $t) {
                $title = __('calendar.feed.task', ['title' => $t->title], $locale);
                $items[] = [
                    'uid' => $t->id.'@tasks.prodmee',
                    'stamp' => $t->updated_at,
                    'summary' => (is_string($title) ? $title : $t->title).($t->project === null ? '' : ' · '.$t->project->title),
                    'allDay' => true,
                    'startsOn' => $t->due_on?->toDateString(),
                    'endsOn' => null,
                ];
            }
        }
        $company = $this->companies->names([$feed->company_id])[$feed->company_id] ?? '';
        $name = __('calendar.feed.name', ['company' => $company], $locale);

        return IcsWriter::calendar(is_string($name) ? $name : 'Prodmee', $items);
    }
}
