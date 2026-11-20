<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Slate\Actions\ManageBudget;
use App\Domain\Slate\Models\BudgetCategory;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\Budgets;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Sicala\SlateTools;

/**
 * Add a line to a department of a project's budget (P2-06 C-S7): the same rules as the budget
 * line route (BudgetItemRequest: amounts in minor units of the plan's currency), the route's rule
 * (the owner company's people who edit the budget; never a partner or an external, QB2 = B), the same
 * action. The department is named as the budget shows it. The card shows the amounts in the plan's
 * currency (C6).
 */
final class AddBudgetLineTool extends SlateWriteTool
{
    public function __construct(private readonly SlateTools $slate, private readonly ManageBudget $manage, private readonly ProjectAccess $access, private readonly Budgets $budgets) {}

    public function name(): string
    {
        return 'add_budget_line';
    }

    public function description(): string
    {
        return 'Propose adding a line to one department of a project\'s budget plan: department (its name, as on the Budget section, for example Cast), label, budgetMinor and spentMinor (in minor units of the plan\'s currency: 1500.50 EUR is 150050; CLP has none). The person sees it and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'department', 'label'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'department' => ['type' => 'string', 'description' => 'The department\'s name'],
            'label' => ['type' => 'string', 'description' => 'What the line is'],
            'budgetMinor' => ['type' => 'integer', 'description' => 'Budgeted, in minor units'],
            'spentMinor' => ['type' => 'integer', 'description' => 'Spent, in minor units'],
        ]];
    }

    public function rules(): array
    {
        $max = config('prodmee.slate.budget.max_minor');
        $max = is_int($max) ? $max : PHP_INT_MAX;

        return [
            'projectId' => ['required', 'string', 'max:36'],
            'department' => ['required', 'string', 'max:120'],
            'label' => ['required', 'string', 'max:200', 'regex:/\S/'],
            'budgetMinor' => ['sometimes', 'integer', 'min:0', 'max:'.$max],
            'spentMinor' => ['sometimes', 'integer', 'min:0', 'max:'.$max],
        ];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        $refusal = $this->slate->refusal($arguments['projectId'] ?? null, 'editBudget', $context);
        if ($refusal !== null) {
            return $refusal;
        }
        /** @var Project $project */
        $project = $this->slate->project($arguments['projectId'], $context);
        if (! ProjectAccess::seesMoney($this->access->audience($project))) {
            return 'forbidden';
        }

        return $this->department($project, $arguments) === null ? 'department_not_found' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);
        $department = $project === null ? null : $this->department($project, $arguments);
        if ($project === null || $department === null) {
            return [];
        }
        $money = fn (mixed $minor) => $this->budgets->format($project, is_int($minor) ? $minor : 0, $this->slate->locale($context));

        return ['project' => $project->title, 'department' => $department->name, 'label' => is_string($arguments['label'] ?? null) ? trim($arguments['label']) : '', 'budget' => $money($arguments['budgetMinor'] ?? 0), 'spent' => $money($arguments['spentMinor'] ?? 0)];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $department = $this->department($project, $arguments) ?? throw new ToolFailed('department_not_found');
        $item = $this->slate->guard(fn () => $this->manage->addItem($project, $department, is_string($arguments['label'] ?? null) ? $arguments['label'] : '', is_int($arguments['budgetMinor'] ?? null) ? $arguments['budgetMinor'] : 0, is_int($arguments['spentMinor'] ?? null) ? $arguments['spentMinor'] : 0, $context->userId));

        return ['projectId' => $project->id, 'lineId' => $item->id];
    }

    /** @param  array<string, mixed>  $arguments */
    private function department(Project $project, array $arguments): ?BudgetCategory
    {
        $name = is_string($arguments['department'] ?? null) ? mb_strtolower(trim($arguments['department'])) : '';

        // The project was found as the person sees it; a department of it, by name.
        return $name === '' ? null : BudgetCategory::query()->where('project_id', $project->id)->whereRaw('lower(name) = ?', [$name])->first();
    }
}
