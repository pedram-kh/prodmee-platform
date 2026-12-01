<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Event;

/**
 * Events' titles for the company's activity log (CH-010), deleted ones included, read now. A project
 * event only: a personal event is never in the log (K1), and never named here even if asked.
 */
final class EventTitles
{
    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function of(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $titles = [];
        foreach (Event::query()->withTrashed()->whereIn('id', $ids)->whereNotNull('project_id')->get(['id', 'title']) as $event) {
            $titles[$event->id] = $event->title;
        }

        return $titles;
    }
}
