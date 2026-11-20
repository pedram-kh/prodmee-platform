<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\BudgetCategory;
use App\Domain\Slate\Models\BudgetItem;
use App\Domain\Slate\Models\BudgetPlan;
use App\Domain\Slate\Models\PreproItem;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Services\Companies;

/**
 * Reading a project's budget plan (P2-05, DB-1–DB-3, QB10): the plan's currency (the company's
 * default until a plan exists), its departments in order, each with its lines and its totals, and
 * the plan's totals. Every sum is computed by the database (`sum`), never from rounded floats. A
 * department linked to a pre-production list counts that list's costs as spent, once (one link per
 * list and plan). For a shared project the rows are the owner's, through PartnerAccess::rows (X5b).
 */
final class Budgets
{
    public function __construct(private readonly PartnerAccess $partners, private readonly Companies $companies) {}

    public function plan(Project $project): ?BudgetPlan
    {
        $plan = $this->partners->rows($project, BudgetPlan::class)->first();

        return $plan instanceof BudgetPlan ? $plan : null;
    }

    /**
     * The currency a project's money is in (P2-05: the plan's, else the company's default; none for a
     * partner before a plan exists), with its minor-unit digits. Pre-production costs use it too.
     *
     * @return array{currency: string|null, exponent: int}
     */
    public function currency(Project $project): array
    {
        $plan = $this->plan($project);
        $currency = $plan !== null ? $plan->currency : ($project->partnerGrant === null ? $this->companies->currentDefaultCurrency() : null);

        return ['currency' => $currency, 'exponent' => $this->companies->currencyExponent($currency)];
    }

    /** P2-06 C-S7: an amount in minor units as a card shows it, in the project's currency. */
    public function format(Project $project, int $minor, string $locale): string
    {
        ['currency' => $currency, 'exponent' => $exponent] = $this->currency($project);
        $amount = $minor / (10 ** $exponent);
        if ($currency === null) {
            return number_format($amount, $exponent);
        }
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $exponent);
        $text = $formatter->formatCurrency($amount, $currency);

        return $text === false ? $currency.' '.number_format($amount, $exponent) : $text;
    }

    /**
     * @return array{currency: string|null, exponent: int, budgetMinor: int, spentMinor: int, categories: list<array{id: string, name: string, linkedList: string|null, budgetMinor: int, spentMinor: int, linkedMinor: int|null, items: list<array{id: string, label: string, budgetMinor: int, spentMinor: int}>}>}
     */
    public function view(Project $project): array
    {
        $plan = $this->plan($project);
        // No plan yet: the company's own default; a partner (another company) is told none (no read of the owner's settings).
        ['currency' => $currency, 'exponent' => $exponent] = $this->currency($project);
        $categories = [];
        if ($plan !== null) {
            /** @var list<BudgetCategory> $rows */
            $rows = $this->partners->rows($project, BudgetCategory::class)->where('plan_id', $plan->id)
                ->orderBy('position')->orderBy('id')->get()->all();
            /** @var list<BudgetItem> $items */
            $items = $this->partners->rows($project, BudgetItem::class)
                ->whereIn('category_id', array_map(fn (BudgetCategory $c) => $c->id, $rows))
                ->orderBy('position')->orderBy('id')->get()->all();
            $sums = $this->itemSums($project);
            $linked = $this->linkedSums($project);
            foreach ($rows as $c) {
                $own = $sums[$c->id] ?? ['budget' => 0, 'spent' => 0];
                $link = $c->linked_list !== null ? ($linked[$c->linked_list] ?? 0) : null;
                $categories[] = [
                    'id' => $c->id,
                    'name' => $c->name,
                    'linkedList' => $c->linked_list,
                    'budgetMinor' => $own['budget'],
                    'spentMinor' => $own['spent'] + ($link ?? 0),
                    'linkedMinor' => $link,
                    'items' => array_values(array_map(fn (BudgetItem $i) => [
                        'id' => $i->id, 'label' => $i->label, 'budgetMinor' => $i->budget_minor, 'spentMinor' => $i->spent_minor,
                    ], array_filter($items, fn (BudgetItem $i) => $i->category_id === $c->id))),
                ];
            }
        }

        return [
            'currency' => $currency,
            'exponent' => $exponent,
            'budgetMinor' => array_sum(array_column($categories, 'budgetMinor')),
            'spentMinor' => array_sum(array_column($categories, 'spentMinor')),
            'categories' => $categories,
        ];
    }

    /** @return array<string, array{budget: int, spent: int}> by category id */
    private function itemSums(Project $project): array
    {
        $sums = [];
        foreach ($this->partners->rows($project, BudgetItem::class)
            ->selectRaw('category_id, coalesce(sum(budget_minor), 0) as budget, coalesce(sum(spent_minor), 0) as spent')
            ->groupBy('category_id')->get() as $row) {
            ['category_id' => $id, 'budget' => $budget, 'spent' => $spent] = $row->getAttributes() + ['category_id' => null, 'budget' => 0, 'spent' => 0];
            if (is_string($id) && is_numeric($budget) && is_numeric($spent)) {
                $sums[$id] = ['budget' => (int) $budget, 'spent' => (int) $spent];
            }
        }

        return $sums;
    }

    /** @return array<string, int> the live pre-production costs by list */
    private function linkedSums(Project $project): array
    {
        $sums = [];
        foreach ($this->partners->rows($project, PreproItem::class)
            ->selectRaw('list, coalesce(sum(cost_minor), 0) as total')
            ->groupBy('list')->get() as $row) {
            ['list' => $list, 'total' => $total] = $row->getAttributes() + ['list' => null, 'total' => 0];
            if (is_string($list) && is_numeric($total)) {
                $sums[$list] = (int) $total;
            }
        }

        return $sums;
    }
}
