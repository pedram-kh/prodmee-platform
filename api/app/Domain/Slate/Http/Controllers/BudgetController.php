<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageBudget;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\BudgetCategoryRequest;
use App\Domain\Slate\Http\Requests\BudgetCurrencyRequest;
use App\Domain\Slate\Http\Requests\BudgetItemRequest;
use App\Domain\Slate\Http\Requests\BudgetItemUpdateRequest;
use App\Domain\Slate\Http\Resources\BudgetResource;
use App\Domain\Slate\Http\Resources\BudgetView;
use App\Domain\Slate\Models\BudgetCategory;
use App\Domain\Slate\Models\BudgetItem;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\Budgets;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A project's budget plan (P2-05, DB-11 = B): read by the company and its partners (never an
 * external: 404), written by the owner company's internal people (QB2 = B: a partner gets 403). Every
 * call answers the whole plan with its totals.
 */
final class BudgetController extends SlateController
{
    public function __construct(
        private readonly Budgets $budgets,
        private readonly ManageBudget $manage,
        private readonly ProjectAccess $access,
        private readonly PartnerAccess $partners,
    ) {}

    /** The plan (the company's default currency and no departments until the first write). */
    public function show(Request $request, Project $project): BudgetResource
    {
        $this->readable($project);

        return $this->answer($request, $project);
    }

    /** Change the plan's currency (nothing is converted). */
    #[ApiErrors(ProjectArchived::class)]
    public function currency(BudgetCurrencyRequest $request, Project $project): BudgetResource
    {
        $this->writable($project);
        $this->manage->setCurrency($project, $request->string('currency')->toString(), self::actorId($request));

        return $this->answer($request, $project);
    }

    /** Add the standard departments that are not there yet. */
    #[ApiErrors(ProjectArchived::class)]
    public function standard(Request $request, Project $project): BudgetResource
    {
        $this->writable($project);
        $this->manage->loadStandard($project, self::actorId($request));

        return $this->answer($request, $project);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function storeCategory(BudgetCategoryRequest $request, Project $project): BudgetResource
    {
        $this->writable($project);
        $this->manage->addCategory($project, $request->string('name')->toString(), self::actorId($request));

        return $this->answer($request, $project);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function updateCategory(BudgetCategoryRequest $request, Project $project, string $category): BudgetResource
    {
        $this->writable($project);
        $this->manage->renameCategory($project, $this->category($project, $category), $request->string('name')->toString(), self::actorId($request));

        return $this->answer($request, $project);
    }

    /** Remove a department and its lines (kept, hidden). */
    #[ApiErrors(ProjectArchived::class)]
    public function destroyCategory(Request $request, Project $project, string $category): BudgetResource
    {
        $this->writable($project);
        $this->manage->removeCategory($project, $this->category($project, $category), self::actorId($request));

        return $this->answer($request, $project);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function storeItem(BudgetItemRequest $request, Project $project, string $category): BudgetResource
    {
        $this->writable($project);
        $this->manage->addItem($project, $this->category($project, $category), $request->string('label')->toString(), $request->integer('budgetMinor'), $request->integer('spentMinor'), self::actorId($request));

        return $this->answer($request, $project);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function updateItem(BudgetItemUpdateRequest $request, Project $project, string $item): BudgetResource
    {
        $this->writable($project);
        /** @var array{label?: string, budgetMinor?: int, spentMinor?: int} $fields */
        $fields = $request->validated();
        $this->manage->updateItem($project, $this->item($project, $item), $fields, self::actorId($request));

        return $this->answer($request, $project);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function destroyItem(Request $request, Project $project, string $item): BudgetResource
    {
        $this->writable($project);
        $this->manage->removeItem($project, $this->item($project, $item), self::actorId($request));

        return $this->answer($request, $project);
    }

    private function readable(Project $project): void
    {
        if (! ProjectAccess::seesMoney($this->access->audience($project))) {
            throw new NotFoundHttpException;
        }
    }

    private function writable(Project $project): void
    {
        $this->readable($project);
        Gate::authorize('editBudget', $project);
    }

    private function category(Project $project, string $id): BudgetCategory
    {
        $found = $this->partners->rows($project, BudgetCategory::class)->whereKey($id)->first();

        return $found instanceof BudgetCategory ? $found : throw new NotFoundHttpException;
    }

    private function item(Project $project, string $id): BudgetItem
    {
        $found = $this->partners->rows($project, BudgetItem::class)->whereKey($id)->first();

        return $found instanceof BudgetItem ? $found : throw new NotFoundHttpException;
    }

    private function answer(Request $request, Project $project): BudgetResource
    {
        return new BudgetResource(new BudgetView($this->budgets->view($project), Gate::forUser(self::user($request))->allows('editBudget', $project)));
    }
}
