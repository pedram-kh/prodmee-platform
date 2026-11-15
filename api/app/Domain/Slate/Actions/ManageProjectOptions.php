<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\OptionInUse;
use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectOption;
use App\Domain\Slate\Services\SlateLists;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A company's own formats and genres (P2-01, C7; addendum A2): add, rename, hide, show, delete.
 * Names are unique per company in any case, never a built-in label (EN or ES), at most 50 per
 * kind. An option in use cannot be deleted (409 option_in_use); the database's `on delete
 * restrict` refuses it as well. Activity rows carry the kind and the id, never the name.
 */
final class ManageProjectOptions
{
    public function __construct(private readonly Activity $activity, private readonly SlateLists $lists) {}

    /** @return class-string<ProjectOption> */
    public static function model(string $kind): string
    {
        return $kind === 'format' ? CompanyProjectFormat::class : CompanyProjectGenre::class;
    }

    public function create(string $kind, string $name, string $actorId): ProjectOption
    {
        $name = trim($name);
        $model = self::model($kind);
        if ($model::query()->count() >= $this->lists->limit('options_per_kind')) {
            throw ValidationException::withMessages(['name' => __('slate.validation.option_limit')]);
        }
        $this->checkName($kind, $name, null);

        return DB::transaction(function () use ($model, $kind, $name, $actorId): ProjectOption {
            /** @var ProjectOption $option */
            $option = $model::query()->create(['name' => $name, 'created_by' => $actorId]);
            $this->record(ActivityEvent::SlateOptionCreated, $kind, $option, $actorId);

            return $option;
        });
    }

    public function update(ProjectOption $option, ?string $name, ?bool $hidden, string $actorId): ProjectOption
    {
        $kind = $option::kind();
        DB::transaction(function () use ($option, $kind, $name, $hidden, $actorId): void {
            if ($name !== null && trim($name) !== $option->name) {
                $this->checkName($kind, trim($name), $option->id);
                $option->name = trim($name);
                $option->save();
                $this->record(ActivityEvent::SlateOptionRenamed, $kind, $option, $actorId);
            }
            if ($hidden !== null && $hidden !== ($option->hidden_at !== null)) {
                $option->hidden_at = $hidden ? now() : null;
                $option->save();
                $this->record($hidden ? ActivityEvent::SlateOptionHidden : ActivityEvent::SlateOptionShown, $kind, $option, $actorId);
            }
        });

        return $option;
    }

    public function delete(ProjectOption $option, string $actorId): void
    {
        if ($this->usage($option) > 0) {
            throw new OptionInUse;
        }
        try {
            DB::transaction(function () use ($option, $actorId): void {
                $this->record(ActivityEvent::SlateOptionDeleted, $option::kind(), $option, $actorId);
                $option->delete();
            });
        } catch (QueryException $e) {
            // A project took the option between the count and the delete: the database refused it.
            if ($e->getCode() === '23503') {
                throw new OptionInUse;
            }
            throw $e;
        }
    }

    /** How many projects (archived included) use the option. */
    public function usage(ProjectOption $option): int
    {
        return Project::query()->withTrashed()->where($option::projectColumn(), $option->id)->count();
    }

    /**
     * Projects using each option of a kind (archived included).
     *
     * @return array<string, int> option id => count
     */
    public function usageOf(string $kind): array
    {
        $column = ProjectOption::projectColumnFor($kind);
        $select = $kind === 'format' ? 'format_option_id as option_id, count(*) as uses' : 'genre_option_id as option_id, count(*) as uses';

        /** @var array<string, int> $counts */
        $counts = Project::query()->withTrashed()->whereNotNull($column)
            ->selectRaw($select)->groupBy($column)
            ->pluck('uses', 'option_id')->map(fn (mixed $n) => is_numeric($n) ? (int) $n : 0)->all();

        return $counts;
    }

    private function checkName(string $kind, string $name, ?string $exceptId): void
    {
        $lower = mb_strtolower($name);
        if (in_array($lower, $this->lists->builtInLabels($kind), true)) {
            throw ValidationException::withMessages(['name' => __('slate.validation.option_matches_builtin')]);
        }
        $model = self::model($kind);
        $taken = $model::query()->whereRaw('lower(name) = ?', [$lower])
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('slate.validation.option_taken')]);
        }
    }

    private function record(ActivityEvent $event, string $kind, ProjectOption $option, string $actorId): void
    {
        $this->activity->company($event, $actorId, 'project_option', $option->id, ['kind' => $kind]);
    }
}
