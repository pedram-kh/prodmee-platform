<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Services\SlateLists;
use Illuminate\Http\JsonResponse;

/**
 * The Slate's fixed lists (02-CONVENTIONS: config constants by a meta endpoint): stage codes in
 * board order, built-in formats and genres, budget bands, origins, the checklist by phase, limits.
 * Labels are the web's translation keys.
 */
final class SlateMetaController extends SlateController
{
    /**
     * The Slate's codes.
     *
     * @response array{data: array{stages: list<string>, formats: list<string>, genres: list<string>, budgetTiers: list<string>, origins: list<string>, checklist: list<array{phase: string, items: list<string>}>, limits: array{linksPerProject: int, optionsPerKind: int, board: int}}}
     */
    public function __invoke(SlateLists $lists): JsonResponse
    {
        $checklist = [];
        foreach ($lists->checklist() as $phase => $items) {
            $checklist[] = ['phase' => $phase, 'items' => $items];
        }

        return new JsonResponse(['data' => [
            'stages' => $lists->stages(),
            'formats' => $lists->formats(),
            'genres' => $lists->genres(),
            'budgetTiers' => $lists->budgetTiers(),
            'origins' => $lists->origins(),
            'checklist' => $checklist,
            'limits' => [
                'linksPerProject' => $lists->limit('links_per_project'),
                'optionsPerKind' => $lists->limit('options_per_kind'),
                'board' => $lists->limit('board_limit'),
            ],
        ]]);
    }
}
