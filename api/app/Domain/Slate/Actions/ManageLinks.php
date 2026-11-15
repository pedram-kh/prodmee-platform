<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Slate\Services\SlateLists;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A project's links (P2-01, D7): add (an optional label and a web address; `https://` is added
 * when there is no scheme, as in both sources; only http and https; at most 50) and remove (soft).
 * No edit or reorder yet; `position` keeps the order they were added in.
 */
final class ManageLinks
{
    public function __construct(private readonly Activity $activity, private readonly SlateLists $lists) {}

    /** The address as stored, or null when it is not an http(s) address with a host. */
    public static function normalise(string $url): ?string
    {
        $url = trim($url);
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url) !== 1) {
            $url = 'https://'.$url;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = parse_url($url, PHP_URL_HOST);
        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($host) || $host === '' || filter_var($url, FILTER_VALIDATE_URL) === false || strlen($url) > 2048) {
            return null;
        }

        return $url;
    }

    public function add(Project $project, ?string $label, string $url, string $actorId): ProjectLink
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        $address = self::normalise($url);
        if ($address === null) {
            throw ValidationException::withMessages(['url' => __('slate.validation.link_scheme')]);
        }
        if (ProjectLink::query()->where('project_id', $project->id)->count() >= $this->lists->limit('links_per_project')) {
            throw ValidationException::withMessages(['url' => __('slate.validation.link_limit')]);
        }

        return DB::transaction(function () use ($project, $label, $address, $actorId): ProjectLink {
            $position = ProjectLink::query()->withTrashed()->where('project_id', $project->id)->max('position');
            $link = ProjectLink::query()->create([
                'project_id' => $project->id,
                'label' => $label !== null && trim($label) !== '' ? trim($label) : null,
                'url' => $address,
                'position' => (is_numeric($position) ? (int) $position : 0) + 1,
                'created_by' => $actorId,
            ]);
            $this->activity->company(ActivityEvent::ProjectLinkAdded, $actorId, 'project', $project->id);

            return $link;
        });
    }

    public function remove(Project $project, ProjectLink $link, string $actorId): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        DB::transaction(function () use ($project, $link, $actorId): void {
            $link->delete();
            $this->activity->company(ActivityEvent::ProjectLinkRemoved, $actorId, 'project', $project->id);
        });
    }
}
