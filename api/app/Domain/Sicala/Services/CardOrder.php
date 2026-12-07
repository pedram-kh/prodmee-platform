<?php

namespace App\Domain\Sicala\Services;

/**
 * The order of a proposal card's rows (P2-06 walk 1, F2): what the change is about first (the
 * project, then the document or file), then the fields in one fixed order, whatever order a tool
 * built them in. Needed at every render: a stored card (C6) is jsonb, and Postgres keeps no key
 * order (it sorts keys by length, so "project" landed between "logline" and "tagline"). Stored cards
 * are never rewritten; a key not listed here keeps its place after the listed ones. A key
 * `<name>.<label>` (`links.`, `terms.`) takes its name's place.
 */
final class CardOrder
{
    public const KEYS = [
        // What the change is about.
        'project', 'document', 'file', 'page', 'collection', 'person', 'projects',
        // P4 run 3: a story, its writer and a material.
        'story', 'writer', 'material',
        // Account and team.
        'email', 'name', 'role', 'company', 'displayName', 'headline', 'bio', 'availability', 'languages', 'skills', 'roles', 'links',
        // A project's fields, in the edit page's order.
        'title', 'tagline', 'logline', 'language', 'episodes', 'territory', 'concept', 'whyNow', 'references', 'participants', 'packaging', 'format', 'genre', 'origin', 'notes', 'budgetTier',
        // Stage, checklist, comments and links.
        'stage', 'item', 'done', 'comment', 'url', 'label',
        // Sales and depth.
        'platform', 'buyer', 'contact', 'contactRole', 'status', 'nextStep', 'department', 'budget', 'spent', 'category', 'group',
        // P4 run 3: a material's visibility, an access request's note, an offer (terms are keyed
        // `terms.<label>` and keep their order among themselves).
        'visibility', 'confidentiality', 'dealType', 'exclusive', 'termMonths', 'terms',
        // P3: the greenlight (intake answers are keyed by their label, after these).
        'manager', 'approver', 'removeApprover', 'quadrant', 'score', 'received', 'result', 'round', 'vote', 'note', 'documentsProvided',
    ];

    /**
     * @template T
     *
     * @param  array<string, T>  $card
     * @return array<string, T>
     */
    public static function sort(array $card): array
    {
        $rank = array_flip(self::KEYS);
        $keys = array_map(fn (int|string $k): string => (string) $k, array_keys($card));
        $position = array_flip($keys);
        $of = fn (string $k): int => $rank[$k] ?? (str_contains($k, '.') ? ($rank[strstr($k, '.', true)] ?? PHP_INT_MAX) : PHP_INT_MAX);
        usort($keys, fn (string $a, string $b): int => [$of($a), $position[$a]] <=> [$of($b), $position[$b]]);
        $sorted = [];
        foreach ($keys as $key) {
            $sorted[$key] = $card[$key];
        }

        return $sorted;
    }
}
