<?php

namespace App\Domain\Slate\Sicala;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Exceptions\StageConflict;
use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\SlateLabels;
use App\Domain\Slate\Services\SlateLists;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What every Slate write tool shares (P2-06 C-S2, D-C1, C6): the project as the routes resolve it
 * (the company's own, or one shared with it, P2-02 X5a), the person's locale for the card, the card's
 * "old → new" values, and the route's refusals turned into codes the model reads.
 */
final class SlateTools
{
    /** How a card shows an empty value. */
    public const EMPTY = '—';

    public function __construct(
        private readonly ProjectAccess $access,
        private readonly PartnerAccess $partners,
        private readonly Accounts $accounts,
        private readonly SlateLists $lists,
        private readonly SlateLabels $labels,
    ) {}

    /**
     * A project the person can see, by id (a shared project carries its grant), or null: one the
     * person cannot see, of another company, or a made-up id are the same (P2-01 D8).
     */
    public function project(mixed $id, ToolContext $context): ?Project
    {
        if (! is_string($id)) {
            return null;
        }
        $project = $this->access->find($id) ?? $this->partners->find($id);
        if ($project === null || Gate::forUser($context->user)->denies('view', $project)) {
            return null;
        }

        return $project;
    }

    /**
     * The route's policy on a project for this call: `not_found`, `forbidden`, `project_archived`,
     * or null when allowed.
     */
    public function refusal(mixed $projectId, string $ability, ToolContext $context): ?string
    {
        $project = $this->project($projectId, $context);
        if ($project === null) {
            return 'not_found';
        }
        if ($project->trashed()) {
            return 'project_archived';
        }

        return Gate::forUser($context->user)->allows($ability, $project) ? null : 'forbidden';
    }

    public function locale(ToolContext $context): string
    {
        return $this->accounts->findById($context->userId)->locale ?? 'en';
    }

    /** CH-010 P3: the person's time zone (null = UTC on the server). */
    public function timeZone(ToolContext $context): ?string
    {
        return $this->accounts->timeZones([$context->userId])[$context->userId] ?? null;
    }

    /** The person's name (a card names people, never by id; C6). */
    public function personName(string $userId): string
    {
        return $this->accounts->findById($userId)->name ?? self::EMPTY;
    }

    /** "old → new" for a card; an empty side is shown as —. */
    public static function change(?string $old, ?string $new): string
    {
        return self::shown($old).' → '.(self::shown($new));
    }

    public static function shown(?string $value): string
    {
        return $value === null || trim($value) === '' ? self::EMPTY : $value;
    }

    public function stage(string $code, string $locale): string
    {
        return $this->labels->stage($code, $locale);
    }

    public function checklistItem(string $key, string $locale): string
    {
        return $this->labels->checklistItem($key, $locale);
    }

    /** A format or genre's label from a code or one of the current company's own options. */
    public function optionLabel(string $kind, ?string $code, ?string $optionId, string $locale): ?string
    {
        if ($code !== null) {
            return $this->lists->label($kind, $code, $locale);
        }
        if ($optionId === null) {
            return null;
        }
        $model = $kind === 'format' ? CompanyProjectFormat::class : CompanyProjectGenre::class;
        $name = $model::query()->whereKey($optionId)->value('name');

        return is_string($name) ? $name : null;
    }

    /** A project's current label for a field, as the project page shows it. */
    public function currentLabel(Project $project, string $column, string $locale): ?string
    {
        return match ($column) {
            'format' => $this->labels->format($project, $locale),
            'genre' => $this->labels->genre($project, $locale),
            'budget_tier' => $this->labels->budget($project->budget_tier),
            'origin' => $this->lists->label('origin', $project->origin, $locale),
            'production_type' => $this->labels->productionType($project->production_type, $locale),
            default => self::text($project->getAttribute($column)),
        };
    }

    public function budgetLabel(?string $code): ?string
    {
        return $this->labels->budget($code);
    }

    /** CH-009 F11g: a production type's label on a confirm card. */
    public function productionTypeLabel(?string $code, string $locale): ?string
    {
        return $code === null ? null : $this->labels->productionType($code, $locale);
    }

    public function originLabel(?string $code, string $locale): ?string
    {
        return $code === null ? null : $this->lists->label('origin', $code, $locale);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * Runs a route's action and turns its refusals into codes the model reads (never an exception
     * it sees as text).
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    public function guard(Closure $write): mixed
    {
        try {
            return $write();
        } catch (ProjectArchived) {
            throw new ToolFailed('project_archived');
        } catch (StageConflict) {
            throw new ToolFailed('stage_conflict');
        } catch (NotFoundHttpException) {
            throw new ToolFailed('not_found');
        } catch (AuthorizationException) {
            throw new ToolFailed('forbidden');
        }
    }
}
