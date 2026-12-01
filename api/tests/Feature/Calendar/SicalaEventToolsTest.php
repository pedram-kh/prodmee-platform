<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Sicala\Tools\CreateEventTool;
use App\Domain\Slate\Sicala\Tools\ListEventsTool;
use App\Domain\Tenancy\Models\Company;

/*
| CH-010 T8 part B: Sícala's calendar tools. list_events reads through EventAccess (K1, covered in
| EventAccessTest); create_event is a Write proposal with the routes' refusals; times without an
| offset are the person's own (P3). Never offered to an external.
*/

/**
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 */
function eventTool(string $tool, User $user, Company $company, array $arguments, string $method = 'run'): mixed
{
    return asMemberOf($company, $user, function () use ($tool, $user, $company, $arguments, $method) {
        $instance = app($tool);
        assert($instance instanceof Tool);
        if ($method === 'allowed') {
            return $instance->allowed(toolContext($user, $company));
        }

        return $instance->{$method}($arguments, toolContext($user, $company));
    });
}

test('create_event: a Write proposal; invitees must see the project; local times in the person\'s zone', function () {
    $company = makeCompany();
    $mia = memberOf($company, 'member', ['time_zone' => 'America/Mexico_City']);
    $off = memberOf($company);
    $project = makeProject($company, ['people' => [$mia]]);
    $args = ['title' => 'Call', 'type' => 'meeting', 'projectId' => $project->id, 'allDay' => false, 'startsAt' => '2027-03-10T10:00', 'endsAt' => '2027-03-10T11:00'];

    expect(app(CreateEventTool::class)->risk()->name)->toBe('Write')
        ->and(eventTool(CreateEventTool::class, $mia, $company, [...$args, 'invitees' => [$off->id]], 'authorize'))->toBe('invalid_input:invitees.0')
        ->and(eventTool(CreateEventTool::class, $mia, $company, $args, 'authorize'))->toBeNull()
        ->and(data_get(eventTool(CreateEventTool::class, $mia, $company, $args, 'summary'), 'when'))->toBe('2027-03-10 10:00 – 11:00 (America/Mexico_City)');
    eventTool(CreateEventTool::class, $mia, $company, $args);
    $event = inCompany($company, fn () => Event::query()->sole());
    expect($event->starts_at?->toIso8601ZuluString())->toBe('2027-03-10T16:00:00Z')
        ->and($event->created_by)->toBe($mia->id);
});

test('list_events: times in the person\'s zone; never offered to an external', function () {
    $company = makeCompany();
    $mia = memberOf($company, 'member', ['time_zone' => 'Europe/Madrid']);
    $external = memberOf($company, 'external');
    makeEvent($company, ['title' => 'Call', 'creator' => $mia, 'starts_at' => '2027-03-10T09:00:00Z']);

    $list = eventTool(ListEventsTool::class, $mia, $company, ['from' => '2027-03-10', 'to' => '2027-03-10']);
    expect(data_get($list, 'events.0.startsAt'))->toBe('2027-03-10T10:00:00+01:00')
        ->and(eventTool(ListEventsTool::class, $external, $company, [], 'allowed'))->toBeFalse()
        ->and(eventTool(CreateEventTool::class, $external, $company, [], 'allowed'))->toBeFalse();
});
