<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Project;

/**
 * Labels, not codes, for Sícala (C7): a built-in stage, format, genre or checklist item in the
 * person's language; a company's own format or genre as typed; budget bands as written.
 */
final class SlateLabels
{
    private const BUDGETS = ['0_1m' => '$0–1M', '1_3m' => '$1–3M', '3_5m' => '$3–5M', '5_10m' => '$5–10M', '10_20m' => '$10–20M', '20m_plus' => '$20M+'];

    public function __construct(private readonly SlateLists $lists) {}

    public function stage(string $code, string $locale): string
    {
        return $this->lists->label('stage', $code, $locale);
    }

    public function format(Project $project, string $locale): ?string
    {
        return $project->formatOption->name ?? ($project->format === null ? null : $this->lists->label('format', $project->format, $locale));
    }

    public function genre(Project $project, string $locale): ?string
    {
        return $project->genreOption->name ?? ($project->genre === null ? null : $this->lists->label('genre', $project->genre, $locale));
    }

    public function budget(?string $code): ?string
    {
        return $code === null ? null : (self::BUDGETS[$code] ?? $code);
    }

    /** CH-009 F11: a production type's label in the person's language. */
    public function productionType(string $code, string $locale): string
    {
        $label = __('slate.production_type.'.$code, [], $locale);

        return is_string($label) ? $label : $code;
    }

    public function checklistItem(string $key, string $locale): string
    {
        return $this->lists->label('checklist', $key, $locale);
    }
}
