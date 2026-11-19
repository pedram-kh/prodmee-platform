<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\PreproItem;
use App\Domain\Slate\Models\Project;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A project's pre-production lists (P2-05, QB3 = B, DB-2 = B, C4): cast, crew, locations and
 * equipment; each item a name, a detail and a cost in minor units of the project's budget currency
 * (summed into the linked budget department). A partner with edit runs each through PartnerWrite
 * (setter S7; `added_as_company_id` from the grant) and never sends a cost (the controller refuses
 * it before this runs). Removal is soft. Archived: 409. Activity: the list and the kind of change.
 */
final class ManagePrepro
{
    public function __construct(private readonly Activity $activity, private readonly CurrentCompany $current) {}

    /** @param  array{list: string, name: string, detail?: string|null, costMinor?: int|null}  $fields */
    public function add(Project $project, array $fields, string $actorId): PreproItem
    {
        $this->live($project);
        $max = config('prodmee.slate.prepro_per_list');
        assert(is_int($max));

        return DB::transaction(function () use ($project, $fields, $actorId, $max): PreproItem {
            if (PreproItem::query()->where('project_id', $project->id)->where('list', $fields['list'])->count() >= $max) {
                throw ValidationException::withMessages(['name' => __('slate.validation.prepro_limit', ['max' => $max])]);
            }
            $position = PreproItem::query()->withTrashed()->where('project_id', $project->id)->where('list', $fields['list'])->max('position');
            $item = PreproItem::query()->create([
                'project_id' => $project->id,
                'list' => $fields['list'],
                'name' => trim($fields['name']),
                'detail' => self::text($fields['detail'] ?? null),
                'cost_minor' => $fields['costMinor'] ?? null,
                'position' => (is_numeric($position) ? (int) $position : 0) + 1,
                'added_as_company_id' => $this->current->partnerGrant()?->partnerCompanyId,
                'created_by' => $actorId,
            ]);
            $this->activity->company(ActivityEvent::ProjectPreproChanged, $actorId, 'project', $project->id, ['list' => $item->list, 'change' => 'added']);

            return $item;
        });
    }

    /** @param  array{name?: string, detail?: string|null, costMinor?: int|null}  $fields */
    public function update(Project $project, PreproItem $item, array $fields, string $actorId): void
    {
        $this->live($project);
        DB::transaction(function () use ($project, $item, $fields, $actorId): void {
            $changes = [];
            if (array_key_exists('name', $fields)) {
                $changes['name'] = trim($fields['name']);
            }
            if (array_key_exists('detail', $fields)) {
                $changes['detail'] = self::text($fields['detail']);
            }
            if (array_key_exists('costMinor', $fields)) {
                $changes['cost_minor'] = $fields['costMinor'];
            }
            $item->forceFill($changes)->save();
            $this->activity->company(ActivityEvent::ProjectPreproChanged, $actorId, 'project', $project->id, ['list' => $item->list, 'change' => 'updated']);
        });
    }

    public function remove(Project $project, PreproItem $item, string $actorId): void
    {
        $this->live($project);
        DB::transaction(function () use ($project, $item, $actorId): void {
            $item->forceFill(['deleted_by' => $actorId])->save();
            $item->delete();
            $this->activity->company(ActivityEvent::ProjectPreproChanged, $actorId, 'project', $project->id, ['list' => $item->list, 'change' => 'removed']);
        });
    }

    private function live(Project $project): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
    }

    private static function text(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }
}
