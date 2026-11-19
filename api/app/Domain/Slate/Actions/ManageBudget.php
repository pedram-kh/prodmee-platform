<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\BudgetCategory;
use App\Domain\Slate\Models\BudgetItem;
use App\Domain\Slate\Models\BudgetPlan;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writing a project's budget plan (P2-05, DB-1–DB-3, QB2 = B, QB10, QB11, DB-13): the owner company's
 * internal people only (the policy refuses partners and externals). The plan is made on the first
 * write, in the company's default currency, under a lock on the project row (two first writes make
 * one plan). Changing the currency converts nothing. "Load standard departments" adds the eleven of
 * the prototype that are not there yet (by linked list for the four linked ones, else by name), so it
 * can be offered again after a removal. Removal is soft; a department's lines go with it. Every write
 * on an archived project is refused (409). Activity: the kind of change only, never names or amounts.
 */
final class ManageBudget
{
    /** The prototype's standard departments (vJul23 3938), in order; the first four linked to their pre-production list. */
    public const STANDARD = [
        'cast' => 'cast', 'crew' => 'crew', 'locations' => 'locations', 'equipment' => 'equipment',
        'art_wardrobe' => null, 'production' => null, 'post_production' => null, 'music_sound' => null,
        'vfx' => null, 'marketing_delivery' => null, 'contingency' => null,
    ];

    public function __construct(private readonly Activity $activity, private readonly Companies $companies) {}

    public function setCurrency(Project $project, string $currency, string $actorId): void
    {
        $this->write($project, $actorId, 'currency', function (BudgetPlan $plan) use ($currency): void {
            $plan->forceFill(['currency' => $currency])->save();
        });
    }

    public function loadStandard(Project $project, string $actorId): void
    {
        $this->write($project, $actorId, 'standard_loaded', function (BudgetPlan $plan) use ($project, $actorId): void {
            /** @var list<BudgetCategory> $existing */
            $existing = BudgetCategory::query()->where('plan_id', $plan->id)->get()->all();
            $names = array_map(fn (BudgetCategory $c) => mb_strtolower(trim($c->name)), $existing);
            $links = array_filter(array_map(fn (BudgetCategory $c) => $c->linked_list, $existing));
            foreach (self::STANDARD as $key => $linked) {
                $name = __('slate.budget.departments.'.$key);
                if (($linked !== null && in_array($linked, $links, true)) || in_array(mb_strtolower($name), $names, true)) {
                    continue;
                }
                $this->room($plan);
                $this->newCategory($project, $plan, $name, $linked, $actorId);
            }
        });
    }

    public function addCategory(Project $project, string $name, string $actorId): BudgetCategory
    {
        $category = null;
        $this->write($project, $actorId, 'category_added', function (BudgetPlan $plan) use ($project, $name, $actorId, &$category): void {
            $this->room($plan);
            $category = $this->newCategory($project, $plan, trim($name), null, $actorId);
        });
        assert($category instanceof BudgetCategory);

        return $category;
    }

    public function renameCategory(Project $project, BudgetCategory $category, string $name, string $actorId): void
    {
        $this->write($project, $actorId, 'category_renamed', fn () => $category->forceFill(['name' => trim($name)])->save());
    }

    public function removeCategory(Project $project, BudgetCategory $category, string $actorId): void
    {
        $this->write($project, $actorId, 'category_removed', function () use ($category, $actorId): void {
            foreach (BudgetItem::query()->where('category_id', $category->id)->get() as $item) {
                $item->forceFill(['deleted_by' => $actorId])->save();
                $item->delete();
            }
            $category->forceFill(['deleted_by' => $actorId])->save();
            $category->delete();
        });
    }

    public function addItem(Project $project, BudgetCategory $category, string $label, int $budget, int $spent, string $actorId): BudgetItem
    {
        $item = null;
        $this->write($project, $actorId, 'item_added', function () use ($project, $category, $label, $budget, $spent, $actorId, &$item): void {
            $max = config('prodmee.slate.budget.items_per_category');
            assert(is_int($max));
            if (BudgetItem::query()->where('category_id', $category->id)->count() >= $max) {
                throw ValidationException::withMessages(['label' => __('slate.validation.budget_item_limit', ['max' => $max])]);
            }
            $position = BudgetItem::query()->withTrashed()->where('category_id', $category->id)->max('position');
            $item = BudgetItem::query()->create([
                'project_id' => $project->id, 'category_id' => $category->id, 'label' => trim($label),
                'budget_minor' => $budget, 'spent_minor' => $spent,
                'position' => (is_numeric($position) ? (int) $position : 0) + 1, 'created_by' => $actorId,
            ]);
        });
        assert($item instanceof BudgetItem);

        return $item;
    }

    /** @param  array{label?: string, budgetMinor?: int, spentMinor?: int}  $fields */
    public function updateItem(Project $project, BudgetItem $item, array $fields, string $actorId): void
    {
        $this->write($project, $actorId, 'item_changed', function () use ($item, $fields): void {
            $item->forceFill(array_filter([
                'label' => isset($fields['label']) ? trim($fields['label']) : null,
                'budget_minor' => $fields['budgetMinor'] ?? null,
                'spent_minor' => $fields['spentMinor'] ?? null,
            ], fn ($v) => $v !== null))->save();
        });
    }

    public function removeItem(Project $project, BudgetItem $item, string $actorId): void
    {
        $this->write($project, $actorId, 'item_removed', function () use ($item, $actorId): void {
            $item->forceFill(['deleted_by' => $actorId])->save();
            $item->delete();
        });
    }

    /**
     * One budget write: the project live, the plan made if missing (the project row locked), the
     * change, one activity row.
     *
     * @param  callable(BudgetPlan): mixed  $change
     */
    private function write(Project $project, string $actorId, string $kind, callable $change): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        DB::transaction(function () use ($project, $actorId, $kind, $change): void {
            Project::query()->withTrashed()->whereKey($project->id)->lockForUpdate()->first();
            $plan = BudgetPlan::query()->where('project_id', $project->id)->first()
                ?? BudgetPlan::query()->create(['project_id' => $project->id, 'currency' => $this->companies->currentDefaultCurrency(), 'created_by' => $actorId]);
            $change($plan);
            $this->activity->company(ActivityEvent::ProjectBudgetChanged, $actorId, 'project', $project->id, ['change' => $kind]);
        });
    }

    private function room(BudgetPlan $plan): void
    {
        $max = config('prodmee.slate.budget.categories_per_plan');
        assert(is_int($max));
        if (BudgetCategory::query()->where('plan_id', $plan->id)->count() >= $max) {
            throw ValidationException::withMessages(['name' => __('slate.validation.budget_category_limit', ['max' => $max])]);
        }
    }

    private function newCategory(Project $project, BudgetPlan $plan, string $name, ?string $linked, string $actorId): BudgetCategory
    {
        $position = BudgetCategory::query()->withTrashed()->where('plan_id', $plan->id)->max('position');

        return BudgetCategory::query()->create([
            'project_id' => $project->id, 'plan_id' => $plan->id, 'name' => mb_substr($name, 0, 120), 'linked_list' => $linked,
            'position' => (is_numeric($position) ? (int) $position : 0) + 1, 'created_by' => $actorId,
        ]);
    }
}
