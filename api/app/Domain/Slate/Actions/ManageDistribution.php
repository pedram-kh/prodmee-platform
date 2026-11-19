<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\DistributionContact;
use App\Domain\Slate\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A project's distribution list (P2-05, DB-5, DB-7 = A, DB-8 = A): the owner company's contacts to
 * notify (cast, crew, other), each with an optional email, unique per project ignoring case. Notify
 * opens a draft in the person's own mail program: Prodmee sends nothing and stores nothing about the
 * draft; the activity row holds the group and the number of addresses only. Removal is soft.
 */
final class ManageDistribution
{
    public function __construct(private readonly Activity $activity) {}

    /** @param  array{name: string, email?: string|null, group: string}  $fields */
    public function add(Project $project, array $fields, string $actorId): DistributionContact
    {
        $this->live($project);
        $max = config('prodmee.slate.distribution_per_project');
        assert(is_int($max));

        return $this->unique(fn () => DB::transaction(function () use ($project, $fields, $actorId, $max): DistributionContact {
            if (DistributionContact::query()->where('project_id', $project->id)->count() >= $max) {
                throw ValidationException::withMessages(['name' => __('slate.validation.distribution_limit', ['max' => $max])]);
            }
            $contact = DistributionContact::query()->create([
                'project_id' => $project->id,
                'name' => trim($fields['name']),
                'email' => self::email($fields['email'] ?? null),
                'audience_group' => $fields['group'],
                'created_by' => $actorId,
            ]);
            $this->activity->company(ActivityEvent::ProjectDistributionChanged, $actorId, 'project', $project->id, ['change' => 'added']);

            return $contact;
        }));
    }

    /** @param  array{name?: string, email?: string|null, group?: string}  $fields */
    public function update(Project $project, DistributionContact $contact, array $fields, string $actorId): void
    {
        $this->live($project);
        $this->unique(fn () => DB::transaction(function () use ($project, $contact, $fields, $actorId): void {
            $changes = [];
            if (array_key_exists('name', $fields)) {
                $changes['name'] = trim($fields['name']);
            }
            if (array_key_exists('email', $fields)) {
                $changes['email'] = self::email($fields['email']);
            }
            if (array_key_exists('group', $fields)) {
                $changes['audience_group'] = $fields['group'];
            }
            $contact->forceFill($changes)->save();
            $this->activity->company(ActivityEvent::ProjectDistributionChanged, $actorId, 'project', $project->id, ['change' => 'updated']);
        }));
    }

    public function remove(Project $project, DistributionContact $contact, string $actorId): void
    {
        $this->live($project);
        DB::transaction(function () use ($project, $contact, $actorId): void {
            $contact->forceFill(['deleted_by' => $actorId])->save();
            $contact->delete();
            $this->activity->company(ActivityEvent::ProjectDistributionChanged, $actorId, 'project', $project->id, ['change' => 'removed']);
        });
    }

    /**
     * The addresses of a group for one mail draft (DB-5): at most `notify_max_addresses`, by name;
     * `capped` when there were more. Recorded as project.notify_opened with the group and the count.
     *
     * @return array{addresses: list<string>, total: int, capped: bool}
     */
    public function addresses(Project $project, string $group, string $actorId): array
    {
        $max = config('prodmee.slate.notify_max_addresses');
        assert(is_int($max));
        $query = DistributionContact::query()->where('project_id', $project->id)->whereNotNull('email')
            ->when($group !== 'all', fn ($q) => $q->where('audience_group', $group));
        $total = (clone $query)->count();
        /** @var list<string> $addresses */
        $addresses = $query->orderByRaw('lower(name)')->orderBy('id')->limit($max)->pluck('email')->all();
        $this->activity->company(ActivityEvent::ProjectNotifyOpened, $actorId, 'project', $project->id, ['group' => $group, 'count' => count($addresses)]);

        return ['addresses' => $addresses, 'total' => $total, 'capped' => $total > $max];
    }

    private function live(Project $project): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
    }

    private static function email(?string $email): ?string
    {
        $email = $email === null ? '' : trim($email);

        return $email === '' ? null : $email;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function unique(callable $write): mixed
    {
        try {
            return $write();
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['email' => __('slate.validation.distribution_email_taken')]);
            }
            throw $e;
        }
    }
}
