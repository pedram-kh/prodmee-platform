<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\ManageEvents;
use App\Domain\Slate\Http\Requests\EventRequest;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Services\EventAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Carbon;

/**
 * Propose an event (CH-010 T8): the same rules as POST /events (EventRequest; a project the person
 * may add to and not archived, P2, P6; invitees who see the project) and the same action. Times
 * given without an offset are read in the person's time zone (P3). A proposal the person confirms.
 */
final class CreateEventTool implements Tool
{
    public function __construct(
        private readonly EventAccess $access,
        private readonly ProjectAccess $projects,
        private readonly SlateTools $slate,
        private readonly ManageEvents $manage,
    ) {}

    public function name(): string
    {
        return 'create_event';
    }

    public function description(): string
    {
        return 'Propose a calendar event: title (required), type (meeting, shoot, deadline, delivery, callback, other), projectId (optional; without it the event is personal: only the person and invitees see it), '
            .'allDay (true with startsOn and optional endsOn, YYYY-MM-DD; false with startsAt and endsAt, YYYY-MM-DDTHH:MM in the person\'s time zone), invitees (user ids from list_team_members). The person sees the card and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'allDay'], 'properties' => [
            'title' => ['type' => 'string'],
            'type' => ['type' => 'string', 'enum' => Event::TYPES],
            'projectId' => ['type' => 'string'],
            'allDay' => ['type' => 'boolean'],
            'startsOn' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'endsOn' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'startsAt' => ['type' => 'string', 'description' => 'YYYY-MM-DDTHH:MM, the person\'s time zone'],
            'endsAt' => ['type' => 'string', 'description' => 'YYYY-MM-DDTHH:MM, the person\'s time zone'],
            'invitees' => ['type' => 'array', 'items' => ['type' => 'string']],
        ]];
    }

    public function rules(): array
    {
        return EventRequest::rulesFor(true);
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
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
        $projectId = is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : null;
        if ($projectId !== null) {
            $project = $this->projects->find($projectId);
            if ($project === null) {
                return 'not_found';
            }
            if ($project->trashed()) {
                return 'project_archived';
            }
        }
        foreach (EventRequest::inviteesFrom($arguments) as $i => $userId) {
            if (! $this->access->invitable($projectId, $userId)) {
                return "invalid_input:invitees.$i";
            }
        }

        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $locale = $this->slate->locale($context);
        $zone = $this->slate->timeZone($context) ?? 'UTC';
        $args = $this->inZone($arguments, $zone);
        $card = [
            'title' => is_string($args['title'] ?? null) ? trim($args['title']) : '',
            'type' => ListEventsTool::label(is_string($args['type'] ?? null) ? $args['type'] : 'other', $locale),
        ];
        $projectId = is_string($args['projectId'] ?? null) ? $args['projectId'] : null;
        $card['project'] = $projectId === null ? SlateTools::EMPTY : ($this->projects->find($projectId)->title ?? SlateTools::EMPTY);
        if (($args['allDay'] ?? false) === true) {
            $card['when'] = trim((is_string($args['startsOn'] ?? null) ? $args['startsOn'] : '').(is_string($args['endsOn'] ?? null) ? ' – '.$args['endsOn'] : ''));
        } elseif (is_string($args['startsAt'] ?? null) && is_string($args['endsAt'] ?? null)) {
            $card['when'] = Carbon::parse($args['startsAt'])->setTimezone($zone)->format('Y-m-d H:i').' – '.Carbon::parse($args['endsAt'])->setTimezone($zone)->format('H:i').' ('.$zone.')';
        }
        $names = array_map(fn (string $id) => $this->slate->personName($id), EventRequest::inviteesFrom($args));
        if ($names !== []) {
            $card['invitees'] = implode(', ', $names);
        }

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $args = $this->inZone($arguments, $this->slate->timeZone($context) ?? 'UTC');
        $fields = EventRequest::columnsFrom($args);
        $event = $this->slate->guard(fn () => $this->manage->create($fields, EventRequest::inviteesFrom($args), $context->userId));

        return ['eventId' => $event->id, 'title' => $event->title];
    }

    /**
     * Times without an offset are the person's local times (P3).
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function inZone(array $arguments, string $zone): array
    {
        foreach (['startsAt', 'endsAt'] as $key) {
            $value = $arguments[$key] ?? null;
            if (is_string($value) && preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $value) !== 1 && strtotime($value) !== false) {
                $arguments[$key] = Carbon::parse($value, $zone)->toIso8601String();
            }
        }

        return $arguments;
    }
}
