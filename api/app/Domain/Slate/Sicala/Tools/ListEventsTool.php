<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Models\EventInvitee;
use App\Domain\Slate\Services\EventAccess;
use App\Domain\Slate\Sicala\SlateTools;
use App\Support\Time\PersonTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * "What is on the calendar" (CH-010 T8): the events the person sees, through EventAccess (the
 * routes' rule; K1: another person's personal events never), in a range of days in the person's
 * time zone (default: today and the next 7 days). Times in the person's zone. Never for an external.
 */
final class ListEventsTool implements Tool
{
    public function __construct(private readonly EventAccess $access, private readonly SlateTools $slate) {}

    public function name(): string
    {
        return 'list_events';
    }

    public function description(): string
    {
        return 'List calendar events the person can see, from a day to a day (YYYY-MM-DD, in their time zone; default today and the next 7 days; at most 62 days). Filters: mine (events they made or are invited to), projectId. '
            .'Returns id, title, type, project, all-day dates or start and end times (in their time zone), invitee names.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'mine' => ['type' => 'boolean'],
            'projectId' => ['type' => 'string'],
        ]];
    }

    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'mine' => ['sometimes', 'boolean'],
            'projectId' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Read;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return in_array($context->role, ['owner', 'admin', 'member'], true) && $this->access->internal();
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $zone = $this->slate->timeZone($context) ?? 'UTC';
        $from = is_string($arguments['from'] ?? null) ? $arguments['from'] : PersonTime::today($zone);
        $to = is_string($arguments['to'] ?? null) ? $arguments['to'] : Carbon::parse($from, $zone)->addDays(7)->toDateString();
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 62) {
            $to = Carbon::parse($from)->addDays(62)->toDateString();
        }
        $start = Carbon::parse($from, $zone)->startOfDay()->utc();
        $end = Carbon::parse($to, $zone)->addDay()->startOfDay()->utc();
        $query = $this->access->visible(Event::query()->with('project'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $d) => $d->where('events.all_day', true)->where('events.starts_on', '<=', $to)
                    ->whereRaw('coalesce(events.ends_on, events.starts_on) >= ?', [$from]))
                ->orWhere(fn (Builder $t) => $t->where('events.all_day', false)->where('events.starts_at', '<', $end)->where('events.ends_at', '>', $start)));
        if (($arguments['mine'] ?? false) === true) {
            $query->where(fn (Builder $q) => $q->where('events.created_by', $context->userId)
                ->orWhereIn('events.id', EventInvitee::query()->select('event_id')->where('user_id', $context->userId)));
        }
        if (is_string($arguments['projectId'] ?? null)) {
            $query->where('events.project_id', $arguments['projectId']);
        }
        $events = $query->orderByDesc('events.all_day')->orderBy('events.starts_on')->orderBy('events.starts_at')->limit(50)->get();
        $locale = $this->slate->locale($context);
        $invited = [];
        foreach (EventInvitee::query()->whereIn('event_id', $events->pluck('id')->all())->get(['event_id', 'user_id']) as $row) {
            $invited[$row->event_id][] = $this->slate->personName($row->user_id);
        }

        return ['events' => array_values(array_map(fn (Event $e) => [
            'id' => $e->id,
            'title' => $e->title,
            'type' => self::label($e->type, $locale),
            'project' => $e->project?->title,
            'allDay' => $e->all_day,
            'startsOn' => $e->starts_on?->toDateString(),
            'endsOn' => $e->ends_on?->toDateString(),
            'startsAt' => $e->starts_at?->copy()->setTimezone($zone)->toIso8601String(),
            'endsAt' => $e->ends_at?->copy()->setTimezone($zone)->toIso8601String(),
            'invitees' => $invited[$e->id] ?? [],
        ], $events->all())), 'from' => $from, 'to' => $to, 'timeZone' => $zone];
    }

    public static function label(string $type, string $locale): string
    {
        $label = __("calendar.types.$type", [], $locale);

        return is_string($label) ? $label : $type;
    }
}
