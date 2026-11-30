<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\SlateLists;

/**
 * JSON Schema pieces the Slate write tools share (P2-06 C-S2). Lengths and limits are not in the
 * schema (strict tool use rejects them); the rules check them, as the routes do.
 */
final class SlateToolSchemas
{
    /** @return array<string, array<string, mixed>> */
    public static function projectFields(): array
    {
        $lists = app(SlateLists::class);
        $choice = fn (string $kind, array $codes) => [
            'type' => 'object', 'additionalProperties' => false,
            'description' => "The {$kind}: {\"code\": …} for a built-in item",
            'properties' => ['code' => ['type' => 'string', 'enum' => $codes]],
        ];
        $text = fn (string $what) => ['type' => 'string', 'description' => $what];

        return [
            'title' => $text('The title'),
            'format' => $choice('format', $lists->formats()),
            'genre' => $choice('genre', $lists->genres()),
            'origin' => ['type' => 'string', 'enum' => $lists->origins(), 'description' => 'Internal (developed in-house) or external (brought in)'],
            'budgetTier' => ['type' => 'string', 'enum' => $lists->budgetTiers(), 'description' => 'The budget tier'],
            // CH-009 F11g.
            'productionType' => ['type' => 'string', 'enum' => Project::PRODUCTION_TYPES, 'description' => 'Proprietary (the company\'s own), co-production (with partners) or service (made for a client)'],
            'language' => $text('Language'),
            'episodes' => $text('Episodes, for example "8 x 50 min"'),
            'territory' => $text('Territory'),
            'logline' => $text('Logline (one or two sentences)'),
            'tagline' => $text('Tagline'),
            'concept' => $text('Concept'),
            'whyNow' => $text('Why now'),
            'references' => $text('References'),
            'participants' => $text('Cast and talent attached or wanted'),
            'packaging' => $text('Packaging'),
            'notes' => $text('Internal notes (never shared outside the company)'),
        ];
    }
}
