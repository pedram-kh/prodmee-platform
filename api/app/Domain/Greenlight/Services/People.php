<?php

namespace App\Domain\Greenlight\Services;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Tenancy\Services\Companies;

/**
 * People as the greenlight shows them (P3): id and name, "Deleted user" for an erased account, and
 * whether each still counts in a pool. Names are read at request time (never stored).
 */
final class People
{
    public function __construct(private readonly Accounts $accounts, private readonly Companies $companies) {}

    /**
     * @param  list<string|null>  $ids
     * @param  list<string>  $counting  the ids that count (an active owner, admin or member)
     * @return list<array{id: string|null, name: string, counts: bool}>
     */
    public function of(array $ids, array $counting): array
    {
        $names = $this->names($ids);

        return array_map(fn (?string $id) => [
            'id' => $id,
            'name' => $id === null ? __('greenlight.deleted_user') : ($names[$id] ?? __('greenlight.deleted_user')),
            'counts' => $id !== null && in_array($id, $counting, true),
        ], $ids);
    }

    /**
     * The company's active owners, admins and members who are not in `$except`, in the order they joined.
     *
     * @param  list<string>  $except
     * @return list<array{id: string|null, name: string, counts: bool}>
     */
    public function candidates(array $except): array
    {
        $ids = array_values(array_diff($this->companies->activeInternalIds(), $except));

        return $this->of($ids, $ids);
    }

    /**
     * @param  list<string|null>  $ids
     * @return array<string, string>
     */
    public function names(array $ids): array
    {
        $names = [];
        foreach ($this->accounts->summaries(array_values(array_filter($ids, 'is_string'))) as $id => $ref) {
            $names[$id] = $ref->name;
        }

        return $names;
    }
}
