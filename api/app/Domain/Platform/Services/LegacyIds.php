<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Models\LegacyId;

/**
 * The old platform's row ids and the rows they became (LEGACY-01, MIGRATION-PLAN §3), always in the
 * current company (scope C). Written only by `legacy:import`; read by it (to skip what is done) and
 * by the public showcase page for an old deep link (M5, ruling Q13).
 */
final class LegacyIds
{
    /** The new row id for an old row of $legacyTable in the current company, or null. */
    public function newId(string $legacyTable, string $legacyId): ?string
    {
        $id = LegacyId::query()->where('legacy_table', $legacyTable)->where('legacy_id', $legacyId)->value('new_id');

        return is_string($id) ? $id : null;
    }

    /**
     * Every mapped old id of $legacyTable in the current company.
     *
     * @return array<string, string> old id => new id
     */
    public function all(string $legacyTable): array
    {
        /** @var array<string, string> $map */
        $map = LegacyId::query()->where('legacy_table', $legacyTable)->pluck('new_id', 'legacy_id')->all();

        return $map;
    }

    /** Record one old row and the new row it became, in the current company. */
    public function record(string $legacyTable, string $legacyId, string $newTable, string $newId, string $sourceExport): void
    {
        LegacyId::query()->create([
            'legacy_table' => $legacyTable,
            'legacy_id' => $legacyId,
            'new_table' => $newTable,
            'new_id' => $newId,
            'source_export' => $sourceExport,
        ]);
    }

    /** Whether the current company was made by the import (its `company` row is mapped). */
    public function isImportCompany(): bool
    {
        return LegacyId::query()->where('legacy_table', 'company')->exists();
    }

    /** The export the current import company was made from (its `company` row's suffix), or null. */
    public function companyExport(): ?string
    {
        $suffix = LegacyId::query()->where('legacy_table', 'company')->value('source_export');

        return is_string($suffix) ? $suffix : null;
    }

    /**
     * Of $newIds, those that an old row became in the current company (LEGACY-02 R3: `files:prune`
     * never removes a pending imported file, whatever its age).
     *
     * @param  list<string>  $newIds
     * @return list<string>
     */
    public function imported(string $newTable, array $newIds): array
    {
        if ($newIds === []) {
            return [];
        }
        /** @var list<string> $ids */
        $ids = LegacyId::query()->where('new_table', $newTable)->whereIn('new_id', $newIds)->pluck('new_id')->all();

        return $ids;
    }

    /** The old row id a new row came from, in the current company, or null. */
    public function oldId(string $newTable, string $newId): ?string
    {
        $id = LegacyId::query()->where('new_table', $newTable)->where('new_id', $newId)->value('legacy_id');

        return is_string($id) ? $id : null;
    }
}
