<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\TalentCandidate;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A project's talent shortlist (P2-05, QB1 = B, QB12 = B, DB-14): add a director, cast member or
 * producer (`source = person`; Sícala's `ai` suggestions are P2-06), change the name, role, note or
 * status (picked, never cycled), and remove (soft). A partner with edit runs each through
 * PartnerWrite (setter S7): the row is the owner company's, `added_as_company_id` the partner (from
 * the grant, never input). Archived: 409. Activity: the category and the kind of change only.
 */
final class ManageShortlist
{
    public function __construct(private readonly Activity $activity, private readonly CurrentCompany $current) {}

    /**
     * `$source` (P2-06 C8): `ai` for a name Sícala added, always at Potential.
     *
     * @param  array{category: string, name: string, role?: string|null, note?: string|null, status?: string}  $fields
     */
    public function add(Project $project, array $fields, string $actorId, string $source = 'person'): TalentCandidate
    {
        $this->live($project);
        $max = config('prodmee.slate.shortlist_per_project');
        assert(is_int($max));

        return DB::transaction(function () use ($project, $fields, $actorId, $max, $source): TalentCandidate {
            if (TalentCandidate::query()->where('project_id', $project->id)->count() >= $max) {
                throw ValidationException::withMessages(['name' => __('slate.validation.shortlist_limit', ['max' => $max])]);
            }
            $position = TalentCandidate::query()->withTrashed()->where('project_id', $project->id)->where('category', $fields['category'])->max('position');
            $candidate = TalentCandidate::query()->create([
                'project_id' => $project->id,
                'category' => $fields['category'],
                'name' => trim($fields['name']),
                'role' => self::text($fields['role'] ?? null),
                'note' => self::text($fields['note'] ?? null),
                'status' => $source === 'ai' ? 'potential' : ($fields['status'] ?? 'potential'),
                'source' => $source === 'ai' ? 'ai' : 'person',
                'position' => (is_numeric($position) ? (int) $position : 0) + 1,
                'added_as_company_id' => $this->current->partnerGrant()?->partnerCompanyId,
                'created_by' => $actorId,
            ]);
            $this->activity->company(ActivityEvent::ProjectShortlistChanged, $actorId, 'project', $project->id, ['category' => $candidate->category, 'change' => 'added']);

            return $candidate;
        });
    }

    /** @param  array{name?: string, role?: string|null, note?: string|null, status?: string}  $fields */
    public function update(Project $project, TalentCandidate $candidate, array $fields, string $actorId): void
    {
        $this->live($project);
        DB::transaction(function () use ($project, $candidate, $fields, $actorId): void {
            $changes = [];
            if (array_key_exists('name', $fields)) {
                $changes['name'] = trim($fields['name']);
            }
            foreach (['role', 'note'] as $key) {
                if (array_key_exists($key, $fields)) {
                    $changes[$key] = self::text($fields[$key]);
                }
            }
            if (array_key_exists('status', $fields)) {
                $changes['status'] = $fields['status'];
            }
            $candidate->forceFill($changes)->save();
            $kind = array_keys($changes) === ['status'] ? 'status' : 'updated';
            $this->activity->company(ActivityEvent::ProjectShortlistChanged, $actorId, 'project', $project->id, ['category' => $candidate->category, 'change' => $kind]);
        });
    }

    public function remove(Project $project, TalentCandidate $candidate, string $actorId): void
    {
        $this->live($project);
        DB::transaction(function () use ($project, $candidate, $actorId): void {
            $candidate->forceFill(['deleted_by' => $actorId])->save();
            $candidate->delete();
            $this->activity->company(ActivityEvent::ProjectShortlistChanged, $actorId, 'project', $project->id, ['category' => $candidate->category, 'change' => 'removed']);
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
