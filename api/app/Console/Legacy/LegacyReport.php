<?php

namespace App\Console\Legacy;

/**
 * The reconciliation report (MIGRATION-PLAN §4, LEGACY-01): per entity the old count, imported,
 * skipped (already mapped), left out (by a ruling) and failed, with notes; then the lists the rulings
 * ask for. Counts, codes and old row ids only: never a name, title, email or file name.
 */
final class LegacyReport
{
    /** @var array<string, array{old: int, imported: int, skipped: int, left_out: int, failed: int, not_reached: int, notes: list<string>}> */
    private array $entities = [];

    /** @var array<string, list<string>> */
    private array $lists = [];

    public function entity(string $entity, int $old): void
    {
        $this->entities[$entity] = ['old' => $old, 'imported' => 0, 'skipped' => 0, 'left_out' => 0, 'failed' => 0, 'not_reached' => 0, 'notes' => []];
    }

    /** @param  'imported'|'skipped'|'left_out'|'not_reached'  $column */
    public function count(string $entity, string $column, int $n = 1): void
    {
        $this->entities[$entity][$column] += $n;
    }

    public function note(string $entity, string $note): void
    {
        $this->entities[$entity]['notes'][] = $note;
    }

    public function failed(string $entity, string $legacyId, string $reason): void
    {
        $this->entities[$entity]['failed']++;
        $this->add('Failed rows', "{$entity} #{$legacyId}: {$reason}");
    }

    public function add(string $list, string $line): void
    {
        $this->lists[$list][] = $line;
    }

    public function failedTotal(): int
    {
        return array_sum(array_column($this->entities, 'failed'));
    }

    /** @return list<list<string|int>> */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->entities as $entity => $e) {
            $notes = $e['not_reached'] > 0 ? [...$e['notes'], $e['not_reached'].' not reached (--limit)'] : $e['notes'];
            $rows[] = [$entity, $e['old'], $e['imported'], $e['skipped'], $e['left_out'], $e['failed'], implode('; ', $notes)];
        }

        return $rows;
    }

    /** @return array<string, array{old: int, imported: int, skipped: int, left_out: int, failed: int, not_reached: int, notes: list<string>}> */
    public function entities(): array
    {
        return $this->entities;
    }

    /** @return array<string, list<string>> */
    public function lists(): array
    {
        return $this->lists;
    }
}
